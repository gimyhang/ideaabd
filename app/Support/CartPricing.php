<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminDashboardSetting;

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
    public static function coupon(?string $code, float $subtotal, array $s): array
    {
        $code = strtoupper(trim((string) $code));
        $config = strtoupper(trim((string) $s['coupon_code']));
        $min = (float) $s['coupon_min_order'];

        if (empty($s['coupon_enabled'])) {
            return ['ok' => false, 'message' => 'এখন কোনো কুপন চালু নেই।'];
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
