<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * One shop page (/grocery, /stationery, …): what the visitor asked for, and the products that answer it.
 *
 * The shelf is read once as a light list (id, category, brand, price…); counts, brands, price limits and rows all come
 * from it, and only the products that are really shown are loaded in full. Sizes of one thing share one card.
 */
final class ShopCatalog
{
    public const SORTS = ['latest' => 'দোকানের ক্রমে', 'new' => 'নতুন আগে', 'popular' => 'বেশি বিক্রি', 'price_low' => 'কম দাম আগে', 'price_high' => 'বেশি দাম আগে', 'unit_price' => 'কেজি/লিটারে সস্তা আগে', 'discount' => 'বেশি ছাড়'];

    public const PER = [24, 48, 96];

    public const VIEWS = ['rows' => 'সারি', 'grid' => 'ছক', 'list' => 'তালিকা'];

    /** Rows on the plain page: a category with fewer cards than this goes into the common grid at the end. */
    private const ROW_MIN = 4;

    private const ROW_MAX = 14;

    /** What was asked, cleaned. */
    public array $f;

    /** The search that was used instead, when nothing had the words as typed. */
    public ?string $meant = null;

    /** @var Collection<int, ProductCategory> categories with something in them, in the admin's order, each with ->products_count */
    public Collection $categories;

    public ?ProductCategory $category = null;

    /** Set by page(): are there category rows on it? */
    public bool $inRows = false;

    private Collection $shelf;

    /** @var array<int, int> category id => the id its products are shown under (0 = others) */
    private array $under = [];

    /** @var int[]|null category ids the page is limited to; null = the whole shop */
    private ?array $scope = null;

    public function __construct(public readonly string $type, Request $request)
    {
        $this->readShelf();
        $this->read($request);
    }

    private static function has(string $column): bool
    {
        return SchemaCache::hasColumn('products', $column);
    }

    // ── the shelf ───────────────────────────────────────────────────────────

    private function readShelf(): void
    {
        $pick = ['id', 'category_id', 'brand', 'rating', 'is_featured', 'stock', 'stock_status', 'sales_count', 'created_at', 'variant_group', 'sort_order'];
        foreach (['unit', 'unit_amount', 'marks'] as $c) {
            if (self::has($c)) {
                $pick[] = $c;
            }
        }
        $this->shelf = Product::where('type', $this->type)->active()->fresh()->toBase()
            ->select($pick)->selectRaw(Product::priceSql() . ' AS pays')->selectRaw('price AS full')->orderBy('sort_order')->orderByDesc('id')->get()->keyBy('id');

        $nested = SchemaCache::hasColumn('product_categories', 'parent_id');
        $all = ProductCategory::where('type', $this->type)->active()->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
        foreach ($all as $c) {
            $c->parent_id = $nested && $c->parent_id && $all->has($c->parent_id) ? (int) $c->parent_id : null;
        }
        $counts = [];
        foreach ($this->shelf as $p) {
            $id = $p->category_id && $all->has($p->category_id) ? (int) $p->category_id : 0;    // a hidden category's goods stay on sale, under "others"
            $this->under[(int) $p->category_id] = $id;
            $counts[$id] = ($counts[$id] ?? 0) + 1;
            if ($id && ($up = $all[$id]->parent_id)) {
                $counts[$up] = ($counts[$up] ?? 0) + 1;
            }
        }
        $this->categories = $all->filter(fn ($c) => ! empty($counts[$c->id]))->each(fn ($c) => $c->products_count = $counts[$c->id])->values();
        if (! empty($counts[0])) {
            $others = new ProductCategory(['type' => $this->type, 'name' => 'অন্যান্য', 'slug' => 'others', 'icon' => 'fa-box-open']);
            $others->id = 0;
            $others->products_count = $counts[0];
            $this->categories->push($others);
        }
    }

    // ── what was asked ──────────────────────────────────────────────────────

