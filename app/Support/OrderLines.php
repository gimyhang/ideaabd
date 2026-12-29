<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use Modules\Book\Models\Book;
use Modules\Ebook\Models\Ebook;

/** The lines of an order with cover, link and what the cart needs to buy them again. */
final class OrderLines
{
    /**
     * @param  iterable<Order>  $orders
     * @return array<int, array<int, array{title:string,format:?string,qty:int,price:?float,cover:?string,url:?string,cart:?array}>> by order id
     */
    public static function of(iterable $orders): array
    {
        $rows = $ids = [];
        foreach ($orders as $o) {
            foreach ($rows[$o->id] = $o->lineItems() as $l) {
                if ($l['id']) {
                    $ids[$l['type'] ?: 'book'][] = $l['id'];
                }
            }
        }
        $found = [
            'book' => empty($ids['book']) ? collect() : Book::whereIn('id', $ids['book'])->get()->keyBy('id'),
            'product' => empty($ids['product']) ? collect() : Product::whereIn('id', $ids['product'])->get()->keyBy('id'),
            'ebook' => empty($ids['ebook']) ? collect() : Ebook::whereIn('id', $ids['ebook'])->get()->keyBy('id'),
        ];

        return array_map(fn ($lines) => array_map(function ($l) use ($found) {
            $type = $l['type'] ?: 'book';
            $m = $l['id'] ? ($found[$type] ?? collect())->get($l['id']) : null;
            $cover = $m ? ($type === 'product' ? $m->image_url : self::url($m->cover_image)) : null;

            return $l + [
                'cover' => $cover,
                'url' => ! $m ? null : match ($type) {
                    'product' => route('products.show', ['type' => $m->type, 'slug' => $m->slug]),
                    'ebook' => route('ebook.show', $m->slug),
                    default => route('book.show', $m->slug ?: $m->id),
                },
                'cart' => ! $m || $type === 'ebook' ? null : [
                    'id' => $m->id, 'title' => $m->title, 'image' => $cover, 'quantity' => $l['qty'],
                    'price' => $type === 'product' ? $m->final_price
                        : (float) ($l['format'] === 'hardcover' && $m->hardcover_price
                            ? ($m->hardcover_discount_price > 0 && $m->hardcover_discount_price < $m->hardcover_price ? $m->hardcover_discount_price : $m->hardcover_price)
                            : ($m->discount_price > 0 && $m->discount_price < $m->price ? $m->discount_price : $m->price)),
                ] + ($type === 'product' ? ['type' => $m->type] : ['format' => $l['format'] ?: 'paperback']),
            ];
        }, $lines), $rows);
    }

    private static function url(?string $path): ?string
    {
        return ! $path ? null : (str_starts_with($path, 'http') ? $path : asset('storage/' . ltrim($path, '/')));
    }
}
