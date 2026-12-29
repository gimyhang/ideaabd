<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Book\Models\Book;

/** Goods the site shows but nobody can buy, or buys blind: what the shop has to fill in. For the admin's order page. */
final class ShopGaps
{
    /** What a book on the site must have. 'price' stops the order; the rest only leaves the reader guessing. */
    public const BOOK_FIELDS = ['price' => 'দাম', 'cover' => 'প্রচ্ছদ', 'author' => 'লেখক', 'about' => 'বইয়ের পরিচিতি', 'category' => 'বিভাগ', 'pages' => 'পৃষ্ঠাসংখ্যা'];

    private const KEY = 'shop_book_gaps';

    /** Books without this. $what: a key of BOOK_FIELDS, or 'info' = anything but the price. */
    public static function without(Builder $q, string $what): Builder
    {
        $blank = fn (Builder $w, string $col) => $w->where(fn ($x) => $x->whereNull($col)->orWhere($col, ''));

        return match ($what) {
            'price'    => $q->where(fn ($w) => $w->whereNull('price')->orWhere('price', '<=', 0))->where(fn ($w) => $w->whereNull('hardcover_price')->orWhere('hardcover_price', '<=', 0)),
            'cover'    => $blank($q, 'cover_image'),
            'author'   => $blank($q, 'author_name')->whereNull('author_link_id')->whereDoesntHave('authors'),
            'about'    => $blank($blank($q, 'description'), 'summary'),
            'category' => $q->whereNull('category_id'),
            'pages'    => $q->where(fn ($w) => $w->whereNull('page_count')->orWhere('page_count', '<=', 0)),
            'info'     => $q->where(function ($w) {
                foreach (array_diff(array_keys(self::BOOK_FIELDS), ['price']) as $k) {
                    $w->orWhere(fn ($x) => self::without($x, $k));
                }
            }),
            default    => $q,
        };
    }

    /** What this one book lacks, in words. @return string[] */
    public static function lacks(Book $b): array
    {
        $has = [
            'price'    => max((float) $b->price, (float) $b->hardcover_price) > 0,
            'cover'    => (string) $b->cover_image !== '',
            'author'   => (string) $b->author_name !== '' || $b->author_link_id || $b->authors->isNotEmpty(),
            'about'    => (string) $b->description !== '' || (string) $b->summary !== '',
            'category' => (bool) $b->category_id,
            'pages'    => (int) $b->page_count > 0,
        ];

        return array_values(array_diff_key(self::BOOK_FIELDS, array_filter($has)));
    }

    /** For the bell and the dashboard: books on the site without a price, and with other blanks. @return array{price: int, info: int} */
    public static function bookCounts(): array
    {
        return rescue(fn () => Cache::remember(self::KEY, 120, fn () => SchemaCache::has('books')
            ? ['price' => self::without(Book::where('is_active', true), 'price')->count(), 'info' => self::without(Book::where('is_active', true), 'info')->count()]
            : ['price' => 0, 'info' => 0]), ['price' => 0, 'info' => 0]);
    }

    /** A book was saved or removed: count again on the next page. */
    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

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
        $q = fn () => self::without(Book::where('is_active', true), 'price');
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
            $add('প্রি-অর্ডার, কিন্তু কবে আসবে লেখা নেই', fn ($q) => $q->where('stock_status', 'pre_order')->whereNull('available_on')->when(SchemaCache::hasColumn('products', 'lead_min'), fn ($w) => $w->whereNull('lead_min')));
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
