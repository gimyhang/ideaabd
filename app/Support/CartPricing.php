<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminDashboardSetting;
use App\Models\Coupon;

/**
 * Shop prices beyond the items themselves: delivery fee, free delivery, the threshold offer and the coupon.
 * One place for the rules the cart page shows (public/js/cart-page.js mirrors them for the live total)
 * and the checkout charges (CartController::checkout).
 */
class CartPricing
{
    public const DEFAULTS = [
        'delivery_dhaka'           => 50,
        'delivery_sub'             => 100,
        'delivery_outside'         => 120,
        'gift_wrap_fee'            => 20,
        'free_delivery_threshold'  => 1500,
        'bkash_number'             => '01558712810',
        'nagad_number'             => '01558712810',
        'rocket_number'            => '01558712810',
        'coupon_enabled'           => false,
        'coupon_code'              => 'IDEA2026',
        'coupon_type'              => 'percent',          // percent | fixed
        'coupon_discount'          => 10,
        'coupon_min_order'         => 500,
        'coupon_description'       => 'বিশেষ কুপন ছাড়',
        'threshold_offer_enabled'  => false,
        'threshold_offer_amount'   => 1000,
        'threshold_offer_type'     => 'free_delivery',    // free_delivery | flat_discount | percent_discount
        'threshold_offer_discount' => 100,
        'threshold_offer_title'    => '',
        'points_value'             => 0,                  // taka one loyalty point is worth at checkout; 0 = points cannot be spent
        'weight_free_kg'           => 2,                  // covered by the delivery fee
        'weight_fee_per_kg'        => 0,                  // for every further kilogram; 0 = weight does not matter
        'grocery_slots'            => '',                 // delivery times offered for grocery, one per line
    ];

    /** Mobile-banking methods: the buyer sends money first and gives the TrxID. */
    public const MFS = ['bkash', 'nagad', 'rocket', 'cellfin', 'upay'];

    public const AREAS = ['dhaka' => 'delivery_dhaka', 'dhaka_sub' => 'delivery_sub', 'outside' => 'delivery_outside'];

