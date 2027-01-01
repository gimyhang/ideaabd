<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Book\Models\Book;
use Modules\Book\Models\Category;

/**
 * What the "বিষয়" menu shows: book subjects, the product categories of every shop, and the offers that have books.
 * The books page asks this class which category ids belong to a subject, so a number in the menu
 * is always the number of books on the page behind it.
 */
class SiteMenu
{
    public const CACHE_KEY = 'site_menu_v1';

    private const LAST_GOOD = 'site_menu_last_good';

    /** Discount from which a book is part of the mega sale. */
    public const MEGA_PERCENT = 25;

    /** One subject written in different ways: spelling or wording => the subject it belongs to (compared as key()). */
    private const SAME_SUBJECT = [
        'প্রবন্ধ' => 'প্রবন্ধ-নিবন্ধ', 'নিবন্ধ' => 'প্রবন্ধ-নিবন্ধ', 'প্রবন্ধ ও নিবন্ধ' => 'প্রবন্ধ-নিবন্ধ',
        'শিশু সাহিত্য' => 'শিশু-কিশোর সাহিত্য', 'শিশু ও কিশোর সাহিত্য' => 'শিশু-কিশোর সাহিত্য', 'কিশোর সাহিত্য' => 'শিশু-কিশোর সাহিত্য',
        'গল্প সমগ্র' => 'গল্পসমগ্র', 'রচনা সমগ্র' => 'রচনাসমগ্র', 'সঙ্গীত' => 'সংগীত', 'সাইন্স ফিকশন' => 'সায়েন্স ফিকশন',
    ];

    /** Common misspellings in subject names. */
    private const SPELLING = ['গনিত' => 'গণিত', 'ভৌগলিক' => 'ভৌগোলিক'];

    /** @var array<string, string>|null */
    private static ?array $aliases = null;

