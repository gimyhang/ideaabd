<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Affiliate;
use App\Models\AffiliateReferral;
use App\Models\Order;
use App\Models\User;
use App\Services\RoyaltyService;
use Illuminate\Support\Facades\DB;

/**
 * Everything an online order moves besides itself. Called after every save; each part compares what the order
 * should hold now with what it has already moved and changes only the difference, so saving twice is harmless.
 *
 *  - stock: held from the moment the order is placed, returned when it is cancelled, returned or deleted
 *  - copies sold, loyalty points, affiliate commission, e-book access and royalty: only while the order is
 *    live and its money has really come in; taken back when it is cancelled, returned, refunded or deleted
 */
final class OrderEffects
{
    public const DEAD = ['cancelled', 'returned'];

    public static function ready(): bool
    {
        return SchemaCache::hasColumn('orders', 'stock_taken');
    }

    public static function isLive(Order $order): bool
    {
        return ! in_array($order->status, self::DEAD, true) && ! $order->trashed() && $order->payment_status !== 'refunded';
    }

    /** The money has come in (a free e-book counts as soon as it is confirmed). */
    public static function isEarned(Order $order): bool
    {
        return self::isLive($order)
            && ($order->payment_status === 'paid' || ((float) $order->total_amount <= 0 && $order->status === 'confirmed'));
    }

    public static function sync(Order $order): void
    {
        if (! self::ready()) {
            if (self::isEarned($order)) {
                RoyaltyService::processOrderRoyalties($order);
            }

            return;
        }
        DB::transaction(function () use ($order) {
            // two requests on one order wait for each other here; the row in the database is what counts
            $held = DB::table('orders')->where('id', $order->id)->lockForUpdate()
                ->first(['stock_taken', 'sold_counted', 'points_given', 'commission_given']);
            if (! $held) {
                return;
            }
            $live = self::isLive($order);
            $earned = self::isEarned($order);
            $new = [];

            if ($held->stock_taken !== null || $order->wasRecentlyCreated) {
                $new['stock_taken'] = json_encode((object) self::stock($order, $live, (array) json_decode((string) $held->stock_taken, true)));
            }
            $new['sold_counted'] = json_encode((object) self::sold($order, $earned, (array) json_decode((string) $held->sold_counted, true)));
            $new['points_given'] = self::points($order, $live, $earned, (int) $held->points_given);
            $new['commission_given'] = self::commission($order, $live, $earned, (float) $held->commission_given);
            DB::table('orders')->where('id', $order->id)->update($new);

            $earned ? RoyaltyService::processOrderRoyalties($order) : RoyaltyService::reverse($order);
        });
    }

    /** @param array<string, array{0:int,1:int}> $taken "book:12" => [copies ordered, copies really taken] */
    private static function stock(Order $order, bool $live, array $taken): array
    {
        $want = [];
        foreach ($live ? self::lines($order) : [] as [$type, $id, $qty]) {
            if ($type === 'book' || $type === 'product') {
                $want["{$type}:{$id}"] = ($want["{$type}:{$id}"] ?? 0) + $qty;
            }
        }
        $now = [];
        foreach ($want + $taken as $key => $_) {
            [$type, $id] = explode(':', (string) $key);
            [$ordered, $out] = $taken[$key] ?? [0, 0];
            $need = $want[$key] ?? 0;
            $move = fn (int $d, string $why) => $type === 'book'
                ? BookStock::move((int) $id, $d, $why, 'Order', $order->id, 'অনলাইন অর্ডার ' . $order->order_number)
                : ProductStock::move((int) $id, $d, $why, 'Order', $order->id, 'অনলাইন অর্ডার ' . $order->order_number);
            if ($need > $ordered) {
                $out -= $move($ordered - $need, 'sale_out');
            } elseif ($out > $need) {
                $move($out - $need, 'adjustment_in');
                $out = $need;
            }
            if ($need > 0) {
                $now[$key] = [$need, $out];
            }
        }

        return $now;
    }

    /** @param array<int|string,int> $counted book id (or p + product id) => copies counted in its sales_count */
    private static function sold(Order $order, bool $earned, array $counted): array
    {
        $want = [];
        foreach ($earned ? self::lines($order) : [] as [$type, $id, $qty]) {
            if ($type !== 'ebook') {
                $key = ($type === 'product' ? 'p' : '') . $id;
                $want[$key] = ($want[$key] ?? 0) + $qty;
            }
        }
        foreach ($want + $counted as $id => $_) {
            $diff = ($want[$id] ?? 0) - (int) ($counted[$id] ?? 0);
            $item = str_starts_with((string) $id, 'p') ? DB::table('products')->where('id', (int) substr((string) $id, 1)) : DB::table('books')->where('id', $id);
            if ($diff > 0) {
                $item->increment('sales_count', $diff);
            } elseif ($diff < 0) {
                $item->where('sales_count', '>=', -$diff)->decrement('sales_count', -$diff);
            }
        }

        return $want;
    }

    /** Points earned less points spent: spent ones leave when the order is placed, earned ones come with the money. */
    private static function points(Order $order, bool $live, bool $earned, int $given): int
    {
        if (! $order->user_id) {
            return $given;
        }
        $target = ($earned ? (int) $order->points_earned : 0) - ($live ? (int) $order->points_used : 0);
        if ($diff = $target - $given) {
            User::whereKey($order->user_id)->toBase()->update(['loyalty_points' => DB::raw('loyalty_points + (' . $diff . ')')]);
        }

        return $target;
    }

    private static function commission(Order $order, bool $live, bool $earned, float $given): float
    {
        if (! $order->affiliate_id || ! SchemaCache::has('affiliates')) {
            return $given;
        }
        $target = $earned ? round((float) $order->commission_amount, 2) : 0.0;
        $partner = Affiliate::forUser((int) $order->affiliate_id);
        if (! $partner) {
            return $given;
        }
        $diff = round($target - $given, 2);
        if (abs($diff) >= 0.005) {
            $partner->move($diff);
        }
        AffiliateReferral::updateOrCreate(['affiliate_id' => $partner->id, 'order_id' => $order->id], [
            'order_amount'      => (float) $order->total_amount,
            'commission_amount' => (float) $order->commission_amount,
            'status'            => $earned ? 'approved' : ($live ? 'pending' : 'rejected'),
        ]);

        return $target;
    }

    /** @return array<int, array{0:string,1:int,2:int}> [type, id, copies] of the lines that name a real item */
    private static function lines(Order $order): array
    {
        $out = [];
        foreach ($order->lineItems() as $l) {
            if ($l['id'] && in_array($l['type'], ['book', 'product', 'ebook'], true)) {
                $out[] = [$l['type'], (int) $l['id'], max(1, (int) $l['qty'])];
            }
        }

        return $out;
    }
}
