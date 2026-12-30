<?php

namespace App\Support;

use App\Models\User;

/**
 * How complete an account's profile is. Sign-up asks only what is needed to open the account;
 * everything else is filled in later on My Account → KYC, and this says what is still missing.
 * Every item here can be filled on that page, so 100% is always reachable.
 */
class ProfileCompletion
{
    /** Role-specific items on top of the common ones: key => [label, reg_data keys that count]. */
    private const ROLE_ITEMS = [
        'author'    => ['bio' => ['বায়ো', ['bio']], 'nid' => ['NID', ['nid', 'nid_file']], 'payout' => ['পেমেন্ট', ['payout_details']]],
        'publisher' => ['house' => ['প্রকাশনী', ['publisher_name', 'publishing_house_name']], 'license' => ['ট্রেড লাইসেন্স', ['trade_license']], 'nid' => ['NID', ['nid', 'nid_file']], 'payout' => ['পেমেন্ট', ['payout_details']]],
        'seller'    => ['shop' => ['প্রতিষ্ঠান', ['shop_name']], 'license' => ['ট্রেড লাইসেন্স', ['trade_license']], 'nid' => ['NID', ['nid', 'nid_file']]],
    ];

    private const REPRESENTATIVE_ITEMS = [
        'emergency' => ['জরুরি যোগাযোগ', ['emergency_phone']], 'guarantor' => ['জামিনদার', ['guarantor_phone']],
        'nid' => ['NID', ['nid', 'nid_file']], 'payout' => ['পেমেন্ট', ['payout_details']],
    ];

    /** What the office needs from each kind before approval, for the sign-up page: read from the same lists, so both always agree. */
    public static function needs(string $role): array
    {
        return array_column($role === 'seller' ? self::REPRESENTATIVE_ITEMS : (self::ROLE_ITEMS[$role] ?? []), 0);
    }

    public static function role(User $user): string
    {
        $role = AccountRole::main($user);

        return in_array($role, AccountRole::PORTAL, true) ? $role : 'buyer';
    }

    /**
     * @return array{items: array<string, array{label: string, done: bool}>, percent: int, missing: array<string, string>}
     */
    public static function of(User $user): array
    {
        $data = is_array($user->reg_data) ? $user->reg_data : (json_decode((string) $user->reg_data, true) ?: []);
        $has = fn (array $keys) => collect($keys)->contains(fn ($k) => filled($data[$k] ?? null));

        $items = [
            'photo'   => ['label' => 'ছবি', 'done' => filled($user->avatar) || $has(['avatar'])],
            'name'    => ['label' => 'নাম', 'done' => filled($user->name)],
            'mobile'  => ['label' => 'মোবাইল', 'done' => filled($user->phone) && (filled($user->phone_verified_at) || !SiteSetting::isPhoneVerificationEnabled())],
            'email'   => ['label' => 'ইমেইল', 'done' => filled($user->email) && !str_ends_with((string) $user->email, '@customer.ideaabd.com')],
            'address' => ['label' => 'ঠিকানা', 'done' => $has(['district']) && $has(['address'])],
        ];
        $roleItems = self::ROLE_ITEMS[self::role($user)] ?? [];
        // a sales representative has no shop or trade licence; who to call and who vouches for them instead
        if (self::role($user) === 'seller' && SellerProfile::type($data) === 'representative') {
            $roleItems = self::REPRESENTATIVE_ITEMS;
        }
        foreach ($roleItems as $key => [$label, $keys]) {
            $items[$key] = ['label' => $label, 'done' => $has($keys)];
        }

        $done = count(array_filter($items, fn ($i) => $i['done']));

        return [
            'items'   => $items,
            'percent' => (int) floor($done / count($items) * 100),
            'missing' => array_map(fn ($i) => $i['label'], array_filter($items, fn ($i) => !$i['done'])),
        ];
    }
}
