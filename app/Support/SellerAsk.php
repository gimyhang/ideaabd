<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\SellerAttendance;
use App\Models\SellerEntry;
use App\Models\SellerNotice;
use App\Models\SellerPayout;
use App\Models\SellerRequest;
use App\Models\SellerStockEntry;
use App\Models\User;
use App\Services\SecurityAuditService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Everything a seller asks the office for goes through seller_requests. Nothing happens until the administrator says yes;
 * apply() then does it, inside the same transaction as the answer.
 */
final class SellerAsk
{
    private const MAX_OPEN = 30;

    /** Where the seller reads the answer. */
    private const PAGES = ['payout' => '/seller/pay', 'objection' => '/seller/pay', 'advance' => '/seller/money', 'account' => '/seller/money',
        'leave' => '/seller/field', 'discount' => '/seller/bills/create', 'coupon' => '/seller/shop', 'pos_void' => '/admin/pos'];

    public static function open(User $seller, string $type, array $data, ?float $amount = null, ?string $message = null): SellerRequest
    {
        if (SellerRequest::where('user_id', $seller->id)->where('status', 'open')->count() >= self::MAX_OPEN) {
            throw ValidationException::withMessages(['type' => 'অনেক আবেদন অপেক্ষমাণ আছে। আগে সেগুলোর উত্তর আসুক।']);
        }
        $ask = SellerRequest::create(['user_id' => $seller->id, 'type' => $type, 'month' => now()->format('Y-m'), 'amount' => $amount, 'message' => $message, 'data' => $data]);
        SecurityAuditService::log('SELLER_REQUEST', ['seller_id' => $seller->id, 'request_id' => $ask->id, 'type' => $type]);

        return $ask;
    }

    public static function page(SellerRequest $ask): string
    {
        return in_array($ask->type, ['payout', 'objection'], true) ? '/seller/pay?month=' . $ask->month
            : self::PAGES[$ask->type] ?? '/seller/stock';
    }

    /** What is being asked, in words. */
    public static function detail(SellerRequest $ask): string
    {
        $d = (array) $ask->data;
        $items = implode(', ', array_map(fn ($i) => "{$i['title']} × " . Bn::num($i['given'] ?? $i['qty'] ?? 0), $d['items'] ?? []));
        $text = match ($ask->type) {
            'leave'          => Bn::date($d['from'] ?? null) . (($d['to'] ?? null) !== ($d['from'] ?? null) ? ' থেকে ' . Bn::date($d['to'] ?? null) : ''),
            'discount'       => Bn::num($d['percent'] ?? 0, 1) . '% ছাড়' . (!empty($d['customer']) ? ' · ' . $d['customer'] : '') . (!empty($d['used_bill_id']) ? ' · ব্যবহার হয়েছে' : ''),
            'account'        => (SellerPayout::METHODS[$d['method'] ?? ''] ?? '') . ' · ' . ($d['number'] ?? '') . ' · ' . ($d['name'] ?? ''),
            'advance'        => SellerEntry::METHODS[$d['method'] ?? ''] ?? '',
            'stock_transfer' => $items . ' → ' . ($d['to_name'] ?? ''),
            'stock_count'    => implode(', ', array_map(fn ($i) => "{$i['title']}: থাকার কথা " . Bn::num($i['expected']) . ', গুনে ' . Bn::num($i['counted']), $d['items'] ?? [])),
            'coupon'         => ($d['code'] ?? '') . ' · ' . Bn::num($d['percent'] ?? 0, 1) . '%' . (!empty($d['ends_on']) ? ' · ' . Bn::date($d['ends_on']) . ' পর্যন্ত' : ''),
            'pos_void'       => 'কাউন্টারের বিল ' . ($d['receipt_no'] ?? ''),
            default          => $items,
        };

        return trim($text, ' ·');
    }

