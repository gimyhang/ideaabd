<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminDashboardSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Admin → পেমেন্ট গেটওয়ে: what the page shows and how it is saved. The page only knows the fields below; anything else
 * already stored (an old custom script, a gateway the site has no code for) stays in the database untouched.
 */
class PayGateways
{
    /** Wallets a buyer sends money to by hand: key => [name, colour]. */
    public const WALLETS = ['bkash' => ['বিকাশ', '#d82a6f'], 'nagad' => ['নগদ', '#e8590c'], 'rocket' => ['রকেট', '#8b5cf6'], 'upay' => ['উপায়', '#0284c7'], 'cellfin' => ['সেলফিন', '#059669']];

    /** Never sent back to the browser: the page says only whether one is kept. */
    public const SECRETS = ['bkash' => ['app_key', 'app_secret', 'password'], 'sslcommerz' => ['store_passwd']];

    private const FIELDS = [
        'bkash' => ['enabled', 'number', 'type', 'instructions', 'mode', 'username', 'app_key', 'app_secret', 'password', 'sandbox'],
        'nagad' => ['enabled', 'number', 'type', 'instructions'], 'rocket' => ['enabled', 'number', 'type', 'instructions'],
        'upay' => ['enabled', 'number', 'type', 'instructions'], 'cellfin' => ['enabled', 'number', 'type', 'instructions'],
        'bank' => ['enabled', 'bank_name', 'account_name', 'account_no', 'branch', 'routing', 'instructions'],
        'sslcommerz' => ['enabled', 'store_id', 'store_passwd', 'sandbox'],
        'cod' => ['enabled'],
        'global_scripts' => ['checkout_notice'],
    ];

    /** Values for the page, secrets left out; `kept` lists the secrets that are stored. */
    public static function forPage(): array
    {
        $s = CartPricing::settings();
        $g = array_replace_recursive([
            'cod' => ['enabled' => true],
            'bkash' => ['enabled' => true, 'number' => $s['bkash_number'], 'type' => 'personal', 'mode' => 'manual', 'sandbox' => false, 'username' => ''],
            'nagad' => ['enabled' => true, 'number' => $s['nagad_number'], 'type' => 'personal'],
            'rocket' => ['enabled' => false, 'number' => $s['rocket_number'], 'type' => 'personal'],
            'upay' => ['enabled' => false, 'number' => '', 'type' => 'personal'],
            'cellfin' => ['enabled' => false, 'number' => '', 'type' => 'personal'],
            'bank' => ['enabled' => false, 'bank_name' => '', 'account_name' => '', 'account_no' => '', 'branch' => '', 'routing' => ''],
            'sslcommerz' => ['enabled' => false, 'store_id' => '', 'sandbox' => false],
            'global_scripts' => ['checkout_notice' => ''],
        ], CartPricing::gateways() ?? []);
        foreach (self::SECRETS as $gw => $keys) {
            $g[$gw]['kept'] = array_values(array_filter($keys, fn ($k) => trim((string) ($g[$gw][$k] ?? '')) !== ''));
            foreach ($keys as $k) {
                unset($g[$gw][$k]);
            }
        }

        return $g;
    }

