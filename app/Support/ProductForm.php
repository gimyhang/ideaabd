<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Services\ImageOptimizerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Takes in the product form: one set of rules for a new product and for an edit. */
final class ProductForm
{
    public const PICTURES = 8;

    private const NUMBERS = ['price', 'discount_price', 'cost_price', 'vat_percent', 'stock', 'stock_was', 'reorder_level', 'weight_grams', 'unit_amount', 'min_qty', 'max_qty', 'deal_qty', 'deal_percent', 'lead_min', 'lead_max', 'sort_order'];
    private const DATES = ['expires_on', 'offer_from', 'offer_until', 'available_on'];

    public static function save(Request $request, Product $product): Product
    {
        self::tidy($request);
        $type = $product->exists ? $product->type : (string) (is_string($request->input('type')) ? $request->input('type') : '');   // a product never changes its family
        $draft = $request->boolean('draft');
        $data = $request->validate(self::rules($product, $type, $draft, $request), self::messages(), self::names());

        $specs = self::specs($request, $product, $type, $data);
        self::warn($request, $product, $type, $data, $draft);
        [$cover, $gallery] = self::pictures($request, $product, $data);

        $text = fn (string $field) => trim((string) ($data[$field] ?? '')) ?: null;
        $list = fn (string $field) => ! empty($data[$field]) ? ',' . implode(',', $data[$field]) . ',' : null;
        $grams = ['kg' => 1000, 'g' => 1][$data['unit'] ?? ''] ?? null;

        return DB::transaction(function () use ($request, $product, $type, $data, $draft, $specs, $cover, $gallery, $text, $list, $grams) {
            $new = ! $product->exists;
            // the count may have moved (a sale) while the form was open: add the difference that was typed, not the old total
            $before = $new ? 0 : (int) Product::withTrashed()->lockForUpdate()->findOrFail($product->id)->stock;
            $after = max(0, isset($data['stock_was']) && ! $new ? $before + (int) $data['stock'] - (int) $data['stock_was'] : (int) $data['stock']);
            $status = $data['stock_status'];
            if ($status === 'in_stock' && $after === 0) {
                $status = 'out_of_stock';
            } elseif ($status === 'out_of_stock' && ! $new && $before === 0 && $after > 0 && $product->stock_status === 'out_of_stock') {
                $status = 'in_stock';                                    // new goods were counted in; the old "out" no longer holds
            }
            $product->fill([
                'type' => $type, 'category_id' => $data['category_id'] ?? null, 'title' => trim($data['title']),
                'slug' => self::freeSlug(Str::slug((string) ($data['slug'] ?? '')) ?: ($product->slug ?: Str::slug($data['title'])), $product->id),
                'sku' => $text('sku') ?: ($product->sku ?: self::newSku($type)),
                'brand' => Product::cleanBrand($text('brand'), $type), 'model' => $text('model'), 'summary' => $text('summary'), 'description' => $text('description'),
                'specifications' => $specs, 'price' => (float) ($data['price'] ?? 0), 'discount_price' => ! empty($data['discount_price']) ? (float) $data['discount_price'] : null,
                'stock_status' => $status, 'cover_image' => $cover, 'gallery_images' => $gallery,
                'warranty' => $text('warranty'), 'badge' => $text('badge'), 'is_featured' => ! empty($data['is_featured']),
                'is_active' => ! $draft && ($product->exists ? ! empty($data['is_active']) : (bool) ($data['is_active'] ?? true)), 'is_draft' => $draft,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'weight_grams' => $data['weight_grams'] ?? ($grams && ! empty($data['unit_amount']) ? (int) round($data['unit_amount'] * $grams) : null),
                'expires_on' => $data['expires_on'] ?? null, 'reorder_level' => $data['reorder_level'] ?? null,
                'variant_group' => $text('variant_group'), 'variant_label' => $text('variant_label'),
            ]);
            // fields a shorter form (or an old script) does not send stay as they are
            foreach (['unit', 'unit_amount', 'cost_price', 'barcode', 'supplier', 'vat_percent', 'min_qty', 'max_qty', 'offer_from', 'offer_until', 'deal_qty', 'deal_percent', 'available_on', 'lead_min', 'lead_max', 'meta_title', 'meta_description', 'cover_alt'] as $field) {
                if ($request->exists($field)) {
                    $product->{$field} = is_string($data[$field] ?? null) ? $text($field) : ($data[$field] ?? null);
                }
            }
            foreach (['marks', 'areas'] as $field) {
                if ($request->exists($field . '_shown')) {
                    $product->{$field} = $list($field);
                }
            }
            if (! $product->unit || ! $product->unit_amount) {
                [$product->unit, $product->unit_amount] = [null, null];
            }
            if ($new) {
                $product->stock = $after;
                $product->save();
                ProductStock::log($product->id, 0, $after, 'manual', null, null, 'প্রথম স্টক');
            } else {
                $product->save();
                ProductStock::move($product->id, $after - $before, 'manual', null, null, 'ফর্ম থেকে বদল');
                if ($product->wasChanged('expires_on') && SchemaCache::has('product_batches')) {
                    // the form shows the nearest date; correcting it corrects the batch it came from
                    $first = DB::table('product_batches')->where('product_id', $product->id)->where('left_qty', '>', 0)->orderByRaw('expires_on IS NULL')->orderBy('expires_on')->value('id');
                    DB::table('product_batches')->where('id', $first)->update(['expires_on' => $data['expires_on'] ?? null]);
                }
            }

            return $new ? $product : $product->refresh();
        });
    }

