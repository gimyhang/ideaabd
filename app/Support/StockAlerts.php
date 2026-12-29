<?php

namespace App\Support;

use App\Models\AdminDashboardSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Book\Models\Book;

/**
 * Books running low, judged two ways: the copies left are at or under the book's level
 * (books.reorder_level, or the shop default), or at the pace of the last 30 days they
 * will be gone within the "cover" days. Sales pace comes from the stock movement log
 * (POS, bills / challans, consignment all write sale_out / consignment_out there).
 */
class StockAlerts
{
    public const KEY = 'stock_alert_settings';
    public const DEFAULTS = ['level' => 5, 'cover_days' => 14];
    public const OUT_TYPES = ['sale_out', 'consignment_out'];

    public static function settings(): array
    {
        $stored = rescue(fn () => AdminDashboardSetting::where('key', self::KEY)->first()?->value, null, false);
        $s = array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);

        return ['level' => max(0, (int) $s['level']), 'cover_days' => max(1, (int) $s['cover_days'])];
    }

    public static function saveSettings(int $level, int $coverDays, ?int $userId): void
    {
        AdminDashboardSetting::updateOrCreate(['key' => self::KEY], ['value' => ['level' => max(0, $level), 'cover_days' => max(1, $coverDays)], 'updated_by' => $userId]);
        self::forget();
    }

    /**
     * @return Collection<int, array{book: Book, stock: int, level: int, sold30: int, per_day: float, days_left: ?int, state: string, order: int}>
     */
    public static function list(): Collection
    {
        $s = self::settings();
        $hasLevel = Schema::hasColumn('books', 'reorder_level');

        $sales = DB::table('inventory_movement_logs')
            ->whereIn('type', self::OUT_TYPES)->where('quantity_change', '<', 0)->where('created_at', '>=', now()->subDays(90))
            ->selectRaw('book_id, SUM(CASE WHEN created_at >= ? THEN -quantity_change ELSE 0 END) AS s30, SUM(-quantity_change) AS s90', [now()->subDays(30)])
            ->groupBy('book_id')->get()->keyBy('book_id');

        $levelSql = $hasLevel ? 'COALESCE(reorder_level, ?)' : '?';
        $books = Book::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('format')->orWhere('format', '!=', 'ebook'))
            ->where(function ($q) use ($sales, $levelSql, $s, $hasLevel) {
                $q->where(fn ($w) => $w->where('stock_quantity', '>', 0)->whereRaw("stock_quantity <= {$levelSql}", [$s['level']]))
                  ->orWhereIn('id', $sales->keys()->all() ?: [0]);
                if ($hasLevel) {
                    $q->orWhere(fn ($w) => $w->whereNotNull('reorder_level')->where('stock_quantity', '<=', DB::raw('reorder_level')));
                }
            })
            ->get(array_merge(['id', 'title', 'slug', 'stock_quantity', 'price', 'cover_image', 'publisher_id'], $hasLevel ? ['reorder_level'] : []));

        return $books->map(function (Book $b) use ($sales, $s, $hasLevel) {
            $row = $sales->get($b->id);
            $stock = max(0, (int) $b->stock_quantity);
            $level = $hasLevel && $b->reorder_level !== null ? (int) $b->reorder_level : $s['level'];
            $sold30 = (int) ($row->s30 ?? 0);
            $sold90 = (int) ($row->s90 ?? 0);
            $perDay = $sold30 / 30;
            $daysLeft = $perDay > 0 ? (int) floor($stock / $perDay) : null;

            $state = match (true) {
                $stock <= 0 && ($sold90 > 0 || ($hasLevel && $b->reorder_level !== null)) => 'out',
                $stock > 0 && ($stock <= $level || ($daysLeft !== null && $daysLeft <= $s['cover_days'])) => 'low',
                default => null,
            };
            if ($state === null) {
                return null;
            }

            // enough for two months at the current pace, never under twice the level; rounded up to 10
            $want = max($level * 2, (int) ceil($perDay * 60));
            $order = max(0, (int) (ceil(max(0, $want - $stock) / 10) * 10));

            return compact('stock', 'level', 'sold30', 'state', 'order') + ['book' => $b, 'per_day' => $perDay, 'days_left' => $daysLeft];
        })->filter()->sortBy([
            fn ($a, $b) => ($a['state'] === 'out' ? 0 : 1) <=> ($b['state'] === 'out' ? 0 : 1),
            fn ($a, $b) => ($a['days_left'] ?? PHP_INT_MAX) <=> ($b['days_left'] ?? PHP_INT_MAX),
            fn ($a, $b) => $b['sold30'] <=> $a['sold30'],
            fn ($a, $b) => $a['stock'] <=> $b['stock'],
        ])->values();
    }

    /** Shop products (electronics, stationery, appliances, grocery) at or under their level, and dated goods near their end. */
    public static function products(): Collection
    {
        return \App\Models\Product::where('is_active', true)->where('stock_status', '!=', 'pre_order')
            ->where(fn ($q) => $q->low()->orWhere(fn ($w) => $w->expiring()))
            ->orderBy('stock')->orderBy('title')->get(['id', 'type', 'title', 'sku', 'stock', 'stock_status', 'reorder_level', 'expires_on', 'price', 'discount_price', 'sales_count']);
    }

    /** For the sidebar badge: cached for ten minutes, cleared when the settings change. */
    public static function count(): int
    {
        return (int) Cache::remember('stock_alert_count', 600, fn () => rescue(fn () => self::list()->count() + self::products()->count(), 0, false));
    }

    public static function forget(): void
    {
        Cache::forget('stock_alert_count');
    }
}
