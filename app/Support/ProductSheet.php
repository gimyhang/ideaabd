<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The product list as an Excel sheet: out, changed by hand, looked over, and in again. */
final class ProductSheet
{
    public const MAX_ROWS = 5000;

    public const COLUMNS = [
        'id' => 'আইডি', 'sku' => 'SKU', 'barcode' => 'বারকোড', 'type' => 'ধরন', 'category' => 'ক্যাটাগরি', 'title' => 'নাম', 'brand' => 'ব্র্যান্ড', 'model' => 'মডেল',
        'unit_amount' => 'মাপ', 'unit' => 'একক', 'price' => 'দাম', 'discount_price' => 'ছাড়ের দাম', 'offer_until' => 'ছাড় শেষ', 'cost_price' => 'কেনা দাম', 'stock' => 'স্টক',
        'reorder_level' => 'সতর্কসীমা', 'weight_grams' => 'ওজন (গ্রাম)', 'expires_on' => 'মেয়াদ', 'variant_group' => 'দলের নাম', 'variant_label' => 'মাপের নাম', 'is_active' => 'দোকানে দেখাবে', 'summary' => 'সংক্ষেপ',
    ];

    /** @param iterable<Product> $chunks */
    public static function write($out, $query, bool $cost): void
    {
        $columns = array_keys($cost ? self::COLUMNS : array_diff_key(self::COLUMNS, ['cost_price' => 1]));
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $columns);
        $query->with('category')->reorder('products.id')->chunk(500, function ($rows) use ($out, $columns) {
            foreach ($rows as $p) {
                $row = array_map(fn ($c) => match ($c) {
                    'category' => $p->category?->name, 'expires_on', 'offer_until' => $p->{$c}?->toDateString(), 'is_active' => $p->is_active ? 1 : 0, default => $p->{$c},
                }, $columns);
                // a cell that starts like a formula must stay text when the sheet is opened
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+@\t\r-]/', $v) && ! is_numeric($v) ? "'" . $v : $v, $row));
            }
        });
    }

    /**
     * Reads the file and says what it would do; nothing is saved here.
     *
     * @return array{error:?string, rows:array<int,array{line:int,id:?int,title:string,fields:array,stock:?int,changes:array}>, bad:array<int,string>, same:int, notes:string[]}
     */
    public static function plan(string $path, bool $cost): array
    {
        $none = ['error' => null, 'rows' => [], 'bad' => [], 'same' => 0, 'notes' => []];
        $text = (string) file_get_contents($path);
        $text = str_starts_with($text, "\xFF\xFE") ? mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE') : preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            return ['error' => 'ফাইলের বাংলা লেখা পড়া যাচ্ছে না। Excel থেকে “CSV UTF-8” নামে সেভ করে আবার দিন।'] + $none;
        }
        $first = strtok($text, "\r\n") ?: '';
        // Excel writes ; or tab between the cells on some computers
        $sep = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($first, $s))->first();
        $in = fopen('php://temp', 'r+');
        fwrite($in, $text);
        rewind($in);
        $names = array_flip(self::COLUMNS) + array_combine(array_keys(self::COLUMNS), array_keys(self::COLUMNS));
        $head = array_map(fn ($h) => $names[trim((string) $h)] ?? $names[strtolower(trim((string) $h))] ?? '_' . trim((string) $h), fgetcsv($in, 0, $sep) ?: []);
        if (! in_array('title', $head, true) || ! in_array('price', $head, true)) {
            return ['error' => 'প্রথম সারিতে অন্তত title ও price (বা নাম ও দাম) ঘর থাকতে হবে। আগে “এক্সেলে নামান” চেপে নমুনা নিন।'] + $none;
        }
        if (count($head) !== count(array_unique($head))) {
            return ['error' => 'প্রথম সারিতে একই ঘরের নাম দুবার আছে।'] + $none;
        }

        [$out, $line, $usedSku, $usedId] = [$none, 1, [], []];
        while (($cells = fgetcsv($in, 0, $sep)) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if (count($out['rows']) + count($out['bad']) + $out['same'] >= self::MAX_ROWS) {
                return ['error' => 'একবারে ' . Bn::num(self::MAX_ROWS) . ' সারির বেশি তোলা যায় না। ফাইলটি ভাগ করে দিন।'] + $none;
            }
            $r = array_combine($head, array_pad(array_slice($cells, 0, count($head)), count($head), ''));
            $r = array_map(fn ($v) => preg_replace("/^'(?=[=+@-])/", '', trim((string) $v)), array_intersect_key($r, self::COLUMNS));
            foreach (['price', 'discount_price', 'cost_price', 'stock', 'reorder_level', 'weight_grams', 'unit_amount', 'id', 'is_active'] as $n) {
                if (isset($r[$n])) {
                    $r[$n] = str_replace([',', '৳', ' '], '', Bn::latin($r[$n]));
                }
            }
            $r = array_filter($r, fn ($v) => $v !== '');
            if (! $cost) {
                unset($r['cost_price']);
            }
            $row = self::row($r, $line, $usedSku, $usedId);
            if (is_string($row)) {
                $out['bad'][] = 'সারি ' . Bn::num($line) . ': ' . $row;
            } elseif ($row['id'] && ! $row['changes']) {
                $out['same']++;
            } else {
                $out['rows'][] = $row;
            }
            if (is_array($row) && $row['note']) {
                $out['notes'][] = 'সারি ' . Bn::num($line) . ': ' . $row['note'];
            }
        }
        fclose($in);

        return $out;
    }

    /** One row, or the reason it cannot be used. */
    private static function row(array $r, int $line, array &$usedSku, array &$usedId): array|string
    {
        $p = isset($r['id']) && ctype_digit($r['id']) ? Product::find((int) $r['id']) : null;
        $p ??= isset($r['sku']) ? Product::where('sku', $r['sku'])->first() : null;
        foreach (['expires_on', 'offer_until'] as $d) {
            if (isset($r[$d]) && ! ($r[$d] = ProductForm::date($r[$d]))) {
                return (self::COLUMNS[$d]) . ' তারিখটি পড়া যাচ্ছে না। ৩১/১২/২০২৭ বা 2027-12-31 এভাবে লিখুন।';
            }
        }
        $check = validator($r, [
            'title' => ($p ? 'nullable' : 'required') . '|string|max:255', 'price' => ($p ? 'nullable' : 'required') . '|numeric|gt:0|max:9999999',
            'type' => [$p ? 'nullable' : 'required', Rule::in(array_keys(Product::TYPES))], 'discount_price' => 'nullable|numeric|min:0', 'cost_price' => 'nullable|numeric|min:0|max:9999999',
            'stock' => 'nullable|integer|min:0|max:1000000', 'reorder_level' => 'nullable|integer|min:0|max:100000', 'weight_grams' => 'nullable|integer|min:0|max:1000000',
            'unit' => ['nullable', Rule::in(array_keys(Product::UNITS))], 'unit_amount' => 'nullable|numeric|gt:0|max:100000',
            'expires_on' => 'nullable|date|after:2000-01-01|before:' . now()->addYears(10)->toDateString(), 'offer_until' => 'nullable|date|before:' . now()->addYears(10)->toDateString(), 'is_active' => 'nullable|in:0,1',
            'sku' => 'nullable|string|max:100', 'barcode' => 'nullable|string|max:60', 'brand' => 'nullable|string|max:150', 'model' => 'nullable|string|max:150', 'summary' => 'nullable|string|max:1000',
            'variant_group' => 'nullable|string|max:60', 'variant_label' => 'nullable|string|max:60',
        ], ['required' => ':attribute ঘরটি খালি।', 'numeric' => ':attribute সংখ্যা নয়।', 'integer' => ':attribute পুরো সংখ্যা নয়।', 'gt' => ':attribute শূন্যের বেশি হতে হবে।', 'in' => ':attribute ঠিক নয়।',
            'max' => ':attribute অনেক বড়।', 'min' => ':attribute শূন্যের কম।', 'before' => ':attribute এত দূরের হতে পারে না।', 'after' => ':attribute ঠিক নয়।'], self::COLUMNS);
        if ($check->fails()) {
            return $check->errors()->first();
        }
        foreach (['sku' => 'SKU', 'barcode' => 'বারকোড'] as $c => $word) {
            if (isset($r[$c]) && Product::withTrashed()->where($c, $r[$c])->when($p, fn ($q) => $q->where('id', '!=', $p->id))->exists()) {
                return "এই {$word} অন্য পণ্যে আছে (ট্র্যাশেও থাকতে পারে)।";
            }
        }
        if (isset($r['sku']) && isset($usedSku[$r['sku']]) || $p && isset($usedId[$p->id])) {
            return 'এই পণ্যটি ফাইলে আগেও একবার আছে।';
        }
        if (isset($r['type'], $p) && $r['type'] !== $p->type) {
            return 'আগে তোলা পণ্যের ধরন বদলানো যায় না।';
        }
        [$price, $off] = [(float) ($r['price'] ?? $p?->price), (float) ($r['discount_price'] ?? $p?->discount_price)];
        if ($off > 0 && $off >= $price) {
            return 'ছাড়ের দাম (৳' . Bn::num($off) . ') মূল দামের (৳' . Bn::num($price) . ') চেয়ে কম হতে হবে।';
        }
        if (isset($r['sku'])) {
            $usedSku[$r['sku']] = 1;
        }
        if ($p) {
            $usedId[$p->id] = 1;
        }

        $type = $r['type'] ?? $p->type;
        $note = null;
        $fields = array_diff_key($r, ['id' => 1, 'category' => 1, 'stock' => 1, 'type' => 1]);
        if (isset($r['category'])) {
            $cat = ProductCategory::where('type', $type)->where('name', $r['category'])->value('id')
                // files made before the names were in Bangla say "Pen", "Smart Home"
                ?? ProductCategory::where('type', $type)->where('slug', $type . '-' . Str::slug($r['category']))->value('id');
            if ($cat) {
                $fields['category_id'] = $cat;
            } else {
                $note = "“{$r['category']}” নামে ক্যাটাগরি নেই, " . ($p ? 'আগেরটিই থাকবে।' : 'তাই ক্যাটাগরি ছাড়া উঠবে।');
            }
        }
        if (isset($fields['discount_price']) && (float) $fields['discount_price'] <= 0) {
            $fields['discount_price'] = null;
        }
        $changes = [];
        foreach ($fields as $f => $v) {
            [$old, $new] = [ProductLog::plain($f, $p?->getRawOriginal($f)), ProductLog::plain($f, $v)];
            if ($old !== $new) {
                $changes[$f] = [$old, $new];
            }
        }
        $stock = isset($r['stock']) ? (int) $r['stock'] : null;
        if ($stock !== null && $stock !== (int) $p?->stock) {
            $changes['stock'] = [$p ? (string) $p->stock : null, (string) $stock];
        }

        return ['line' => $line, 'id' => $p?->id, 'title' => $r['title'] ?? $p->title, 'fields' => $p ? $fields : $fields + ['type' => $type], 'stock' => $stock, 'changes' => $changes, 'note' => $note];
    }

    /** @return array{0:int,1:int,2:string} new, changed, and the number to undo it with */
    public static function apply(array $rows): array
    {
        [$new, $changed] = [0, 0];
        $batch = ProductLog::together(function () use ($rows, &$new, &$changed) {
            foreach ($rows as $row) {
                if ($row['id']) {
                    if (! ($p = Product::lockForUpdate()->find($row['id']))) {
                        continue;
                    }
                    $p->update($row['fields']);
                    $changed++;
                } else {
                    $f = $row['fields'];
                    $p = Product::create($f + ['slug' => ProductForm::freeSlug(Str::slug($f['title'])), 'sku' => ProductForm::newSku($f['type']), 'stock' => 0, 'stock_status' => 'out_of_stock']);
                    $new++;
                }
                if ($row['stock'] !== null) {
                    ProductLog::stock($p, $row['stock'], 'এক্সেল থেকে');
                }
            }
        });

        return [$new, $changed, $batch];
    }
}
