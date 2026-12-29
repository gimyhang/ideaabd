<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Builder;

/** The admin product list: what may be asked for and in which order. The list, the CSV and "all of these" use the same rules. */
final class ProductFilters
{
    public const STATUS = ['active' => 'দোকানে দেখাচ্ছে', 'inactive' => 'লুকানো', 'draft' => 'খসড়া', 'featured' => 'বিশেষ পণ্য', 'trash' => 'ট্র্যাশ'];
    public const STOCK = ['ok' => 'আছে', 'low' => 'কম আছে', 'out' => 'স্টক নেই', 'pre_order' => 'প্রি-অর্ডার', 'expiring' => 'মেয়াদ শেষের পথে', 'expired' => 'মেয়াদ শেষ'];
    public const MORE = ['offer' => 'ছাড় চলছে', 'noimage' => 'ছবি নেই', 'nocategory' => 'ক্যাটাগরি নেই', 'nocost' => 'কেনা দাম নেই'];
    public const SORT = ['' => 'সাজানো ক্রমে', 'new' => 'নতুন আগে', 'title' => 'নাম', 'price' => 'দাম', 'stock' => 'স্টক', 'expires' => 'মেয়াদ', 'sold' => 'বিক্রি'];
    public const PER = [24, 48, 96];

    /** Only what makes sense, in plain types. */
    public static function read(array $in): array
    {
        $s = fn (string $k) => is_scalar($in[$k] ?? null) ? trim((string) $in[$k]) : '';
        $n = fn (string $k) => is_numeric($v = Bn::latin($s($k))) && $v >= 0 ? (float) $v : null;
        [$min, $max] = [$n('min'), $n('max')];

        return [
            'q' => mb_substr($s('q'), 0, 100),
            'category_id' => ctype_digit($s('category_id')) ? (int) $s('category_id') : null,
            'status' => isset(self::STATUS[$s('status')]) ? $s('status') : '',
            'stock' => isset(self::STOCK[$s('stock')]) ? $s('stock') : '',
            'more' => isset(self::MORE[$s('more')]) ? $s('more') : '',
            'brand' => mb_substr($s('brand'), 0, 150),
            'min' => $min !== null && $max !== null ? min($min, $max) : $min, 'max' => $min !== null && $max !== null ? max($min, $max) : $max,
            'sort' => isset(self::SORT[$s('sort')]) ? $s('sort') : '', 'dir' => $s('dir') === 'desc' ? 'desc' : 'asc',
            'per' => in_array((int) $s('per'), self::PER, true) ? (int) $s('per') : self::PER[0],
        ];
    }

    public static function query(string $type, array $f): Builder
    {
        $q = Product::query()->where('products.type', $type);
        if ($f['category_id']) {
            $q->whereIn('category_id', ProductCategory::find($f['category_id'])?->family() ?? [0]);
        }
        if ($f['q'] !== '') {
            ProductSearch::apply($q, $f['q']);
        }
        match ($f['status']) {
            'active' => $q->where('is_active', true), 'inactive' => $q->where('is_active', false), 'draft' => $q->where('is_draft', true),
            'featured' => $q->where('is_featured', true), 'trash' => $q->onlyTrashed(), default => null,
        };
        self::stock($q, $f['stock']);
        match ($f['more']) {
            'offer' => $q->whereRaw(Product::priceSql() . ' < products.price'),
            'noimage' => $q->where(fn ($w) => $w->whereNull('cover_image')->orWhere('cover_image', '')),
            'nocategory' => $q->whereNull('category_id'), 'nocost' => $q->whereNull('cost_price'), default => null,
        };
        if ($f['brand'] !== '') {
            $q->where('brand', $f['brand']);
        }
        if ($f['min'] !== null) {
            $q->whereRaw(Product::priceSql() . ' >= ?', [$f['min']]);
        }
        if ($f['max'] !== null) {
            $q->whereRaw(Product::priceSql() . ' <= ?', [$f['max']]);
        }

        return $q;
    }

    /** The same words as Product::state(), so a number on a tile always equals the rows behind it. */
    public static function stock($q, string $what)
    {
        $has = fn ($q) => $q->fresh()->where('products.stock', '>', 0)->whereNotIn('stock_status', ['out_of_stock', 'pre_order']);
        match ($what) {
            'ok' => $has($q)->whereRaw('products.stock > COALESCE(products.reorder_level, ?)', [StockAlerts::settings()['level']]),
            'low' => $has($q)->low(),
            'out' => $q->fresh()->where('stock_status', '!=', 'pre_order')->where(fn ($w) => $w->where('products.stock', '<=', 0)->orWhere('stock_status', 'out_of_stock')),
            'pre_order' => $q->fresh()->where('stock_status', 'pre_order'),
            'expiring' => $q->expiring()->fresh(),
            'expired' => $q->whereNotNull('expires_on')->whereDate('expires_on', '<', now()->toDateString()),
            default => null,
        };

        return $q;
    }

    public static function sort($q, array $f)
    {
        [$sort, $dir] = [$f['sort'], $f['dir']];
        match ($sort) {
            'new' => $q->orderByDesc('products.id'),
            'title' => $q->orderBy('title', $dir), 'price' => $q->orderByRaw(Product::priceSql() . ' ' . $dir), 'stock' => $q->orderBy('stock', $dir),
            'expires' => $q->orderByRaw('expires_on IS NULL')->orderBy('expires_on', $dir), 'sold' => $q->orderBy('sales_count', $dir === 'asc' ? 'desc' : 'asc'),
            default => $q->orderBy('products.sort_order'),
        };

        return $q->orderByDesc('products.id');
    }

    /** What is switched on now, for the small × buttons: [key => words]. */
    public static function on(array $f): array
    {
        $out = [
            'q' => $f['q'] !== '' ? 'খোঁজ: ' . $f['q'] : null,
            'category_id' => $f['category_id'] ? 'ক্যাটাগরি: ' . (ProductCategory::whereKey($f['category_id'])->value('name') ?? 'মোছা') : null,
            'status' => self::STATUS[$f['status']] ?? null, 'stock' => self::STOCK[$f['stock']] ?? null, 'more' => self::MORE[$f['more']] ?? null,
            'brand' => $f['brand'] !== '' ? 'ব্র্যান্ড: ' . $f['brand'] : null,
            'min' => $f['min'] !== null ? 'দাম ' . Bn::tk($f['min']) . ' থেকে' : null, 'max' => $f['max'] !== null ? 'দাম ' . Bn::tk($f['max']) . ' পর্যন্ত' : null,
        ];

        return array_filter($out, fn ($v) => $v !== null);
    }
}
