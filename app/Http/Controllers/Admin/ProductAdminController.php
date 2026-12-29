<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Bn;
use App\Support\ProductFilters;
use App\Support\ProductForm;
use App\Support\ProductLog;
use App\Support\ProductStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The shop's products other than books: the list, the form and the bin. What is done to many at once is in ProductToolsController. */
class ProductAdminController extends Controller
{
    /**
     * Overview hub: one card per product family plus attention items.
     */
    public function index(Request $request)
    {
        $legacy = (string) $request->query('type', '');
        if (array_key_exists($legacy, Product::TYPES)) {
            return redirect()->route('admin.products.' . $legacy, $request->except('type'));
        }

        $find = is_string($request->query('search')) ? trim($request->query('search')) : '';
        if ($find !== '') {
            $in = Product::query()->matching($find)->selectRaw('type, COUNT(*) AS n')->groupBy('type')->orderByDesc('n')->value('type') ?? array_key_first(Product::TYPES);

            return redirect()->route('admin.products.' . $in, ['q' => $find]);
        }

        foreach (array_keys(Product::TYPES) as $t) {
            Product::ensureStarterCategories($t);
        }

        $stats = [];
        foreach (Product::TYPES as $t => $label) {
            $stats[$t] = [
                'label'      => $label,
                'total'      => Product::where('type', $t)->count(),
                'active'     => Product::where('type', $t)->where('is_active', true)->count(),
                'low'        => Product::where('type', $t)->low()->count(),
                'categories' => ProductCategory::where('type', $t)->count(),
            ];
        }

        $recent = Product::with('category')->orderByDesc('id')->take(8)->get();
        $categories = ProductCategory::withCount('products')->orderBy('type')->orderBy('sort_order')->get();

        return view('admin.products.hub', compact('stats', 'recent', 'categories'));
    }

