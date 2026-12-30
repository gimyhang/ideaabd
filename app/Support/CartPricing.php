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
            'bkash'   => $on('bkash', true)    ? ['label' => 'বিকাশ', 'color' => '#d82a6f', 'number' => $gw['bkash']['number'] ?? $s['bkash_number']] : null,
            'nagad'   => $on('nagad', true)    ? ['label' => 'নগদ', 'color' => '#e8590c', 'number' => $gw['nagad']['number'] ?? $s['nagad_number']] : null,
            'rocket'  => $on('rocket', false)  ? ['label' => 'রকেট', 'color' => '#8b5cf6', 'number' => $gw['rocket']['number'] ?? $s['rocket_number']] : null,
            'cellfin' => $on('cellfin', false) ? ['label' => 'সেলফিন', 'color' => '#059669', 'number' => $gw['cellfin']['number'] ?? ''] : null,
            'upay'    => $on('upay', false)    ? ['label' => 'উপায়', 'color' => '#0284c7', 'number' => $gw['upay']['number'] ?? ''] : null,
        ]);
        foreach ($wallets as $k => &$w) {
            // a merchant number cannot take "send money", and an agent number only "cash out"
            [$w['note'], $w['how']] = self::ACCOUNTS[$gw[$k]['type'] ?? 'personal'] ?? self::ACCOUNTS['personal'];
            $w['number'] = trim((string) $w['number']);
            $w['qr'] = empty($gw[$k]['qr_code']) ? null : (str_starts_with($gw[$k]['qr_code'], 'http') ? $gw[$k]['qr_code'] : asset($gw[$k]['qr_code']));
            $w['help'] = self::ownWords($gw[$k]['instructions'] ?? null);
        }
        unset($w);

        return array_filter($wallets, fn ($w) => $w['number'] !== '');
    }

    /** Kind of wallet account => [what it is called, what the sender picks in the app]. */
    public const ACCOUNTS = ['personal' => ['পার্সোনাল', 'সেন্ড মানি'], 'merchant' => ['মার্চেন্ট', 'পেমেন্ট'], 'agent' => ['এজেন্ট', 'ক্যাশ আউট']];

    /** What the admin wrote for the buyers; the text the settings page came with says nothing new. */
    private static function ownWords(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' || ! preg_match('/[\x{0980}-\x{09FF}]/u', $text) || preg_match('/সেন্ড মানি করে ট্রান|একাউন্ট থেকে সেন্ড মানি|ডিপোজিট স্লিপ বা|ডিপোজিট করে রসিদ|উল্লেখিত নম্বরে বিল|TrxID ও নম্বর দিন/u', $text) ? null : $text;
    }

    /** The admin's note to everybody who is about to order (Admin → Gateways), or null. */
    public static function notice(): ?string
    {
        $text = trim((string) ((self::gateways() ?? [])['global_scripts']['checkout_notice'] ?? ''));

        return $text !== '' && preg_match('/[\x{0980}-\x{09FF}]/u', $text) ? $text : null;
    }

    /** The bank account buyers can pay into: label => value; empty while the account number is not filled in. */
    public static function bankAccount(?array $gw = null): array
    {
        $b = ($gw ?? self::gateways() ?? [])['bank'] ?? [];
        if (empty($b['enabled']) || ! preg_match('/^[\d\s\-]{6,}$/', trim((string) ($b['account_no'] ?? '')))) {
            return [];
        }

        return array_filter(['ব্যাংক' => $b['bank_name'] ?? '', 'হিসাবের নাম' => $b['account_name'] ?? '', 'হিসাব নম্বর' => $b['account_no'], 'শাখা' => $b['branch'] ?? '',
            'রাউটিং' => preg_match('/^\d+$/', (string) ($b['routing'] ?? '')) ? $b['routing'] : ''], fn ($v) => trim((string) $v) !== '');
    }

    /** Ways of paying where the TrxID must come with the order. */
    public static function needsTrx(): array
    {
        return array_values(array_diff(self::MFS, \App\Http\Controllers\PaymentController::bkashReady() ? ['bkash'] : []));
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
        $wallets = self::wallets($s, $gw);
        if (\App\Http\Controllers\PaymentController::bkashReady()) {   // bKash's own page takes the money: no number, no TrxID to type
            $wallets = ['bkash' => ['label' => 'বিকাশ', 'note' => 'বিকাশের পাতায় এখনই পেমেন্ট', 'color' => '#d82a6f']] + $wallets;
        }
        $methods += $wallets;
        if ($bank = self::bankAccount($gw)) {
            $methods['bank'] = ['label' => 'ব্যাংক', 'note' => $bank['ব্যাংক'] ?? 'ব্যাংকে জমা', 'color' => '#475569', 'account' => $bank, 'help' => self::ownWords($gw['bank']['instructions'] ?? null)];
        }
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

    /** What the cart page and the drawer need to know about each way of paying. */
    public static function forBrowser(array $methods): array
    {
        return array_map(fn ($m) => ['label' => $m['label'], 'number' => $m['number'] ?? null, 'how' => $m['how'] ?? null, 'qr' => $m['qr'] ?? null,
            'help' => $m['help'] ?? null, 'account' => empty($m['account']) ? null : array_map(null, array_keys($m['account']), array_values($m['account']))], $methods);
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