    /** @return array{subjects: array, shops: array, offers: array, bindings: array} */
    public static function data(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 600, function () {
                $data = self::build();
                Cache::forever(self::LAST_GOOD, $data);

                return $data;
            });
        } catch (\Throwable $e) {
            // a database hiccup is not remembered: the last menu that worked is shown and the next visit tries again
            Log::warning('site menu: ' . $e->getMessage());
            try {
                $old = Cache::get(self::LAST_GOOD);
            } catch (\Throwable) {
                $old = null;
            }

            return is_array($old) ? $old : ['subjects' => [], 'shops' => [], 'offers' => [], 'bindings' => []];
        }
    }

    public static function flush(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
        }
    }

    // ── Subjects ────────────────────────────────────────────

    public static function tidy(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strtr($name, self::SPELLING)));
    }

    /** The same key for names that differ only in spelling, spacing, hyphens or slashes. */
    public static function key(string $name): string
    {
        $bare = self::bare($name);
        self::$aliases ??= collect(self::SAME_SUBJECT)->mapWithKeys(fn ($to, $from) => [self::bare($from) => self::bare($to)])->all();

        return self::$aliases[$bare] ?? $bare;
    }

    private static function bare(string $name): string
    {
        // য়, ড়, ঢ়, ো and ৌ can be typed as one or as two characters
        $name = strtr(mb_strtolower(self::tidy($name)), ["\u{09AF}\u{09BC}" => "\u{09DF}", "\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}",
            "\u{09C7}\u{09BE}" => "\u{09CB}", "\u{09C7}\u{09D7}" => "\u{09CC}"]);

        return (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', $name);
    }

    /** The subject an address names (slug, id or name); null when there is none. */
    public static function find(string $value): ?Category
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return Category::where('slug', $value)->first()
            ?? (ctype_digit($value) ? Category::find((int) $value) : null)
            ?? Category::where('name', $value)->first()
            ?? self::all()->first(fn ($c) => self::key($c->name) === self::key($value) && self::key($value) !== '')
            ?? SameNames::categoryOf($value);
    }

    /** Every category id whose books belong on the page of this subject: same subject, and everything under it. */
    public static function idsFor(Category $cat, ?Collection $all = null): array
    {
        $all ??= self::all();
        $key = self::key($cat->name);
        $ids = $all->filter(fn ($c) => self::key($c->name) === $key)->pluck('id')->push($cat->id)->unique()->values()->all();
        for ($level = 0; $level < 6; $level++) {
            $more = $all->whereIn('parent_id', $ids)->pluck('id')->diff($ids)->all();
            if (! $more) {
                break;
            }
            $ids = array_merge($ids, $more);
        }

        return array_values(array_map('intval', $ids));
    }

    /** The category that stands for a subject entered more than once; its address is the canonical one. */
    public static function mainOf(Category $cat, ?Collection $all = null): Category
    {
        $key = self::key($cat->name);
        $same = ($all ?? self::all())->filter(fn ($c) => $c->is_active && self::key($c->name) === $key);

        // the full name first ("প্রবন্ধ-নিবন্ধ" before "প্রবন্ধ"), then the oldest
        return $same->sortBy([fn ($a, $b) => (self::bare($b->name) === $key) <=> (self::bare($a->name) === $key), ['id', 'asc']])->first() ?? $cat;
    }

    public static function all(): Collection
    {
        return Category::query()->orderBy('id')->get(['id', 'parent_id', 'name', 'slug', 'icon_or_image', 'sort_order', 'is_active']);
    }

    // ── Offers and bindings: one rule for the menu and for the books page ──

    /** Heading of a ?filter= list; null for a filter the shop does not know. */
    public static function filterTitle(string $filter): ?string
    {
        if (preg_match('/^boimela-(20\d\d)$/', $filter, $m)) {
            return 'বইমেলা ' . Bn::digits($m[1]) . ' এর বই';
        }

        return match ($filter) {
            'flash_sale', 'live_sale' => 'লাইভ সেল ও বিশেষ অফার',
            'discounted'    => 'স্পেশাল ছাড়ের বইসমূহ',
            'pre_order'     => 'প্রি-অর্ডার বইসমূহ',
            'mega-discount' => 'মেগা সেল: ' . Bn::digits((string) self::MEGA_PERCENT) . '% বা বেশি ছাড়ের বই',
            'west-bengal'   => 'পশ্চিমবঙ্গের বই',
            'free-shipping' => 'একটি কিনলেই ফ্রি ডেলিভারি পাওয়া যায় এমন বই',
            default         => null,
        };
    }

    public static function applyFilter(Builder $q, string $filter): void
    {
        $cheaper = fn (Builder $q) => $q->where('discount_price', '>', 0)->whereColumn('discount_price', '<', 'price');
        if (preg_match('/^boimela-(20\d\d)$/', $filter, $m)) {
            $q->where('ekushey_category', 'boimela_' . $m[1]);

            return;
        }
        match ($filter) {
            'flash_sale', 'live_sale', 'discounted' => $cheaper($q),
            'pre_order'     => $q->where('stock_status', 'pre_order'),
            'mega-discount' => $cheaper($q)->whereRaw('(price - discount_price) * 100 >= price * ?', [self::MEGA_PERCENT]),
            'west-bengal'   => $q->where(fn ($w) => $w->where('country', 'like', '%পশ্চিমবঙ্গ%')->orWhere('country', 'like', '%West Bengal%')
                ->orWhere(fn ($i) => $i->whereIn('country', ['India', 'ভারত'])->whereIn('language', ['Bengali', 'Bangla', 'বাংলা']))),
            'free-shipping' => self::freeDelivery($q),
            default         => $q->whereRaw('1 = 0'),
        };
    }

    private static function freeDelivery(Builder $q): void
    {
        $limit = (float) (CartPricing::settings()['free_delivery_threshold'] ?? 0);
        $limit > 0
            ? $q->where('format', '!=', 'ebook')->whereRaw('(CASE WHEN discount_price > 0 AND discount_price < price THEN discount_price ELSE price END) >= (? + 0)', [$limit])
            : $q->whereRaw('1 = 0');
    }

    /** ?format= : paperback and hardcover are bindings (cover_type), the rest is the kind of book. */
    public static function applyFormat(Builder $q, string $format): void
    {
        match ($format) {
            'paperback' => $q->where('format', '!=', 'ebook')->whereIn('cover_type', ['paperback', 'both', '']),
            'hardcover' => $q->where('format', '!=', 'ebook')->whereIn('cover_type', ['hardcover', 'both']),
            'ebook'     => $q->whereIn('format', ['ebook', 'both']),
            'printed'   => $q->whereIn('format', ['printed', 'both']),
            default     => $q->where('format', $format),
        };
    }

    public static function formatTitle(string $format): ?string
    {
        return ['paperback' => 'পেপারব্যাক বই', 'hardcover' => 'হার্ডকভার বই', 'ebook' => 'ই-বুক', 'printed' => 'ছাপা বই', 'both' => 'ছাপা ও ই-বুক দুইভাবেই'][$format] ?? null;
    }

    // ── Building ────────────────────────────────────────────

    private static function build(): array
    {
        $books = Schema::hasTable('books');

        return [
            'subjects' => $books && Schema::hasTable('categories') ? self::subjects() : [],
            'shops'    => Schema::hasTable('product_categories') && Schema::hasTable('products') ? self::shops() : [],
            'offers'   => $books ? self::offers() : [],
            'bindings' => $books ? self::bindings() : [],
        ];
    }

    private static function subjects(): array
    {
        $all = self::all();
        $byId = $all->keyBy('id');
        $books = Book::where('is_active', true)->whereNotNull('category_id')->groupBy('category_id')->selectRaw('category_id, count(*) as n')->pluck('n', 'category_id');
        $count = fn (Category $c) => (int) collect(self::idsFor($c, $all))->sum(fn ($id) => $books[$id] ?? 0);

        $row = function (Category $c, $same) use ($count) {
            $icon = $c->icon_details;

            return ['name' => self::tidy($c->name), 'slug' => $c->slug, 'count' => $count($c),
                'icon' => $icon['type'] === 'icon' ? $icon['value'] : '', 'image' => $icon['type'] === 'image' ? $icon['value'] : '',
                'bg' => $icon['bg'], 'order' => (int) $same->min('sort_order'), 'children' => []];
        };

        // a subject is on the first level when it has no parent, or its parent is hidden or gone
        $active = $all->where('is_active', true);
        [$under, $top] = $active->partition(fn ($c) => $c->parent_id && $c->parent_id !== $c->id && ($byId[$c->parent_id] ?? null)?->is_active);
        $topKeys = $top->map(fn ($c) => self::key($c->name))->unique();

        $subjects = $top->groupBy(fn ($c) => self::key($c->name))->map(function ($same) use ($all, $row, $under, $topKeys) {
            $main = self::mainOf($same->first(), $all);
            $out = $row($main, $same);
            $out['children'] = $under->whereIn('parent_id', $same->pluck('id'))
                ->reject(fn ($c) => $topKeys->contains(self::key($c->name)))
                ->groupBy(fn ($c) => self::key($c->name))
                ->map(fn ($kids) => array_diff_key($row(self::mainOf($kids->first(), $all), $kids), ['children' => 1, 'bg' => 1, 'icon' => 1, 'image' => 1]))
                ->values()->pipe(fn ($c) => self::ranked($c));

            return $out;
        })->values();

        return self::ranked($subjects);
    }

    /** Empty ones are left out, unless the shop is still empty; then the admin's order, then the fullest first. */
    private static function ranked(Collection $rows): array
    {
        $full = $rows->filter(fn ($r) => $r['count'] > 0);

        return ($full->isNotEmpty() ? $full : $rows)->sortBy([['order', 'asc'], ['count', 'desc'], ['name', 'asc']])->values()->all();
    }

    private static function shops(): array
    {
        $names = ['electronics' => 'ইলেকট্রনিক্স', 'stationery' => 'স্টেশনারি', 'appliance' => 'যন্ত্রপাতি', 'grocery' => 'গ্রোসারি']; // as in the main menu
        $icons = ['electronics' => 'fa-laptop', 'stationery' => 'fa-pen-ruler', 'appliance' => 'fa-blender', 'grocery' => 'fa-basket-shopping'];
        $cats = ProductCategory::active()->withCount(['products' => fn ($q) => $q->active()])->orderBy('id')->get()->groupBy('type');

        return collect(array_keys(Product::TYPES))->map(fn ($type) => [
            'type'  => $type, 'name' => $names[$type] ?? Product::TYPE_LABELS_BN[$type] ?? $type, 'route' => Product::shopRoute($type), 'icon' => 'fa-solid ' . ($icons[$type] ?? 'fa-box'),
            'categories' => self::ranked(($cats[$type] ?? collect())->map(fn ($c) => [
                'name' => trim($c->name), 'slug' => $c->slug, 'count' => (int) $c->products_count, 'order' => (int) $c->sort_order,
            ])->values()),
        ])->all();
    }

    /** Only the offers that have books: a link never opens an empty or an unfiltered list. */
    private static function offers(): array
    {
        $has = fn (string $filter) => tap(Book::where('is_active', true), fn ($q) => self::applyFilter($q, $filter))->count();
        $fair = Book::where('is_active', true)->where('ekushey_category', 'like', 'boimela_20%')->max('ekushey_category');
        $year = preg_match('/^boimela_(20\d\d)$/', (string) $fair, $m) ? $m[1] : null;

        return collect([
            $year ? ['boimela-' . $year, 'বইমেলা ' . Bn::digits($year)] : null, ['mega-discount', 'মেগা সেল'], ['discounted', 'ছাড়ের বই'],
            ['west-bengal', 'পশ্চিমবঙ্গের বই'], ['free-shipping', 'ফ্রি ডেলিভারি'], ['pre_order', 'প্রি-অর্ডার'],
        ])->filter()->map(fn ($o) => ['filter' => $o[0], 'name' => $o[1], 'count' => $has($o[0])])->where('count', '>', 0)->values()->all();
    }

    private static function bindings(): array
    {
        return collect(['paperback' => 'পেপারব্যাক', 'hardcover' => 'হার্ডকভার'])
            ->map(fn ($name, $format) => ['format' => $format, 'name' => $name, 'count' => tap(Book::where('is_active', true), fn ($q) => self::applyFormat($q, $format))->count()])
            ->where('count', '>', 0)->values()->all();
    }
}
