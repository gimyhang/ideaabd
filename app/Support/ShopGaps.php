<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;
use Modules\Book\Models\Book;

/** Goods the site shows but nobody can buy, or buys blind: what the shop has to fill in. For the admin's order page. */
final class ShopGaps
{
    /** @return array<int, array{label: string, count: int, items: Collection<int, array{title: string, url: string}>}> */
    public static function all(int $show = 60): array
    {
        return array_values(array_filter(rescue(fn () => array_merge(self::books($show), self::products($show)), []) ?? [], fn ($g) => $g['count'] > 0));
    }

    private static function books(int $show): array
    {
        if (! SchemaCache::has('books')) {
            return [];
        }
        $q = fn () => Book::where('is_active', true)->where(fn ($w) => $w->whereNull('price')->orWhere('price', '<=', 0));
        $rows = $q()->orderBy('id')->limit($show)->get(['id', 'title']);

        return [self::group('দাম ছাড়া বই, তাই অর্ডার হয় না', $q()->count(), $rows->map(fn ($b) => ['title' => (string) $b->title, 'url' => route('admin.books', ['search' => $b->title])]))];
    }

    private static function products(int $show): array
    {
        if (! SchemaCache::has('products')) {
            return [];
        }
        $line = fn ($p) => ['title' => (string) $p->title, 'url' => route('admin.products.edit', $p->id)];
        $out = [];
        $add = function (string $label, callable $where) use (&$out, $show, $line) {
            $q = fn () => $where(Product::where('is_active', true));
            $out[] = self::group($label, $q()->count(), $q()->orderBy('id')->limit($show)->get(['id', 'title'])->map($line));
        };
        $add('দাম ছাড়া পণ্য', fn ($q) => $q->where(fn ($w) => $w->whereNull('price')->orWhere('price', '<=', 0)));
        $add('স্টকে নেই, তবু সাইটে আছে', fn ($q) => $q->where('stock_status', '!=', 'pre_order')->where(fn ($w) => $w->where('stock', '<=', 0)->orWhere('stock_status', 'out_of_stock')));
        if (SchemaCache::hasColumn('products', 'unit')) {
            $add('ওজন বা প্যাকের মাপ ছাড়া গ্রোসারি', fn ($q) => $q->where('type', 'grocery')->where(fn ($w) => $w->whereNull('unit')->orWhereNull('unit_amount')));
            $add('প্রি-অর্ডার, কিন্তু কবে আসবে লেখা নেই', fn ($q) => $q->where('stock_status', 'pre_order')->whereNull('available_on'));
        }
        $have = Product::where('is_active', true)->distinct()->pluck('type')->all();
        $empty = array_diff(array_keys(Product::TYPES), $have);
        $out[] = self::group('একটিও পণ্য নেই যে বিভাগে', count($empty), collect($empty)->map(fn ($t) => ['title' => Product::TYPE_LABELS_BN[$t] ?? $t, 'url' => route('admin.products.create', ['type' => $t])])->values());

        return $out;
    }

    private static function group(string $label, int $count, Collection $items): array
    {
        return ['label' => $label, 'count' => $count, 'items' => $items];
    }
}
