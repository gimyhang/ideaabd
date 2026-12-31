<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use App\Models\Product;

/** What kind of goods an online order holds, in the same words as the categories of a bill. */
final class OrderGoods
{
    public const LABELS = ['books' => 'বই', 'stationery' => 'স্টেশনারি', 'printing_goods' => 'ছাপার কাজ', 'pvc_banner' => 'ব্যানার', 'other' => 'অন্যান্য পণ্য'];

    /** @var array<int, string> product id => category */
    private static array $types = [];

    /** @return array<int, string> one or more of the keys above, books first */
    public static function of(Order $order): array
    {
        $kinds = [];
        foreach ($order->lineItems() as $line) {
            $kinds[$line['type'] === 'product' ? self::typeOf((int) $line['id']) : 'books'] = true;
        }

        return array_keys(array_intersect_key(self::LABELS, $kinds)) ?: ['books'];
    }

    public static function label(array $kinds): string
    {
        return implode(' ও ', array_map(fn ($k) => self::LABELS[$k] ?? $k, $kinds));
    }

    /** Orders that hold something of this category. */
    public static function scope($query, ?string $category)
    {
        if (! $category) {
            return $query;
        }
        $with = $without = [];
        // only orders with a shop product can be anything but books
        if (SchemaCache::hasColumn('orders', 'items')) {
            foreach (Order::where('items', 'like', '%"product"%')->select(['id', 'items', 'book_id', 'admin_notes'])->lazyById(500) as $order) {
                in_array($category, self::of($order), true) ? $with[] = $order->id : $without[] = $order->id;
            }
        }

        return $category === 'books' ? $query->whereNotIn('id', $without) : $query->whereIn('id', $with);
    }

    private static function typeOf(int $id): string
    {
        self::$types[$id] ??= Product::withTrashed()->whereKey($id)->value('type') === 'stationery' ? 'stationery' : 'other';

        return self::$types[$id];
    }
}