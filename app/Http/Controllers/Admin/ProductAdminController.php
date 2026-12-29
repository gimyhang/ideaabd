<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\ImageOptimizerService;
use App\Support\ProductStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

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
    public function type(Request $request, string $type): View
    {
        abort_unless(array_key_exists($type, Product::TYPES), 404);
        Product::ensureStarterCategories($type);

        $query = Product::with('category')->where('type', $type)->orderBy('sort_order')->orderByDesc('id');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->input('category_id'));
        }
        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('model', 'like', "%{$q}%")
                    ->orWhere('brand', 'like', "%{$q}%");
            });
        }
        if ($request->input('stock') === 'low') {
            $query->low();
        } elseif ($request->input('stock') === 'expiring') {
            $query->expiring();
        }
        if ($request->input('status') === 'trash') {
            $query->onlyTrashed();
        }
        if ($request->input('status') === 'active') {
            $query->where('is_active', true);
        } elseif ($request->input('status') === 'inactive') {
            $query->where('is_active', false);
        }

        $products = $query->paginate(24)->withQueryString();

        $categories = ProductCategory::withCount('products')->where('type', $type)->orderBy('sort_order')->get();

        $counts = [
            'total'    => Product::where('type', $type)->count(),
            'active'   => Product::where('type', $type)->where('is_active', true)->count(),
            'low_stock'=> Product::where('type', $type)->low()->count(),
            'expiring' => Product::where('type', $type)->expiring()->count(),
            'trash' => Product::onlyTrashed()->where('type', $type)->count(),
            'categories' => $categories->count(),
        ];

        return view('admin.products.index', compact('products', 'categories', 'counts', 'type'));
    }
    /**
     * Show form for creating a new product.
     */
    public function create(Request $request): View
    {
        $selectedType = $request->query('type', 'electronics');
        if (!array_key_exists($selectedType, Product::TYPES)) {
            $selectedType = 'electronics';
        }

        Product::ensureStarterCategories($selectedType);
        $categories = ProductCategory::where('type', $selectedType)->orderBy('sort_order')->get();
        $allCategories = ProductCategory::where('type', $selectedType)->orderBy('sort_order')->get();

        return view('admin.products.form', [
            'product' => new Product(['type' => $selectedType, 'stock_status' => 'in_stock', 'is_active' => true]),
            'isEdit' => false,
            'selectedType' => $selectedType,
            'categories' => $categories,
            'allCategories' => $allCategories,
        ]);
    }

    /**
     * Store a newly created product in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $product = $this->save($request, new Product());

        return redirect()->route('admin.products.' . $product->type)->with('success', 'পণ্যটি যুক্ত করা হয়েছে।');
    }

    /** One set of rules for a new product and for an edit. */
    private function save(Request $request, Product $product): Product
    {
        foreach (['discount_price', 'category_id', 'slug', 'sku', 'weight_grams', 'expires_on', 'reorder_level'] as $field) {
            if ((string) $request->input($field) === '') {
                $request->merge([$field => null]);
            }
        }
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'title' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($product->id)],
            'category_id' => 'nullable|exists:product_categories,id',
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product->id)],
            'brand' => 'nullable|string|max:150',
            'model' => 'nullable|string|max:150',
            'summary' => 'nullable|string|max:1000',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0|lt:price',
            'stock' => 'required|integer|min:0',
            'stock_status' => 'required|in:in_stock,out_of_stock,pre_order',
            'warranty' => 'nullable|string|max:150',
            'badge' => 'nullable|string|max:50',
            'is_featured' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
            'cover_image_file' => 'nullable|image|max:3072',
            'cover_image_url' => 'nullable|string|max:1000',
            'gallery_files' => 'nullable|array|max:8',
            'gallery_files.*' => 'image|max:3072',
            'gallery_keep' => 'nullable|array',
            'gallery_keep.*' => 'string|max:1000',
            'spec_keys' => 'nullable|array',
            'spec_vals' => 'nullable|array',
            'weight_grams' => 'nullable|integer|min:0|max:1000000',
            'expires_on' => 'nullable|date',
            'reorder_level' => 'nullable|integer|min:0|max:100000',
            'variant_group' => 'nullable|string|max:60',
            'variant_label' => 'nullable|required_with:variant_group|string|max:60',
        ], ['variant_label.required_with' => 'ধরনের নাম দিলে এই পণ্যটি কোন ধরন (যেমন ৫০০ গ্রাম), সেটিও লিখুন।']);

        $picture = fn ($source) => ImageOptimizerService::convertAndStoreSquareProductImage($source, 'products', 'public', 82, 800);
        $cover = $product->cover_image;
        if ($request->hasFile('cover_image_file')) {
            $cover = $picture($request->file('cover_image_file'));
        } elseif (! empty($data['cover_image_url']) && $data['cover_image_url'] !== $cover) {
            $cover = $picture($data['cover_image_url']);
        }

        // only pictures this product already has can be kept; nothing else is taken from the form
        $gallery = array_values(array_intersect((array) $product->gallery_images, $data['gallery_keep'] ?? []));
        if (! $request->has('gallery_shown')) {
            $gallery = array_values((array) $product->gallery_images);
        }
        foreach ($request->file('gallery_files', []) as $file) {
            if (count($gallery) < 8) {
                $gallery[] = $picture($file);
            }
        }

        $specs = Product::collectSpecs($data['type'], $request);
        foreach ($data['spec_keys'] ?? [] as $i => $key) {
            [$k, $v] = [trim((string) $key), trim((string) ($data['spec_vals'][$i] ?? ''))];
            if ($k !== '' && $v !== '') {
                $specs[$k] = $v;
            }
        }

        $text = fn (string $field) => trim((string) ($data[$field] ?? '')) ?: null;
        $before = $product->exists ? (int) $product->stock : 0;
        $status = $data['stock_status'];
        if ($status === 'in_stock' && (int) $data['stock'] === 0) {
            $status = 'out_of_stock';
        } elseif ($status === 'out_of_stock' && $product->exists && $before === 0 && (int) $data['stock'] > 0 && $product->stock_status === 'out_of_stock') {
            $status = 'in_stock';                                        // new goods were counted in; the old "out" no longer holds
        }

        $product->fill([
            'type' => $data['type'],
            'category_id' => $data['category_id'] ?? null,
            'title' => $data['title'],
            'slug' => $this->freeSlug(Str::slug((string) ($data['slug'] ?? '')) ?: ($product->slug ?: Str::slug($data['title'])), $product->id),
            'sku' => $text('sku') ?: ($product->sku ?: Product::skuPrefix($data['type']) . '-' . date('ym') . '-' . strtoupper(Str::random(5))),
            'brand' => $text('brand'), 'model' => $text('model'), 'summary' => $text('summary'), 'description' => $text('description'),
            'specifications' => $specs,
            'price' => (float) $data['price'],
            'discount_price' => ! empty($data['discount_price']) ? (float) $data['discount_price'] : null,
            'stock' => (int) $data['stock'], 'stock_status' => $status,
            'cover_image' => $cover, 'gallery_images' => $gallery,
            'warranty' => $text('warranty'), 'badge' => $text('badge'),
            'is_featured' => ! empty($data['is_featured']),
            'is_active' => $product->exists ? ! empty($data['is_active']) : (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'weight_grams' => $data['weight_grams'] ?? null, 'expires_on' => $data['expires_on'] ?? null, 'reorder_level' => $data['reorder_level'] ?? null,
            'variant_group' => $text('variant_group'), 'variant_label' => $text('variant_label'),
        ])->save();
        ProductStock::log($product->id, $before, (int) $product->stock, 'manual', null, null, $product->wasRecentlyCreated ? 'প্রথম স্টক' : 'ফর্ম থেকে বদল');

        return $product;
    }

    private function freeSlug(string $base, ?int $except = null): string
    {
        $base = $base ?: 'product-' . time();
        $slug = $base;
        for ($n = 2; Product::withTrashed()->where('slug', $slug)->when($except, fn ($q) => $q->where('id', '!=', $except))->exists(); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }

    /**
     * Show form for editing product.
     */
    public function edit(int $id): View
    {
        $product = Product::findOrFail($id);
        $selectedType = $product->type;
        $categories = ProductCategory::where('type', $selectedType)->orderBy('sort_order')->get();
        $allCategories = ProductCategory::where('type', $selectedType)->orderBy('sort_order')->get();

        return view('admin.products.form', [
            'product' => $product,
            'isEdit' => true,
            'selectedType' => $selectedType,
            'categories' => $categories,
            'allCategories' => $allCategories,
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $product = $this->save($request, Product::findOrFail($id));

        return redirect()->route('admin.products.' . $product->type)->with('success', 'পণ্যটি হালনাগাদ হয়েছে।');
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
        $product = Product::onlyTrashed()->findOrFail($id);
        \Illuminate\Support\Facades\DB::transaction(function () use ($product) {
            \Illuminate\Support\Facades\DB::table('product_wishlists')->where('product_id', $product->id)->delete();
            \Illuminate\Support\Facades\DB::table('product_stock_logs')->where('product_id', $product->id)->delete();
            $product->forceDelete();
        });

        return back()->with('success', 'পণ্যটি চিরতরে মুছে ফেলা হয়েছে।');
    }

    /** The same change for every ticked product. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer',
            'action' => 'required|in:show,hide,feature,unfeature,category,price,offer,offer_off,stock,delete,restore',
            'value' => 'nullable|required_if:action,price,offer,stock,category|numeric',
        ], ['ids.required' => 'আগে পণ্য বেছে নিন।', 'value.required_if' => 'ঘরে সংখ্যাটি লিখুন।']);
        $action = $data['action'];
        $value = (float) ($data['value'] ?? 0);
        abort_if(in_array($action, ['delete', 'restore'], true) && ! $request->user()->hasPermission('catalog.delete'), 403);

        $items = Product::when($action === 'restore', fn ($q) => $q->onlyTrashed())->whereIn('id', $data['ids'])->get();
        if ($action === 'category') {
            $request->validate(['value' => 'exists:product_categories,id']);
        }
        if (($action === 'price' && ($value < -90 || $value > 500)) || ($action === 'offer' && ($value <= 0 || $value > 90)) || ($action === 'stock' && $value < 0)) {
            return back()->with('error', 'সংখ্যাটি ঠিক নয়। দাম −৯০% থেকে ৫০০%, ছাড় ১ থেকে ৯০%, স্টক শূন্য বা বেশি।');
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($items, $action, $value) {
            foreach ($items as $p) {
                match ($action) {
                    'show', 'hide' => $p->update(['is_active' => $action === 'show']),
                    'feature', 'unfeature' => $p->update(['is_featured' => $action === 'feature']),
                    'category' => $p->update(['category_id' => (int) $value]),
                    'price' => $p->update(['price' => round($p->price * (1 + $value / 100)), 'discount_price' => $p->discount_price ? round($p->discount_price * (1 + $value / 100)) : null]),
                    'offer' => $p->update(['discount_price' => max(1, round($p->price * (1 - $value / 100)))]),
                    'offer_off' => $p->update(['discount_price' => null]),
                    'stock' => ProductStock::move($p->id, (int) $value - (int) $p->stock, 'manual', null, null, 'একসঙ্গে বদল'),
                    'delete' => $p->delete(),
                    'restore' => $p->restore(),
                };
            }
        });

        return back()->with('success', \App\Support\Bn::num($items->count()) . 'টি পণ্যে বদল করা হয়েছে।');
    }

    /** Every movement of one product's stock. */
    public function stock(int $id): View
    {
        $product = Product::withTrashed()->findOrFail($id);
        $logs = \Illuminate\Support\Facades\DB::table('product_stock_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.product_id', $id)->orderByDesc('l.id')->select('l.*', 'u.name as user_name')->paginate(50);

        return view('admin.products.stock', compact('product', 'logs'));
    }

    /** Count goods in or out by hand. */
    public function moveStock(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['change' => 'required|integer|not_in:0|between:-100000,100000', 'note' => 'required|string|max:200']);
        $done = \Illuminate\Support\Facades\DB::transaction(fn () => ProductStock::move(Product::findOrFail($id)->id, (int) $data['change'], 'manual', null, null, $data['note']));

        return back()->with($done === 0 ? 'error' : 'success', $done === 0 ? 'স্টকে কমানোর মতো কিছু নেই।' : 'স্টক ' . \App\Support\Bn::num(abs($done)) . 'টি ' . ($done > 0 ? 'বেড়েছে।' : 'কমেছে।'));
    }

    private const SHEET = ['id', 'sku', 'type', 'category', 'title', 'brand', 'model', 'price', 'discount_price', 'stock', 'reorder_level', 'weight_grams', 'expires_on', 'variant_group', 'variant_label', 'is_active', 'summary'];

    /** The whole list as a sheet; change it in Excel and send it back through import(). */
    public function export(Request $request)
    {
        $type = (string) $request->query('type');

        return response()->streamDownload(function () use ($type) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::SHEET);
            Product::with('category')->when(isset(Product::TYPES[$type]), fn ($q) => $q->where('type', $type))->orderBy('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $p) {
                    $row = array_map(fn ($c) => match ($c) {
                        'category' => $p->category?->name, 'expires_on' => $p->expires_on?->toDateString(), 'is_active' => $p->is_active ? 1 : 0, default => $p->{$c},
                    }, self::SHEET);
                    // a cell that starts like a formula must stay text when the sheet is opened
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+@\t\r-]/', $v) && ! is_numeric($v) ? "'" . $v : $v, $row));
                }
            });
            fclose($out);
        }, 'products' . ($type ? '-' . $type : '') . '-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Rows with an id or SKU we know change that product (empty cells are left alone); the rest become new products. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['sheet' => 'required|file|max:5120|mimes:csv,txt'], ['sheet.mimes' => 'CSV ফাইল দিন (Excel থেকে “CSV UTF-8” নামে সেভ করুন)।']);
        $in = fopen($request->file('sheet')->getRealPath(), 'r');
        $head = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($in) ?: []);
        if (! in_array('title', $head, true) || ! in_array('price', $head, true)) {
            return back()->with('error', 'প্রথম সারিতে অন্তত title ও price নামের ঘর থাকতে হবে। আগে “CSV নামান” থেকে নমুনা নিন।');
        }
        [$new, $changed, $bad, $line] = [0, 0, [], 1];
        while (($cells = fgetcsv($in)) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0 || $line > 5001) {
                continue;
            }
            $r = array_map(fn ($v) => preg_replace("/^'(?=[=+@-])/", '', trim((string) $v)), array_combine($head, array_pad(array_slice($cells, 0, count($head)), count($head), '')));
            $r = array_filter(array_intersect_key($r, array_flip(self::SHEET)), fn ($v) => $v !== '');
            $p = isset($r['id']) ? Product::find((int) $r['id']) : null;
            $p ??= isset($r['sku']) ? Product::where('sku', $r['sku'])->first() : null;
            $check = validator($r, [
                'title' => ($p ? 'nullable' : 'required') . '|string|max:255', 'price' => ($p ? 'nullable' : 'required') . '|numeric|min:0',
                'type' => [$p ? 'nullable' : 'required', Rule::in(array_keys(Product::TYPES))], 'discount_price' => 'nullable|numeric|min:0',
                'stock' => 'nullable|integer|min:0', 'reorder_level' => 'nullable|integer|min:0', 'weight_grams' => 'nullable|integer|min:0',
                'expires_on' => 'nullable|date', 'is_active' => 'nullable|in:0,1', 'sku' => 'nullable|string|max:100', 'brand' => 'nullable|string|max:150',
                'model' => 'nullable|string|max:150', 'summary' => 'nullable|string|max:1000', 'variant_group' => 'nullable|string|max:60', 'variant_label' => 'nullable|string|max:60',
            ]);
            $skuTaken = isset($r['sku']) && Product::withTrashed()->where('sku', $r['sku'])->when($p, fn ($q) => $q->where('id', '!=', $p->id))->exists();
            if ($check->fails() || $skuTaken) {
                $bad[] = 'সারি ' . \App\Support\Bn::num($line) . ': ' . ($skuTaken ? 'এই SKU অন্য পণ্যে আছে' : $check->errors()->first());
                continue;
            }
            $type = $r['type'] ?? $p?->type;
            $fields = array_diff_key($r, array_flip(['id', 'category', 'stock']));
            if (isset($r['category'])) {
                $fields['category_id'] = ProductCategory::where('type', $type)->where('name', $r['category'])->value('id')
                    // files made before the names were in Bangla say "Pen", "Smart Home"
                    ?? ProductCategory::where('type', $type)->where('slug', $type . '-' . Str::slug($r['category']))->value('id');
            }
            \Illuminate\Support\Facades\DB::transaction(function () use (&$p, $fields, $r, &$new, &$changed) {
                if ($p) {
                    $p->update($fields);
                    $changed++;
                } else {
                    $p = Product::create($fields + ['slug' => $this->freeSlug(Str::slug($r['title'])), 'stock' => 0, 'stock_status' => 'out_of_stock']);
                    $new++;
                }
                if (isset($r['stock'])) {
                    ProductStock::move($p->id, (int) $r['stock'] - (int) $p->stock, 'manual', null, null, 'CSV থেকে');
                }
            });
        }
        fclose($in);
        $say = \App\Support\Bn::num($new) . 'টি নতুন, ' . \App\Support\Bn::num($changed) . 'টি হালনাগাদ।';

        return back()->with($bad ? 'warning' : 'success', $say . ($bad ? ' ' . \App\Support\Bn::num(count($bad)) . 'টি সারি বাদ গেছে — ' . implode('; ', array_slice($bad, 0, 5)) : ''));
    }

    /**
     * Toggle product active status.
     */
    public function toggleStatus(int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);
        $product->is_active = !$product->is_active;
        $product->save();

        $statusText = $product->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়';
        return back()->with('success', "পণ্যটি {$statusText} করা হয়েছে।");
    }

    /**
     * Store new category.
     */
    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'type' => ['required', \Illuminate\Validation\Rule::in(array_keys(Product::TYPES))],
            'slug' => 'nullable|string|max:150|unique:product_categories,slug',
            'description' => 'nullable|string|max:500',
            'icon' => 'nullable|string|max:100',
            'sort_order' => 'nullable|integer',
        ]);

        ProductCategory::create([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'slug' => !empty($validated['slug']) ? Str::slug($validated['slug']) : Str::slug($validated['name']),
            'description' => $validated['description'] ?? null,
            'icon' => $validated['icon'] ?? 'fas fa-tag',
            'sort_order' => (int)($validated['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        return back()->with('success', 'নতুন ক্যাটাগরি সফলভাবে যুক্ত হয়েছে!');
    }

    /**
     * Update category.
     */
    public function updateCategory(Request $request, int $id): RedirectResponse
    {
        $category = ProductCategory::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'type' => ['required', \Illuminate\Validation\Rule::in(array_keys(Product::TYPES))],
            'slug' => 'nullable|string|max:150|unique:product_categories,slug,' . $category->id,
            'description' => 'nullable|string|max:500',
            'icon' => 'nullable|string|max:100',
            'sort_order' => 'nullable|integer',
        ]);

        $category->update([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'slug' => !empty($validated['slug']) ? Str::slug($validated['slug']) : $category->slug,
            'description' => $validated['description'] ?? null,
            'icon' => $validated['icon'] ?? $category->icon,
            'sort_order' => (int)($validated['sort_order'] ?? 0),
        ]);

        return back()->with('success', 'ক্যাটাগরি আপডেট করা হয়েছে!');
    }

    /**
     * Delete category.
     */
    public function destroyCategory(int $id): RedirectResponse
    {
        $category = ProductCategory::findOrFail($id);
        $category->delete();

        return back()->with('success', 'ক্যাটাগরি সফলভাবে মুছে ফেলা হয়েছে।');
    }
}
