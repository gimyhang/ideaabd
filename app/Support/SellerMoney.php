<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Order;
use App\Models\SellerCollection;
use App\Models\SellerEntry;
use App\Models\SellerMonthClose;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the lines of money received in step with the bills and online orders, and confirms them.
 *
 * A seller marking a bill paid never earns by itself. The line waits until the office has the money:
 *  - cash: when an approved handover (or approved expense from sales cash) covers it, oldest line first, by itself;
 *  - bKash, Nagad, card, bank: when the administrator ticks it;
 *  - an online order: when it is delivered and paid, since the office collects that itself;
 *  - a sale at the counter: at once, its money is in the shop's own drawer.
 * Nothing is written into a closed month: what comes late, or is taken back late, goes to the current one.
 */
class SellerMoney
{
    /** False until the database update has run. */
    public static function ready(): bool
    {
        return SchemaCache::has('seller_collections') && SchemaCache::has('seller_notices');
    }

    /** @return array<string, int> closed months as keys */
    public static function closedMonths(): array
    {
        return SellerMonthClose::pluck('id', 'month')->all();
    }

    /** The month itself, or the current one when it is closed. */
    public static function openMonth(string $month): string
    {
        return SellerLedger::closed($month) ? now()->format('Y-m') : $month;
    }

    /** The most a seller may take off the list price, in percent. Set by the administrator. */
    public static function maxDiscount(?int $sellerId = null): float
    {
        $value = ($sellerId ? SellerRules::get($sellerId, 'max_discount') : null) ?? SiteSetting::get('seller_max_discount', 50);

        return is_numeric($value) ? max(0.0, min(100.0, (float) $value)) : 50.0;
    }

    /* ---------------- bills ---------------- */

    /** Called after a bill is saved or deleted. $old: total before the change, null for a new bill. */
    public static function syncBill(Bill $bill, ?float $old = null): void
    {
        if (!self::ready() || !$bill->seller_id) {
            return;
        }
        DB::transaction(function () use ($bill, $old) {
            $sale = $bill->isSale() && !$bill->trashed();
            self::moveStock($bill, $sale);

            $total = $sale ? (float) $bill->total : 0.0;
            $refund = ! empty($bill->payment['refund']);
            $line = array_diff_key($bill->payment, ['refund' => 1]) + ['method' => $bill->payment_method ?: 'cash', 'paid_on' => $old === null ? $bill->bill_date : now(), 'note' => null];
            self::match(['bill_id' => $bill->id, 'seller_id' => $bill->seller_id, 'kind' => 'payment'], max(0.0, min((float) $bill->paid_amount, $total)), $line, $refund);
            $bill->payment = [];
            if ($old !== null && $old - $total > 0.004) {
                self::takeBackSale($bill, $old - $total);
            }
            self::settle($bill->seller_id);
            self::checkBill($bill->id, $bill);
        });
        \App\Services\AdminDashboardService::forgetMoney();
    }

    /** A sale of a closed month became smaller: the difference is taken off in the current month. */
    private static function takeBackSale(Bill $bill, float $drop): void
    {
        $closed = self::closedMonths();
        $line = ['seller_id' => $bill->seller_id, 'bill_id' => $bill->id, 'amount' => -round($drop, 2), 'paid_on' => now(),
            'confirmed_at' => now(), 'created_by' => auth()->id()];
        if (isset($closed[$bill->bill_date?->format('Y-m')])) {
            SellerCollection::create($line + ['kind' => 'sale_drop']);
        }
        if ($bill->commission_month && isset($closed[$bill->commission_month])) {
            SellerCollection::create($line + ['kind' => 'sales_back', 'commission_month' => now()->format('Y-m')]);
        }
    }

