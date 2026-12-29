<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\IdeaEmployee;
use App\Models\IdeaSalaryPayment;
use App\Models\SellerNotice;
use App\Models\SellerPayout;
use App\Models\SellerPayPlan;
use App\Models\SellerRequest;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\SecurityAuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The rules for paying a seller: each payment is written once, in an open month, with a number that can be checked. */
final class SellerPayments
{
    /** Columns of the last database update. */
    public static function ready(): bool
    {
        return SellerLedger::ready() && SchemaCache::hasColumn('seller_payouts', 'receipt_code') && SchemaCache::hasColumn('seller_requests', 'payout_id');
    }

    /** @param array{month: string, amount: mixed, method: string, reference?: ?string, note?: ?string, paid_on: string, client_uid?: ?string, ahead?: bool, also_employee?: bool} $data */
    public static function pay(User $seller, array $data): SellerPayout
    {
        $uid = $data['client_uid'] ?? null;
        $day = Carbon::parse($data['paid_on'])->startOfDay();
        $reference = self::reference($data['method'], $data['reference'] ?? null);
        self::day($day, $data['month']);

        $payout = DB::transaction(function () use ($seller, $data, $uid, $day, $reference) {
            User::withTrashed()->whereKey($seller->id)->lockForUpdate()->first();   // two clicks must not pay twice
            if ($uid && ($done = SellerPayout::where('client_uid', $uid)->where('user_id', $seller->id)->first())) {
                return $done;
            }
            self::unused($reference);
            $row = SellerPayPlan::history($seller->id)[$data['month']] ?? null;
            if (! $row) {
                self::no('month', 'ওই মাসের কোনো বেতন/কমিশন ঠিক করা নেই।');
            }
            $amount = round((float) $data['amount'], 2);
            if ($amount > $row['due']) {
                self::no('amount', 'ওই মাসে বাকি আছে ৳' . number_format(max(0, $row['due']), 2) . '; এর বেশি দেওয়া যাবে না।');
            }
            if ($amount > max(0, $row['due_now']) + 0.004 && empty($data['ahead'])) {
                self::no('ahead', 'আজ পর্যন্ত পাওনা ৳' . number_format(max(0, $row['due_now']), 2) . '। বাকি দিনের বেতন আগে দিতে চাইলে “আগাম দিচ্ছি” ঘরে টিক দিন।');
            }
            if (empty($data['also_employee']) && ($had = self::salaryAsEmployee($seller, $data['month'])) > 0) {
                self::no('also_employee', 'একই ফোন বা ইমেইলের কর্মচারীকে এ মাসে ৳' . number_format($had, 2) . ' বেতন দেওয়া হয়েছে। দুবার হচ্ছে না নিশ্চিত হলে টিক দিয়ে আবার চাপুন।');
            }
            $payout = SellerPayout::create(['user_id' => $seller->id, 'seller_name' => $seller->name, 'month' => $data['month'], 'amount' => $amount, 'earned' => $row['total'],
                'method' => $data['method'], 'reference' => $reference, 'note' => $data['note'] ?? null, 'paid_on' => $day, 'created_by' => auth()->id(), 'client_uid' => $uid]);
            $payout->update(['receipt_code' => 'SEL-' . str_replace('-', '', $payout->month) . '-' . str_pad((string) $payout->id, 5, '0', STR_PAD_LEFT)]);

            // the seller's own request for this money is answered by the payment itself
            $left = max(0.0, round($row['due_now'] - $amount, 2));
            SellerRequest::where('user_id', $seller->id)->where('type', 'payout')->where('month', $data['month'])->where('status', 'open')->get()
                ->filter(fn ($ask) => $left < 0.005 || $amount >= (float) $ask->amount - 0.004)
                ->each(fn ($ask) => $ask->update(['status' => 'done', 'payout_id' => $payout->id, 'reply' => "টাকা দেওয়া হয়েছে, রসিদ {$payout->receipt_no}", 'handled_by' => auth()->id(), 'handled_at' => now()]));

            return $payout;
        });
        if ($payout->wasRecentlyCreated) {
            self::log('RECORDED', $payout, ['amount' => $payout->amount]);
            SellerNotice::tell($seller->id, 'আপনাকে ৳' . Bn::num($payout->amount, 2) . " দেওয়া হয়েছে (রসিদ {$payout->receipt_no})।", '/seller/pay?month=' . $payout->month);
        }

        return $payout;
    }

    /** How, when and with what number it was paid can be corrected; the amount cannot: cancel the receipt for that. */
    public static function correct(SellerPayout $payout, array $data): void
    {
        $day = Carbon::parse($data['paid_on'])->startOfDay();
        $reference = self::reference($data['method'], $data['reference'] ?? null);
        self::day($day, $payout->month);
        DB::transaction(function () use ($payout, $data, $day, $reference) {
            $row = SellerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($row->voided_at) {
                self::no('paid_on', 'বাতিল করা রসিদ বদলানো যায় না।');
            }
            self::open($row->paid_on);
            self::unused($reference, $row->id);
            $row->update(['method' => $data['method'], 'reference' => $reference, 'note' => $data['note'] ?? null, 'paid_on' => $day]);
        });
        self::log('CORRECTED', $payout, array_intersect_key($data, ['method' => 1, 'paid_on' => 1]) + ['reference' => $reference]);
    }