    /** Bangla digits, "1,250" and 31/12/2026 are all fine to type. */
    private static function tidy(Request $request): void
    {
        $in = [];
        foreach (self::NUMBERS as $f) {
            if (is_scalar($v = $request->input($f))) {
                $in[$f] = str_replace([',', '৳', ' '], '', Bn::latin((string) $v));
            }
        }
        foreach (self::DATES as $f) {
            if (is_scalar($v = $request->input($f))) {
                $in[$f] = self::date((string) $v) ?? trim((string) $v);
            }
        }
        foreach (['category_id', 'slug', 'sku', 'barcode', 'unit'] as $f) {
            if (is_scalar($v = $request->input($f))) {
                $in[$f] = trim((string) $v);
            }
        }
        $request->merge(array_map(fn ($v) => $v === '' ? null : $v, $in));
    }

    /** 31/12/2026, 31-12-26, 2026-12-31, also in Bangla digits → 2026-12-31. null when it is no real date. */
    public static function date(string $s): ?string
    {
        $s = trim(Bn::latin($s));
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$/', $s, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})$#', $s, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) (strlen($m[3]) === 2 ? '20' . $m[3] : $m[3])];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    private static function rules(Product $product, string $type, bool $draft, Request $request): array
    {
        $day = fn () => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:' . now()->addYears(10)->toDateString()];
        $one = fn (string $col) => Rule::unique('products', $col)->ignore($product->id);
        $specs = [];
        foreach (array_keys((Product::SPEC_FIELDS[$type] ?? []) + Product::extraFields($type)) as $f) {
            $specs['spec_' . $f] = 'nullable|string|max:500';
        }

        return $specs + [
            'type' => $product->exists ? 'nullable' : ['required', Rule::in(array_keys(Product::TYPES))],
            'title' => 'required|string|max:255', 'slug' => ['nullable', 'string', 'max:200', $one('slug')], 'sku' => ['nullable', 'string', 'max:100', $one('sku')],
            'category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where('type', $type)],
            'brand' => 'nullable|string|max:150', 'model' => 'nullable|string|max:150', 'summary' => 'nullable|string|max:1000', 'description' => 'nullable|string|max:20000',
            'price' => $draft ? 'nullable|numeric|min:0|max:9999999' : 'required|numeric|gt:0|max:9999999',
            'discount_price' => 'nullable|numeric|min:0|lt:price', 'cost_price' => 'nullable|numeric|min:0|max:9999999', 'vat_percent' => 'nullable|numeric|min:0|max:100',
            'stock' => 'required|integer|min:0|max:1000000', 'stock_was' => 'nullable|integer|min:0', 'stock_status' => 'required|in:in_stock,out_of_stock,pre_order',
            'reorder_level' => 'nullable|integer|min:0|max:100000', 'weight_grams' => 'nullable|integer|min:0|max:1000000',
            'unit' => ['nullable', 'required_with:unit_amount', Rule::in(array_keys(Product::UNITS))], 'unit_amount' => 'nullable|numeric|gt:0|max:100000',
            'min_qty' => 'nullable|integer|min:1|max:99', 'max_qty' => ['nullable', 'integer', 'min:1', 'max:99', ...($request->filled('min_qty') ? ['gte:min_qty'] : [])],
            'deal_qty' => 'nullable|required_with:deal_percent|integer|min:2|max:99', 'deal_percent' => 'nullable|required_with:deal_qty|numeric|gt:0|max:90',
            'expires_on' => $day(), 'offer_from' => $day(), 'offer_until' => [...$day(), ...($request->filled('offer_from') ? ['after_or_equal:offer_from'] : [])], 'available_on' => $day(),
            'lead_min' => 'nullable|required_with:lead_max|integer|min:1|max:90', 'lead_max' => ['nullable', 'integer', 'min:1', 'max:90', ...($request->filled('lead_min') ? ['gte:lead_min'] : [])],
            'barcode' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-. ]+$/', $one('barcode')], 'supplier' => 'nullable|string|max:150',
            'marks' => 'nullable|array', 'marks.*' => Rule::in(array_keys(Product::MARKS)), 'areas' => 'nullable|array', 'areas.*' => Rule::in(array_keys(CartPricing::AREAS)),
            'warranty' => 'nullable|string|max:150', 'badge' => 'nullable|string|max:50', 'is_featured' => 'nullable|boolean', 'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|between:-100000,100000',
            'meta_title' => 'nullable|string|max:160', 'meta_description' => 'nullable|string|max:300', 'cover_alt' => 'nullable|string|max:200',
            'cover_image_file' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|max:8192', 'cover_image_url' => 'nullable|string|max:1000', 'cover_remove' => 'nullable|boolean',
            'gallery_files' => 'nullable|array', 'gallery_files.*' => 'file|mimes:jpg,jpeg,png,webp,gif|max:8192',
            'gallery_keep' => 'nullable|array', 'gallery_keep.*' => 'string|max:1000', 'gallery_order' => 'nullable|array|max:40', 'gallery_order.*' => 'string|max:1000', 'cover_from' => 'nullable|string|max:1000',
            'spec_keys' => 'nullable|array|max:60', 'spec_keys.*' => 'nullable|string|max:80', 'spec_vals' => 'nullable|array|max:60', 'spec_vals.*' => 'nullable|string|max:500',
            'variant_group' => 'nullable|required_with:variant_label|string|max:60', 'variant_label' => 'nullable|required_with:variant_group|string|max:60',
        ];
    }

    private static function messages(): array
    {
        $picture = 'JPG, PNG বা WebP ছবি দিন। আইফোনের HEIC ছবি আগে JPG করে নিন।';

        return [
            'required' => ':attribute লিখুন।', 'integer' => ':attribute পুরো সংখ্যায় লিখুন।', 'numeric' => ':attribute সংখ্যায় লিখুন।', 'array' => ':attribute ঠিকভাবে আসেনি। আবার চেষ্টা করুন।',
            'string' => ':attribute লেখা হিসেবে দিন।', 'date_format' => ':attribute দিন/মাস/বছর হিসেবে লিখুন, যেমন ৩১/১২/২০২৭।', 'unique' => 'এই :attribute অন্য একটি পণ্যে আছে।',
            'in' => ':attribute ঠিক নয়।', 'between' => ':attribute :min থেকে :max-এর মধ্যে দিন।', 'mimes' => $picture, 'file' => $picture,
            'after' => ':attribute ঠিক আছে কি না দেখুন।', 'before' => ':attribute এত দূরের হতে পারে না। বছরটি দেখুন।',
            'max.numeric' => ':attribute :max-এর বেশি হতে পারে না।', 'max.string' => ':attribute :max অক্ষরের মধ্যে লিখুন।', 'max.file' => 'ছবি ৮ MB-এর মধ্যে দিন।', 'max.array' => ':attribute অনেক বেশি।',
            'min.numeric' => ':attribute :min-এর কম হতে পারে না।', 'gt.numeric' => ':attribute শূন্যের বেশি হতে হবে।', 'price.gt' => 'দাম শূন্য রাখা যায় না। দাম ঠিক না হলে “খসড়া রাখুন” চাপুন।',
            'price.required' => 'দাম লিখুন। দাম ঠিক না হলে “খসড়া রাখুন” চাপুন।',
            'discount_price.lt' => 'ছাড়ের দাম মূল দামের চেয়ে কম হতে হবে।', 'category_id.exists' => 'ক্যাটাগরিটি এই ধরনের পণ্যের নয়। তালিকা থেকে বাছুন।', 'max_qty.gte' => 'সর্বোচ্চ সংখ্যা কমপক্ষের চেয়ে ছোট হতে পারে না।',
            'lead_max.gte' => 'বেশি দিনের সংখ্যাটি কম দিনের চেয়ে ছোট হতে পারে না।', 'lead_min.required_with' => 'কত দিন পর থেকে আসবে, সেটিও লিখুন।',
            'offer_until.after_or_equal' => 'ছাড় শেষের তারিখ শুরুর আগে হতে পারে না।', 'unit.required_with' => 'প্যাকের মাপের সঙ্গে একক (কেজি, গ্রাম…) বাছুন।',
            'variant_group.required_with' => 'মাপের নাম দিলে দলের নামও দিন, না হলে অন্য মাপগুলোর সঙ্গে জোড়া লাগে না।', 'variant_label.required_with' => 'ধরনের নাম দিলে এই পণ্যটি কোন ধরন (যেমন ৫০০ গ্রাম), সেটিও লিখুন।',
            'deal_qty.required_with' => 'কয়টি কিনলে ছাড়, লিখুন।', 'deal_percent.required_with' => 'কত শতাংশ ছাড়, লিখুন।', 'barcode.regex' => 'বারকোডে শুধু ইংরেজি অক্ষর, সংখ্যা ও ড্যাশ চলে।',
        ];
    }

    private static function names(): array
    {
        $names = array_map(fn ($n) => $n, ProductLog::FIELDS) + ['weight_grams' => 'ওজন', 'variant_group' => 'দলের নাম', 'model' => 'মডেল', 'type' => 'পণ্যের ধরন', 'meta_title' => 'গুগলের শিরোনাম', 'meta_description' => 'গুগলের বর্ণনা',
            'cover_alt' => 'ছবির বর্ণনা', 'cover_image_file' => 'মূল ছবি', 'cover_image_url' => 'ছবির লিংক', 'gallery_files' => 'আরও ছবি', 'spec_keys' => 'তথ্যের সারি', 'spec_vals' => 'তথ্যের সারি', 'stock_was' => 'আগের স্টক'];
        foreach (Product::SPEC_FIELDS as $type => $fields) {
            foreach ($fields + Product::extraFields($type) as $f => [$label]) {
                $names['spec_' . $f] ??= '“' . Product::specLabel($label) . '”';
            }
        }

        return $names + ['spec_keys.*' => 'তথ্যের নাম', 'spec_vals.*' => 'তথ্য'];
    }

    private static function specs(Request $request, Product $product, string $type, array $data): array
    {
        $specs = Product::collectSpecs($type, $request);
        // boxes of another category are not on the screen; what was written in them is kept, not thrown away
        foreach (Product::extraFields($type) as $field => [$label]) {
            $old = ((array) $product->specifications)[$label] ?? null;
            if (! $request->exists('spec_' . $field) && ! isset($specs[$label]) && is_scalar($old) && $old !== '') {
                $specs[$label] = (string) $old;
            }
        }
        $seen = [];
        foreach (array_keys(Product::collectSpecs($type, $request)) as $label) {
            $seen[mb_strtolower(Product::specLabel($label))] = 1;
        }
        foreach ($data['spec_keys'] ?? [] as $i => $key) {
            [$k, $v] = [trim((string) $key), trim((string) ($data['spec_vals'][$i] ?? ''))];
            if ($k === '' || $v === '') {
                if ($k !== $v) {
                    throw ValidationException::withMessages(['spec_keys' => $k === '' ? "“{$v}” কীসের তথ্য, নামটি লিখুন।" : "“{$k}” ঘরটি খালি। কিছু লিখুন, না হলে সারিটি বাদ দিন।"]);
                }
                continue;
            }
            $name = mb_strtolower(Product::specLabel($k));
            if (isset($seen[$name])) {
                throw ValidationException::withMessages(['spec_keys' => "“{$k}” দুইবার লেখা হয়েছে। একটি বাদ দিন।"]);
            }
            $seen[$name] = 1;
            $specs[$k] = $v;
        }
        if (! empty($data['unit']) && ! empty($data['unit_amount'])) {
            unset($specs['Net weight'], $specs['নিট ওজন']);              // the pack size has boxes of its own now
        }

        return $specs;
    }

    /** Things that are allowed but are usually a slip of the finger: asked once, saved when the admin says yes. */
    private static function warn(Request $request, Product $product, string $type, array $d, bool $draft): void
    {
        if ($request->boolean('sure')) {
            return;
        }
        $say = [];
        if ($product->exists && $request->filled('revision') && (int) $request->input('revision') !== (int) $product->revision) {
            $last = DB::table('product_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')->where('l.product_id', $product->id)->where('l.action', 'update')->orderByDesc('l.id')->first(['u.name', 'l.changes']);
            $what = implode(', ', array_map(fn ($f) => ProductLog::FIELDS[$f] ?? $f, array_keys((array) json_decode((string) ($last->changes ?? ''), true))));
            $say[] = 'আপনি পাতাটি খোলার পর ' . ($last->name ?? 'আরেকজন') . ' এই পণ্যে বদল করেছেন' . ($what ? " ({$what})" : '') . '। এখন সেভ করলে আপনার লেখা থাকবে, তাঁরটি নয়।';
        }
        if (! $draft) {
            $price = (float) $d['price'];
            $pays = ! empty($d['discount_price']) ? (float) $d['discount_price'] : $price;
            if ($pays < $price * 0.3) {
                $say[] = 'ছাড় ' . Bn::num(round(($price - $pays) / $price * 100)) . '%। ৳' . Bn::num($price) . '-এর জিনিস ৳' . Bn::num($pays) . '-এ যাবে।';
            }
            if (! empty($d['cost_price']) && $pays < (float) $d['cost_price']) {
                $say[] = 'বিক্রির দাম কেনা দামের চেয়ে কম। প্রতিটিতে ' . Bn::tk($d['cost_price'] - $pays) . ' লোকসান হবে।';
            }
            if (! empty($d['expires_on']) && $d['expires_on'] < now()->toDateString()) {
                $say[] = 'মেয়াদ ' . Bn::date($d['expires_on']) . ' তারিখে শেষ হয়ে গেছে। এই তারিখে পণ্যটি দোকানে বিক্রি হবে না।';
            }
        }
        if ($d['stock_status'] === 'pre_order' && (int) $d['stock'] > 0) {
            $say[] = 'স্টক আছে, অথচ অবস্থা প্রি-অর্ডার। হাতে থাকা পণ্যের জন্য “আছে” বাছুন।';
        }
        $grams = ['kg' => 1000, 'g' => 1][$d['unit'] ?? ''] ?? null;
        if ($grams && ! empty($d['unit_amount']) && ! empty($d['weight_grams']) && $d['weight_grams'] < $d['unit_amount'] * $grams * 0.98) {
            $say[] = 'ডেলিভারির ওজন (' . Bn::num($d['weight_grams']) . ' গ্রাম) প্যাকের মাপের চেয়েও কম।';
        }
        if ((! $product->exists || $product->title !== trim($d['title'])) && ($same = Product::where('type', $type)->where('title', trim($d['title']))->when($product->id, fn ($q) => $q->where('id', '!=', $product->id))->first(['id', 'sku', 'variant_label']))) {
            $say[] = 'এই নামে আরেকটি পণ্য আছে (' . ($same->variant_label ?: $same->sku) . ')। একই জিনিস দুবার উঠছে কি না দেখুন।';
        }
        if ($say) {
            throw ValidationException::withMessages(['warn' => $say]);
        }
    }

    /** @return array{0:?string, 1:string[]} the cover, and the other pictures in their order */
    private static function pictures(Request $request, Product $product, array $data): array
    {
        $store = fn ($source) => ImageOptimizerService::convertAndStoreSquareProductImage($source, 'products', 'public', 82, 800);
        $old = array_values(array_filter((array) $product->gallery_images));
        $files = array_values($request->file('gallery_files', []) ?: []);

        // only pictures this product already has can be named here; nothing else is taken from the form
        $mine = array_filter([...$old, $product->cover_image]);
        $order = $data['gallery_order'] ?? null;
        if ($order === null) {
            $order = $request->has('gallery_shown') ? array_values(array_intersect($old, $data['gallery_keep'] ?? [])) : $old;
            foreach (array_keys($files) as $i) {
                $order[] = 'new:' . $i;
            }
        }
        $order = array_values(array_unique(array_filter($order, fn ($t) => in_array($t, $mine, true) || (preg_match('/^new:(\d+)$/', $t, $m) && isset($files[(int) $m[1]])))));
        if (count($order) > self::PICTURES) {
            throw ValidationException::withMessages(['gallery_files' => 'আরও ছবি ' . Bn::num(self::PICTURES) . 'টির বেশি রাখা যায় না। এখন ' . Bn::num(count($order)) . 'টি আছে, কয়েকটি বাদ দিন।']);
        }
        $url = trim((string) ($data['cover_image_url'] ?? ''));
        $fetched = null;
        if (! $request->hasFile('cover_image_file') && $url !== '' && $url !== $product->cover_image && ! ($fetched = RemoteImage::fetch($url))) {
            throw ValidationException::withMessages(['cover_image_url' => 'এই লিংক থেকে ছবি আনা যায়নি। ছবিটি নামিয়ে ফাইল হিসেবে দিন।']);
        }

        $made = [];
        $path = function (string $t) use (&$made, $files, $store) {
            return str_starts_with($t, 'new:') ? $made[$t] ??= $store($files[(int) substr($t, 4)]) : $t;
        };
        $cover = match (true) {
            $request->hasFile('cover_image_file') => $store($request->file('cover_image_file')),
            $fetched !== null => $store($fetched),
            ! empty($data['cover_from']) && (in_array($data['cover_from'], $mine, true) || preg_match('/^new:\d+$/', $data['cover_from']) && isset($files[(int) substr($data['cover_from'], 4)])) => $path($data['cover_from']),
            $request->boolean('cover_remove') => null,
            default => $product->cover_image,
        };

        return [$cover, array_values(array_unique(array_filter(array_map($path, $order), fn ($p) => $p !== $cover)))];
    }

    public static function newSku(string $type): string
    {
        do {
            $sku = Product::skuPrefix($type) . '-' . date('ym') . '-' . strtoupper(Str::random(5));
        } while (Product::withTrashed()->where('sku', $sku)->exists());

        return $sku;
    }

    public static function freeSlug(string $base, ?int $except = null): string
    {
        $base = mb_substr($base, 0, 200) ?: 'product-' . time();
        $slug = $base;
        for ($n = 2; Product::withTrashed()->where('slug', $slug)->when($except, fn ($q) => $q->where('id', '!=', $except))->exists(); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }
}