    /**
     * Listing for a single product family (its own page).
     */
    public function type(Request $request, string $type): View|RedirectResponse
    {
        abort_unless(array_key_exists($type, Product::TYPES), 404);
        Product::ensureStarterCategories($type);

        $f = ProductFilters::read($request->query());
        $query = ProductFilters::query($type, $f);
        $products = ProductFilters::sort((clone $query)->with('category'), $f)->paginate($f['per'])->withQueryString();
        if ($products->isEmpty() && $products->currentPage() > 1) {
            return redirect($products->url($products->lastPage()));             // the last page went away (deleted, hidden)
        }

        $categories = $this->categories($type, true);
        $any = fn () => Product::where('type', $type);
        $counts = [
            'total' => $any()->count(), 'active' => $any()->where('is_active', true)->count(), 'inactive' => $any()->where('is_active', false)->count(), 'draft' => $any()->where('is_draft', true)->count(),
            'featured' => $any()->where('is_featured', true)->count(), 'trash' => Product::onlyTrashed()->where('type', $type)->count(), 'categories' => $categories->count(),
        ];
        foreach (array_keys(ProductFilters::STOCK) as $k) {
            $counts[$k] = ProductFilters::stock($any(), $k)->count();
        }
        $brands = $any()->whereNotNull('brand')->where('brand', '!=', '')->groupBy('brand')->orderBy('brand')->pluck('brand');
        $money = $this->money($type);
        $lastBatch = DB::table('product_logs as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('p.type', $type)->whereNotNull('l.batch')->whereNull('l.undone_at')
            ->where('l.created_at', '>=', now()->subDay())->orderByDesc('l.id')->first(['l.batch', 'l.created_at']);

        return view('admin.products.index', compact('products', 'categories', 'counts', 'type', 'f', 'brands', 'money', 'lastBatch'));
    }

    /** Categories of a family, each followed by the ones inside it. */
    private function categories(string $type, bool $count = false)
    {
        $all = ProductCategory::where('type', $type)->when($count, fn ($q) => $q->withCount('products'))->orderBy('sort_order')->orderBy('id')->get();

        return $all->filter(fn ($c) => ! $c->parent_id || ! $all->contains('id', $c->parent_id))
            ->flatMap(fn ($c) => [$c, ...$all->where('parent_id', $c->id)->all()])->values();
    }

    /** What the shelf is worth and what it brought in. Buying prices are for those who may see purchases. */
    private function money(string $type): array
    {
        $see = (bool) auth()->user()?->hasPermission('purchases.manage');
        $row = Product::where('type', $type)->selectRaw('SUM(stock * ' . Product::priceSql() . ') AS sale, SUM(CASE WHEN cost_price IS NULL THEN 0 ELSE stock * cost_price END) AS cost, SUM(CASE WHEN cost_price IS NULL AND stock > 0 THEN 1 ELSE 0 END) AS unknown')->first();
        $sold = cache()->remember("product_sales_{$type}_" . now()->format('Y-m-d'), 300, function () use ($type) {
            [$today, $month] = [0.0, 0.0];
            foreach (\App\Models\Order::counted()->where('created_at', '>=', now()->startOfMonth())->get(['id', 'items', 'created_at']) as $o) {
                $sum = collect((array) $o->items)->filter(fn ($l) => is_array($l) && ($l['kind'] ?? $l['type'] ?? '') === $type)->sum(fn ($l) => (float) ($l['price'] ?? 0) * (int) ($l['qty'] ?? $l['quantity'] ?? 1));
                $month += $sum;
                $today += $o->created_at->isToday() ? $sum : 0;
            }

            return compact('today', 'month');
        });

        return ['sale' => (float) $row->sale, 'cost' => $see ? (float) $row->cost : null, 'unknown' => $see ? (int) $row->unknown : 0] + $sold;
    }

    /**
     * Show form for creating a new product.
     */
    public function create(Request $request): View
    {
        $type = is_string($request->query('type')) && isset(Product::TYPES[$request->query('type')]) ? $request->query('type') : 'electronics';
        Product::ensureStarterCategories($type);
        $product = new Product(['type' => $type, 'stock_status' => 'in_stock', 'is_active' => true]);
        // "save and add another": the next one is usually from the same shelf
        if (ProductCategory::where('type', $type)->whereKey((int) $request->query('category_id'))->exists()) {
            $product->category_id = (int) $request->query('category_id');
        }

        return $this->form($product, $type);
    }

    private function form(Product $product, string $type): View
    {
        $data = ['product' => $product, 'isEdit' => $product->exists, 'selectedType' => $type, 'categories' => $this->categories($type),
            'brands' => Product::where('type', $type)->whereNotNull('brand')->where('brand', '!=', '')->groupBy('brand')->orderByRaw('COUNT(*) DESC')->limit(200)->pluck('brand'),
            'seeCost' => (bool) auth()->user()?->hasPermission('purchases.manage')];
        if ($product->exists) {
            $sales = DB::table('product_stock_logs')->where('product_id', $product->id)->where('reference_type', 'Order');
            $last = (clone $sales)->where('type', 'sale_out')->orderByDesc('id')->first(['reference_id', 'created_at']);
            $data += [
                'sold30' => max(0, -(int) (clone $sales)->where('created_at', '>=', now()->subDays(30))->sum('quantity_change')),
                'lastSale' => $last, 'lastOrder' => $last ? \App\Models\Order::withTrashed()->whereKey($last->reference_id)->value('order_number') : null,
                'logs' => $this->logs($product->id)->limit(8)->get(),
                'batches' => DB::table('product_batches')->where('product_id', $product->id)->where('left_qty', '>', 0)->orderByRaw('expires_on IS NULL')->orderBy('expires_on')->get(),
                'sizes' => $product->variant_group ? Product::where('type', $type)->where('variant_group', $product->variant_group)->orderBy('price')->get() : collect(),
                'nextId' => $this->nextId($product),
            ];
        }

        return view('admin.products.form', $data);
    }

    private function logs(int $productId)
    {
        return DB::table('product_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')->where('l.product_id', $productId)->orderByDesc('l.id')->select('l.*', 'u.name as user_name');
    }

    /** The one under this in the list. */
    private function nextId(Product $p): ?int
    {
        return Product::where('type', $p->type)->where(fn ($q) => $q->where('sort_order', '>', $p->sort_order)->orWhere(fn ($w) => $w->where('sort_order', $p->sort_order)->where('id', '<', $p->id)))
            ->orderBy('sort_order')->orderByDesc('id')->value('id');
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        return $this->saved($request, ProductForm::save($request, new Product()), 'পণ্যটি যুক্ত করা হয়েছে।');
    }

    public function edit(int $id): View
    {
        $product = Product::findOrFail($id);

        return $this->form($product, $product->type);
    }

    public function update(Request $request, int $id): RedirectResponse|JsonResponse
    {
        return $this->saved($request, ProductForm::save($request, Product::findOrFail($id)), 'পণ্যটি হালনাগাদ হয়েছে।');
    }

    /** Where to go after a save; a plain save stays on the product. */
    private function saved(Request $request, Product $product, string $say): RedirectResponse|JsonResponse
    {
        $say = $product->is_draft ? 'খসড়া রাখা হলো। দোকানে এখনো দেখাচ্ছে না।' : $say;
        $url = match ($request->input('then')) {
            'next' => ($next = $this->nextId($product)) ? route('admin.products.edit', $next) : route('admin.products.' . $product->type),
            'another' => route('admin.products.create', array_filter(['type' => $product->type, 'category_id' => $product->category_id])),
            'list' => route('admin.products.' . $product->type),
            default => route('admin.products.edit', $product->id),
        };
        if ($request->expectsJson()) {
            $request->session()->flash('success', $say);

            return response()->json(['ok' => true, 'to' => $url]);
        }

        return redirect($url)->with('success', $say);
    }

    /** The same thing again as a hidden draft, for goods that differ a little. */
    public function copy(int $id): RedirectResponse
    {
        $from = Product::findOrFail($id);
        $new = $from->replicate(['slug', 'sku', 'barcode', 'rating', 'reviews_count', 'sales_count', 'stock', 'revision', 'expires_on', 'variant_label']);
        $new->fill(['title' => mb_substr($from->title, 0, 240) . ' (কপি)', 'sku' => ProductForm::newSku($from->type), 'is_active' => false, 'is_draft' => true, 'is_featured' => false,
            'stock' => 0, 'stock_status' => 'out_of_stock', 'variant_group' => null, 'slug' => ProductForm::freeSlug(Str::slug($from->title))])->save();

        return redirect()->route('admin.products.edit', $new->id)->with('success', 'কপি তৈরি হয়েছে। নাম, দাম ও স্টক দেখে সেভ করুন। তার আগে দোকানে দেখাবে না।');
    }

    /** 1 kg, 2 kg, 5 kg of the same thing in one go: the buyer picks among them on one card. */
    public function sizes(Request $request, int $id): RedirectResponse
    {
        $from = Product::findOrFail($id);
        $rows = array_filter(is_array($request->input('rows')) ? $request->input('rows') : [], fn ($r) => is_array($r) && is_scalar($r['amount'] ?? null) && trim((string) $r['amount']) !== '');
        $request->merge(['rows' => array_map(fn ($r) => array_map(fn ($v) => is_scalar($v) ? str_replace(',', '', Bn::latin(trim((string) $v))) : null, $r), array_values($rows))]);
        $data = $request->validate([
            'rows' => 'required|array|min:1|max:12', 'rows.*.amount' => 'required|numeric|gt:0|max:100000', 'rows.*.unit' => 'required|in:' . implode(',', array_keys(Product::UNITS)),
            'rows.*.price' => 'required|numeric|gt:0|max:9999999', 'rows.*.stock' => 'nullable|integer|min:0|max:1000000',
        ], ['rows.required' => 'অন্তত একটি মাপ লিখুন।', 'rows.*.price.required' => 'প্রতিটি মাপের দাম লিখুন।', 'rows.*.price.gt' => 'দাম শূন্যের বেশি হতে হবে।']);

        $made = 0;
        DB::transaction(function () use ($from, $data, &$made) {
            $group = $from->variant_group ?: mb_substr($from->slug, 0, 60);
            if (! $from->variant_group || ! $from->variant_label) {
                $from->update(['variant_group' => $group, 'variant_label' => $from->variant_label ?: ($from->pack_label ?: 'এই মাপ')]);
            }
            // "মিনিকেট চাল ৫ কেজি" → "মিনিকেট চাল", so that each size can carry its own
            $base = trim($from->pack_label !== '' ? str_replace([$from->pack_label, Bn::latin($from->pack_label)], '', $from->title) : $from->title, " \t-–—()·") ?: $from->title;
            foreach ($data['rows'] as $r) {
                $stock = (int) ($r['stock'] ?? 0);
                $new = $from->replicate(['slug', 'sku', 'barcode', 'rating', 'reviews_count', 'sales_count', 'stock', 'revision', 'expires_on', 'discount_price', 'cost_price', 'weight_grams']);
                $new->fill(['unit' => $r['unit'], 'unit_amount' => (float) $r['amount'], 'price' => (float) $r['price'], 'variant_group' => $group]);
                if (Product::where('type', $from->type)->where('variant_group', $group)->where('variant_label', $new->pack_label)->exists()) {
                    continue;
                }
                $grams = ['kg' => 1000, 'g' => 1][$r['unit']] ?? null;
                $new->fill(['title' => mb_substr($base . ' ' . $new->pack_label, 0, 255), 'variant_label' => $new->pack_label, 'sku' => ProductForm::newSku($from->type), 'weight_grams' => $grams ? (int) round($grams * $r['amount']) : null,
                    'stock' => $stock, 'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock', 'slug' => ProductForm::freeSlug(Str::slug($base . ' ' . $new->pack_label))])->save();
                ProductStock::log($new->id, 0, $stock, 'manual', null, null, 'প্রথম স্টক');
                $made++;
            }
        });

        return back()->with($made ? 'success' : 'error', $made ? Bn::num($made) . 'টি মাপ তৈরি হয়েছে। দোকানে এক কার্ডেই সব মাপ দেখা যাবে।' : 'এই মাপগুলো আগে থেকেই আছে।');
    }

    /** Out of the shop and into the bin; old orders and the stock history stay as they are. */
    public function destroy(int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);
        $product->delete();

        return redirect()->route('admin.products.' . $product->type)->with('success', 'পণ্যটি ট্র্যাশে রাখা হয়েছে। চাইলে সেখান থেকে ফেরানো যাবে।');
    }