    /** Copies leave the shop's stock with the invoice and come back when it shrinks. Older bills never took any. */
    private static function moveStock(Bill $bill, bool $sale): void
    {
        if ($bill->stock_taken === null && !$bill->wasRecentlyCreated) {
            return;
        }
        // book => [copies on the bill, copies really taken]: the count may have been short, and only what was taken goes back
        $taken = (array) $bill->stock_taken;
        $want = [];
        foreach ($sale ? (array) $bill->items : [] as $item) {
            if ($id = (int) ($item['book_id'] ?? 0)) {
                $want[$id] = ($want[$id] ?? 0) + max(0, (int) ($item['quantity'] ?? $item['qty'] ?? 1));
            }
        }
        $new = [];
        foreach ($want + $taken as $id => $_) {
            [$sold, $out] = $taken[$id] ?? [0, 0];
            $need = $want[$id] ?? 0;
            if ($need > $sold) {
                $out -= BookStock::move($id, $sold - $need, 'sale_out', 'Bill', $bill->id, 'Seller bill ' . $bill->bill_no);
            } elseif ($out > $need) {
                BookStock::move($id, $out - $need, 'adjustment_in', 'Bill', $bill->id, 'Seller bill ' . $bill->bill_no);
                $out = $need;
            }
            if ($need > 0) {
                $new[$id] = [$need, $out];
            }
        }
        if ($bill->stock_taken === null || $new != $taken) {
            $bill->stock_taken = $new;
            Bill::withTrashed()->whereKey($bill->id)->toBase()->update(['stock_taken' => json_encode((object) $new)]);
            $bill->syncOriginalAttribute('stock_taken');
        }
    }

    /**
     * Bring the lines of one bill or order to the amount really received. $refund: money the office already had is given
     * back today, so it becomes a line of today and the day it came in stays as it was.
     */
    private static function match(array $key, float $target, array $line, bool $refund = false): void
    {
        $rows = SellerCollection::where($key)->lockForUpdate()->orderByDesc('paid_on')->orderByDesc('id')->get();
        $delta = round($target - $rows->sum('amount'), 2);
        if (abs($delta) < 0.005) {
            return;
        }
        if ($delta > 0) {
            SellerCollection::create($key + ['amount' => $delta, 'created_by' => auth()->id()] + $line);

            return;
        }
        $closed = self::closedMonths();
        [$waiting, $confirmed] = $rows->where('amount', '>', 0)->partition(fn ($r) => !$r->confirmed_at);
        foreach ($waiting->concat($confirmed) as $row) {
            if ($row->confirmed_at && ($refund || isset($closed[$row->commission_month]) || isset($closed[$row->paid_on->format('Y-m')]))) {
                continue;
            }
            $cut = min($row->amount, -$delta);
            $left = round($row->amount - $cut, 2);
            $left > 0 ? $row->update(['amount' => $left]) : $row->delete();
            $delta = round($delta + $cut, 2);
            if ($delta > -0.005) {
                return;
            }
        }
        // the rest was settled in a closed month, or is given back today
        $last = $rows->where('amount', '>', 0)->first();
        SellerCollection::create($key + ['amount' => $delta, 'method' => $last?->method ?? 'cash', 'paid_on' => now(), 'confirmed_at' => now(), 'confirmed_by' => $last?->confirmed_by,
            'commission_month' => now()->format('Y-m'), 'created_by' => auth()->id(), 'note' => $refund ? ($line['note'] ?? null) : null]);
    }

    /* ---------------- confirming ---------------- */

