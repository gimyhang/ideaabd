<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * One place that moves the stock of a shop product (electronics, stationery, appliance, grocery), with a line
 * in product_stock_logs for every movement. The count never goes below zero.
 */
final class ProductStock
{
    /** Returns the change really made (a sale of 5 from a stock of 3 takes 3). */
    public static function move(int $productId, int $delta, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null): int
    {
        if ($delta === 0 || ! ($product = Product::lockForUpdate()->find($productId))) {
            return 0;
        }
        $before = (int) $product->stock;
        $after = max(0, $before + $delta);
        if ($after !== $before) {
            $change = ['stock' => $after];
            if ($product->stock_status !== 'pre_order' && ($after === 0 || $before === 0)) {
                $change['stock_status'] = $after > 0 ? 'in_stock' : 'out_of_stock';   // only when it runs out or comes back
            }
            Product::whereKey($productId)->update($change);
        }
        self::log($productId, $before, $after, $type, $refType, $refId, $note);

        return $after - $before;
    }

    /** For code that has already saved the new count itself (the admin form, a purchase). */
    public static function log(int $productId, int $before, int $after, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null): void
    {
        if ($before === $after || ! SchemaCache::has('product_stock_logs')) {
            return;
        }
        DB::table('product_stock_logs')->insert([
            'product_id' => $productId, 'type' => $type, 'quantity_change' => $after - $before, 'stock_after' => $after,
            'reference_type' => $refType, 'reference_id' => $refId, 'note' => $note ? mb_substr($note, 0, 250) : null,
            'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
