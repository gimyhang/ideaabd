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
use App\Support\ProductSheet;
use App\Support\ProductStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Work on many products at once, the Excel sheet, labels, stock and categories. */
class ProductToolsController extends Controller
{
    public const ACTIONS = [
        'show' => 'দোকানে দেখানো', 'hide' => 'লুকানো', 'feature' => 'বিশেষ পণ্য করা', 'unfeature' => 'বিশেষ থেকে নামানো', 'category' => 'ক্যাটাগরি বদল', 'price' => 'দাম বদল', 'offer' => 'ছাড় দেওয়া',
        'offer_off' => 'ছাড় তুলে নেওয়া', 'stock' => 'স্টক বসানো', 'badge' => 'ব্যাজ বসানো', 'brand' => 'ব্র্যান্ড বসানো', 'expiry' => 'মেয়াদ বসানো', 'reorder' => 'সতর্কসীমা বসানো', 'delete' => 'ট্র্যাশে রাখা', 'restore' => 'ফিরিয়ে আনা',
    ];

    /** Shown before they are done: a slip here changes the whole shop. */
    private const LOOK_FIRST = ['price', 'offer', 'offer_off', 'stock', 'expiry', 'delete'];

    /** The same change for every ticked product, or for everything the filters show. */
    public function bulk(Request $request): RedirectResponse|View
    {
        $data = $request->validate([
            'ids' => 'nullable|required_without:all|array|max:5000', 'ids.*' => 'integer', 'all' => 'nullable|boolean', 'type' => ['nullable', 'required_with:all', Rule::in(array_keys(Product::TYPES))], 'f' => 'nullable|array',
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))], 'value' => 'nullable|max:150', 'until' => 'nullable|string|max:20', 'preview' => 'nullable|boolean',
        ], ['ids.required_without' => 'আগে পণ্য বেছে নিন।', 'ids.max' => 'একবারে ৫,০০০টির বেশি নয়।']);
        $action = $data['action'];
        $value = trim(is_scalar($data['value'] ?? '') ? (string) ($data['value'] ?? '') : '');
        abort_if(in_array($action, ['delete', 'restore'], true) && ! $request->user()->hasPermission('catalog.delete'), 403);
        [$value, $error] = $this->bulkValue($action, $value);
        $until = trim((string) ($data['until'] ?? '')) !== '' ? ProductForm::date((string) $data['until']) : null;
        if (! $error && ! empty($data['until']) && (! $until || $until < now()->toDateString())) {
            $error = 'ছাড় শেষের তারিখ আজ বা তার পরের দিন হবে।';
        }
        if ($error) {
            return $this->done($request, 'error', $error);
        }

        $items = $this->picked($data)->when($action === 'restore', fn ($q) => $q->onlyTrashed())->orderBy('products.id')->get();
        if ($items->isEmpty()) {
            return $this->done($request, 'error', 'বাছা পণ্যগুলো আর নেই। আবার বেছে নিন।');
        }
        $category = $action === 'category' && $value ? ProductCategory::find((int) $value) : null;
        if ($action === 'category' && $value && (! $category || $items->contains(fn ($p) => $p->type !== $category->type))) {
            return $this->done($request, 'error', 'ক্যাটাগরিটি এই ধরনের পণ্যের নয়। তালিকা থেকে বাছুন।');
        }

        [$plan, $skipped] = [[], []];
        foreach ($items as $p) {
            $set = $this->change($p, $action, $value, $until);
            is_string($set) ? $skipped[] = "{$p->title}: {$set}" : $plan[] = [$p, $set];
        }
        if (! empty($data['preview']) && in_array($action, self::LOOK_FIRST, true)) {
            return view('admin.products.bulk', ['plan' => $plan, 'skipped' => $skipped, 'action' => $action, 'value' => $value, 'until' => $until, 'back' => url()->previous(), 'type' => $items->first()->type]);
        }
        if (! $plan) {
            return $this->done($request, 'error', 'কোনো পণ্যে বদল করা যায়নি। ' . implode(' ', array_slice($skipped, 0, 3)));
        }
        $batch = ProductLog::together(function () use ($plan, $action, $value) {
            foreach ($plan as [$p, $set]) {
                match ($action) {
                    'stock' => ProductLog::stock($p, (int) $value, 'একসঙ্গে বদল'),
                    'delete' => $p->delete(), 'restore' => $p->restore(),
                    default => $p->update($set),
                };
            }
        });
        $say = Bn::num(count($plan)) . 'টি পণ্যে ' . self::ACTIONS[$action] . ' হয়েছে।' . ($skipped ? ' ' . Bn::num(count($skipped)) . 'টি বাদ গেছে: ' . implode(' ', array_slice($skipped, 0, 3)) : '');

        return $this->done($request, $skipped ? 'warning' : 'success', $say)->with('undo', $batch)->with('pr_clear', true);
    }

    private function picked(array $data)
    {
        return ! empty($data['all']) ? ProductFilters::query($data['type'], ProductFilters::read($data['f'] ?? []))->limit(5000) : Product::query()->whereIn('products.id', $data['ids'] ?? []);
    }

    /** Back to the list the work began on; only a page of ours is followed. */
    private function done(Request $request, string $tone, string $say): RedirectResponse
    {
        $to = is_string($request->input('back')) ? $request->input('back') : '';

        return (str_starts_with($to, url('/admin/products')) ? redirect($to) : back())->with($tone, $say);
    }

    /** @return array{0:mixed,1:?string} the value to use, or what is wrong with it */
    private function bulkValue(string $action, string $v): array
    {
        $n = str_replace([',', '%', ' '], '', strtr(Bn::latin($v), ['−' => '-']));

        return match ($action) {
            'price' => is_numeric($n) && $n >= -90 && $n <= 500 && $n != 0 ? [(float) $n, null] : [0, 'দাম −৯০% থেকে ৫০০%-এর মধ্যে বদলানো যায়।'],
            'offer' => is_numeric($n) && $n >= 1 && $n <= 90 ? [(float) $n, null] : [0, 'ছাড় ১ থেকে ৯০%-এর মধ্যে দিন।'],
            'stock' => ctype_digit($n) && $n <= 1000000 ? [(int) $n, null] : [0, 'স্টক পুরো সংখ্যায় লিখুন, শূন্য বা বেশি।'],
            'reorder' => $v === '' || (ctype_digit($n) && $n <= 100000) ? [$v === '' ? null : (int) $n, null] : [0, 'সতর্কসীমা পুরো সংখ্যায় লিখুন।'],
            'expiry' => $v === '' ? [null, null] : (($d = ProductForm::date($v)) && $d >= '2000-01-01' && $d < now()->addYears(10)->toDateString() ? [$d, null] : [null, 'মেয়াদের তারিখ দিন/মাস/বছর হিসেবে লিখুন।']),
            'badge' => mb_strlen($v) <= 50 ? [$v ?: null, null] : [null, 'ব্যাজ ৫০ অক্ষরের মধ্যে লিখুন।'],
            'category' => $v === '' || ctype_digit($v) ? [$v === '' ? null : (int) $v, null] : [null, 'তালিকা থেকে ক্যাটাগরি বাছুন।'],
            default => [$v ?: null, null],
        };
    }

    /** What one product gets, or why it is left out. */
    private function change(Product $p, string $action, mixed $value, ?string $until): array|string
    {
        // whole taka stay whole; a price that had paisa, or a small one, keeps them
        $round = fn (float $from, float $to) => fmod($from, 1.0) == 0.0 && $from >= 50 ? round($to) : round($to, 2);
        if ($action === 'price') {
            $price = $round((float) $p->price, $p->price * (1 + $value / 100));
            $off = $p->discount_price ? $round((float) $p->discount_price, $p->discount_price * (1 + $value / 100)) : null;

            return $price <= 0 || $price > 9999999 ? 'দাম ঠিক থাকে না' : ['price' => $price, 'discount_price' => $off && $off < $price ? $off : null];
        }
        if ($action === 'offer') {
            $off = $round((float) $p->price, $p->price * (1 - $value / 100));

            return $off <= 0 || $off >= $p->price ? 'এই দামে ছাড় হয় না' : ['discount_price' => $off, 'offer_from' => null, 'offer_until' => $until];
        }

        return match ($action) {
            'show' => (float) $p->price <= 0 ? 'দাম বসানো হয়নি' : ['is_active' => true, 'is_draft' => false],
            'hide' => ['is_active' => false], 'feature' => ['is_featured' => true], 'unfeature' => ['is_featured' => false],
            'offer_off' => ! $p->discount_price ? 'ছাড় নেই' : ['discount_price' => null, 'offer_from' => null, 'offer_until' => null],
            'category' => ['category_id' => $value], 'badge' => ['badge' => $value], 'brand' => ['brand' => Product::cleanBrand($value, $p->type)],
            'expiry' => ['expires_on' => $value], 'reorder' => ['reorder_level' => $value], default => [],
        };
    }

    public function undo(Request $request): RedirectResponse
    {
        $batch = (string) $request->validate(['batch' => 'required|string|alpha_num|max:24'])['batch'];
        abort_if(DB::table('product_logs')->where('batch', $batch)->whereIn('action', ['delete', 'restore', 'create'])->exists() && ! $request->user()->hasPermission('catalog.delete'), 403);
        $n = ProductLog::undo($batch);

        return $this->done($request, $n ? 'success' : 'error', $n ? Bn::num($n) . 'টি বদল আগের অবস্থায় ফেরানো হয়েছে। এর মধ্যে কেউ হাতে যা বদলেছেন, তা রাখা হয়েছে।' : 'এই বদলটি আগেই ফেরানো হয়েছে।');
    }

    /** Dragged into a new order: the products on the page change places with each other, the rest stay. */
    public function order(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(Product::TYPES))], 'ids' => 'required|array|min:2|max:200', 'ids.*' => 'integer|distinct']);
        $n = DB::transaction(function () use ($data) {
            $all = Product::where('type', $data['type'])->orderBy('sort_order')->orderByDesc('id')->lockForUpdate()->pluck('sort_order', 'id');
            $keys = $all->keys()->all();
            $ids = array_values(array_intersect(array_map(intval(...), $data['ids']), $keys));
            foreach (array_values(array_keys(array_intersect($keys, $ids))) as $i => $place) {
                $keys[$place] = $ids[$i];
            }
            $n = 0;
            foreach ($keys as $i => $id) {
                if ((int) $all[$id] !== $i + 1) {
                    Product::whereKey($id)->update(['sort_order' => $i + 1]);
                    $n++;
                }
            }

            return $n;
        });

        return response()->json(['ok' => true, 'message' => $n ? 'ক্রম সেভ হয়েছে। দোকানেও এভাবেই সাজানো থাকবে।' : 'ক্রম আগের মতোই আছে।']);
    }

    /** The list as it is filtered now (or only the ticked ones) as a sheet; change it in Excel and send it back through import(). */
    public function export(Request $request)
    {
        $type = is_string($request->query('type')) && isset(Product::TYPES[$request->query('type')]) ? $request->query('type') : null;
        $ids = is_string($request->query('ids')) ? array_slice(array_filter(explode(',', $request->query('ids')), ctype_digit(...)), 0, 5000) : [];
        $query = $ids ? Product::whereIn('products.id', $ids) : ($type ? ProductFilters::query($type, ProductFilters::read($request->query())) : Product::query());
        $cost = $request->user()->hasPermission('purchases.manage');

        return response()->streamDownload(function () use ($query, $cost) {
            ProductSheet::write($out = fopen('php://output', 'w'), $query, $cost);
            fclose($out);
        }, 'products' . ($type ? '-' . $type : '') . '-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Rows with an id or SKU we know change that product (empty cells are left alone); the rest become new products. */
    public function import(Request $request): RedirectResponse|View
    {
        $request->validate(['sheet' => 'nullable|required_without:key|file|max:5120|mimes:csv,txt', 'key' => 'nullable|string|alpha_num|max:40'], ['sheet.required_without' => 'আগে ফাইল বাছুন।', 'sheet.mimes' => 'CSV ফাইল দিন (Excel থেকে “CSV UTF-8” নামে সেভ করুন)।', 'sheet.max' => 'ফাইল ৫ MB-এর মধ্যে দিন।']);
        $cost = $request->user()->hasPermission('purchases.manage');
        $file = fn (string $key) => 'product-sheets/' . $request->user()->id . '-' . $key . '.csv';
        $key = (string) $request->input('key');
        if ($key !== '') {
            if (! Storage::disk('local')->exists($file($key))) {
                return redirect()->route('admin.products.index')->with('error', 'ফাইলটি আর নেই। আবার তুলুন।');
            }
            $path = Storage::disk('local')->path($file($key));
        } else {
            $path = $request->file('sheet')->getRealPath();
        }
        $plan = ProductSheet::plan($path, $cost);
        if ($plan['error']) {
            return $this->done($request, 'error', $plan['error']);
        }
        if ($request->boolean('preview')) {
            foreach (Storage::disk('local')->files('product-sheets') as $old) {
                if (Storage::disk('local')->lastModified($old) < now()->subDay()->getTimestamp()) {
                    Storage::disk('local')->delete($old);
                }
            }
            $key = strtolower(Str::random(20));
            Storage::disk('local')->put($file($key), (string) file_get_contents($path));

            return view('admin.products.import', ['plan' => $plan, 'key' => $key, 'back' => url()->previous()]);
        }
        [$new, $changed, $batch] = ProductSheet::apply($plan['rows']);
        if ($key !== '') {
            Storage::disk('local')->delete($file($key));
        }
        $bad = $plan['bad'];
        $say = Bn::num($new) . 'টি নতুন, ' . Bn::num($changed) . 'টি হালনাগাদ।' . ($bad ? ' ' . Bn::num(count($bad)) . 'টি সারি বাদ গেছে: ' . implode(' ', array_slice($bad, 0, 5)) : '');

        return $this->done($request, $bad ? 'warning' : 'success', $say)->with('undo', $new + $changed ? $batch : null);
    }

    /** Price stickers with a barcode, for a sheet of A4 paper. */
    public function labels(Request $request): View
    {
        $ids = array_slice(array_filter(explode(',', is_string($request->query('ids')) ? $request->query('ids') : ''), ctype_digit(...)), 0, 200);
        $products = Product::whereIn('id', $ids)->orderBy('title')->get();
        abort_if($products->isEmpty(), 404);

        return view('admin.products.labels', ['products' => $products, 'copies' => max(1, min(100, (int) (is_scalar($request->query('n')) ? $request->query('n') : 1))), 'ids' => implode(',', $ids)]);
    }

    /** Every movement of one product's stock. */
    public function stock(int $id): View
    {
        $product = Product::withTrashed()->findOrFail($id);
        $logs = DB::table('product_stock_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.product_id', $id)->orderByDesc('l.id')->select('l.*', 'u.name as user_name')->paginate(50);
        $batches = DB::table('product_batches')->where('product_id', $id)->orderByRaw('left_qty = 0')->orderByRaw('expires_on IS NULL')->orderBy('expires_on')->limit(50)->get();
        $lost = -(int) DB::table('product_stock_logs')->where('product_id', $id)->where('type', 'write_off')->sum('quantity_change');
        $seeCost = (bool) auth()->user()?->hasPermission('purchases.manage');

        return view('admin.products.stock', compact('product', 'logs', 'batches', 'lost', 'seeCost'));
    }

    public const WHY = ['count' => 'গুনে ঠিক করা', 'damaged' => 'নষ্ট বা ভাঙা', 'expired' => 'মেয়াদ শেষ', 'lost' => 'হারানো', 'own_use' => 'নিজেদের ব্যবহার'];

    /** Count goods in or out by hand. Spoilt or lost goods are written off, so they can be told from a counting mistake. */
    public function moveStock(Request $request, int $id): RedirectResponse
    {
        $request->merge(['change' => is_scalar($request->input('change')) ? strtr(Bn::latin((string) $request->input('change')), ['−' => '-']) : null]);
        $data = $request->validate(['change' => 'required|integer|not_in:0|between:-100000,100000', 'why' => ['nullable', Rule::in(array_keys(self::WHY))], 'note' => 'nullable|required_without:why|string|max:200'],
            ['change.*' => 'কত বাড়বে বা কমবে, পুরো সংখ্যায় লিখুন।', 'note.required_without' => 'কারণ লিখুন।']);
        $why = $data['why'] ?? 'count';
        $delta = $why === 'count' ? (int) $data['change'] : -abs((int) $data['change']);                 // what is spoilt can only go down
        $note = trim(($why === 'count' ? '' : self::WHY[$why] . '. ') . ($data['note'] ?? '')) ?: self::WHY[$why];
        $done = DB::transaction(fn () => ProductStock::move(Product::findOrFail($id)->id, $delta, $why === 'count' ? 'manual' : 'write_off', null, null, $note));

        return back()->with($done === 0 ? 'error' : 'success', $done === 0 ? 'স্টকে কমানোর মতো কিছু নেই।' : 'স্টক ' . Bn::num(abs($done)) . 'টি ' . ($done > 0 ? 'বেড়েছে।' : 'কমেছে।'));
    }

    /** New goods with a date of their own. */
    public function batch(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);
        foreach (['quantity', 'cost_price'] as $k) {
            $request->merge([$k => is_scalar($v = $request->input($k)) && trim((string) $v) !== '' ? str_replace(',', '', Bn::latin((string) $v)) : null]);
        }
        $raw = $request->input('expires_on');
        $request->merge(['expires_on' => is_string($raw) && trim($raw) !== '' ? (ProductForm::date($raw) ?? $raw) : null]);
        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:1000000', 'expires_on' => 'nullable|date_format:Y-m-d|after_or_equal:today|before:' . now()->addYears(10)->toDateString(),
            'code' => 'nullable|string|max:60', 'cost_price' => 'nullable|numeric|min:0|max:9999999',
        ], ['quantity.*' => 'কতটি এসেছে, পুরো সংখ্যায় লিখুন।', 'expires_on.*' => 'মেয়াদের তারিখ আজ বা তার পরের দিন হবে (দিন/মাস/বছর)।']);
        $cost = $request->user()->hasPermission('purchases.manage') && isset($data['cost_price']) ? (float) $data['cost_price'] : null;
        ProductStock::addBatch($product, (int) $data['quantity'], $data['expires_on'] ?? null, $data['code'] ?? null, $cost);
        if ($cost !== null) {
            $product->refresh()->update(['cost_price' => $cost]);
        }

        return back()->with('success', Bn::num($data['quantity']) . 'টি স্টকে উঠেছে। যেটির মেয়াদ আগে শেষ, সেটি আগে বিক্রি ধরা হবে।');
    }

    // ── what the shop page says ─────────────────────────────────────────────

    public function shopText(string $type): View
    {
        return view('admin.products.shop-text', ['type' => $type, 'n' => \App\Support\ShopNotes::of($type)]);
    }

    public function saveShopText(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate([
            'banner' => 'nullable|string|max:120', 'banner_text' => 'nullable|string|max:200', 'banner_link' => ['nullable', 'string', 'max:300', 'regex:~^(/(?!/)|https?://)~i'], 'banner_until' => 'nullable|date|before:2100-01-01',
            'delivery' => 'nullable|string|max:200', 'returns' => 'nullable|string|max:600', 'faq' => 'nullable|array|max:6', 'faq.*.q' => 'nullable|string|max:150', 'faq.*.a' => 'nullable|string|max:600',
        ], ['banner_link.regex' => 'লিংক / বা https:// দিয়ে শুরু হবে।', 'banner_until.*' => 'তারিখটি ঠিক নয়।']);
        $faq = array_map(fn ($f) => ['q' => trim((string) ($f['q'] ?? '')), 'a' => trim((string) ($f['a'] ?? ''))], array_values($data['faq'] ?? []));
        foreach ($faq as $f) {
            if (($f['q'] === '') !== ($f['a'] === '')) {
                return back()->withInput()->with('error', 'প্রতিটি প্রশ্নের সঙ্গে উত্তর লাগবে।');
            }
        }
        unset($data['faq']);
        \App\Support\ShopNotes::save($type, array_map(fn ($v) => trim((string) $v), $data) + ['faq' => array_values(array_filter($faq, fn ($f) => $f['q'] !== ''))], $request->user()->id);

        return back()->with('success', 'সেভ হয়েছে। দোকানের পাতায় দেখা যাবে।');
    }

    // ── categories ──────────────────────────────────────────────────────────

    public function categories(Request $request, string $type): View
    {
        abort_unless(isset(Product::TYPES[$type]), 404);
        Product::ensureStarterCategories($type);
        $all = ProductCategory::where('type', $type)->withCount('products')->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.products.categories', ['type' => $type, 'all' => $all, 'top' => $all->filter(fn ($c) => ! $c->parent_id || ! $all->contains('id', $c->parent_id))->values()]);
    }

    private function categoryData(Request $request, ?ProductCategory $category = null): array
    {
        $type = $category?->type ?? (is_string($request->input('type')) ? $request->input('type') : '');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('product_categories', 'name')->where('type', $type)->ignore($category?->id)],
            'type' => [$category ? 'nullable' : 'required', Rule::in(array_keys(Product::TYPES))],
            'parent_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where('type', $type)->whereNull('parent_id')],
            'description' => 'nullable|string|max:500', 'icon' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9 \-]+$/i'],
            'image_file' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:8192', 'image_remove' => 'nullable|boolean',
        ], ['name.required' => 'ক্যাটাগরির নাম লিখুন।', 'name.unique' => 'এই নামে ক্যাটাগরি আগে থেকেই আছে।', 'parent_id.exists' => 'উপরের ক্যাটাগরিটি ঠিক নয়।', 'image_file.mimes' => 'JPG, PNG বা WebP ছবি দিন।', 'image_file.max' => 'ছবি ৮ MB-এর মধ্যে দিন।', 'type.in' => 'পণ্যের ধরন ঠিক নয়।']);
        $out = ['name' => trim($data['name'])];
        foreach (['description', 'icon'] as $k) {
            if ($request->exists($k)) {
                $out[$k] = $data[$k] ?? null;
            }
        }
        if ($request->exists('parent_id')) {
            $parent = $data['parent_id'] ?? null;
            // two levels are enough for a shop: one that has others inside it stays on top
            $out['parent_id'] = $parent && $category && ((int) $parent === $category->id || $category->children()->exists()) ? null : $parent;
        }
        if ($request->hasFile('image_file')) {
            $out['image'] = 'storage/' . \App\Services\ImageOptimizerService::convertAndStoreSquareProductImage($request->file('image_file'), 'products/categories', 'public', 82, 400);
        } elseif ($request->boolean('image_remove')) {
            $out['image'] = null;
        }

        return $out + ($category ? [] : ['type' => $type]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $this->categoryData($request);
        ProductCategory::create($data + ['icon' => null, 'is_active' => true, 'sort_order' => (int) ProductCategory::where('type', $data['type'])->max('sort_order') + 1]);

        return back()->with('success', "“{$data['name']}” ক্যাটাগরি যোগ হয়েছে।");
    }

    public function updateCategory(Request $request, int $id): RedirectResponse
    {
        $category = ProductCategory::findOrFail($id);
        $category->update($this->categoryData($request, $category));

        return back()->with('success', 'ক্যাটাগরি হালনাগাদ হয়েছে।');
    }

    /** Up, down, show or hide. */
    public function moveCategory(Request $request, int $id): RedirectResponse
    {
        $category = ProductCategory::findOrFail($id);
        $do = $request->validate(['do' => 'required|in:up,down,toggle'])['do'];
        if ($do === 'toggle') {
            $category->update(['is_active' => ! $category->is_active]);

            return back()->with('success', $category->is_active ? 'ক্যাটাগরিটি দোকানে দেখাচ্ছে।' : 'ক্যাটাগরিটি লুকানো হয়েছে। এর পণ্যগুলো “অন্যান্য” ভাগে দেখা যাবে।');
        }
        $row = ProductCategory::where('type', $category->type)->where('parent_id', $category->parent_id)->orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        $i = array_search($category->id, $row, true);
        $j = $do === 'up' ? $i - 1 : $i + 1;
        if (isset($row[$j])) {
            [$row[$i], $row[$j]] = [$row[$j], $row[$i]];
        }
        DB::transaction(fn () => array_walk($row, fn ($cid, $n) => ProductCategory::whereKey($cid)->update(['sort_order' => $n])));

        return back()->with('success', 'ক্রম বদলেছে।');
    }

    /** Products are never left hanging: they move to the category that is chosen, or become uncategorised on purpose. */
    public function destroyCategory(Request $request, int $id): RedirectResponse
    {
        $category = ProductCategory::findOrFail($id);
        $to = $request->input('move_to');
        $count = Product::withTrashed()->where('category_id', $id)->count();
        if ($count && $to === null) {
            return back()->with('error', "“{$category->name}”-এ " . Bn::num($count) . 'টি পণ্য আছে। আগে বলুন সেগুলো কোথায় যাবে।');
        }
        $target = is_scalar($to) && (int) $to > 0 ? ProductCategory::where('type', $category->type)->whereKeyNot($id)->find((int) $to) : null;
        if (is_scalar($to) && (int) $to > 0 && ! $target) {
            return back()->with('error', 'যে ক্যাটাগরিতে সরাতে চান, সেটি পাওয়া যায়নি।');
        }
        DB::transaction(function () use ($category, $target, $id) {
            foreach (Product::withTrashed()->where('category_id', $id)->get() as $p) {
                $p->update(['category_id' => $target?->id]);
            }
            ProductCategory::where('parent_id', $id)->update(['parent_id' => null]);
            $category->delete();
        });

        return back()->with('success', 'ক্যাটাগরিটি মোছা হয়েছে।' . ($count ? ' ' . Bn::num($count) . 'টি পণ্য ' . ($target ? "“{$target->name}”-এ গেছে।" : 'ক্যাটাগরি ছাড়া রাখা হয়েছে।') : ''));
    }
}
