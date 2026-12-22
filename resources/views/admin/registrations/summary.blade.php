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
    ];
    foreach ($labels as $label => $keys) {
        foreach ($keys as $key) {
            $value = $fields[$key] ?? null;
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_scalar'));
            }
            if (is_scalar($value) && trim((string) $value) !== '') {
                $rows[$label] = $value;
                break;
            }
        }
    }
    $identity = $fields['nid'] ?? $fields['nid_or_passport'] ?? $fields['nid_number'] ?? null;
    if (is_scalar($identity) && trim((string) $identity) !== '') {
        $rows['এনআইডি / পাসপোর্ট'] = '••••' . (mb_strlen(trim((string) $identity)) > 4 ? ' ' . mb_substr(trim((string) $identity), -4) : '');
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
