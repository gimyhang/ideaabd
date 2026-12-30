<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PublisherPayment;
use App\Models\PublisherPurchase;
use App\Models\PublisherPurchaseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Purchase entry for stationery, electronics and grocery. Items are catalogue products and every
 * received unit is added to the product stock.
 */
class ItemPurchaseController extends Controller
{
    public const TYPES = ['stationery' => 'স্টেশনারি', 'electronics' => 'ইলেকট্রনিক্স', 'appliance' => 'যন্ত্রপাতি', 'grocery' => 'গ্রোসারি'];
    private const PREFIX = ['stationery' => 'STN-', 'electronics' => 'ELC-', 'appliance' => 'APL-', 'grocery' => 'GRC-'];

    public function stationery(): View
    {
        return $this->form('stationery');
    }

    public function electronics(): View
    {
        return $this->form('electronics');
    }

    public function appliance(): View
    {
        return $this->form('appliance');
    }

    public function grocery(): View
    {
        return $this->form('grocery');
    }

    private function form(string $type): View
    {
        Product::ensureStarterCategories($type);
        $purchaseNo = $this->nextNumber($type);
        $vendors = PublisherPurchase::whereIn('purchase_category', array_keys(self::TYPES))
            ->whereNotNull('vendor_name')->select('vendor_name', 'vendor_phone')->distinct()->orderBy('vendor_name')->get();
        $label = self::TYPES[$type];

        $categories = ProductCategory::where('type', $type)->orderBy('name')->get(['id', 'name']);

        $stockBlock = $this->stockData(request()->duplicate(['page' => 1]), $type) + ['types' => self::TYPES, 'type' => $type, 'withBuy' => true];

        // from the product list, "buy what is running out": the lines are filled in, the numbers can be changed
        // (?low=1), or one product (?buy=12)
        $buy = is_scalar($b = request()->input('buy')) ? (int) $b : 0;
        $low = ! request()->boolean('low') && ! $buy ? [] : Product::where('type', $type)->when($buy, fn ($q) => $q->whereKey($buy), fn ($q) => $q->low()->where('stock_status', '!=', 'pre_order'))->orderBy('stock')->limit(60)->get()
            ->map(fn ($p) => ['id' => $p->id, 'title' => self::shown($p), 'qty' => max(1, 2 * (int) ($p->reorder_level ?? \App\Support\StockAlerts::settings()['level']) - (int) $p->stock), 'cost' => $p->cost_price !== null ? (float) $p->cost_price : '', 'price' => (float) $p->price])->all();

        return view('admin.purchases.item-create', compact('type', 'label', 'purchaseNo', 'vendors', 'categories', 'stockBlock', 'low'));
    }

    public function products(Request $request): JsonResponse
    {
        $type = $request->input('type');
        $q = $request->string('q')->trim()->value();

        $rows = Product::query()
            ->when(in_array($type, array_keys(self::TYPES), true), fn ($w) => $w->where('type', $type))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%' . $q . '%';
                $w->where(fn ($x) => $x->where('title', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('brand', 'like', $like));
            })
            ->orderBy('title')->limit(12)->get(['id', 'title', 'sku', 'stock', 'price', 'unit', 'unit_amount', 'variant_label']);

        // Most recent buying price per product, so the cost field can be pre-filled.
        $last = PublisherPurchaseItem::whereIn('product_id', $rows->pluck('id'))
            ->orderByDesc('id')->get(['product_id', 'unit_cost_price'])
            ->unique('product_id')->pluck('unit_cost_price', 'product_id');