    /** @return bool false when it was cancelled before */
    public static function void(SellerPayout $payout, string $reason): bool
    {
        $done = DB::transaction(function () use ($payout, $reason) {
            $row = SellerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($row->voided_at) {
                return false;
            }
            self::open($row->paid_on);
            $row->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $reason]);
            if (self::ready()) {   // the money is owed again, and so is the answer
                SellerRequest::where('payout_id', $row->id)->update(['status' => 'open', 'payout_id' => null, 'reply' => null, 'handled_by' => null, 'handled_at' => null]);
            }

            return true;
        });
        if ($done) {
            self::log('VOIDED', $payout);
            SellerNotice::tell((int) $payout->user_id, "রসিদ {$payout->receipt_no} বাতিল করা হয়েছে: {$reason}", '/seller/pay?month=' . $payout->month);
        }

        return $done;
    }

    /** The person's row among the employees, when the shop pays them there too. */
    public static function employees(User $seller): \Illuminate\Support\Collection
    {
        if (! SchemaCache::has('idea_employees')) {
            return collect();
        }
        $phone = self::digits($seller->phone);
        $email = strtolower(trim((string) $seller->email));

        return self::staff()->filter(fn ($e) => ($phone !== '' && self::digits($e->phone) === $phone) || ($email !== '' && strtolower(trim((string) $e->email)) === $email))->values();
    }

    /** What the same person received that month as an employee. */
    public static function salaryAsEmployee(User $seller, string $month): float
    {
        $ids = self::employees($seller)->pluck('id');

        return $ids->isEmpty() ? 0.0 : (float) IdeaSalaryPayment::whereIn('employee_id', $ids)->where('salary_month', $month)->sum('net_paid');
    }

    /** And the other way round: what an employee received that month as a seller. */
    public static function payAsSeller(IdeaEmployee $employee, string $month): float
    {
        if (! SellerLedger::ready()) {
            return 0.0;
        }
        $phone = self::digits($employee->phone);
        $email = strtolower(trim((string) $employee->email));
        $ids = User::withTrashed()->whereIn('id', SellerPayout::live()->where('month', $month)->select('user_id'))->get(['id', 'phone', 'email'])
            ->filter(fn ($u) => ($phone !== '' && self::digits($u->phone) === $phone) || ($email !== '' && strtolower(trim((string) $u->email)) === $email))->pluck('id');

        return $ids->isEmpty() ? 0.0 : (float) SellerPayout::live()->where('month', $month)->whereIn('user_id', $ids)->sum('amount');
    }

    private static function staff(): \Illuminate\Support\Collection
    {
        return once(fn () => IdeaEmployee::query()->get(['id', 'name', 'phone', 'email']));
    }

    private static function digits(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', Bn::latin((string) $phone));

        return strlen($digits) >= 10 ? substr($digits, -10) : '';
    }

    /** One spelling, so the same transaction cannot be written twice. */
    private static function reference(string $method, ?string $typed): ?string
    {
        $clean = mb_strtoupper(preg_replace('/\s+/u', '', Bn::latin((string) $typed)));
        if ($clean === '') {
            if ($method !== 'cash') {
                self::no('reference', (SellerPayout::METHODS[$method] ?? $method) . '-এ দিলে লেনদেন নম্বর লিখুন।');
            }

            return null;
        }

        return $clean;
    }

    private static function unused(?string $reference, ?int $except = null): void
    {
        $other = $reference === null ? null : SellerPayout::live()->where('reference', $reference)->when($except, fn ($q) => $q->whereKeyNot($except))->lockForUpdate()->first();
        if ($other) {
            self::no('reference', "এই লেনদেন নম্বর রসিদ {$other->receipt_no}-এ ({$other->seller_name}) আগেই ব্যবহার হয়েছে।");
        }
    }

    private static function day(Carbon $day, string $month): void
    {
        if ($day->isFuture()) {
            self::no('paid_on', 'আগামী তারিখ দেওয়া যাবে না।');
        }
        if ($day->format('Y-m') < $month) {
            self::no('paid_on', 'যে মাসের বেতন, পরিশোধের তারিখ তার আগের হতে পারে না। আগে টাকা দিলে আয়-ব্যয় পাতায় অগ্রিম হিসেবে লিখুন।');
        }
        self::open($day);
    }

    private static function open(Carbon $day): void
    {
        if (SellerLedger::closed($day->format('Y-m'))) {
            self::no('paid_on', 'পরিশোধের তারিখ যে মাসের, তার হিসাব বন্ধ করা হয়েছে।');
        }
    }

    private static function log(string $what, SellerPayout $payout, array $more = []): void
    {
        SecurityAuditService::log('SELLER_PAYOUT_' . $what, ['staff_id' => auth()->id(), 'seller_id' => $payout->user_id, 'payout_id' => $payout->id] + $more);
        AdminDashboardService::forgetMoney();
    }

    private static function no(string $field, string $why): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }
}
