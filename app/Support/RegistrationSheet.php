<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Everything an applicant submitted, grouped the way a paper application form reads:
 * personal details, contact and address, organisation, online and payment, then anything else.
 *
 * Used by the admin's application details (flat list) and the printed application form.
 * Secrets (passwords, OTPs, tokens), stored file paths and form plumbing are never included.
 * The identity number is shown in full only when $fullIdentity is true (staff allowed to open the NID copy).
 */
class RegistrationSheet
{
    /** section title => [label => reg_data keys, first filled one wins] */
    private const SECTIONS = [
        'ব্যক্তিগত তথ্য' => [
            'পূর্ণ নাম' => ['full_name'], 'বাংলা নাম' => ['name_bn', 'name_bangla', 'author_name_bn', 'author_name'],
            'ইংরেজি নাম' => ['name_en', 'name_english', 'author_name_en'], 'লেখকনাম' => ['pen_name'],
            'পিতার নাম' => ['father_name'], 'মাতার নাম' => ['mother_name'], 'জন্মতারিখ' => ['dob'], 'পেশা' => ['profession'],
        ],
        'যোগাযোগ ও ঠিকানা' => [
            'বর্তমান ঠিকানা' => ['present_address', 'address'], 'স্থায়ী ঠিকানা' => ['permanent_address'],
            'থানা / উপজেলা' => ['thana'], 'জেলা' => ['district', 'city'], 'পোস্ট কোড' => ['post_code'],
            'দেশ' => ['country'], 'দেশের কোড' => ['country_code'], 'অঞ্চল' => ['zone'],
        ],
        'প্রতিষ্ঠান ও পেশাগত তথ্য' => [
            'প্রকাশনা প্রতিষ্ঠান' => ['publisher_name', 'publishing_house_name'], 'স্বত্বাধিকারী' => ['publisher_owner_name'],
            'দোকানের নাম' => ['shop_name'], 'যোগাযোগের ব্যক্তি' => ['contact_person'],
            'প্রতিষ্ঠার বছর' => ['established', 'established_year'],
            'ট্রেড লাইসেন্স' => ['trade_license', 'seller_trade_license'], 'ট্রেড লাইসেন্স নম্বর' => ['trade_license_no'],
            'বিভাগ' => ['categories', 'category'], 'লেখার বিষয়' => ['genres', 'genre'],
            'পরিচিতি' => ['bio'], 'বিবরণ' => ['description'],
        ],
        'অনলাইন ও পেমেন্ট' => [
            'ওয়েবসাইট' => ['website'], 'ফেসবুক' => ['facebook'], 'ইউটিউব' => ['youtube'], 'টুইটার' => ['twitter'],
            'পেমেন্টের মাধ্যম' => ['payout_account_type', 'payout_type', 'payout_method'],
            'পেমেন্ট অ্যাকাউন্ট' => ['payout_account_details', 'payout_details', 'payout_number'],
        ],
    ];

    public const OTHER = 'অন্যান্য তথ্য';

    /** Answers that belong to one role only. What an account gave for a role it no longer has is listed apart. */
    private const ROLE_FIELDS = [
        'seller' => ['shop_name', 'seller_type', 'sales_area', 'experience', 'ownership_type', 'owner_name', 'seller_trade_license', 'zone'],
        'publisher' => ['publisher_name', 'publishing_house_name', 'publisher_owner_name'],
        'author' => ['pen_name', 'genre', 'genres'],
    ];

    public const EARLIER = 'অন্য ভূমিকার আগের তথ্য';

    private const IDENTITY_KEYS = ['nid', 'nid_or_passport', 'nid_number', 'identity'];

    /** Shown elsewhere on the form, or internal ids that mean nothing on paper. */
    private const SKIP = ['name', 'email', 'phone', 'mobile', 'role', 'reg_type', 'reg_status', 'author_id', 'publisher_id',
                          'seller_id', 'user_id', 'kyc_submitted_at', 'profile_update_status', 'terms_agreed', 'requested_role'];

    /** Secrets, files and form plumbing: never printed. */
    private const HIDDEN = '/(pass(word)?|otp|token|secret|captcha|_hp|hp_field|honeypot|^b_check|^remember$|^robots$|^viewport$|^slug_preview$|^has_custom_password$|^password_set_at$|^nid_file$|^avatar$|^logo$|_file$|_path$|^_)/i';

    public static function typeLabel(?string $type): ?string
    {
        return AccountRole::label($type);
    }

    public static function statusLabel(?string $status): ?string
    {
        return ['approved' => 'অনুমোদিত', 'pending' => 'অপেক্ষমাণ', 'rejected' => 'বাতিল'][$status] ?? $status;
    }

    /** Application facts: type, status, dates, contact. */
    public static function meta(User $user): array
    {
        return array_filter([
            'আবেদনকারী' => $user->name,
            'আবেদনের ধরন' => AccountRole::label(AccountRole::main($user)),
            'আবেদনের অবস্থা' => self::statusLabel($user->reg_status),
            'অ্যাকাউন্ট' => $user->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়',
            'আবেদনের তারিখ' => $user->created_at?->format('d-m-Y'),
            'অনুমোদনের তারিখ' => $user->approved_at ? Carbon::parse($user->approved_at)->format('d-m-Y') : null,
            'মোবাইল' => $user->phone,
            'ইমেইল' => $user->email,
        ], fn ($v) => filled($v));
    }