        return response()->json($rows->map(fn ($p) => [
            'id' => $p->id, 'title' => $p->title, 'label' => self::shown($p), 'sku' => $p->sku, 'stock' => (int) $p->stock, 'price' => (float) $p->price,
            'last_cost' => isset($last[$p->id]) ? (float) $last[$p->id] : null,
        ])->values());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type'          => ['required', \Illuminate\Validation\Rule::in(array_keys(self::TYPES))],
            'purchase_no'   => 'required|string|max:50|unique:publisher_purchases,purchase_no',
            'purchase_date' => 'required|date',
            'due_date'      => 'nullable|date|after_or_equal:purchase_date',
            'vendor_name'   => 'required|string|max:255',
            'vendor_phone'  => 'nullable|string|max:50',
            'memo_no'       => 'nullable|string|max:100',
            'discount'      => 'nullable|numeric|min:0',
            'paid_amount'   => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'transaction_ref' => 'nullable|string|max:100',
            'notes'         => 'nullable|string|max:1000',
            'items'         => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer|exists:products,id',
            'items.*.title' => 'nullable|string|max:255',
            'items.*.quantity'   => 'required|integer|min:1|max:10000000',
            'items.*.cost_price' => 'required|numeric|min:0',
            'items.*.sale_price' => 'nullable|numeric|min:0',
            'items.*.category_id' => 'nullable|integer|exists:product_categories,id',
        ], [
            'vendor_name.required' => 'বিক্রেতার নাম লিখুন।',
            'items.required' => 'অন্তত একটি পণ্য দিন।',
        ]);

        foreach ($data['items'] as $i => $row) {
            if (empty($row['product_id']) && trim((string) ($row['title'] ?? '')) === '') {
                throw ValidationException::withMessages(["items.$i.title" => 'পণ্য বাছুন অথবা নাম লিখুন।']);
            }
        }

        $type = $data['type'];
        $subtotal = collect($data['items'])->sum(fn ($r) => (int) $r['quantity'] * (float) $r['cost_price']);
        $discount = round((float) ($data['discount'] ?? 0), 2);
        $paid = round((float) ($data['paid_amount'] ?? 0), 2);
        $grand = round($subtotal - $discount, 2);

        if ($discount > $subtotal + 0.004) {
            throw ValidationException::withMessages(['discount' => 'ছাড় উপমোটের চেয়ে বেশি।']);
        }
        if ($paid > 0 && ! $request->user()->hasPermission('purchases.pay')) {
            throw ValidationException::withMessages(['paid_amount' => 'টাকা দেওয়ার অনুমতি আপনার নেই। পরিশোধ ০ রেখে বিলটি রাখুন।']);
        }
        if ($paid > $grand + 0.004) {
            throw ValidationException::withMessages(['paid_amount' => 'পরিশোধ মোট টাকার চেয়ে বেশি।']);
        }

        $purchase = DB::transaction(function () use ($data, $type, $discount, $paid, $request) {
            $purchase = new PublisherPurchase();
            $purchase->purchase_no = $data['purchase_no'];
            $purchase->purchase_category = $type;
            $purchase->publisher_memo_no = $data['memo_no'] ?? null;
            $purchase->supplier_name = $data['vendor_name'];
            $purchase->vendor_name = $data['vendor_name'];
            $purchase->vendor_phone = $data['vendor_phone'] ?? null;
            $purchase->purchase_date = $data['purchase_date'];
            $purchase->due_date = $data['due_date'] ?? null;
            $purchase->payment_type = $paid <= 0 ? 'credit' : 'partial';
            $purchase->installment_count = 1;
            $purchase->discount_amount = $discount;
            $purchase->notes = $data['notes'] ?? null;
            $purchase->created_by = auth()->id();
            $purchase->save();

            foreach ($data['items'] as $row) {
                $qty = (int) $row['quantity'];
                $cost = round((float) $row['cost_price'], 2);
                $sale = isset($row['sale_price']) && $row['sale_price'] !== '' ? round((float) $row['sale_price'], 2) : null;

                $product = !empty($row['product_id']) ? Product::whereKey($row['product_id'])->lockForUpdate()->first() : null;

                // A typed name that already exists is the same product, not a new one.
                if (!$product && trim((string) ($row['title'] ?? '')) !== '') {
                    $product = Product::where('type', $type)
                        ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower(trim((string) $row['title']))])
                        ->lockForUpdate()->first();
                }

                if (!$product) {
                    $title = trim((string) $row['title']);
                    $slug = Str::slug($title) ?: 'item';
                    $base = $slug;
                    $n = 1;
                    while (Product::withTrashed()->where('slug', $slug)->exists()) {
                        $slug = $base . '-' . (++$n);
                    }
                    $product = Product::create([
                        'type'     => $type,
                        'category_id' => !empty($row['category_id']) ? (int) $row['category_id'] : null,
                        'title'    => $title,
                        'slug'     => $slug,
                        'sku'      => (Product::SKU_PREFIX[$type] ?? 'PRD') . '-' . strtoupper(Str::random(6)),
                        'price'    => $sale ?? $cost,
                        'stock'    => 0,
                        'stock_status' => 'in_stock',
                        'is_active' => true,
                    ]);
                }

                $had = (int) $product->stock;
                $product->stock = $had + $qty;
                $product->stock_status = 'in_stock';
                if ($sale !== null) {
                    $product->price = $sale;
                }
                $product->cost_price = $cost;
                $product->save();
                \App\Support\ProductStock::log($product->id, $had, (int) $product->stock, 'purchase_in', 'Purchase', $purchase->id, $purchase->purchase_no);

                $item = new PublisherPurchaseItem();
                $item->purchase_id = $purchase->id;
                $item->item_type = 'product';
                $item->item_name = $product->title;
                $item->book_title = $product->title;
                $item->unit = 'Pcs';
                $item->product_id = $product->id;
                $item->quantity = $qty;
                $item->mrp_price = $sale ?? 0;
                $item->unit_cost_price = $cost;
                $item->unit_sale_price = $sale ?? $cost;
                $item->subtotal = round($qty * $cost, 2);
                $item->save();
            }

            if ($paid > 0) {
                PublisherPayment::create([
                    'purchase_id'     => $purchase->id,
                    'publisher_id'    => null,
                    'vendor_name'     => $purchase->vendor_name,
                    'payment_no'      => PublisherPayment::nextPaymentNo(),
                    'payment_date'    => $purchase->purchase_date,
                    'amount'          => $paid,
                    'payment_method'  => $data['payment_method'] ?? 'cash',
                    'transaction_ref' => $data['transaction_ref'] ?? null,
                    'note'            => 'Advance',
                    'recorded_by'     => auth()->id(),
                ]);
            }

            $purchase->recalculate();
            $purchase->useAdvance();

            return $purchase;
        });

        return redirect()->route('admin.purchases.show', $purchase->id)->with('success', "ক্রয় বিল {$purchase->purchase_no} লেখা হয়েছে, স্টকে যোগ হয়েছে।");
    }
    private const STATES = ['' => 'সব মজুদ', 'low' => 'কম বা শেষ', 'out' => 'শেষ', 'have' => 'আছে', 'nocost' => 'কেনা দাম নেই', 'never' => 'কখনো কেনা লেখা হয়নি', 'twin' => 'একই নামে একাধিক'];

    private const SORTS = ['' => 'বিভাগ অনুযায়ী', 'least' => 'কম মজুদ আগে', 'most' => 'বেশি মজুদ আগে', 'value' => 'বেশি দামের মজুদ আগে', 'last' => 'সম্প্রতি কেনা আগে', 'title' => 'নাম অনুযায়ী'];

    /** Stock of the shop products: stationery, electronics, appliances and grocery. */
    public function stock(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $type = $this->type($request);
        if ($request->input('export') === 'csv') {
            return $this->stockCsv($request, $type);
        }

        return view('admin.purchases.item-stock', $this->stockData($request, $type) + ['types' => self::TYPES, 'type' => $type, 'withBuy' => false]);
    }

    /** The list alone (HTML fragment, refreshed by JS): on the stock page and in the purchase form. */
    public function stockList(Request $request): View
    {
        $type = $this->type($request);

        return view('admin.purchases.partials.item-stock-list', $this->stockData($request, $type) + ['types' => self::TYPES, 'type' => $type, 'withBuy' => $request->boolean('buy')]);
    }

    /** Merge duplicate products (same type, same pack) into one: stock is summed, purchase lines, reviews and links follow. */
    public function merge(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'keep_id' => 'required|integer|exists:products,id',
            'merge_ids' => 'required|array|min:1|max:50',
            'merge_ids.*' => 'integer|exists:products,id|different:keep_id',
        ]);

        [$keep, $n] = DB::transaction(function () use ($data) {
            $keep = Product::whereKey($data['keep_id'])->lockForUpdate()->firstOrFail();
            $others = Product::whereIn('id', $data['merge_ids'])->lockForUpdate()->get();

            if ($others->contains(fn ($p) => self::twinKey($p) !== self::twinKey($keep))) {
                throw ValidationException::withMessages(['merge_ids' => 'শুধু একই ধরন, নাম ও মাপের পণ্য এক করা যায়।']);
            }

            $had = (int) $keep->stock;
            foreach ($others as $other) {
                $keep->stock = (int) $keep->stock + max(0, (int) $other->stock);
                foreach (['category_id', 'brand', 'cost_price', 'cover_image', 'barcode', 'reorder_level'] as $k) {
                    $keep->$k = $keep->$k ?? $other->$k;
                }
                PublisherPurchaseItem::where('product_id', $other->id)->update(['product_id' => $keep->id]);
                foreach (['reviews', 'product_batches', 'product_slugs'] as $table) {
                    if (\App\Support\SchemaCache::has($table) && \App\Support\SchemaCache::hasColumn($table, 'product_id')) {
                        DB::table($table)->where('product_id', $other->id)->update(['product_id' => $keep->id]);
                    }
                }
                $gone = (int) $other->stock;
                Product::whereKey($other->id)->update(['stock' => 0]);     // its goods are on the kept one: restoring it must not count them twice
                \App\Support\ProductStock::log($other->id, $gone, 0, 'manual', null, null, "“{$keep->title}” (#{$keep->id}) পণ্যের সঙ্গে এক করা হয়েছে");
                $other->refresh()->delete();
                if (\App\Support\SchemaCache::has('product_slugs')) {       // the old address opens the kept product
                    DB::table('product_slugs')->updateOrInsert(['slug' => $other->slug], ['product_id' => $keep->id, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            if ($keep->stock > 0 && $keep->stock_status === 'out_of_stock') {
                $keep->stock_status = 'in_stock';
            }
            $keep->save();
            $keep->refreshRating();
            \App\Support\ProductStock::log($keep->id, $had, (int) $keep->stock, 'manual', null, null, 'একই পণ্য এক করা হয়েছে');

            return [$keep, $others->count()];
        });
        app(\App\Services\AdminAccessService::class)->log('product_merge', "“{$keep->title}”: আরও {$n}টি একই পণ্য (#" . implode(', #', $data['merge_ids']) . ') এক করা হয়েছে', Product::class, $keep->id);
        $msg = "“{$keep->title}” এক করা হয়েছে, এখন মজুদ " . \App\Support\Bn::num($keep->stock) . '।';

        return $request->wantsJson() ? response()->json(['message' => $msg]) : back()->with('success', $msg);
    }

    /** Two products with this in common are one thing entered twice. Another size, pack or colour is another product. */
    private static function twinKey(Product $p): string
    {
        $plain = fn ($v) => preg_replace('/[^\p{L}\p{M}\p{N}.]+/u', '', mb_strtolower((string) $v));

        return implode('|', [$p->type, $plain($p->title), $plain($p->variant_label), $p->unit, (float) $p->unit_amount]);
    }

    /** The name with its size, so that 5 kg and 25 kg of one rice are told apart. */
    private static function shown(Product $p): string
    {
        return trim($p->title . ' ' . implode(' ', array_filter([$p->variant_label, $p->pack_label])));
    }

    private function type(Request $request): ?string
    {
        return is_string($t = $request->input('type')) && isset(self::TYPES[$t]) ? $t : null;
    }

    private function stockFilters(Request $request): array
    {
        $text = fn (string $k) => is_scalar($v = $request->input($k)) ? trim((string) $v) : '';
        $cat = $text('category_id');

        return [
            'q' => mb_substr($text('q'), 0, 100), 'category_id' => $cat === 'none' ? 'none' : ((int) $cat ?: ''),
            'state' => isset(self::STATES[$text('state')]) ? $text('state') ?: ($request->boolean('low') ? 'low' : '') : '',
            'sort' => isset(self::SORTS[$text('sort')]) ? $text('sort') : '',
        ];
    }

    /** Products of the filters, with how many were bought and when last. */
    private function stockQuery(?string $type, array $f, $twins)
    {
        $bought = PublisherPurchaseItem::query()->join('publisher_purchases as b', 'b.id', '=', 'publisher_purchase_items.purchase_id')->whereNull('b.deleted_at')
            ->whereNotNull('publisher_purchase_items.product_id')
            ->select('publisher_purchase_items.product_id', DB::raw('SUM(publisher_purchase_items.quantity) as qty'), DB::raw('MAX(b.purchase_date) as last_at'))
            ->groupBy('publisher_purchase_items.product_id');

        $q = Product::query()->leftJoinSub($bought, 'pp', 'pp.product_id', '=', 'products.id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'products.category_id')
            ->whereIn('products.type', $type ? [$type] : array_keys(self::TYPES))
            ->when($f['q'] !== '', function ($q) use ($f) {
                foreach (array_filter(preg_split('/\s+/u', $f['q'])) as $word) {
                    $like = '%' . addcslashes($word, '\\%_') . '%';
                    $q->where(fn ($w) => $w->where('products.title', 'like', $like)->orWhere('products.sku', 'like', $like)->orWhere('products.brand', 'like', $like)
                        ->orWhere('products.barcode', 'like', $like)->orWhere('products.supplier', 'like', $like));
                }
            })
            ->when($f['category_id'] === 'none', fn ($q) => $q->whereNull('products.category_id'))
            ->when(is_int($f['category_id']), fn ($q) => $q->where('products.category_id', $f['category_id']))
            ->when($f['state'] === 'low', fn ($q) => $q->low())
            ->when($f['state'] === 'out', fn ($q) => $q->where('products.stock', '<=', 0))
            ->when($f['state'] === 'have', fn ($q) => $q->where('products.stock', '>', 0))
            ->when($f['state'] === 'nocost', fn ($q) => $q->where(fn ($w) => $w->whereNull('products.cost_price')->orWhere('products.cost_price', '<=', 0)))
            ->when($f['state'] === 'never', fn ($q) => $q->whereNull('pp.product_id'))
            ->when($f['state'] === 'twin', fn ($q) => $q->whereIn('products.id', $twins->flatten()->pluck('id')))
            ->with('category:id,name')
            ->select('products.*', DB::raw('COALESCE(pp.qty, 0) as purchased_qty'), 'pp.last_at');

        match ($f['sort']) {
            'least' => $q->orderBy('products.stock'),
            'most'  => $q->orderByDesc('products.stock'),
            'value' => $q->orderByRaw('products.stock * COALESCE(products.cost_price, 0) DESC'),
            'last'  => $q->orderByRaw('pp.last_at IS NULL')->orderByDesc('pp.last_at'),
            'title' => $q,
            default => $q->orderBy('products.type')->orderByRaw('pc.name is null')->orderBy('pc.name'),
        };

        return $q->orderBy('products.title')->orderBy('products.id');
    }

    private function stockData(Request $request, ?string $type): array
    {
        $f = $this->stockFilters($request);
        $base = Product::whereIn('type', $type ? [$type] : array_keys(self::TYPES));

        $dupes = (clone $base)->get(['id', 'type', 'title', 'sku', 'stock', 'price', 'category_id', 'unit', 'unit_amount', 'variant_label'])
            ->groupBy(fn ($p) => self::twinKey($p))->filter(fn ($g) => $g->count() > 1)->values();
        if ($dupes->isNotEmpty()) {
            $used = PublisherPurchaseItem::whereIn('product_id', $dupes->flatten()->pluck('id'))->select('product_id', DB::raw('COUNT(*) as n'))->groupBy('product_id')->pluck('n', 'product_id');
            $dupes = $dupes->map(fn ($g) => $g->sortByDesc(fn ($p) => [(int) ($used[$p->id] ?? 0), (int) $p->stock, -$p->id])->values()
                ->each(fn ($p) => $p->used = (int) ($used[$p->id] ?? 0)));
        }

        $query = $this->stockQuery($type, $f, $dupes);
        $count = (clone $query)->reorder()->toBase()->getCountForPagination();
        $per = $request->boolean('all') ? max(1, $count) : 50;
        $page = min(max(1, (int) ceil($count / $per)), max(1, is_scalar($p = $request->input('page')) ? (int) $p : 1));
        $products = $query->paginate($per, ['*'], 'page', $page, $count)->withQueryString();

        $money = 'CASE WHEN stock > 0 THEN stock ELSE 0 END';
        $k = (clone $base)->toBase()->selectRaw("COUNT(*) AS items, COALESCE(SUM({$money}), 0) AS units, COALESCE(SUM(({$money}) * COALESCE(cost_price, 0)), 0) AS cost,
            COALESCE(SUM(({$money}) * price), 0) AS sale, COALESCE(SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END), 0) AS gone, COALESCE(SUM(CASE WHEN stock > 0 AND COALESCE(cost_price, 0) <= 0 THEN 1 ELSE 0 END), 0) AS nocost")->first();
        $kpis = ['items' => (int) $k->items, 'units' => (int) $k->units, 'cost' => (float) $k->cost, 'sale' => (float) $k->sale, 'out' => (int) $k->gone, 'nocost' => (int) $k->nocost, 'low' => (clone $base)->low()->count()];

        // counts of each category, whatever the other filters say
        $counts = (clone $base)->toBase()->selectRaw('type, category_id, COUNT(*) as items, SUM(CASE WHEN stock > 0 THEN stock ELSE 0 END) as units')->groupBy('type', 'category_id')->get()->keyBy(fn ($r) => $r->type . '|' . ($r->category_id ?? 'none'));
        $cats = ProductCategory::whereIn('type', $type ? [$type] : array_keys(self::TYPES))->orderBy('name')->get(['id', 'name', 'type'])->groupBy('type');

        return ['products' => $products, 'kpis' => $kpis, 'counts' => $counts, 'cats' => $cats, 'dupes' => $dupes, 'sf' => $f, 'stockStates' => self::STATES, 'stockSorts' => self::SORTS];
    }

    private function stockCsv(Request $request, ?string $type): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $f = $this->stockFilters($request);
        $twins = $f['state'] === 'twin' ? $this->stockData($request, $type)['dupes'] : collect();
        $rows = $this->stockQuery($type, $f, $twins)->get()->map(fn ($p) => [$p->title . ($p->variant_label ? " ({$p->variant_label})" : ''), $p->pack_label, self::TYPES[$p->type] ?? $p->type, $p->category?->name, $p->brand, $p->sku, $p->barcode,
            (int) $p->stock, (int) $p->purchased_qty, $p->cost_price !== null ? \App\Support\Csv::n($p->cost_price) : '', \App\Support\Csv::n($p->price), \App\Support\Csv::n(max(0, $p->stock) * (float) $p->cost_price), substr((string) $p->last_at, 0, 10)]);

        return \App\Support\Csv::download('product-stock' . ($type ? '-' . $type : ''), ['পণ্য', 'প্যাক', 'ধরন', 'বিভাগ', 'ব্র্যান্ড', 'SKU', 'বারকোড', 'মজুদ', 'মোট কেনা', 'কেনা দাম', 'বিক্রির দাম', 'মজুদের মূল্য', 'শেষ কেনা'], $rows);
    }

    private function nextNumber(string $type): string
    {
        $base = self::PREFIX[$type] . date('Ymd') . '-';
        $last = PublisherPurchase::where('purchase_no', 'like', $base . '%')->pluck('purchase_no')
            ->map(fn ($n) => (int) substr($n, strlen($base)))->max() ?? 0;

        do {
            $candidate = $base . str_pad((string) (++$last), 3, '0', STR_PAD_LEFT);
        } while (PublisherPurchase::where('purchase_no', $candidate)->exists());

        return $candidate;
    }
}