    public function restore(int $id): RedirectResponse
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        $product->restore();

        return back()->with('success', "“{$product->title}” ফিরিয়ে আনা হয়েছে।");
    }

    public function destroyForever(int $id): RedirectResponse
    {
        $this->forever(Product::onlyTrashed()->findOrFail($id));

        return back()->with('success', 'পণ্যটি চিরতরে মুছে ফেলা হয়েছে।');
    }

    /** Clears the whole bin of one family. */
    public function emptyTrash(Request $request): RedirectResponse
    {
        $type = $request->validate(['type' => 'required|string|in:' . implode(',', array_keys(Product::TYPES))])['type'];
        $n = 0;
        foreach (Product::onlyTrashed()->where('type', $type)->get() as $p) {
            $this->forever($p);
            $n++;
        }

        return redirect()->route('admin.products.' . $type)->with('success', 'ট্র্যাশের ' . Bn::num($n) . 'টি পণ্য চিরতরে মোছা হয়েছে।');
    }

    private function forever(Product $product): void
    {
        DB::transaction(function () use ($product) {
            foreach (['product_wishlists', 'product_stock_logs', 'product_batches', 'product_slugs'] as $table) {
                DB::table($table)->where('product_id', $product->id)->delete();
            }
            $product->forceDelete();
        });
    }

    /** Everything that was ever changed on one product. */
    public function history(int $id): View
    {
        $product = Product::withTrashed()->findOrFail($id);

        return view('admin.products.history', ['product' => $product, 'logs' => $this->logs($id)->paginate(50)]);
    }

    /**
     * Toggle product active status.
     */
    public function toggleStatus(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);
        if (! $product->is_active && (float) $product->price <= 0) {
            return back()->with('error', 'দাম বসানো হয়নি, তাই দোকানে দেখানো যাচ্ছে না। আগে দাম লিখুন।');
        }
        $product->update(['is_active' => ! $product->is_active] + ($product->is_active ? [] : ['is_draft' => false]));

        return back()->with('success', $product->is_active ? 'পণ্যটি এখন দোকানে দেখাচ্ছে।' : 'পণ্যটি দোকান থেকে লুকানো হয়েছে।');
    }

    /** One box changed right in the list: price, stock or visibility. Sends the fresh card and row back. */
    public function quick(Request $request, int $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $value = is_scalar($request->input('value')) ? str_replace([',', '৳', ' '], '', Bn::latin((string) $request->input('value'))) : '';
        $no = fn (string $m) => response()->json(['ok' => false, 'message' => $m], 422);
        switch ($request->input('field')) {
            case 'price':
                if (! is_numeric($value) || $value <= 0 || $value > 9999999) {
                    return $no('দাম শূন্যের বেশি একটি সংখ্যা হবে।');
                }
                if ($product->discount_price && (float) $product->discount_price >= (float) $value) {
                    return $no('ছাড়ের দাম ' . Bn::tk($product->discount_price) . '। মূল দাম এর বেশি হতে হবে।');
                }
                $product->update(['price' => round((float) $value, 2)]);
                break;
            case 'stock':
                if (! ctype_digit($value) || $value > 1000000) {
                    return $no('স্টক পুরো সংখ্যায় লিখুন।');
                }
                DB::transaction(function () use ($product, $value, $request) {
                    $now = (int) Product::lockForUpdate()->find($product->id)->stock;
                    $was = is_numeric($request->input('was')) ? (int) $request->input('was') : $now;     // a sale since the page was opened still counts
                    ProductLog::stock($product, max(0, $now + (int) $value - $was), 'তালিকা থেকে বদল');
                });
                break;
            case 'is_active':
                if (! $product->is_active && (float) $product->price <= 0) {
                    return $no('আগে দাম বসান, তারপর দোকানে দেখান।');
                }
                $product->update(['is_active' => ! $product->is_active] + ($product->is_active ? [] : ['is_draft' => false]));
                break;
            default:
                return $no('এই ঘরটি এখান থেকে বদলানো যায় না।');
        }
        $prod = $product->fresh('category');

        return response()->json(['ok' => true, 'message' => 'সেভ হয়েছে।', 'card' => view('admin.products._card', ['prod' => $prod, 'trash' => false])->render(), 'row' => view('admin.products._row', ['prod' => $prod, 'trash' => false])->render()]);
    }
}