    /** Checks and stores the page. An empty secret keeps the old one. */
    public static function save(Request $request): void
    {
        $in = (array) $request->input('g', []);
        $old = CartPricing::gateways() ?? [];
        $all = $old;
        $errors = [];

        foreach (self::FIELDS as $gw => $fields) {
            if (! is_array($in[$gw] ?? null)) {
                continue;
            }
            foreach ($fields as $k) {
                if (! array_key_exists($k, $in[$gw]) || is_array($in[$gw][$k])) {
                    continue;
                }
                $v = trim((string) $in[$gw][$k]);
                if (in_array($k, self::SECRETS[$gw] ?? [], true) && $v === '') {
                    continue;
                }
                $all[$gw][$k] = match (true) {
                    in_array($k, ['enabled', 'sandbox'], true) => $v === '1',
                    $k === 'number', $k === 'account_no', $k === 'routing' => trim(Bn::latin($v)),
                    default => mb_substr($v, 0, 1000),
                };
            }
        }

        foreach (self::WALLETS as $gw => [$name]) {
            $all[$gw]['number'] = PhoneNormalizer::toLocal((string) ($all[$gw]['number'] ?? '')) ?: (string) ($all[$gw]['number'] ?? '');
            $n = preg_replace('/[\s\-]+/', '', (string) $all[$gw]['number']);
            $all[$gw]['number'] = $n;
            $all[$gw]['type'] = isset(CartPricing::ACCOUNTS[$all[$gw]['type'] ?? '']) ? $all[$gw]['type'] : 'personal';
            $auto = $gw === 'bkash' && ($all[$gw]['mode'] ?? '') === 'automated';
            // a Rocket account has one more digit at the end
            if (! empty($all[$gw]['enabled']) && ! ($auto && $n === '') && ! preg_match($gw === 'rocket' ? '/^01[3-9]\d{8,9}$/' : '/^01[3-9]\d{8}$/', $n)) {
                $errors["g.$gw.number"] = "{$name}: টাকা নেওয়ার সঠিক নম্বর দিন (01XXXXXXXXX), নয়তো {$name} বন্ধ রাখুন।";
            }
        }
        $all['bkash']['mode'] = ($all['bkash']['mode'] ?? '') === 'automated' ? 'automated' : 'manual';
        $lacks = fn (string $gw, array $keys) => array_filter($keys, fn ($k) => trim((string) ($all[$gw][$k] ?? '')) === '');
        if (! empty($all['bkash']['enabled']) && $all['bkash']['mode'] === 'automated' && $lacks('bkash', ['username', 'password', 'app_key', 'app_secret'])) {
            $errors['g.bkash.mode'] = 'বিকাশের পাতায় পেমেন্ট চালু করতে Username, Password, App Key ও App Secret চারটিই লাগবে।';
        }
        if (! empty($all['sslcommerz']['enabled']) && $lacks('sslcommerz', ['store_id', 'store_passwd'])) {
            $errors['g.sslcommerz.store_id'] = 'কার্ডে পেমেন্ট চালু করতে SSLCommerz-এর Store ID ও Store Password দিন।';
        }
        if (! empty($all['bank']['enabled']) && ! preg_match('/^[\d\s\-]{6,}$/', (string) ($all['bank']['account_no'] ?? ''))) {
            $errors['g.bank.account_no'] = 'ব্যাংকের হিসাব নম্বর দিন, নয়তো ব্যাংক বন্ধ রাখুন।';
        }
        if (! array_filter(['cod', 'bank', 'sslcommerz', ...array_keys(self::WALLETS)], fn ($k) => ! empty($all[$k]['enabled']))) {
            $errors['g'] = 'অন্তত একটি পেমেন্ট পদ্ধতি চালু রাখুন, নইলে কেউ অর্ডার করতে পারবেন না।';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        foreach ([...array_keys(self::WALLETS), 'bank'] as $gw) {
            if ($file = $request->file("qr.$gw")) {
                $all[$gw]['qr_code'] = 'storage/' . \App\Services\ImageOptimizerService::convertAndStore($file, 'settings/qrcodes', 'public', 88, 1200, 1200);
            } elseif ($request->boolean("remove_qr.$gw")) {
                $all[$gw]['qr_code'] = null;
            }
        }

        AdminDashboardSetting::updateOrCreate(['key' => 'payment_gateways'], ['value' => $all, 'updated_by' => auth()->id()]);
        // other pages still read these three from the shop settings
        $shop = AdminDashboardSetting::where('key', 'ecommerce_settings')->first()?->value ?? [];
        foreach (['bkash', 'nagad', 'rocket'] as $gw) {
            if ($all[$gw]['number'] !== '') {
                $shop[$gw . '_number'] = $all[$gw]['number'];
            }
        }
        AdminDashboardSetting::updateOrCreate(['key' => 'ecommerce_settings'], ['value' => $shop, 'updated_by' => auth()->id()]);
        SiteSetting::clearCache();
    }
}
