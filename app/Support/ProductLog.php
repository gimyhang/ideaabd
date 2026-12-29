<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who changed what on a shop product, and when. Product writes here by itself on every save (see Product::boot), so no
 * screen can forget it. A change made to many products at once carries one batch number and can be taken back.
 */
final class ProductLog
{
    /** Set while one change goes to many products. */
    private static ?string $batch = null;

    /** Columns worth remembering, with the words shown on the history page. */
    public const FIELDS = [
        'title' => 'নাম', 'price' => 'দাম', 'discount_price' => 'ছাড়ের দাম', 'offer_from' => 'ছাড় শুরু', 'offer_until' => 'ছাড় শেষ', 'cost_price' => 'কেনা দাম',
        'category_id' => 'ক্যাটাগরি', 'brand' => 'ব্র্যান্ড', 'is_active' => 'দোকানে দেখানো', 'is_featured' => 'বিশেষ পণ্য', 'stock_status' => 'স্টকের অবস্থা', 'stock' => 'স্টক',
        'expires_on' => 'মেয়াদ', 'reorder_level' => 'সতর্কসীমা', 'badge' => 'ব্যাজ', 'slug' => 'লিংকের নাম', 'sku' => 'SKU', 'barcode' => 'বারকোড', 'unit' => 'একক', 'unit_amount' => 'প্যাকের মাপ',
        'min_qty' => 'কমপক্ষে', 'max_qty' => 'সর্বোচ্চ', 'deal_qty' => 'কয়টি কিনলে ছাড়', 'deal_percent' => 'বেশি কিনলে ছাড় %', 'supplier' => 'সরবরাহকারী', 'vat_percent' => 'ভ্যাট %',
        'cover_image' => 'মূল ছবি', 'gallery_images' => 'আরও ছবি', 'specifications' => 'তথ্য', 'summary' => 'সংক্ষেপ', 'description' => 'বিস্তারিত', 'marks' => 'চিহ্ন', 'areas' => 'ডেলিভারির এলাকা',
        'variant_group' => 'দলের নাম', 'variant_label' => 'মাপের নাম', 'available_on' => 'কবে আসবে', 'lead_min' => 'অর্ডারের কত দিন পর (কম)', 'lead_max' => 'অর্ডারের কত দিন পর (বেশি)', 'warranty' => 'ফেরত / ওয়ারেন্টি', 'is_draft' => 'খসড়া', 'sort_order' => 'ক্রম',
    ];

    public const ACTIONS = ['create' => 'তোলা হয়েছে', 'update' => 'বদলানো হয়েছে', 'delete' => 'ট্র্যাশে রাখা হয়েছে', 'restore' => 'ফিরিয়ে আনা হয়েছে', 'forever' => 'চিরতরে মোছা হয়েছে'];

    /** A value as the database keeps it, so that old and new can be compared: 105 and "105.00" are one price. */
    public static function plain(string $field, mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return match (true) {
            in_array($field, ['price', 'discount_price', 'cost_price', 'vat_percent', 'deal_percent'], true) => number_format((float) $v, 2, '.', ''),
            $field === 'unit_amount' => number_format((float) $v, 3, '.', ''),
            in_array($field, ['is_active', 'is_featured', 'is_draft', 'sort_order'], true) => (string) (int) $v,
            in_array($field, ['expires_on', 'offer_from', 'offer_until', 'available_on'], true) => substr((string) $v, 0, 10),
            default => (string) $v,
        };
    }

    public static function write(Product $p, string $action, array $changes = []): void
    {
        if (! SchemaCache::has('product_logs') || ($action === 'update' && ! $changes)) {
            return;
        }
        DB::table('product_logs')->insert([
            'product_id' => $p->id, 'user_id' => auth()->id(), 'action' => $action, 'batch' => self::$batch,
            'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Sets the count and writes it down here as well, so that a change to many products can be taken back whole. */
    public static function stock(Product $p, int $to, string $why): void
    {
        $was = (int) Product::withTrashed()->lockForUpdate()->findOrFail($p->id)->stock;
        if ($to > 0) {
            // goods were counted in: an old "out" mark must not keep them off the shelf
            Product::whereKey($p->id)->where('stock_status', 'out_of_stock')->update(['stock_status' => 'in_stock']);
        }
        if ($was !== $to) {
            ProductStock::move($p->id, $to - $was, 'manual', null, null, $why);
            self::write($p, 'update', ['stock' => [$was, $to]]);
        }
    }

    /** Runs $work with one batch number for everything it changes. */
    public static function together(callable $work): string
    {
        self::$batch = $batch = strtolower(Str::random(12));
        try {
            DB::transaction($work);
        } finally {
            self::$batch = null;
        }

        return $batch;
    }

    /** Takes a batch back. A value somebody has changed again since then is left alone. Returns how many products went back. */
    public static function undo(string $batch): int
    {
        return DB::transaction(function () use ($batch) {
            $done = 0;
            foreach (DB::table('product_logs')->where('batch', $batch)->whereNull('undone_at')->orderByDesc('id')->lockForUpdate()->get() as $row) {
                $p = Product::withTrashed()->find($row->product_id);
                if (! $p) {
                    continue;
                }
                if ($row->action === 'delete' && $p->trashed()) {
                    $p->restore();
                } elseif (in_array($row->action, ['restore', 'create'], true) && ! $p->trashed()) {
                    $p->delete();
                } elseif ($row->action === 'update') {
                    foreach ((array) json_decode((string) $row->changes, true) as $field => [$old, $new]) {
                        if ($field === 'stock') {
                            ProductStock::move($p->id, (int) $old - (int) $new, 'manual', null, null, 'আগের বদল ফেরানো হয়েছে');
                            $p->refresh();
                        } elseif (isset(self::FIELDS[$field]) && self::plain($field, $p->getRawOriginal($field)) === $new) {
                            $p->setRawAttributes([$field => $old] + $p->getAttributes());
                        }
                    }
                    $p->save();
                }
                DB::table('product_logs')->where('id', $row->id)->update(['undone_at' => now()]);
                $done++;
            }

            return $done;
        });
    }

    /** One value as a person reads it. */
    public static function say(string $field, mixed $v): string
    {
        if ($v === null || $v === '') {
            return 'খালি';
        }
        $v = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);

        return match (true) {
            in_array($field, ['price', 'discount_price', 'cost_price'], true) => '৳' . Bn::num($v, fmod((float) $v, 1.0) == 0.0 ? 0 : 2),
            in_array($field, ['is_active', 'is_featured', 'is_draft'], true) => $v ? 'হ্যাঁ' : 'না',
            in_array($field, ['expires_on', 'offer_from', 'offer_until', 'available_on'], true) => Bn::date(substr($v, 0, 10)),
            $field === 'category_id' => \App\Models\ProductCategory::whereKey((int) $v)->value('name') ?? 'মোছা ক্যাটাগরি',
            $field === 'stock_status' => ['in_stock' => 'আছে', 'out_of_stock' => 'নেই', 'pre_order' => 'প্রি-অর্ডার'][$v] ?? $v,
            in_array($field, ['specifications', 'gallery_images', 'description', 'summary', 'cover_image'], true) => 'বদলেছে',
            default => mb_strimwidth(Bn::digits($v), 0, 60, '…'),
        };
    }
}
