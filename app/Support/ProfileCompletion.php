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
        'author'    => ['bio' => ['Bio', ['bio']], 'nid' => ['NID', ['nid', 'nid_file']], 'payout' => ['Payout', ['payout_details']]],
        'publisher' => ['house' => ['Publisher', ['publisher_name', 'publishing_house_name']], 'license' => ['License', ['trade_license']], 'nid' => ['NID', ['nid', 'nid_file']], 'payout' => ['Payout', ['payout_details']]],
        'seller'    => ['shop' => ['Shop', ['shop_name']], 'license' => ['License', ['trade_license']], 'nid' => ['NID', ['nid', 'nid_file']]],
    ];

    public static function role(User $user): string
    {
        $role = in_array($user->reg_type, ['author', 'publisher', 'seller'], true) ? $user->reg_type : $user->role;

        return in_array($role, ['author', 'publisher', 'seller'], true) ? $role : 'buyer';
    }

    /**
     * @return array{items: array<string, array{label: string, done: bool}>, percent: int, missing: array<string, string>}
     */
    public static function of(User $user): array
    {
        $data = is_array($user->reg_data) ? $user->reg_data : (json_decode((string) $user->reg_data, true) ?: []);
        $has = fn (array $keys) => collect($keys)->contains(fn ($k) => filled($data[$k] ?? null));

        $items = [
            'photo'   => ['label' => 'Photo', 'done' => filled($user->avatar) || $has(['avatar'])],
            'name'    => ['label' => 'Name', 'done' => filled($user->name)],
            'mobile'  => ['label' => 'Mobile', 'done' => filled($user->phone) && (filled($user->phone_verified_at) || !SiteSetting::isPhoneVerificationEnabled())],
            'email'   => ['label' => 'Email', 'done' => filled($user->email) && !str_ends_with((string) $user->email, '@customer.ideaabd.com')],
            'address' => ['label' => 'Address', 'done' => $has(['district']) && $has(['address'])],
        ];
        $roleItems = self::ROLE_ITEMS[self::role($user)] ?? [];
        // a sales representative has no shop or trade licence; who to call and who vouches for them instead
        if (self::role($user) === 'seller' && SellerProfile::type($data) === 'representative') {
            $roleItems = ['emergency' => ['Emergency contact', ['emergency_phone']], 'guarantor' => ['Guarantor', ['guarantor_phone']],
                          'nid' => ['NID', ['nid', 'nid_file']], 'payout' => ['Payout', ['payout_details']]];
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