    /** Confirms waiting cash as far as the cash handed over goes, oldest first; takes it back if a handover was voided. */
    public static function settle(int $sellerId): float
    {
        if (!self::ready() || !SellerLedger::ready()) {
            return 0.0;
        }

        return DB::transaction(function () use ($sellerId) {
            User::withTrashed()->whereKey($sellerId)->lockForUpdate()->value('id');   // two confirmations must not use the same cash
            $given = (float) SellerEntry::approved()->where('user_id', $sellerId)->outOfSalesCash()->sum('amount');
            $done = SellerCollection::payments()->cash()->where('seller_id', $sellerId)->whereNotNull('confirmed_at');
            $touched = [];

            $over = round((float) (clone $done)->whereNull('confirmed_by')->sum('amount') - $given, 2);
            if ($over > 0) {
                $closed = array_keys(self::closedMonths());
                foreach ((clone $done)->whereNull('confirmed_by')->where('amount', '>', 0)->whereNotIn('commission_month', $closed)->orderByDesc('paid_on')->orderByDesc('id')->get() as $row) {
                    if ($over <= 0) {
                        break;
                    }
                    $row->update(['confirmed_at' => null, 'commission_month' => null]);
                    $over = round($over - $row->amount, 2);
                    $touched[$row->bill_id] = true;
                }
            }

            $free = round($given - (float) (clone $done)->sum('amount'), 2);
            $new = 0.0;
            if ($free > 0) {
                $waiting = SellerCollection::payments()->cash()->where('seller_id', $sellerId)->whereNull('confirmed_at')->where('amount', '>', 0)
                    ->orderBy('paid_on')->orderBy('id')->cursor();
                foreach ($waiting as $row) {
                    if ($free <= 0) {
                        break;
                    }
                    if ($row->amount > $free) {   // covered in part: the rest of the line goes on waiting
                        $rest = $row->replicate();
                        $rest->amount = round($row->amount - $free, 2);
                        $rest->save();
                        $row->amount = $free;
                    }
                    $row->fill(['confirmed_at' => now(), 'confirmed_by' => null, 'commission_month' => self::openMonth($row->paid_on->format('Y-m'))])->save();
                    $free = round($free - $row->amount, 2);
                    $new = round($new + $row->amount, 2);
                    $touched[$row->bill_id] = true;
                }
            }
            foreach (array_keys($touched) as $billId) {
                self::checkBill($billId);
            }

            return $new;
        });
    }

    /** The administrator's own tick on a bill: everything received on it so far is in the office. False: the month is closed. */
    public static function verify(Bill $bill, bool $yes): bool
    {
        return DB::transaction(function () use ($bill, $yes) {
            $rows = SellerCollection::payments()->where('bill_id', $bill->id)->lockForUpdate()->get();
            if ($yes) {
                foreach ($rows->whereNull('confirmed_at') as $row) {
                    $row->update(['confirmed_at' => now(), 'confirmed_by' => auth()->id(), 'commission_month' => self::openMonth($row->paid_on->format('Y-m'))]);
                }
                $bill->forceFill(['verified_at' => now(), 'verified_by' => auth()->id(), 'verified_total' => $bill->total, 'verified_paid' => $rows->sum('amount'),
                    'commission_month' => $bill->commission_month ?: self::openMonth($bill->bill_date->format('Y-m'))])->saveQuietly();

                return true;
            }
            $closed = self::closedMonths();
            if (isset($closed[$bill->commission_month]) || $rows->contains(fn ($r) => isset($closed[$r->commission_month]))) {
                return false;
            }
            // what was given back to the customer stays given back
            SellerCollection::payments()->where('bill_id', $bill->id)->where('amount', '>', 0)->update(['confirmed_at' => null, 'confirmed_by' => null, 'commission_month' => null]);
            $bill->forceFill(['verified_at' => null, 'verified_by' => null, 'verified_total' => null, 'verified_paid' => null, 'commission_month' => null])->saveQuietly();

            return true;
        });
    }

    /** A bill paid in full, with all of it confirmed, is verified by itself; and no longer when that changes. */
    private static function checkBill(int $billId, ?Bill $bill = null): void
    {
        $bill ??= Bill::find($billId);
        if (!$bill || $bill->trashed()) {
            return;
        }
        $rows = SellerCollection::payments()->where('bill_id', $billId)->get(['amount', 'confirmed_at']);
        $waiting = (float) $rows->whereNull('confirmed_at')->sum('amount');
        $confirmed = (float) $rows->whereNotNull('confirmed_at')->sum('amount');
        $full = $waiting < 0.005 && $confirmed > 0 && (float) $bill->total - $confirmed < 0.005;

        if ($full && !$bill->verified_at) {
            $bill->forceFill(['verified_at' => now(), 'verified_by' => null, 'verified_total' => $bill->total, 'verified_paid' => $confirmed,
                'commission_month' => self::openMonth($bill->bill_date->format('Y-m'))])->saveQuietly();
        } elseif (!$full && $bill->verified_at && !$bill->verified_by && !SellerLedger::closed((string) $bill->commission_month)) {
            $bill->forceFill(['verified_at' => null, 'verified_total' => null, 'verified_paid' => null, 'commission_month' => null])->saveQuietly();
        }
    }