    /** Shop settings from Admin → E-commerce, with defaults for anything not set. */
    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, self::stored('ecommerce_settings'));
    }

    /** Payment options from Admin → Gateways (null when never saved). */
    public static function gateways(): ?array
    {
        $stored = self::stored('payment_gateways');

        return $stored ?: null;
    }

    /**
     * Mobile-banking wallets the shop takes money on (Admin → Gateways), each with the number to send
     * to. bKash and Nagad are on unless switched off; a wallet without a number is left out.
     * key => ['label', 'note', 'color', 'number'].
     */
    public static function wallets(?array $s = null, ?array $gw = null): array
    {
        $s ??= self::settings();
        $gw ??= self::gateways() ?? [];
        $on = fn (string $k, bool $default) => (bool) ($gw[$k]['enabled'] ?? $default);

        $wallets = array_filter([
            'bkash'   => $on('bkash', true)    ? ['label' => 'বিকাশ', 'note' => ucfirst($gw['bkash']['type'] ?? 'Personal'), 'color' => '#d82a6f', 'number' => $gw['bkash']['number'] ?? $s['bkash_number']] : null,
            'nagad'   => $on('nagad', true)    ? ['label' => 'নগদ', 'note' => ucfirst($gw['nagad']['type'] ?? 'Personal'), 'color' => '#e8590c', 'number' => $gw['nagad']['number'] ?? $s['nagad_number']] : null,
            'rocket'  => $on('rocket', false)  ? ['label' => 'রকেট', 'note' => 'DBBL', 'color' => '#8b5cf6', 'number' => $gw['rocket']['number'] ?? $s['rocket_number']] : null,
            'cellfin' => $on('cellfin', false) ? ['label' => 'সেলফিন', 'note' => 'IBBL', 'color' => '#059669', 'number' => $gw['cellfin']['number'] ?? '01726976982'] : null,
            'upay'    => $on('upay', false)    ? ['label' => 'উপায়', 'note' => 'UCB', 'color' => '#0284c7', 'number' => $gw['upay']['number'] ?? '01558712810'] : null,
        ]);

        return array_filter($wallets, fn ($w) => trim((string) $w['number']) !== '');
    }

    /** Is cash on delivery on? (Admin → পেমেন্ট; on until switched off) */
    public static function codOn(?array $gw = null): bool
    {
        return (bool) (($gw ?? self::gateways() ?? [])['cod']['enabled'] ?? true);
    }

    /**
     * Every way a buyer can pay today: the cart page, the quick form, the checkout and the texts of the site all read this.
     * key => ['label', 'note', 'color', 'number'?].
     */
    public static function payMethods(?array $s = null): array
    {
        $gw = self::gateways() ?? [];
        $methods = self::codOn($gw) ? ['cod' => ['label' => $gw['cod']['name'] ?? 'ক্যাশ অন ডেলিভারি', 'note' => 'পণ্য হাতে পেয়ে টাকা', 'color' => '#16a34a']] : [];
        $methods += self::wallets($s, $gw);
        if (\App\Http\Controllers\PaymentController::cardReady()) {
            $methods['card'] = ['label' => 'কার্ড / অনলাইন', 'note' => 'Visa, Mastercard ও ব্যাংক', 'color' => '#1d4ed8'];
        }

        return $methods;
    }

    /** What is picked for the buyer: cash on delivery; bKash when that is off; else the only way there is. */
    public static function firstMethod(array $methods): ?string
    {
        foreach (['cod', 'bkash'] as $k) {
            if (isset($methods[$k])) {
                return $k;
            }
        }

        return count($methods) === 1 ? array_key_first($methods) : null;
    }

    /** "ক্যাশ অন ডেলিভারি, বিকাশ ও নগদ": only what is switched on. */
    public static function payLine(bool $cod = true): string
    {
        $names = array_map(fn ($k, $m) => $k === 'cod' ? 'ক্যাশ অন ডেলিভারি' : ($k === 'card' ? 'কার্ড' : $m['label']), array_keys($all = self::payMethods()), $all);
        $names = array_values($cod ? $names : array_diff($names, ['ক্যাশ অন ডেলিভারি']));
        $last = array_pop($names);

        return $names ? implode(', ', $names) . ' ও ' . $last : (string) $last;
    }

    /** Is there any coupon a buyer could type? */
    public static function couponsOn(array $s): bool
    {
        return ! empty($s['coupon_enabled']) || (SchemaCache::has('coupons') && Coupon::where('is_active', true)->exists());
    }

    /** Extra delivery charge of a heavy parcel. */
    public static function weightFee(int $grams, array $s): float
    {
        $over = $grams / 1000 - max(0.0, (float) $s['weight_free_kg']);

        return $over > 0 ? ceil($over) * max(0.0, (float) $s['weight_fee_per_kg']) : 0.0;
    }

    /** @return string[] delivery times a grocery buyer can pick from */
    public static function grocerySlots(?array $s = null): array
    {
        $s ??= self::settings();

        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $s['grocery_slots']) ?: [])));
    }

    public static function deliveryFee(string $area, array $s): float
    {
        return (float) ($s[self::AREAS[$area] ?? 'delivery_outside'] ?? 0);
    }

    /**
     * The threshold offer for this subtotal: ['discount' => taka off, 'free_delivery' => bool].
     */
    public static function offer(float $subtotal, array $s): array
    {
        $none = ['discount' => 0.0, 'free_delivery' => false];
        if (empty($s['threshold_offer_enabled']) || $subtotal < (float) $s['threshold_offer_amount']) {
            return $none;
        }
        $value = (float) $s['threshold_offer_discount'];

        return match ($s['threshold_offer_type']) {
            'free_delivery'    => ['discount' => 0.0, 'free_delivery' => true],
            'flat_discount'    => ['discount' => min($subtotal, $value), 'free_delivery' => false],
            'percent_discount' => ['discount' => round($subtotal * $value / 100), 'free_delivery' => false],
            default            => $none,
        };
    }

    /**
     * Checks a coupon code against this subtotal.
     * Returns ['ok' => true, 'code', 'discount', 'type', 'rate'] or ['ok' => false, 'message'].
     */
    public static function coupon(?string $code, float $subtotal, array $s, array $lines = [], ?string $phone = null): array
    {
        $code = Coupon::clean($code);
        // the coupons made one by one in the admin panel come first, then the single coupon of the shop settings
        if ($code !== '' && SchemaCache::has('coupons') && ($own = Coupon::where('code', $code)->first())) {
            return $own->check(array_map(fn ($l) => ['kind' => $l['kind'], 'id' => $l['id'], 'total' => $l['price'] * $l['qty']], $lines), $subtotal, $phone);
        }
        $config = strtoupper(trim((string) $s['coupon_code']));
        $min = (float) $s['coupon_min_order'];

        if (empty($s['coupon_enabled'])) {
            return ['ok' => false, 'message' => 'কুপন কোডটি সঠিক নয়।'];
        }
        if ($code === '' || $code !== $config) {
            return ['ok' => false, 'message' => 'কুপন কোডটি সঠিক নয়।'];
        }
        if ($subtotal < $min) {
            return ['ok' => false, 'message' => 'এই কুপনের জন্য অন্তত ৳' . Bn::num(round($min)) . '-এর অর্ডার লাগবে।'];
        }

        $rate = (float) $s['coupon_discount'];
        $type = $s['coupon_type'] === 'fixed' ? 'fixed' : 'percent';

        return [
            'ok'       => true,
            'code'     => $config,
            'type'     => $type,
            'rate'     => $rate,
            'discount' => $type === 'percent' ? round($subtotal * $rate / 100) : min($subtotal, $rate),
        ];
    }

    private static function stored(string $key): array
    {
        if (! SchemaCache::has('admin_dashboard_settings')) {
            return [];
        }
        $value = rescue(fn () => AdminDashboardSetting::where('key', $key)->first()?->value, null, false);

        return is_array($value) ? $value : [];
    }
}