    /**
     * @return array<string, array<string, string>>  section title => [label => value]; empty sections left out
     */
    public static function sections(User $user, ?array $fields = null, bool $fullIdentity = false, bool $withBlanks = false): array
    {
        $fields ??= is_array($user->reg_data) ? $user->reg_data : (json_decode((string) $user->reg_data, true) ?: []);
        $used = array_merge(self::SKIP, self::IDENTITY_KEYS);
        $out = [];

        // A seller's own questions (see SellerProfile) are listed under their Bangla labels; on the printed form an
        // unanswered one stays as an empty row, so it can be seen (and written in) rather than silently missing.
        $seller = AccountRole::main($user) === 'seller' || in_array('seller', AccountRole::extras($user), true);
        $sellerType = $seller ? SellerProfile::type($fields) : null;
        $sellerKeys = $seller ? array_merge(array_keys(SellerProfile::FIELDS), ['seller_type', 'seller_trade_license']) : [];
        $used = array_merge($used, $sellerKeys);

        $earlier = [];
        foreach (AccountRole::isStaff($user) ? [] : self::ROLE_FIELDS as $role => $keys) {
            if ($role === AccountRole::main($user) || in_array($role, AccountRole::extras($user), true)) {
                continue;
            }
            foreach ($keys as $key) {
                if (($value = self::text($fields[$key] ?? null)) !== null) {
                    $earlier[self::fieldLabel($key) . ' (' . AccountRole::label($role) . ')'] ??= $key === 'seller_type' ? (SellerProfile::TYPES[$value] ?? $value) : $value;
                    unset($fields[$key]);
                }
            }
        }

        foreach (self::SECTIONS as $title => $labels) {
            foreach ($labels as $label => $keys) {
                if ($seller && array_intersect($keys, $sellerKeys)) {
                    continue;
                }
                $used = array_merge($used, $keys);
                foreach ($keys as $key) {
                    if (($value = self::text($fields[$key] ?? null)) !== null) {
                        $out[$title][$label] = $value;
                        break;
                    }
                }
            }
        }

        if ($seller) {
            if ($sellerType || $withBlanks) {
                $out['প্রতিষ্ঠান ও পেশাগত তথ্য']['সেলারের ধরন'] = SellerProfile::TYPES[$sellerType] ?? '';
            }
            foreach (SellerProfile::FIELDS as $key => [$group, $label]) {
                if (!SellerProfile::appliesTo($key, $sellerType)) {
                    continue;
                }
                $value = self::text($fields[$key] ?? ($key === 'trade_license' ? ($fields['seller_trade_license'] ?? null) : null));
                if ($value !== null && !$fullIdentity && in_array($key, SellerProfile::IDENTITY_FIELDS, true)) {
                    $value = self::masked($value);
                }
                if ($value !== null || $withBlanks) {
                    $out[SellerProfile::SHEET_SECTIONS[$group]][$label] = $value ?? '';
                }
            }
        }

        // identity number goes with the personal details
        foreach (self::IDENTITY_KEYS as $key) {
            if (($identity = self::text($fields[$key] ?? null)) !== null) {
                $out['ব্যক্তিগত তথ্য']['এনআইডি / পাসপোর্ট'] = $fullIdentity ? trim($identity) : self::masked($identity);
                break;
            }
        }

        foreach ($fields as $key => $value) {
            if (!is_string($key) || in_array($key, $used, true) || preg_match(self::HIDDEN, $key)) {
                continue;
            }
            if (($value = self::text($value)) !== null) {
                $out[self::OTHER][ucfirst(str_replace('_', ' ', $key))] = $value;
            }
        }

        // keep the paper order: the fixed sections first, then "other"
        $order = ['ব্যক্তিগত তথ্য', 'যোগাযোগ ও ঠিকানা', 'প্রতিষ্ঠান ও পেশাগত তথ্য', 'জরুরি যোগাযোগ ও জামিনদার', 'অনলাইন ও পেমেন্ট', self::OTHER];

        return array_filter(array_merge(array_fill_keys($order, []), $out, [self::EARLIER => $earlier]));
    }

    private static function fieldLabel(string $key): string
    {
        foreach (self::SECTIONS as $labels) {
            foreach ($labels as $label => $keys) {
                if (in_array($key, $keys, true)) {
                    return $label;
                }
            }
        }

        return SellerProfile::FIELDS[$key][1] ?? ['seller_type' => 'সেলারের ধরন', 'seller_trade_license' => 'ট্রেড লাইসেন্স'][$key] ?? $key;
    }

    private static function masked(string $identity): string
    {
        $identity = trim($identity);

        return '••••' . (mb_strlen($identity) > 4 ? ' ' . mb_substr($identity, -4) : '');
    }

    private static function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter(Arr::flatten($value), 'is_scalar'));
        }
        if (is_bool($value)) {
            return $value ? 'হ্যাঁ' : 'না';
        }

        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }
}
