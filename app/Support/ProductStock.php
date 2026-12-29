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
        self::fromBatches($productId, $after - $before);
    }

    /** Goods that came in on different dates: the ones that go bad first are sold first, and the product shows that date. */
    private static function fromBatches(int $productId, int $change): void
    {
        if (! SchemaCache::has('product_batches') || ! DB::table('product_batches')->where('product_id', $productId)->exists()) {
            return;
        }
        $order = $change < 0 ? 'asc' : 'desc';                         // what comes back goes to the freshest batch with room
        $rest = abs($change);
        foreach (DB::table('product_batches')->where('product_id', $productId)->orderByRaw('expires_on IS NULL ' . $order)->orderBy('expires_on', $order)->orderBy('id', $order)->lockForUpdate()->get() as $b) {
            $n = min($rest, $change < 0 ? $b->left_qty : $b->quantity - $b->left_qty);
            if ($n > 0) {
                DB::table('product_batches')->where('id', $b->id)->update(['left_qty' => $b->left_qty + ($change < 0 ? -$n : $n), 'updated_at' => now()]);
                $rest -= $n;
            }
        }
        self::dateFromBatches($productId);
    }

    /** New goods with a date of their own. What was there before becomes a batch too, so its date is not lost. */
    public static function addBatch(Product $product, int $quantity, ?string $expires, ?string $code = null, ?float $cost = null): void
    {
        DB::transaction(function () use ($product, $quantity, $expires, $code, $cost) {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            $row = ['product_id' => $product->id, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()];
            if ($product->stock > 0 && ! DB::table('product_batches')->where('product_id', $product->id)->exists()) {
                DB::table('product_batches')->insert($row + ['code' => 'আগের স্টক', 'quantity' => $product->stock, 'left_qty' => $product->stock, 'expires_on' => $product->expires_on?->toDateString(), 'cost_price' => $product->cost_price]);
            }
            self::move($product->id, $quantity, 'manual', null, null, 'নতুন চালান' . ($code ? ' ' . $code : ''));
            DB::table('product_batches')->insert($row + ['code' => $code, 'quantity' => $quantity, 'left_qty' => $quantity, 'expires_on' => $expires, 'cost_price' => $cost]);
            self::dateFromBatches($product->id);
        });
    }

    private static function dateFromBatches(int $productId): void
    {
        $first = DB::table('product_batches')->where('product_id', $productId)->where('left_qty', '>', 0)->whereNotNull('expires_on')->min('expires_on');
        Product::whereKey($productId)->update(['expires_on' => $first]);
    }
}