    private function read(Request $r): void
    {
        $text = fn (string $k, int $max = 100) => is_scalar($v = $r->query($k)) ? trim(mb_substr((string) $v, 0, $max)) : '';
        $list = fn (string $k) => array_slice(array_values(array_unique(array_filter(array_map(
            fn ($v) => is_scalar($v) ? trim((string) $v) : '',
            is_array($v = $r->query($k)) ? $v : explode(',', is_scalar($v) ? (string) $v : '')
        ), fn ($v) => $v !== ''))), 0, 40);
        $money = function (string $k) use ($text) {
            $n = str_replace([',', '৳', ' '], '', Bn::latin($text($k, 20)));

            return is_numeric($n) && $n >= 0 && $n < 1e9 ? (float) $n : null;
        };
        [$min, $max] = [$money('min_price'), $money('max_price')];
        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }
        $this->f = [
            'q' => $text('q'), 'min' => $min, 'max' => $max,
            'brand' => $list('brand'), 'pack' => $list('pack'), 'mark' => array_values(array_intersect($list('mark'), array_keys(Product::MARKS))),
            'rating' => in_array((int) $text('rating'), [1, 2, 3, 4, 5], true) ? (int) $text('rating') : null,
            'in_stock' => $text('in_stock') === '1', 'discount' => $text('discount') === '1',
            'feature' => in_array($text('feature'), ['featured', 'bestseller', 'hot_deal', 'new_arrival'], true) ? $text('feature') : null,
            'warranty' => $text('warranty', 60),
            'sort' => isset(self::SORTS[$text('sort')]) ? $text('sort') : 'latest',
            'per' => in_array((int) $text('per'), self::PER, true) ? (int) $text('per') : self::PER[0],
            'view' => isset(self::VIEWS[$text('view')]) ? $text('view') : null,
        ];

