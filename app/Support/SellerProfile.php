<?php

namespace App\Support;

/**
 * What a seller has to tell us. One list, used by the KYC page, the admin's edit form, the validation
 * and the printed application form.
 *
 * Two kinds of seller: a sales representative (a person; no trade licence) and a business
 * (a shop or company; trade licence required).
 */
class SellerProfile
{
    public const TYPES = ['representative' => 'বিক্রয় প্রতিনিধি (ব্যক্তি)', 'business' => 'প্রতিষ্ঠান / বুকশপ'];

    /** form group => heading on the KYC page and admin form */
    public const GROUPS = [
        'personal'  => 'ব্যক্তিগত তথ্য',
        'work'      => 'কাজের তথ্য',
        'business'  => 'প্রতিষ্ঠানের তথ্য',
        'emergency' => 'জরুরি যোগাযোগ ও জামিনদার',
    ];

    /** form group => section of the printed application form */
    public const SHEET_SECTIONS = [
        'personal'  => 'ব্যক্তিগত তথ্য',
        'work'      => 'প্রতিষ্ঠান ও পেশাগত তথ্য',
        'business'  => 'প্রতিষ্ঠান ও পেশাগত তথ্য',
        'emergency' => 'জরুরি যোগাযোগ ও জামিনদার',
    ];

    /** key => [group, label, input type, only for this seller type (null = both), choices] */
    public const FIELDS = [
        'father_name'          => ['personal', 'পিতার নাম', 'text', null],
        'mother_name'          => ['personal', 'মাতার নাম', 'text', null],
        'dob'                  => ['personal', 'জন্মতারিখ', 'date', null],
        'gender'               => ['personal', 'লিঙ্গ', 'select', null, ['পুরুষ', 'নারী', 'অন্যান্য']],
        'blood_group'          => ['personal', 'রক্তের গ্রুপ', 'select', null, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']],
        'education'            => ['personal', 'শিক্ষাগত যোগ্যতা', 'text', null],
        'permanent_address'    => ['personal', 'স্থায়ী ঠিকানা', 'textarea', null],

        'sales_area'           => ['work', 'কাজের এলাকা / টেরিটরি', 'text', null],
        'experience'           => ['work', 'বিক্রয় অভিজ্ঞতা', 'text', null],

        'shop_name'            => ['business', 'দোকানের নাম', 'text', 'business'],
        'ownership_type'       => ['business', 'মালিকানার ধরন', 'select', 'business', ['একক মালিকানা', 'অংশীদারি', 'লিমিটেড কোম্পানি']],
        'owner_name'           => ['business', 'স্বত্বাধিকারী', 'text', 'business'],
        'trade_license'        => ['business', 'ট্রেড লাইসেন্স নম্বর', 'text', 'business'],
        'trade_license_expiry' => ['business', 'লাইসেন্সের মেয়াদ', 'date', 'business'],
        'tin'                  => ['business', 'টিআইএন (TIN)', 'text', 'business'],
        'bin'                  => ['business', 'বিআইএন / ভ্যাট নম্বর', 'text', 'business'],
        'established'          => ['business', 'প্রতিষ্ঠার বছর', 'text', 'business'],

        'emergency_name'       => ['emergency', 'জরুরি যোগাযোগের নাম', 'text', null],
        'emergency_relation'   => ['emergency', 'তার সাথে সম্পর্ক', 'text', null],
        'emergency_phone'      => ['emergency', 'জরুরি মোবাইল নম্বর', 'tel', null],
        'guarantor_name'       => ['emergency', 'জামিনদার / রেফারেন্সের নাম', 'text', 'representative'],
        'guarantor_relation'   => ['emergency', 'জামিনদারের পেশা ও সম্পর্ক', 'text', 'representative'],
        'guarantor_phone'      => ['emergency', 'জামিনদারের মোবাইল', 'tel', 'representative'],
        'guarantor_nid'        => ['emergency', 'জামিনদারের এনআইডি', 'text', 'representative'],
    ];

    /** Identity numbers: shown in full only to staff allowed to open identity papers. */
    public const IDENTITY_FIELDS = ['guarantor_nid'];

    /** Scanned copies: key => [label, only for this seller type]. Kept on the private disk. */
    public const FILES = [
        'trade_license_file' => ['ট্রেড লাইসেন্সের কপি', 'business'],
        'guarantor_nid_file' => ['জামিনদারের এনআইডির কপি', 'representative'],
    ];

    /** Keep the copies that fit the seller's type; an earlier one stays unless a new one is sent. */
    public static function storeFiles(\Illuminate\Http\Request $request, array $regData): array
    {
        $request->validate(array_map(fn () => ['nullable', ...explode('|', PrivateDocs::RULE)], self::FILES));
        $type = self::type($regData);
        foreach (self::FILES as $key => [, $only]) {
            if ($request->hasFile($key) && ($type === null || $type === $only)) {
                $regData[$key] = PrivateDocs::store($request->file($key));
            }
        }

        return $regData;
    }

    /** A year typed in Bangla digits is still a year; without this the whole form, files included, would be refused. */
    public static function latinYear(\Illuminate\Http\Request $request): void
    {
        if (is_string($year = $request->input('established'))) {
            $request->merge(['established' => trim(strtr($year, array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9))))]);
        }
    }

    /** The seller type on file. An account that already gave a licence before types existed counts as a business. */
    public static function type(array $data): ?string
    {
        if (isset(self::TYPES[$data['seller_type'] ?? ''])) {
            return $data['seller_type'];
        }

        return filled($data['trade_license'] ?? null) ? 'business' : null;
    }

    public static function appliesTo(string $key, ?string $type): bool
    {
        $only = self::FIELDS[$key][3] ?? null;

        return $only === null || $type === null || $only === $type;
    }

    public static function rules(): array
    {
        $rules = ['seller_type' => ['nullable', 'in:' . implode(',', array_keys(self::TYPES))]];
        foreach (self::FIELDS as $key => $field) {
            $rules[$key] = match ($field[2]) {
                'date'     => ['nullable', 'date'],
                'select'   => ['nullable', 'in:' . implode(',', $field[4])],
                'textarea' => ['nullable', 'string', 'max:500'],
                'tel'      => ['nullable', 'string', 'max:25'],
                default    => ['nullable', 'string', 'max:255'],
            };
        }

        return $rules;
    }

    /**
     * Copy the submitted seller fields into reg_data. A field that was not sent is left alone, an emptied one is cleared.
     * A sales representative carries no business details.
     */
    public static function apply(array $regData, array $input): array
    {
        if (filled($input['seller_type'] ?? null)) {
            $regData['seller_type'] = $input['seller_type'];
        }
        $type = self::type($regData);

        foreach (self::FIELDS as $key => $field) {
            if ($field[3] === 'business' && $type === 'representative') {
                unset($regData[$key]);
            } elseif (array_key_exists($key, $input)) {
                $regData[$key] = $input[$key];
            }
        }

        return $regData;
    }
}
