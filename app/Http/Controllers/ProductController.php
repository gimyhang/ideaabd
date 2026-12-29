<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\CartPricing;
use App\Support\SchemaCache;
use App\Support\ShopCatalog;
use App\Support\ShopNotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    /**
     * Display Electronics shop page.
     */
    public function electronics(Request $request)
    {
        return $this->renderCatalog($request, 'electronics');
    }

    /**
     * Display Stationery shop page.
     */
    public function stationery(Request $request)
    {
        return $this->renderCatalog($request, 'stationery');
    }

    /**
     * Display Home Appliance shop page.
     */
    public function appliance(Request $request)
    {
        return $this->renderCatalog($request, 'appliance');
    }

    /** Grocery shop page: daily needs, organic, seasonal and imported food. */
    public function grocery(Request $request)
    {
        return $this->renderCatalog($request, 'grocery');
    }

    /** One page for every family; what is on it is worked out in ShopCatalog. */
    protected function renderCatalog(Request $request, string $type)
    {
        $shop = new ShopCatalog($type, $request);
        $page = $shop->page($request);
        $notes = ShopNotes::of($type);
        $s = CartPricing::settings();

        return view('frontend.products.shop', $page + [
            'shop' => $shop, 'type' => $type, 'f' => $shop->f, 'facets' => $shop->facets(), 'notes' => $notes, 's' => $s,
            'faq' => ShopNotes::faq($type, $notes, $s), 'look' => self::LOOK[$type],
            'mine' => $request->user() ? ShoppingListController::mine($request->user(), $type) : null,
        ]);
    }

    /** What each shop is about, and its colour. */
    private const LOOK = [
        'electronics' => ['চার্জার, পাওয়ার ব্যাংক, ফ্যান, বাতি ও রোজকার ইলেকট্রনিক্স', '#0369a1'],
        'appliance' => ['রান্নাঘর, কাপড় ধোয়া, পরিষ্কার ও ঘরের কাজের যন্ত্রপাতি', '#b45309'],
        'grocery' => ['চাল, ডাল, তেল, মসলাসহ রোজকার বাজার', '#15803d'],
        'stationery' => ['খাতা, কলম, ফাইল, স্ট্যাম্প ও অফিসের সামগ্রী', '#047857'],
    ];

    /** Suggestions while typing in the shop's own search. */
    public function find(Request $request, string $type): JsonResponse
    {
        if (! is_string($request->query('q')) || mb_strlen(trim($request->query('q'))) < 2) {
            return response()->json(['items' => [], 'meant' => null]);
        }
        $shop = new ShopCatalog($type, Request::create('/', 'GET', ['q' => $request->query('q')]));

        return response()->json(['items' => $shop->suggest()->map(fn ($p) => array_intersect_key(ShopCatalog::forCart($p), array_flip(['title', 'price', 'old', 'image', 'url', 'pack', 'max'])))->all(), 'meant' => $shop->meant]);
    }

    /** "২৪টি দেখুন" on the filter button, before anything is pressed. */
    public function count(Request $request, string $type): JsonResponse
    {
        return response()->json(['count' => (new ShopCatalog($type, $request))->count()]);
    }

    /**
     * Display Single Product Detail page.
     */
    public function show(string $type, string $slug)
    {
        abort_unless(isset(Product::TYPES[$type]), 404);

        $product = Product::where('type', $type)->where('slug', $slug)->active()->with('category')->first();
        if (! $product) {
            // an address the product had before, or the same product filed under another family now
            $id = SchemaCache::has('product_slugs') ? DB::table('product_slugs')->where('slug', $slug)->value('product_id') : null;
            $moved = Product::active()->where(fn ($q) => $q->where('slug', $slug)->when($id, fn ($w) => $w->orWhere('id', $id)))->first();
            abort_unless($moved, 404);

            return redirect()->route('products.show', ['type' => $moved->type, 'slug' => $moved->slug], 301);
        }

        $relatedProducts = Product::where('type', $type)->where('id', '!=', $product->id)->active()->fresh()->with('category:id,name,slug')
            ->when($product->variant_group, fn ($q) => $q->where(fn ($w) => $w->whereNull('variant_group')->orWhere('variant_group', '!=', $product->variant_group)))
            ->when($product->category_id, fn ($q) => $q->orderByRaw('category_id = ? DESC', [$product->category_id]))
            ->orderByDesc('sales_count')->orderByDesc('id')->take(6)->get();

        return view('frontend.products.show', compact('product', 'relatedProducts', 'type') + [
            'variants' => $product->variants(),
            'reviews' => $product->reviews()->with('user:id,name')->latest('id')->take(30)->get(),
            'wished' => ShopCatalog::wished((int) $product->id),
            'together' => ShopCatalog::together($product),
            'notes' => ShopNotes::of($type), 's' => CartPricing::settings(), 'color' => self::LOOK[$type][1],
        ]);
    }
    /** Up to four products side by side: /products/compare?ids=3,8,12 */
    public function compare(Request $request)
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))))), 0, 4);
        $products = Product::active()->with('category')->whereIn('id', $ids)->get()->sortBy(fn ($p) => array_search($p->id, $ids, true))->values();
        $specs = $products->flatMap(fn ($p) => array_keys((array) $p->specifications))->unique()->values();

        return view('frontend.products.compare', compact('products', 'specs'));
    }

    /** Book packages at one price. */
    public function bundles()
    {
        $bundles = \App\Models\BookBundle::with('items.book')->where('is_active', true)->orderByDesc('is_featured')->latest('id')->get()
            ->filter(fn ($b) => $b->items->count() >= 2 && $b->items->every(fn ($i) => $i->book && $i->book->is_active));

        return view('frontend.products.bundles', compact('bundles'));
    }

    /**
     * Quick View Modal via AJAX.
     */
    public function quickView(int|string $id)
    {
        abort_unless(ctype_digit((string) $id), 404);
        $product = Product::active()->with('category')->findOrFail($id);
        return response()->json([
            'id' => $product->id,
            'title' => $product->title,
            'slug' => $product->slug,
            'type' => $product->type,
            'brand' => $product->brand,
            'model' => $product->model,
            'sku' => $product->sku,
            'price' => (float) $product->price,
            'discount_price' => $product->onOffer() ? (float) $product->discount_price : null,
            'final_price' => (float) $product->final_price,
            'discount_percent' => (int) $product->discount_percent,
            'stock' => (int) $product->stock,
            'stock_status' => $product->stock_status,
            'is_in_stock' => $product->isBuyable(),
            'state' => $product->state()[1],
            'cart' => ShopCatalog::forCart($product),
            'summary' => $product->summary,
            'warranty' => $product->warranty,
            'badge' => $product->badge,
            // real numbers only: these used to default to an invented 4.9 from 15 reviews
            'rating' => (float) ($product->rating ?? 0),
            'reviews_count' => (int) ($product->reviews_count ?? 0),
            'specifications' => collect($product->specifications ?? [])->mapWithKeys(fn ($v, $k) => [Product::specLabel((string) $k) => $v])->all(),
            'image_url' => $product->image_url,
            'url' => route('products.show', ['type' => $product->type, 'slug' => $product->slug]),
            'category_name' => $product->category?->name,
        ]);
    }
}
