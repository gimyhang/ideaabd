<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Support\OrderBill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Brings an open order up to date with today's prices (or prices the admin types), e.g. when a book was
 * sold at a wrong price that has since been corrected.
 *
 * Only for orders that have not been paid, shipped or closed: money already taken is never re-billed here.
 * Every change is recorded in the order's notes (old → new total, who, when), and the follow-ups that
 * depend on the order value move with it: unit price, total, the affiliate's commission, loyalty points.
 */
class OrderRepricer
{
    private const OPEN_STATUSES = ['pending', 'processing', 'confirmed'];

    /** Why this order cannot be repriced, or null when it can. */
    public static function blockedReason(Order $order): ?string
    {
        if (!in_array($order->status, self::OPEN_STATUSES, true)) {
            return 'এই অর্ডার "' . ($order->status_label ?? $order->status) . '" অবস্থায় আছে — এখন দাম বদলানো যাবে না।';
        }
        if (in_array($order->payment_status, ['paid', 'partial'], true)) {
            return 'এই অর্ডারের টাকা (আংশিক/পুরো) নেওয়া হয়ে গেছে — দাম বদলাতে হলে আগে পেমেন্ট ঠিক করুন।';
        }

        return null;
    }

    /**
     * Lines with the price on the order and today's price, and the totals both ways.
     * @param array<int,float|string|null> $unitPrices  index => price the admin typed (else today's price)
     */
    public static function preview(Order $order, array $unitPrices = [], $discount = null, $shipping = null): array
    {
        $bill = OrderBill::for($order);
        $p = fn ($v) => (int) round(((float) $v) * 100);

        $lines = [];
        $oldSum = $newSum = 0;
        $changed = 0;
        foreach ($bill['lines'] as $i => $l) {
            $current = $l['listed'] ?? self::otherPrice($l);
            $typed = $unitPrices[$i] ?? null;
            $new = ($typed !== null && $typed !== '' && is_numeric($typed)) ? max(0, (float) $typed) : ($current ?? $l['unit']);
            $oldSum += $p($l['unit']) * $l['qty'];
            $newSum += $p($new) * $l['qty'];
            if ($p($new) !== $p($l['unit'])) {
                $changed++;
            }
            $lines[] = [
                'index'   => $i,
                'title'   => $l['title'],
                'format'  => $l['format'],
                'qty'     => $l['qty'],
                'old'     => $l['unit'],
                'current' => $current,
                'new'     => $p($new) / 100.0,
                'mrp'     => $l['mrp'],
            ];
        }

        $disc = $discount !== null && $discount !== '' ? max(0, $p($discount)) : $p($bill['discount']);
        $ship = $shipping !== null && $shipping !== '' ? max(0, $p($shipping)) : $p($bill['shipping']);
        $gift = $p($bill['gift']);
        $disc = min($disc, $newSum);
        $newTotal = max(0, $newSum - $disc) + $ship + $gift;

        return [
            'lines'        => $lines,
            'changed'      => $changed,
            'old_subtotal' => $oldSum / 100.0,
            'new_subtotal' => $newSum / 100.0,
            'discount'     => $disc / 100.0,
            'shipping'     => $ship / 100.0,
            'gift'         => $gift / 100.0,
            'old_total'    => $bill['total'],
            'new_total'    => $newTotal / 100.0,
            'blocked'      => self::blockedReason($order),
        ];
    }

    /** Apply a preview to the order. Returns the preview that was applied. */
    public static function apply(Order $order, array $unitPrices = [], $discount = null, $shipping = null, ?User $by = null): array
    {
        if ($reason = self::blockedReason($order)) {
            throw ValidationException::withMessages(['order' => $reason]);
        }
        $pv = self::preview($order, $unitPrices, $discount, $shipping);
        if ($pv['changed'] === 0 && $pv['new_total'] == $pv['old_total']) {
            throw ValidationException::withMessages(['order' => 'কোনো দাম বদলায়নি — অর্ডার যেমন ছিল তেমনই আছে।']);
        }

        DB::transaction(function () use ($order, $pv, $by) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();
            $raw = $order->lineItems();
            $billLines = OrderBill::for($order)['lines'];
            $items = [];
            foreach ($pv['lines'] as $i => $l) {
                $r = $raw[$i] ?? [];
                $items[] = [
                    'type'   => $r['type'] ?? 'book',
                    'id'     => $r['id'] ?? null,
                    'title'  => $r['title'] ?? $l['title'],
                    'format' => $r['format'] ?? $l['format'],
                    'qty'    => $l['qty'],
                    'price'  => $l['new'],
                ];
                // legacy order (titles only): keep the book it was matched to
                if ($items[$i]['id'] === null) {
                    $items[$i]['id'] = $billLines[$i]['book_id'] ?? null;
                }
            }
            $pieces = max(1, array_sum(array_column($items, 'qty')));

            $note = sprintf('মূল্য হালনাগাদ %s (%s): পণ্য ৳%s → ৳%s, মোট ৳%s → ৳%s',
                now()->format('d M Y h:i A'), $by?->name ?? 'admin',
                self::tk($pv['old_subtotal']), self::tk($pv['new_subtotal']), self::tk($pv['old_total']), self::tk($pv['new_total']));

            $update = [
                'unit_price'      => round($pv['new_subtotal'] / $pieces, 2),
                'quantity'        => $pieces,
                'discount_amount' => $pv['discount'],
                'shipping_cost'   => $pv['shipping'],
                'total_amount'    => $pv['new_total'],
                'admin_notes'     => trim((string) $order->admin_notes . ' | ' . $note, ' |'),
            ];
            if (Schema::hasColumn('orders', 'items')) {
                $update['items'] = $items;
            }

            // Affiliate commission follows the goods value (5 %, as at checkout); the balance moves by the difference.
            if ($order->affiliate_id && (float) $order->commission_amount > 0) {
                $newCommission = round($pv['new_subtotal'] * 0.05, 2);
                $delta = $newCommission - (float) $order->commission_amount;
                $update['commission_amount'] = $newCommission;
                if ($delta != 0 && Schema::hasColumn('users', 'affiliate_balance')) {
                    User::whereKey($order->affiliate_id)->increment('affiliate_balance', $delta);
                }
            }
            // Loyalty points earned with the order (5 per Tk 100 of the total, as at checkout)
            if (Schema::hasColumn('orders', 'points_earned')) {
                $newPoints = (int) (floor($pv['new_total'] / 100) * 5);
                $delta = $newPoints - (int) $order->points_earned;
                $update['points_earned'] = $newPoints;
                if ($delta !== 0 && $order->user_id && Schema::hasColumn('users', 'loyalty_points')) {
                    User::whereKey($order->user_id)->increment('loyalty_points', $delta);
                }
            }

            $order->forceFill($update)->save();
        });

        return $pv;
    }

    /** Today's price of a line that is not a book (stationery / electronics / e-book). */
    private static function otherPrice(array $l): ?float
    {
        $id = $l['item_id'] ?? null;
        if (!$id) {
            return null;
        }
        if (($l['type'] ?? null) === 'product' && class_exists(\App\Models\Product::class)) {
            $p = \App\Models\Product::find($id);
            return $p ? (float) $p->final_price : null;
        }
        if (($l['type'] ?? null) === 'ebook' && class_exists(\Modules\Ebook\Models\Ebook::class)) {
            $e = \Modules\Ebook\Models\Ebook::find($id);
            return $e ? (float) (($e->discount_price > 0 && $e->discount_price < $e->price) ? $e->discount_price : $e->price) : null;
        }

        return null;
    }

    private static function tk(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2), '0'), '.');
    }
}