    /* ---------------- online orders ---------------- */

    /** Seller's own link: whoever orders after opening it is their customer. The code cannot be guessed for someone else. */
    public static function code(User $seller): string
    {
        return $seller->id . '-' . substr(hash_hmac('sha256', 'seller-link-' . $seller->id, (string) config('app.key')), 0, 8);
    }

    public static function fromCode(string $code): ?User
    {
        $seller = User::find((int) $code);

        return $seller && hash_equals(self::code($seller), $code) && self::maySell($seller) ? $seller : null;
    }

    public static function maySell(User $user): bool
    {
        return $user->role === User::ROLE_SELLER && $user->is_active && $user->isApproved();
    }

    /** Puts the seller whose link was opened on a new order. Never the buyer themself, nor someone who already gets the referral share. */
    public static function attachSeller(Order $order): void
    {
        if ($order->seller_id || !self::ready() || !($code = request()->cookie('seller_ref')) || !is_string($code)) {
            return;
        }
        $seller = self::fromCode($code);
        if ($seller && $seller->id !== (int) $order->user_id && $seller->id !== (int) $order->affiliate_id
            && substr(preg_replace('/\D/', '', (string) $seller->phone), -10) !== substr(preg_replace('/\D/', '', Bn::latin((string) $order->customer_phone)), -10)) {
            $order->seller_id = $seller->id;
        }
    }

    /** A seller's own coupon on an order makes it their order. */
    public static function attachByCoupon(Order $order): void
    {
        if (!$order->seller_id && $order->coupon_code && self::ready() && SchemaCache::hasColumn('coupons', 'seller_id')) {
            $seller = User::find((int) \App\Models\Coupon::where('code', $order->coupon_code)->value('seller_id'));
            if ($seller && self::maySell($seller) && $seller->id !== (int) $order->user_id && $seller->id !== (int) $order->affiliate_id) {
                $order->seller_id = $seller->id;
            }
        }
    }

    /**
     * A counter sale of a seller: only what their commission is counted on. The money itself is in the shop's books already
     * (pos_sales), so it is no payment, no cash in the seller's hands and no line in the main account.
     */
    public static function syncPos(\App\Models\PosSale $sale): void
    {
        if (!self::ready() || !PosTerminal::sellersReady()) {
            return;
        }
        DB::transaction(function () use ($sale) {
            $waits = self::counterWaits($sale);
            $sold = $sale->created_at->format('Y-m');
            // a pre-order is earned in the month the books are handed over
            $earned = $sale->is_preorder && $sale->delivered_on ? max($sold, substr((string) $sale->delivered_on, 0, 7)) : $sold;
            $line = ['method' => 'counter', 'paid_on' => SellerLedger::closed($sold) ? now() : $sale->created_at, 'confirmed_at' => $waits ? null : now(), 'commission_month' => $waits ? null : self::openMonth($earned)];

            $want = $sale->seller_id && !$sale->isVoided() ? [(int) $sale->seller_id => (float) $sale->total] : [];
            if ($sale->exchange_of && !$sale->isVoided()) {
                // books another seller had sold come back: the money goes off that sale, not off this seller's
                $first = (int) \App\Models\PosSale::whereKey($sale->exchange_of)->value('seller_id');
                $credit = round(-array_sum(array_map(fn ($i) => empty($i['returned']) ? 0.0 : (float) ($i['total'] ?? 0), (array) $sale->items_json)), 2);
                if ($credit > 0 && $first !== (int) $sale->seller_id) {
                    $want = ($sale->seller_id ? [(int) $sale->seller_id => round((float) $sale->total + $credit, 2)] : []) + ($first ? [$first => -$credit] : []);
                }
            }
            $before = SellerCollection::where('pos_sale_id', $sale->id)->distinct()->pluck('seller_id')->map('intval')->all();
            foreach (array_unique(array_merge($before, array_keys($want))) as $sellerId) {
                self::match(['pos_sale_id' => $sale->id, 'seller_id' => $sellerId, 'kind' => 'pos'], $want[$sellerId] ?? 0.0, $line);
            }

            $rows = SellerCollection::where('pos_sale_id', $sale->id)->where('kind', 'pos')->where('amount', '>', 0);
            if (!$waits) {
                $rows->whereNull('confirmed_at')->update(['confirmed_at' => now(), 'confirmed_by' => auth()->id(), 'commission_month' => self::openMonth($earned)]);
            } else {
                $rows->whereNotNull('confirmed_at')->whereNotIn('commission_month', array_keys(self::closedMonths()))->update(['confirmed_at' => null, 'confirmed_by' => null, 'commission_month' => null]);
            }
        });
        FairTeam::tell($sale->register()->value('location_id'));
    }

