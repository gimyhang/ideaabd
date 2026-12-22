@php
    $fields = $fields ?? (array) $user->reg_data;
    $type = $user->reg_type ?: $user->role;
    $status = $user->reg_status;
    $rows = [
        'আবেদনকারী' => $user->name,
        'আবেদনের ধরন' => ['author' => 'লেখক', 'publisher' => 'প্রকাশক', 'seller' => 'বিক্রেতা', 'buyer' => 'ক্রেতা', 'customer' => 'গ্রাহক'][$type] ?? $type,
        'আবেদনের অবস্থা' => ['approved' => 'অনুমোদিত', 'pending' => 'অপেক্ষমাণ', 'rejected' => 'প্রত্যাখ্যাত'][$status] ?? $status,
        'অ্যাকাউন্ট' => $user->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়',
        'আবেদনের তারিখ' => $user->created_at?->format('d-m-Y'),
        'অনুমোদনের তারিখ' => $user->approved_at ? \Illuminate\Support\Carbon::parse($user->approved_at)->format('d-m-Y') : null,
        'মোবাইল' => $user->phone, 'ইমেইল' => $user->email,
    ];
    $labels = [
        'পূর্ণ নাম' => ['full_name'], 'বাংলা নাম' => ['name_bn', 'name_bangla', 'author_name_bn', 'author_name'],
        'ইংরেজি নাম' => ['name_en', 'name_english', 'author_name_en'], 'ছদ্মনাম' => ['pen_name'],
        'পেশা' => ['profession'], 'জন্মতারিখ' => ['dob'], 'পিতার নাম' => ['father_name'], 'মাতার নাম' => ['mother_name'],
        'প্রকাশনা প্রতিষ্ঠান' => ['publisher_name', 'publishing_house_name'], 'স্বত্বাধিকারী' => ['publisher_owner_name'],
        'দোকানের নাম' => ['shop_name'], 'প্রতিষ্ঠার বছর' => ['established'], 'ট্রেড লাইসেন্স' => ['trade_license'],
        'বর্তমান ঠিকানা' => ['present_address', 'address'], 'স্থায়ী ঠিকানা' => ['permanent_address'],
        'থানা' => ['thana'], 'জেলা' => ['district', 'city'], 'পোস্ট কোড' => ['post_code'], 'দেশ' => ['country'],
        'লেখার বিষয়' => ['genres', 'genre'], 'পরিচিতি' => ['bio'], 'ওয়েবসাইট' => ['website'],
        'ফেসবুক' => ['facebook'], 'ইউটিউব' => ['youtube'], 'টুইটার' => ['twitter'], 'অঞ্চল' => ['zone'],
        'যোগাযোগের ব্যক্তি' => ['contact_person'], 'বিভাগ' => ['categories', 'category'],
        'ট্রেড লাইসেন্স নম্বর' => ['trade_license_no'], 'প্রতিষ্ঠার সাল' => ['established_year'],
        'প্রকাশনীর নাম' => ['publisher_name'], 'বিবরণ' => ['description'],
        'পেমেন্টের মাধ্যম' => ['payout_account_type', 'payout_method'], 'পেমেন্ট অ্যাকাউন্ট' => ['payout_account_details', 'payout_number'],
        'দেশের কোড' => ['country_code'],
    ];
    $toText = function ($value) {
        if (is_array($value)) {
            $value = implode(', ', array_filter(\Illuminate\Support\Arr::flatten($value), 'is_scalar'));
        }
        if (is_bool($value)) {
            return $value ? 'হ্যাঁ' : 'না';
        }
        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    };
    // already in the top rows, or internal ids that mean nothing on paper
    $shown = ['name', 'email', 'phone', 'mobile', 'role', 'reg_type', 'reg_status', 'author_id', 'publisher_id', 'seller_id', 'user_id'];
    foreach ($labels as $label => $keys) {
        foreach ($keys as $key) {
            $value = $toText($fields[$key] ?? null);
            if ($value !== null) {
                $rows[$label] = $value;
                $shown = array_merge($shown, $keys);
                break;
            }
        }
    }

    // Identity number: in full for staff who may open the NID copy, masked for view-only staff.
    $identityKeys = ['nid', 'nid_or_passport', 'nid_number', 'identity'];
    $shown = array_merge($shown, $identityKeys);
    $identity = null;
    foreach ($identityKeys as $key) {
        if (($identity = $toText($fields[$key] ?? null)) !== null) {
            break;
        }
    }
    if ($identity !== null) {
        $identity = trim($identity);
        $rows['এনআইডি / পাসপোর্ট'] = auth()->user()?->hasPermission('users.manage')
            ? $identity
            : '••••' . (mb_strlen($identity) > 4 ? ' ' . mb_substr($identity, -4) : '');
    }

    // Everything else the applicant submitted, except secrets, files and form plumbing.
    $hidden = '/(pass(word)?|otp|token|secret|captcha|_hp|hp_field|honeypot|^b_check|^remember$|^robots$|^viewport$|^slug_preview$|^has_custom_password$|^password_set_at$|^nid_file$|^avatar$|^logo$|_file$|_path$|^_)/i';
    foreach ($fields as $key => $value) {
        if (!is_string($key) || in_array($key, $shown, true) || preg_match($hidden, $key)) {
            continue;
        }
        $value = $toText($value);
        if ($value !== null) {
            $rows[ucfirst(str_replace('_', ' ', $key))] = $value;
        }
    }
@endphp
<dl class="registration-summary row g-2 mb-0">
    @foreach ($rows as $label => $value)
        @if (filled($value))
            <div class="col-sm-6">
                <dt class="small text-muted">{{ $label }}</dt>
                <dd class="mb-2 text-break">{{ $value }}</dd>
            </div>
        @endif
    @endforeach
    @if ($user->rejection_reason)
        <div class="col-12"><dt>প্রত্যাখ্যানের কারণ</dt><dd>{{ $user->rejection_reason }}</dd></div>
    @endif
</dl>