    /** The administrator said yes. $given: copies granted per line of a stock request. Throws when it cannot be done any more. */
    public static function apply(SellerRequest $ask, array $given = []): void
    {
        $d = (array) $ask->data;
        $user = User::findOrFail($ask->user_id);
        $stop = fn (string $why) => throw ValidationException::withMessages(['status' => $why]);
        $month = now()->format('Y-m');
        if (SellerLedger::closed($month) && !in_array($ask->type, ['account', 'pos_void'], true)) {
            $stop('চলতি মাসের হিসাব বন্ধ।');
        }

        switch ($ask->type) {
            case 'advance':
                SellerEntry::create(['user_id' => $user->id, 'kind' => 'advance', 'month' => $month, 'entry_date' => today(), 'amount' => $ask->amount, 'method' => $d['method'] ?? 'cash',
                    'note' => $ask->message, 'status' => 'approved', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'created_by' => auth()->id()]);
                break;

            case 'pos_void':
                try {
                    PosCounter::void((int) ($d['sale_id'] ?? 0), $user->name . ': ' . $ask->message);
                } catch (\DomainException $e) {
                    $stop($e->getMessage());
                }
                break;

            case 'account':
                SellerRules::set($user->id, ['account' => array_intersect_key($d, ['method' => 1, 'number' => 1, 'name' => 1]) + ['checked_on' => today()->toDateString()]]);
                break;

            case 'leave':
                for ($day = Carbon::parse($d['from']); $day->lte(Carbon::parse($d['to'])); $day->addDay()) {
                    if (SellerLedger::closed($day->format('Y-m'))) {
                        $stop('ওই মাসের হিসাব বন্ধ।');
                    }
                    $row = SellerAttendance::where('user_id', $user->id)->whereDate('date', $day->toDateString())->first()
                        ?? new SellerAttendance(['user_id' => $user->id, 'date' => $day->copy()]);
                    if (!in_array($row->status, ['present', 'late'], true)) {
                        $row->fill(['status' => 'leave', 'note' => mb_substr((string) $ask->message, 0, 255), 'marked_by' => auth()->id()])->save();
                    }
                }
                break;

            case 'stock_need':
                foreach ($d['items'] as $i => $item) {
                    $d['items'][$i]['given'] = $qty = max(0, min(100000, (int) ($given[$i] ?? $item['qty'])));
                    if ($qty) {
                        self::stock($user->id, $item, 'issue', $qty, 'চাহিদা #' . $ask->id);
                    }
                }
                if (!array_sum(array_column($d['items'], 'given'))) {
                    $stop('অন্তত একটি বইয়ের সংখ্যা দিন, নাহলে “গ্রহণ করা হয়নি” চাপুন।');
                }
                $ask->data = $d;
                break;

            case 'stock_return':
            case 'stock_lost':
            case 'stock_transfer':
                $held = SellerLedger::stock($user->id);
                $to = $ask->type === 'stock_transfer' ? User::where('role', User::ROLE_SELLER)->find($d['to'] ?? 0) : null;
                if ($ask->type === 'stock_transfer' && (!$to || !SellerMoney::maySell($to))) {
                    $stop('যে সেলারকে দেওয়া হবে তার অ্যাকাউন্ট এখন সক্রিয় নয়।');
                }
                foreach ($d['items'] as $item) {
                    if ($item['qty'] > ($held[$item['book_id']]['remaining'] ?? 0)) {
                        $stop("“{$item['title']}” সেলারের হাতে এখন " . Bn::num(max(0, $held[$item['book_id']]['remaining'] ?? 0)) . ' কপি আছে।');
                    }
                    self::stock($user->id, $item, $ask->type === 'stock_lost' ? 'lost' : 'return', $item['qty'], $to ? $to->name . '-কে দেওয়া হলো' : $ask->message);
                    if ($to) {
                        self::stock($to->id, $item, 'issue', $item['qty'], $user->name . '-এর কাছ থেকে');
                    }
                }
                if ($to) {
                    SellerNotice::tell($to->id, $user->name . ' আপনাকে বই দিচ্ছেন। পেয়ে “বুঝে পেয়েছি” চাপুন।', '/seller/stock');
                }
                break;

            case 'stock_count':
                $held = SellerLedger::stock($user->id);
                foreach ($d['items'] as $item) {
                    $short = $item['expected'] - $item['counted'];
                    if ($short > 0 && ($n = min($short, max(0, $held[$item['book_id']]['remaining'] ?? 0)))) {
                        self::stock($user->id, $item, 'lost', $n, 'স্টক গুনে কম পাওয়া');
                    } elseif ($short < 0) {
                        self::stock($user->id, $item, 'issue', -$short, 'স্টক গুনে বেশি পাওয়া', true);
                    }
                }
                break;

            case 'coupon':
                Coupon::whereKey($d['coupon_id'] ?? 0)->where('seller_id', $user->id)->update(['is_active' => true]) || $stop('কুপনটি আর নেই।');
                break;
        }
    }

    private static function stock(int $userId, array $item, string $type, int $qty, ?string $note, bool $received = false): void
    {
        SellerStockEntry::create(['user_id' => $userId, 'book_id' => $item['book_id'], 'title' => $item['title'], 'type' => $type, 'quantity' => $qty, 'entry_date' => today(),
            'note' => mb_substr((string) $note, 0, 255) ?: null, 'created_by' => auth()->id(), 'received_at' => $received ? now() : null]);
    }

    /** A yes to a bigger discount, not used yet and not older than three days. */
    public static function discountGrant(int $sellerId): ?SellerRequest
    {
        return !SellerRules::ready() ? null : SellerRequest::where('user_id', $sellerId)->where('type', 'discount')->where('status', 'done')->where('handled_at', '>=', now()->subDays(3))
            ->get()->filter(fn ($r) => empty($r->data['used_bill_id']))->sortByDesc(fn ($r) => (float) ($r->data['percent'] ?? 0))->first();
    }
}