    /** Why a counter sale brings no commission yet: its books are still to be handed over, or its online money is not found in the account yet. */
    public static function counterWaits(\App\Models\PosSale $sale): ?string
    {
        if ($sale->is_preorder && !$sale->delivered_on) {
            return 'প্রি-অর্ডারের বই দেওয়া বাকি';
        }

        return self::onlineChecked() && (float) $sale->paid_online > 0 && !$sale->online_ok_at ? 'অনলাইন টাকা মেলানো বাকি' : null;
    }

    /** False until the database update has run: online money counts at once, as before. */
    public static function onlineChecked(): bool
    {
        return SchemaCache::hasColumn('pos_sales', 'online_ok_at');
    }

    /** A deleted order earns nobody a commission any more. */
    public static function releaseOrder(Order $order): void
    {
        if (self::ready()) {
            foreach (SellerCollection::where('order_id', $order->id)->distinct()->pluck('seller_id') as $sellerId) {
                self::match(['order_id' => $order->id, 'seller_id' => (int) $sellerId, 'kind' => 'order'], 0.0,
                    ['method' => 'online', 'paid_on' => now(), 'confirmed_at' => now(), 'commission_month' => now()->format('Y-m')]);
            }
        }
    }

    public static function syncOrder(Order $order): void
    {
        if (!self::ready() || (!$order->seller_id && !$order->wasChanged('seller_id'))) {
            return;
        }
        DB::transaction(function () use ($order) {
            $items = collect($order->lineItems());
            $arrived = $order->status === 'delivered'
                || ($order->status === 'confirmed' && $items->isNotEmpty() && $items->every(fn ($i) => $i['type'] === 'ebook'));
            $worth = max(0.0, (float) $order->total_amount - (float) $order->shipping_cost - (float) $order->gift_wrap_fee);
            $target = $arrived && $order->payment_status === 'paid' ? round($worth, 2) : 0.0;

            $before = SellerCollection::where('order_id', $order->id)->distinct()->pluck('seller_id')->map('intval')->all();
            foreach (array_unique(array_merge($before, array_filter([(int) $order->seller_id]))) as $sellerId) {
                self::match(['order_id' => $order->id, 'seller_id' => $sellerId, 'kind' => 'order'], $sellerId === (int) $order->seller_id ? $target : 0.0,
                    ['method' => 'online', 'paid_on' => now(), 'confirmed_at' => now(), 'commission_month' => now()->format('Y-m')]);
            }
            if ($target > 0 && !in_array((int) $order->seller_id, $before, true)) {
                \App\Models\SellerNotice::tell((int) $order->seller_id, "অনলাইন অর্ডার {$order->order_number} ডেলিভারি হয়েছে, কমিশনের হিসাবে যোগ হলো।", '/seller/pay');
            }
        });
    }
}