        if (($slug = $text('category', 160)) !== '') {
            $this->category = $this->categories->firstWhere('slug', $slug)
                ?? (ctype_digit($slug) && $slug !== '0' ? $this->categories->firstWhere('id', (int) $slug) : null);
            // a category that exists but is empty now is an empty page; one that never was is a wrong address
            $this->category ??= $slug === 'others' ? $this->others()
                : ProductCategory::where('type', $this->type)->active()->where('slug', $slug)->first() ?? abort(404);
            $this->category->products_count ??= 0;
            $id = (int) $this->category->id;
            $this->scope = $id === 0 ? [0] : [$id, ...$this->categories->where('parent_id', $id)->pluck('id')->map(fn ($i) => (int) $i)->all()];
        }
    }

    private function others(): ProductCategory
    {
        $c = new ProductCategory(['type' => $this->type, 'name' => 'অন্যান্য', 'slug' => 'others']);
        $c->id = 0;

        return $c;
    }

    /** How many filters are on, the category and the search aside. */
    public function filterCount(): int
    {
        $f = $this->f;

        return count($f['brand']) + count($f['pack']) + count($f['mark']) + ($f['min'] !== null || $f['max'] !== null ? 1 : 0)
            + count(array_filter([$f['rating'], $f['in_stock'], $f['discount'], $f['feature'], $f['warranty']]));
    }

    public function plain(): bool
    {
        return ! $this->category && $this->f['q'] === '' && $this->filterCount() === 0;
    }

    /** Category rows, or one grid? Any order other than the shelf's own needs one list to be true. */
    public function rows(): bool
    {
        return $this->plain() && $this->f['sort'] === 'latest' && in_array($this->f['view'], [null, 'rows'], true);
    }

    // ── the answer ──────────────────────────────────────────────────────────

    private function shown(): Collection
    {
        return $this->scope === null ? $this->shelf : $this->shelf->filter(fn ($p) => in_array($this->under[(int) $p->category_id] ?? 0, $this->scope, true));
    }

    /** @return int[] ids that answer, in order, before the sizes are put together */
    private function matching(string $q): array
    {
        $f = $this->f;
        $query = Product::where('products.type', $this->type)->active()->fresh();
        if ($this->scope !== null) {
            $ids = array_keys(array_filter($this->under, fn ($u) => in_array($u, $this->scope, true)));
            $query->where(fn ($w) => $w->whereIn('products.category_id', array_filter($ids))->when(in_array(0, $ids, true), fn ($x) => $x->orWhereNull('products.category_id')));
        }
        if ($q !== '') {
            $query->matching($q);
        }
        $pays = Product::priceSql();
        $query->when($f['min'] !== null, fn ($w) => $w->whereRaw("{$pays} >= ? + 0", [$f['min']]))
            ->when($f['max'] !== null, fn ($w) => $w->whereRaw("{$pays} <= ? + 0", [$f['max']]))
            ->when($f['brand'], fn ($w) => $w->whereIn('products.brand', $f['brand']))
            ->when($f['in_stock'], fn ($w) => $w->buyable())
            ->when($f['discount'], fn ($w) => $w->whereRaw("{$pays} < products.price"))
            ->when($f['rating'], fn ($w) => $w->where('products.rating', '>=', $f['rating']));
        if ($f['pack'] && self::has('unit')) {
            $query->where(function ($w) use ($f) {
                foreach ($f['pack'] as $pack) {
                    [$n, $unit] = explode('-', $pack . '-', 3);
                    $w->orWhere(fn ($x) => $x->where('products.unit', $unit)->whereBetween('products.unit_amount', [(float) $n - .0005, (float) $n + .0005]));
                }
            });
        }
        if (self::has('marks')) {
            foreach ($f['mark'] as $m) {
                $query->where('products.marks', 'like', "%,{$m},%");
            }
        }
        match ($f['feature']) {
            'featured' => $query->where('products.is_featured', true),
            'bestseller' => $query->where('products.sales_count', '>', 0),        // really sold, not a badge typed in
            'hot_deal' => $query->whereRaw("{$pays} < products.price"),
            'new_arrival' => $query->where('products.created_at', '>=', now()->subDays(45)),
            default => null,
        };
        $this->warranty($query, $f['warranty']);

        $sort = $f['sort'] === 'latest' && $f['feature'] === 'bestseller' ? 'popular' : $f['sort'];
        match ($sort) {
            'price_low' => $query->orderByRaw($pays),
            'price_high' => $query->orderByRaw("{$pays} DESC"),
            'unit_price' => self::has('unit') ? $query->orderByRaw(Product::unitPriceSql()) : $query->orderByRaw($pays),
            'popular' => $query->orderByDesc('products.sales_count')->orderByDesc('products.reviews_count'),
            'discount' => $query->orderByRaw("(products.price - {$pays}) * 1.0 / NULLIF(products.price, 0) DESC"),
            'new' => $query->orderByDesc('products.created_at'),
            default => $query->orderBy('products.sort_order'),
        };

        return $query->orderByDesc('products.id')->pluck('products.id')->map(fn ($i) => (int) $i)->all();
    }

    private function warranty($query, string $w): void
    {
        if ($w === '') {
            return;
        }
        $words = ['1year' => ['বছর', 'year'], 'replacement' => ['রিপ্লেসমেন্ট', 'replacement'], 'official' => ['অফিসিয়াল', 'ব্র্যান্ড', 'official'], 'guarantee' => ['গ্যারান্টি', 'লাইফটাইম', 'guarantee']][$w] ?? null;
        if (in_array($w, ['has_warranty', 'all'], true)) {
            $query->whereNotNull('products.warranty')->where('products.warranty', '!=', '');
        } elseif ($words) {
            $query->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    ProductSearch::like($q, 'products.warranty', $word);
                }
            });
        } else {
            $query->where('products.warranty', $w);
        }
    }

    private static function sold(object $p): bool
    {
        return $p->stock_status !== 'pre_order' && ($p->stock <= 0 || $p->stock_status === 'out_of_stock');
    }

    /** One id for each card: of several sizes the first in order that can be bought. @param int[] $ids @return int[] */
    private function cards(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $p = $this->shelf->get($id);
            if (! $p) {
                continue;
            }
            $key = $p->variant_group ? 'g' . mb_strtolower(trim((string) $p->variant_group)) : 'p' . $id;
            if (! isset($out[$key]) || (self::sold($this->shelf[$out[$key]]) && ! self::sold($p))) {
                $out[$key] = $id;
            }
        }

        return array_values($out);
    }

    /** @return int[] */
    private function answer(): array
    {
        $q = $this->f['q'];
        $ids = $this->cards($this->plain() && $this->f['sort'] === 'latest' ? $this->shelf->keys()->all() : $this->matching($q));
        if (! $ids && $q !== '' && ($near = ProductSearch::nearest($q, $this->type)) && ($found = $this->cards($this->matching($near)))) {
            $this->meant = $near;
            $ids = $found;
        }

        return $ids;
    }

    public function count(): int
    {
        return count($this->answer());
    }

    /**
     * Everything the page shows.
     *
     * @return array{list:LengthAwarePaginator, rows:Collection, rest:Collection, offers:Collection, instead:Collection}
     */
    public function page(Request $request): array
    {
        $ids = $this->answer();
        $groups = [];
        foreach ($this->rows() ? $ids : [] as $id) {
            $c = $this->under[(int) $this->shelf[$id]->category_id] ?? 0;
            $groups[$c ? ($this->categories->firstWhere('id', $c)?->parent_id ?: $c) : 0][] = $id;
        }
        $big = array_filter($groups, fn ($g) => count($g) >= self::ROW_MIN);
        $rows = count($big) >= 2;                                  // one row above one grid would only repeat its own name
        $this->inRows = $rows;
        $big = $rows ? $big : [];
        $page = max(1, (int) (is_scalar($request->query('page')) ? $request->query('page') : 1));
        $per = $rows ? max(1, count($ids)) : $this->f['per'];
        abort_if($page > 1 && ($page - 1) * $per >= count($ids), 404);

        $offers = $this->plain() && $page === 1 ? array_slice($this->cards($this->shelf->filter(fn ($p) => $p->pays < $p->full && ! self::sold($p))->sortByDesc(fn ($p) => ($p->full - $p->pays) / $p->full)->keys()->all()), 0, 12) : [];
        $rest = $rows ? array_values(array_diff($ids, ...array_values($big))) : [];
        $now = $rows ? [] : array_slice($ids, ($page - 1) * $per, $per);
        $big = array_map(fn ($g) => array_slice($g, 0, self::ROW_MAX), $big);
        $instead = $ids ? [] : array_slice($this->cards($this->shelf->reject(fn ($p) => self::sold($p))->sortByDesc('sales_count')->keys()->all()), 0, 6);

        $all = $this->load(array_merge($now, $rest, $offers, $instead, ...array_values($big)));
        $take = fn (array $list) => collect($list)->map(fn ($id) => $all->get($id))->filter()->values();

        return [
            'list' => (new LengthAwarePaginator($take($now), count($ids), $per, $page, ['path' => $request->url()]))->appends($request->except('page')),
            'rows' => $this->categories->filter(fn ($c) => isset($big[$c->id]))->map(fn ($c) => ['category' => $c, 'products' => $take($big[$c->id])])->values(),
            'rest' => $take($rest), 'offers' => count($offers) >= 2 ? $take($offers) : collect(), 'instead' => $take($instead),
        ];
    }

    /** Full products by id, each with the other sizes of the same thing in ->sizes. @param int[] $ids */
    private function load(array $ids): Collection
    {
        $ids = array_values(array_unique($ids));
        $groups = [];
        foreach ($ids as $id) {
            if ($g = $this->shelf->get($id)?->variant_group) {
                $groups[mb_strtolower(trim((string) $g))] = [];
            }
        }
        foreach ($groups ? $this->shelf : [] as $p) {
            $g = mb_strtolower(trim((string) $p->variant_group));
            if ($g !== '' && isset($groups[$g])) {
                $groups[$g][] = (int) $p->id;
            }
        }
        $all = $ids ? Product::with('category:id,name,slug')->whereIn('id', array_unique(array_merge($ids, ...array_values($groups))))->get()->keyBy('id') : collect();
        foreach ($all as $p) {
            $g = mb_strtolower(trim((string) $p->variant_group));
            $p->setRelation('sizes', $g !== '' && count($groups[$g] ?? []) > 1
                ? collect($groups[$g])->map(fn ($id) => $all->get($id))->filter()->sortBy(fn ($v) => [(float) $v->price, $v->id])->values() : collect());
        }

        return $all;
    }

    /** @return array{brands:array<string,int>, packs:array<string,array{label:string,n:int}>, marks:array<string,int>, min:int, max:int, steps:array, featured:int, fresh:int, rated:int, offers:int} */
    public function facets(): array
    {
        $in = $this->shown();
        [$brands, $packs, $marks] = [[], [], []];
        foreach ($in as $p) {
            if (trim((string) $p->brand) !== '') {
                $brands[$p->brand] = ($brands[$p->brand] ?? 0) + 1;
            }
            if (! empty($p->unit) && isset(Product::UNITS[$p->unit]) && $p->unit_amount > 0) {
                $n = rtrim(rtrim(number_format((float) $p->unit_amount, 3, '.', ''), '0'), '.');
                $k = $n . '-' . $p->unit;
                $packs[$k] ??= ['label' => Bn::digits($n) . ' ' . Product::UNITS[$p->unit][0], 'n' => 0, 'size' => (float) $n / (in_array($p->unit, ['g', 'ml'], true) ? 1000 : 1), 'kind' => in_array($p->unit, ['g', 'kg'], true) ? 0 : (in_array($p->unit, ['l', 'ml'], true) ? 1 : 2)];
                $packs[$k]['n']++;
            }
            foreach (array_filter(explode(',', (string) ($p->marks ?? ''))) as $m) {
                if (isset(Product::MARKS[$m])) {
                    $marks[$m] = ($marks[$m] ?? 0) + 1;
                }
            }
        }
        arsort($brands);
        uasort($packs, fn ($a, $b) => [$a['kind'], $a['size']] <=> [$b['kind'], $b['size']]);
        [$min, $max] = [(int) floor((float) $in->min('pays')), (int) ceil((float) $in->max('pays'))];

        return [
            'brands' => $brands, 'packs' => $packs, 'marks' => array_replace(array_intersect_key(Product::MARKS, $marks), $marks), 'min' => $min, 'max' => $max, 'steps' => self::steps($in),
            'featured' => $in->where('is_featured', true)->count(), 'fresh' => $in->filter(fn ($p) => $p->created_at >= now()->subDays(45)->toDateTimeString())->count(),
            'rated' => $in->where('rating', '>', 0)->count(), 'offers' => $in->filter(fn ($p) => $p->pays < $p->full)->count(),
        ];
    }

    /** Three or four price bands with about as many products each. @return array<int, array{0:?int, 1:?int}> */
    private static function steps(Collection $in): array
    {
        $prices = $in->pluck('pays')->map(fn ($v) => (float) $v)->sort()->values();
        if ($prices->count() < 6) {
            return [];
        }
        $cuts = [];
        foreach ([.25, .5, .75] as $at) {
            $v = $prices[(int) floor($at * ($prices->count() - 1))];
            $round = $v < 100 ? 10 : ($v < 1000 ? 50 : 500);
            $cuts[] = (int) (ceil($v / $round) * $round);
        }
        $cuts = array_values(array_unique(array_filter($cuts, fn ($c) => $c > $prices->first() && $c < $prices->last())));
        $out = [];
        foreach ($cuts as $i => $c) {
            $out[] = [$i ? $cuts[$i - 1] : null, $c];
        }
        if ($cuts) {
            $out[] = [end($cuts), null];
        }

        return $out;
    }

    // ── small helpers for the page ──────────────────────────────────────────

    /** Best few answers while somebody types. */
    public function suggest(int $n = 7): Collection
    {
        $all = $this->load($ids = array_slice($this->answer(), 0, $n));

        return collect($ids)->map(fn ($id) => $all->get($id))->filter()->values();
    }

    /** What the page's JavaScript needs to put a product in the cart. */
    public static function forCart(Product $p): array
    {
        return [
            'id' => (int) $p->id, 'title' => (string) $p->title, 'price' => (float) $p->final_price, 'old' => $p->onOffer() ? (float) $p->price : 0, 'off' => $p->discount_percent,
            'image' => $p->image_url, 'type' => (string) $p->type, 'url' => route('products.show', ['type' => $p->type, 'slug' => $p->slug]),
            'min' => max(1, (int) $p->min_qty), 'max' => $p->isBuyable() ? min(99, $p->mostPerOrder() ?? 99) : 0, 'pre' => $p->stock_status === 'pre_order',
            'pack' => $p->pack_label, 'per' => $p->unit_price_label, 'size' => (string) ($p->variant_label ?: $p->pack_label ?: $p->title),
        ];
    }

    /** Products really bought with this one, most often first: at least two orders, or it says nothing. */
    public static function together(Product $product, int $n = 4): Collection
    {
        $ids = \Illuminate\Support\Facades\Cache::remember("bought-with:{$product->id}", 21600, function () use ($product) {
            $count = [];
            $orders = \App\Models\Order::where(fn ($q) => $q->where('items', 'like', '%"id":' . $product->id . ',%')->orWhere('items', 'like', '%"id": ' . $product->id . ',%'))->whereNotIn('status', OrderEffects::DEAD)->latest('id')->limit(300)->pluck('items');
            foreach ($orders as $items) {
                $ids = [];
                foreach (is_array($items) ? $items : (json_decode((string) $items, true) ?: []) as $l) {
                    if (($l['type'] ?? '') === 'product') {
                        $ids[(int) $l['id']] = true;
                    }
                }
                if (isset($ids[$product->id])) {
                    unset($ids[$product->id]);
                    foreach (array_keys($ids) as $id) {
                        $count[$id] = ($count[$id] ?? 0) + 1;
                    }
                }
            }
            arsort($count);

            return array_slice(array_keys(array_filter($count, fn ($c) => $c >= 2)), 0, 12);
        });
        if (! $ids) {
            return collect();
        }

        return Product::with('category:id,name,slug')->buyable()->whereIn('id', $ids)->get()->sortBy(fn ($p) => array_search($p->id, $ids, true))->take($n)->values();
    }

    /** Which products the signed-in visitor has liked, asked once for the whole page. */
    public static function wished(int $id): bool
    {
        $r = request();
        if (! $r->attributes->has('wished')) {
            $r->attributes->set('wished', auth()->check() && SchemaCache::has('product_wishlists')
                ? array_flip(\Illuminate\Support\Facades\DB::table('product_wishlists')->where('user_id', auth()->id())->pluck('product_id')->all()) : []);
        }

        return isset($r->attributes->get('wished')[$id]);
    }
}
