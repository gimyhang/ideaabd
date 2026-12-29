<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminDashboardSetting;
use App\Models\Product;

/** What the admin wrote for one shop page: banner, delivery time, return note, questions. Nothing here is made up by the site. */
final class ShopNotes
{
    public const EMPTY = ['banner' => '', 'banner_text' => '', 'banner_link' => '', 'banner_until' => '', 'delivery' => '', 'returns' => '', 'faq' => []];

    public static function of(string $type): array
    {
        $kept = SchemaCache::has('admin_dashboard_settings')
            ? rescue(fn () => AdminDashboardSetting::where('key', 'shop_notes_' . $type)->first()?->value, null, false) : null;

        return array_merge(self::EMPTY, is_array($kept) ? $kept : []);
    }

    public static function save(string $type, array $data, ?int $by): void
    {
        AdminDashboardSetting::updateOrCreate(['key' => 'shop_notes_' . $type], ['value' => array_merge(self::EMPTY, $data), 'updated_by' => $by]);
    }

    /** Is the banner to be shown today? */
    public static function banner(array $notes): bool
    {
        return trim((string) $notes['banner']) !== '' && (! $notes['banner_until'] || $notes['banner_until'] >= now()->toDateString());
    }

    /**
     * The admin's questions, or a few the shop's own settings can answer.
     *
     * @return array<int, array{q:string, a:string}>
     */
    public static function faq(string $type, array $notes, array $s): array
    {
        if ($notes['faq']) {
            return $notes['faq'];
        }
        $tk = fn ($n) => '৳' . Bn::num(round((float) $n));
        $free = (float) $s['free_delivery_threshold'];
        $out = [[
            'q' => 'ডেলিভারি খরচ কত?',
            'a' => "ঢাকার ভেতরে {$tk($s['delivery_dhaka'])}, ঢাকার আশপাশে {$tk($s['delivery_sub'])}, ঢাকার বাইরে {$tk($s['delivery_outside'])}।" . ($free > 0 ? " {$tk($free)} বা তার বেশি কিনলে ডেলিভারি ফ্রি।" : ''),
        ]];
        if ($type === 'grocery' && ($slots = CartPricing::grocerySlots($s))) {
            $out[] = ['q' => 'কোন সময়ে পাব?', 'a' => 'অর্ডার করার সময় সুবিধামতো সময় বেছে নিতে পারবেন: ' . implode(', ', $slots) . '।'];
        }
        $cod = CartPricing::codOn();
        $wallets = CartPricing::payLine(cod: false);
        $out[] = ['q' => 'টাকা কীভাবে দেব?', 'a' => ($cod ? 'পণ্য হাতে পেয়ে নগদে দিতে পারেন' . ($wallets ? '। চাইলে আগে ' . $wallets . '-এও দেওয়া যায়' : '') : ($wallets ? 'অর্ডারের সময় ' . $wallets . '-এ টাকা পাঠিয়ে TrxID দিতে হয়' : 'ফোনে কথা বলে ঠিক করা হয়')) . '।'];
        if (trim((string) $notes['returns']) !== '') {
            $out[] = ['q' => 'পণ্যে সমস্যা থাকলে?', 'a' => trim((string) $notes['returns'])];
        }

        return $out;
    }

    /** @return string[] */
    public static function types(): array
    {
        return array_keys(Product::TYPES);
    }
}
