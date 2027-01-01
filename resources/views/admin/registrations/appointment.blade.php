@extends('layouts.admin')

@php
    use App\Support\Appointment;
    use App\Support\Bn;
    use Illuminate\Support\Str;

    $signed = (bool) $letter?->consented_at;
    $issued = (bool) $letter?->issuer_signature;
    $missing = Appointment::missing($data);
    $open = $letter && $letter->released_at && $user->reg_status !== 'rejected';
    $hired = $user->reg_status === 'approved';
    $inForce = $hired ? $letter?->inForce() : null;     // the signed text that counts while this one waits for a signature
    $lastDay = $letter?->lastDay() ?? $data['end_date'];
    $ended = Appointment::past($lastDay);
    $form = Appointment::form($data);
    $icons = ['ap-person' => 'user', 'ap-term' => 'calendar-days', 'ap-pay' => 'coins', 'ap-sign' => 'signature', 'ap-text' => 'file-lines'];
    // done, one line on when or what is left; in the order of Appointment::STEPS
    $steps = [
        [$letter && !$missing, !$letter ? 'এখনও সংরক্ষণ হয়নি' : ($missing ? Bn::digits(count($missing)) . 'টি বাকি' : 'সম্পূর্ণ')],
        [$open || $signed, $letter?->released_at ? Bn::date($letter->released_at) : ($signed ? 'হয়েছে' : 'এখনও পাঠানো হয়নি')],
        [$signed, $signed ? Bn::date($letter->consented_at) : ($letter?->viewed_at ? 'পড়েছেন ' . Bn::date($letter->viewed_at) : ($open ? 'এখনও খোলেননি' : 'পাঠানোর পর'))],
        [$issued, $issued ? Bn::date($letter->issued_at) : 'বাকি'],
        [$hired && $signed && $issued, match (true) {
            $hired && !$user->is_active      => 'অ্যাকাউন্ট বন্ধ আছে',
            $hired && $signed && $ended      => 'মেয়াদ শেষ',
            $hired && $signed && $issued     => 'ড্যাশবোর্ড চালু',
            $hired                           => 'আগের অনুমোদনে চালু',
            $signed && $issued               => 'এখন নিয়োগ দিতে পারেন',
            default                          => 'দুই স্বাক্ষরের পর',
        }],
    ];
    $next = collect($steps)->search(fn ($step) => !$step[0]);
    $letterLink = route('appointment.mine');
    $tell = "{$data['name']}, আপনার নিয়োগপত্র প্রস্তুত। নিজের অ্যাকাউন্টে লগইন করে পড়ুন ও ডিজিটাল স্বাক্ষর দিন: {$letterLink}";
    // the number written in the letter is the one the candidate gave for this work
    $mobile = \App\Services\AppointmentFlow::mobiles($data['phone'])[0] ?? \App\Services\AppointmentFlow::mobiles($user->phone)[0] ?? '';
    $sections = ['ap-person' => 'প্রার্থী', 'ap-term' => 'কাজ ও মেয়াদ', 'ap-pay' => 'সম্মানী', 'ap-sign' => 'স্বাক্ষরকারী', 'ap-text' => 'পত্রের লেখা'];
    $kind = old('kind', $data['kind']) === 'regular' ? 'regular' : 'fair';
    $defaults = ['fair' => Appointment::defaultWording(), 'regular' => Appointment::defaultWording('regular')];
    $siteWording = ['fair' => Appointment::siteWording(), 'regular' => Appointment::siteWording('regular')];
    // what each placeholder turns into with the figures shown now
    $placeholderValues = collect(Appointment::PLACEHOLDERS)->mapWithKeys(fn ($p) => [$p => Appointment::lines($p, $data)[0][1] ?? '']);
    // text of a draft that is an earlier default, not something written for this person
    $oldDefault = $letter && !$signed ? array_keys(array_filter(Appointment::WORDING, fn ($_, $key) => trim($data[$key]) !== trim($defaults[$kind][$key]), ARRAY_FILTER_USE_BOTH)) : [];
    $suggest = [
        'event' => ['অমর একুশে বইমেলা', 'বিভাগীয় বইমেলা', 'জেলা বইমেলা'],
        'signatory_title' => ['প্রকাশক', 'ব্যবস্থাপনা পরিচালক', 'পরিচালক', 'ব্যবস্থাপক', 'মেলা সমন্বয়ক'],
        'allowance' => ['প্রতিদিন দুপুরের খাবার দেওয়া হবে', 'মেলায় যাতায়াতের ব্যবস্থা প্রকাশনী করবে'],
        'arrive_minutes' => ['15', '30', '45', '60'],
    ];
    $limits = ['event' => 120, 'name' => 150, 'father' => 120, 'mother' => 120, 'address' => 500, 'phone' => 40, 'publisher' => 150, 'target' => 250, 'allowance' => 300, 'signatory' => 150, 'signatory_title' => 150];
    $before = 'প্রার্থীকে পাঠানোর আগে লাগবে';
    // name => [label, type, width, required, hint]; a field may be shown only for one kind of appointment or one way of paying (data-when)
    $groups = [
        'ap-person' => [
            'name'       => ['প্রার্থীর নাম', 'text', 'col-md-6', true, trim($data['name']) !== trim($user->name) ? 'অ্যাকাউন্টের নাম: ' . $user->name : null],
            'phone'      => ['মোবাইল', 'tel', 'col-md-6', false, $user->phone && preg_replace('/\D/', '', $user->phone) !== preg_replace('/\D/', '', Bn::latin((string) $data['phone'])) ? 'অ্যাকাউন্টের নম্বর: ' . $user->phone : $before],
            'father'     => ['পিতার নাম', 'text', 'col-md-6', false, 'পিতা বা মাতা, অন্তত একজনের নাম লাগবে'],
            'mother'     => ['মাতার নাম', 'text', 'col-md-6', false, null],
            'salutation' => ['সম্বোধন', array_combine(Appointment::SALUTATIONS, Appointment::SALUTATIONS), 'col-md-4', true, null],
            'address'    => ['ঠিকানা', 'text', 'col-md-8', false, $before],
        ],
        'ap-term' => [
            'kind'        => ['নিয়োগের ধরন', Appointment::KINDS, 'col-md-4', true, null],
            'event'       => ['মেলার নাম', 'text', 'col-md-5', false, null],
            'year'        => ['মেলার সাল', 'text', 'col-md-3', true, null],
            'publisher'   => ['প্রকাশনীর নাম', 'text', 'col-md-12', true, null],
            'letter_date' => ['পত্রের তারিখ', 'date', 'col-md-4', true, null],
            'start_date'  => ['শুরুর তারিখ', 'date', 'col-md-4', true, null],
            'end_date'    => ['শেষের তারিখ', 'date', 'col-md-4', true, null],
            'arrive_minutes' => ['কত মিনিট আগে উপস্থিতি', 'numeric', 'col-md-4', false, null],
        ],
        'ap-pay' => [
            'salary'             => ['সম্মানী (টাকা)', 'numeric', 'col-md-4', false, 'সম্মানী বা কমিশন, অন্তত একটি লাগবে'],
            'timing'             => ['সম্মানী কখন দেওয়া হবে', Appointment::TIMINGS, 'col-md-4', true, null],
            'pay1_amount'        => ['প্রথম কিস্তি (টাকা)', 'numeric', 'col-md-4', false, null],
            'pay1_date'          => ['প্রথম কিস্তির তারিখ', 'date', 'col-md-4', false, null],
            'pay2_date'          => ['শেষ টাকা দেওয়ার তারিখ', 'date', 'col-md-4', false, 'খালি রাখলে এককালীন হলে "মেয়াদ শেষে" ছাপা হবে'],
            'commission_percent' => ['কমিশন (%)', 'decimal', 'col-md-4', false, null],
            'commission_base'    => ['কমিশন কিসের ওপর', \App\Models\SellerPayPlan::BASES, 'col-md-4', true, null],
            'monthly_target'     => ['মাসিক টার্গেট (টাকা)', 'numeric', 'col-md-4', false, 'না থাকলে খালি রাখুন'],
            'target_rule'        => ['টার্গেটের নিয়ম', \App\Models\SellerPayPlan::TARGET_RULES, 'col-md-4', true, null],
            'target_bonus'       => ['টার্গেট বোনাস (নির্দিষ্ট টাকা)', 'numeric', 'col-md-4', false, 'শতাংশে দিলে কমিশনের ঘরে লিখুন'],
            'team_target'        => ['সবার মিলে টার্গেট (টাকা)', 'numeric', 'col-md-4', false, 'মেলার সব দিনে স্টলের মোট বিক্রি। নিজের বা সবার, যেকোনো একটি পূরণ হলেই হবে'],
            'target'             => ['কমিশনের বাড়তি শর্ত', 'text', 'col-md-12', false, 'হিসাবে ধরা হয় না, শুধু পত্রে ছাপা হয়। না থাকলে খালি রাখুন।'],
            'allowance_daily'    => ['দৈনিক ভাতা (টাকা)', 'numeric', 'col-md-4', false, 'হাজিরা থেকে হিসাবে যোগ করা যাবে'],
            'allowance'          => ['খাবার বা অন্য সুবিধা', 'text', 'col-md-8', false, 'না থাকলে খালি রাখুন'],
        ],
        'ap-sign' => [
            'signatory'       => ['স্বাক্ষরকারীর নাম', 'text', 'col-md-6', false, $before],
            'signatory_title' => ['পদবি', 'text', 'col-md-6', false, $before],
        ],
    ];
    $when = ['event' => 'kind=fair', 'team_target' => 'kind=fair', 'year' => 'kind=fair', 'pay1_amount' => 'timing=two', 'pay1_date' => 'timing=two', 'pay2_date' => 'timing!=monthly'];
@endphp

@section('title', $user->name . ' — নিয়োগপত্র')
@section('heading', 'বিক্রয় প্রতিনিধির নিয়োগপত্র')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.registrations.index') }}" class="text-decoration-none">নিবন্ধন আবেদন</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.registrations.show', $user) }}" class="text-decoration-none">{{ $user->name }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">নিয়োগপত্র</li>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/appointment.css') }}?v={{ @filemtime(public_path('css/appointment.css')) ?: 1 }}">
@endpush

@section('content')
<div class="ap" data-no-brief>
    {{-- who, which letter, and where it stands --}}
    <header class="ap-hero">
        <div class="ap-hero-who">
            <span class="ap-face" aria-hidden="true"><i class="fa-solid fa-file-signature"></i></span>
            <div>
                <h2>{{ $user->name }}</h2>
                <p>স্মারক {{ Appointment::reference($user, $data, $letter?->revision) }}
                    @if ($letter) · নথি কোড <code>{{ $letter->fingerprint() }}</code> · শেষ বদল {{ Bn::date($letter->edited_at ?? $letter->created_at, true) }}@if ($letter->editor), {{ $letter->editor->name }}@endif @endif</p>
            </div>
        </div>
        <ol class="ap-steps" aria-label="নিয়োগের ধাপ">
            @foreach ($steps as $i => [$done, $note])
                <li class="{{ $done ? 'is-done' : ($i === $next ? 'is-now' : '') }}" @if ($i === $next) aria-current="step" @endif>
                    <b>@if ($done)<i class="fa-solid fa-check" aria-hidden="true"></i><span class="visually-hidden">হয়েছে:</span>@else{{ Bn::digits($i + 1) }}@endif</b>
                    <span>{{ Appointment::STEPS[$i] }}<small>{{ $note }}</small></span>
                </li>
            @endforeach
        </ol>
    </header>

    {{-- everything that can be opened from here --}}
    <nav class="ap-menu" aria-label="নিয়োগপত্রের মেনু">
        @if ($letter)
            <a class="ap-key k-blue" data-saved-only href="{{ route('admin.registrations.appointment-print', $user) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>প্রিন্ট / PDF</a>
        @endif
        @if ($open && !$signed)
            <button type="button" class="ap-key k-green" data-open="apShare"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i>প্রার্থীকে জানান</button>
        @endif
        <a class="ap-key k-teal" href="{{ route('subadmin.dashboard', ['seller_id' => $user->id]) }}"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i>সেলার ড্যাশবোর্ড</a>
        <a class="ap-key k-amber" href="{{ route('admin.registrations.pay', $user) }}"><i class="fa-solid fa-coins" aria-hidden="true"></i>বেতন ও কমিশন</a>
        <a class="ap-key k-slate" href="{{ route('admin.registrations.show', $user) }}"><i class="fa-solid fa-id-card" aria-hidden="true"></i>আবেদন</a>
        <a class="ap-key k-slate" href="{{ route('admin.registrations.index') }}"><i class="fa-solid fa-list" aria-hidden="true"></i>তালিকা</a>
    </nav>

    @unless ($ready)
        <div class="ap-note is-warn" role="status"><span>{{ \App\Services\AppointmentFlow::UPDATE_FIRST }}</span></div>
    @endunless

    @if ($errors->any())
        <div class="ap-note is-bad" role="alert" id="apErrors" tabindex="-1">
            <div><strong>{{ Bn::digits($errors->count()) }}টি জিনিস ঠিক করুন:</strong>
            @foreach ($errors->keys() as $field)<div>@if (array_key_exists($field, $data))<a href="#f_{{ $field }}">{{ $errors->first($field) }}</a>@else{{ $errors->first($field) }}@endif</div>@endforeach</div>
        </div>
    @endif

    @if ($letter?->request_at)
        <form method="POST" action="{{ route('admin.registrations.appointment.request-done', $user) }}" class="ap-note is-ask">
            @csrf
            <span><strong>প্রার্থীর কথা</strong> ({{ Bn::date($letter->request_at, true) }})<br><q>{{ $letter->request_note }}</q></span>
            <span class="ap-answer"><label class="visually-hidden" for="apReply">উত্তর</label>
                <input class="form-control" id="apReply" name="reply" maxlength="1000" placeholder="উত্তর লিখুন, প্রার্থী দেখতে পাবেন" autocomplete="off">
                <button class="ap-key k-green">উত্তর দিন / দেখা হয়েছে</button></span>
        </form>
    @endif
    @php $answered = $letter ? array_values(array_filter($letter->conversation(), fn ($t) => isset($t['reply_at']))) : []; @endphp
    @if ($answered)
        <details class="ap-talk"><summary>আগের প্রশ্ন ও উত্তর ({{ Bn::digits(count($answered)) }})</summary>
            @foreach (array_reverse($answered) as $t)
                <p><small>{{ Bn::date($t['at'], true) }}</small><br><q>{{ $t['note'] }}</q><br><strong>উত্তর:</strong> {{ ($t['reply'] ?? '') !== '' ? $t['reply'] : 'দেখা হয়েছে, লিখিত উত্তর নেই' }} <small>({{ $t['by'] ?? '' }}, {{ Bn::date($t['reply_at'], true) }})</small></p>
            @endforeach
        </details>
    @endif

    @if ($user->reg_status === 'rejected')
        <div class="ap-note is-bad" role="status"><span>আবেদনটি বাতিল করা আছে। প্রার্থী এই পত্র দেখতে পাচ্ছেন না।</span></div>
    @endif
    @if ($ended)
        <div class="ap-note is-warn" role="status">
            <span><strong>নিয়োগের মেয়াদ শেষ হয়েছে {{ Bn::date($lastDay) }}।</strong>
                @if ($signed && $hired) সম্মানী আর জমছে না, তবে অ্যাকাউন্ট {{ $user->is_active ? 'এখনও চালু আছে' : 'বন্ধ আছে' }}। মেয়াদ বাড়ান, নতুন মেয়াদের পত্র দিন, অথবা অ্যাকাউন্ট বন্ধ করুন।
                @elseif ($signed) নতুন মেয়াদের জন্য তারিখ বদলান।
                @else প্রার্থী আর স্বাক্ষর করতে পারবেন না; তারিখ বদলান। @endif</span>
            @if ($signed && $hired)
                <span class="ap-note-side"><a class="ap-key k-green" href="#ap-extend">মেয়াদ বাড়ান</a>
                    @if ($user->is_active)
                        <form method="POST" action="{{ route('admin.registrations.toggle-status', $user) }}" data-ask="সেলার আর লগইন করতে পারবেন না। হিসাব আগের মতোই থাকবে। অ্যাকাউন্ট বন্ধ করবেন?">@csrf @method('PATCH')<button class="ap-key k-red">অ্যাকাউন্ট বন্ধ করুন</button></form>
                    @endif</span>
            @endif
        </div>
    @endif
    @if ($inForce)
        <div class="ap-note is-warn" role="status"><span><strong>নতুন লেখায় প্রার্থীর স্বাক্ষর বাকি।</strong> ততদিন আগের স্বাক্ষরিত পত্র (সংস্করণ {{ Bn::digits($inForce->revision) }}) ও আগের সম্মানীই কার্যকর।</span>
            <a class="ap-key k-slate" target="_blank" rel="noopener" href="{{ route('admin.registrations.appointment.old', [$user, $inForce]) }}">কার্যকর পত্র দেখুন</a></div>
    @endif
    @if ($payDiffers)
        <div class="ap-note is-warn" role="status"><span><strong>হিসাব স্বাক্ষরিত পত্রের সঙ্গে মিলছে না।</strong> {{ implode('; ', $payDiffers) }}।</span>@if ($signed && $issued)<a class="ap-key k-green" href="#ap-appoint">পত্রের অঙ্ক চালু করুন</a>@endif</div>
    @endif
    @if ($missing && $user->reg_status !== 'rejected')
        <div class="ap-note is-warn" role="status"><span><strong>{{ $letter ? 'পত্রটি এখনও অসম্পূর্ণ।' : 'এগুলো পূরণ করে সংরক্ষণ করুন।' }}</strong> বাকি:
            @foreach ($missing as $field => $what)<a href="#f_{{ $field }}">{{ $what }}</a>@if (!$loop->last), @endif @endforeach।</span></div>
    @endif

    @if ($signed)
        <div class="ap-note is-good" role="status">
            <span><strong>প্রার্থী স্বাক্ষর করেছেন</strong> · {{ Bn::date($letter->consented_at, true) }}@if ($letter->consent_ip) · আইপি {{ $letter->consent_ip }}@endif
                @if ($letter->consent_agent)<br><small>{{ Str::limit($letter->consent_agent, 110) }}</small>@endif</span>
            <span class="ap-note-side"><img class="ap-ink" src="{{ $letter->signature }}" alt="প্রার্থীর স্বাক্ষর">
                @if ($letter->verify_token)<a class="ap-key k-green" href="{{ route('appointment.verify', $letter->verify_token) }}" target="_blank" rel="noopener">যাচাই পাতা</a>@endif</span>
        </div>
    @endif

    <div class="ap-body">
    <nav class="ap-nav" aria-label="ফর্মের অংশ">
        @foreach ($sections as $id => $title)<a href="#{{ $id }}" data-section="{{ $id }}"><i class="fa-solid fa-{{ $icons[$id] }}" aria-hidden="true"></i>{{ $title }}</a>@endforeach
        @if ($ready && $letter)<a href="#ap-issue" data-section="ap-issue"><i class="fa-solid fa-pen-nib" aria-hidden="true"></i>কর্তৃপক্ষের স্বাক্ষর</a>@endif
        @if ($ready && $letter && $user->reg_status !== 'rejected')<a href="#ap-appoint" data-section="ap-appoint"><i class="fa-solid fa-user-check" aria-hidden="true"></i>নিয়োগ</a>@endif
        @if ($ready && $signed && $user->reg_status !== 'rejected')<a href="#ap-extend" data-section="ap-extend"><i class="fa-solid fa-calendar-plus" aria-hidden="true"></i>মেয়াদ বাড়ান</a>@endif
        @if ($versions->isNotEmpty())<a href="#ap-old" data-section="ap-old"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>আগের সংস্করণ</a>@endif
    </nav>
    <div class="ap-main">

    <form method="POST" action="{{ route('admin.registrations.appointment.save', $user) }}" id="apForm" data-no-loading
        data-signed="{{ $signed ? 1 : 0 }}" data-hired="{{ $hired ? 1 : 0 }}" data-open="{{ $open && !$signed ? 1 : 0 }}" data-last-day="{{ $signed ? $lastDay : '' }}" data-account-name="{{ $user->name }}" data-unsaved="{{ old('name') !== null || !$letter ? 1 : 0 }}">
        @csrf
        <input type="hidden" name="base_version" value="{{ $letter?->version() ?? 'new' }}" data-own>
        @foreach ($groups as $id => $fields)
            <section class="ap-card" id="{{ $id }}" aria-labelledby="{{ $id }}-h">
                <h2 id="{{ $id }}-h"><i class="fa-solid fa-{{ $icons[$id] }}" aria-hidden="true"></i>{{ $sections[$id] }}</h2>
                @if ($id === 'ap-pay')
                    <div class="ap-row mb-3"><button type="button" class="ap-key k-green" id="apQuickPay" hidden><i class="fa-solid fa-bolt" aria-hidden="true"></i>মাসিক বেতন + টার্গেট পূরণে ২%</button>
                        <small>চাপলে নিয়মগুলো বসে যাবে, আপনি শুধু বেতন ও টার্গেটের টাকা লিখুন।</small></div>
                @endif
                <div class="row g-3">
                    @foreach ($fields as $key => [$label, $type, $width, $required, $hint])
                        <div class="{{ $width }}" @isset($when[$key]) data-when="{{ $when[$key] }}" @endisset>
                            <label class="form-label" for="f_{{ $key }}">{{ $label }}@if ($required) <span class="ap-req" title="আবশ্যক">*</span>@endif</label>
                            @if (is_array($type))
                                <select class="form-select @error($key) is-invalid @enderror" id="f_{{ $key }}" name="{{ $key }}" @required($required)>
                                    @foreach ($type as $value => $text)
                                        <option value="{{ $value }}" @selected((string) old($key, $data[$key]) === (string) $value)>{{ $text }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input class="form-control @error($key) is-invalid @enderror" id="f_{{ $key }}" name="{{ $key }}" value="{{ old($key, $data[$key]) }}"
                                    type="{{ in_array($type, ['date', 'tel']) ? $type : 'text' }}" @if (in_array($type, ['numeric', 'decimal'])) inputmode="{{ $type }}" @endif @required($required)
                                    @isset($suggest[$key]) list="s_{{ $key }}" @endisset @isset($limits[$key]) maxlength="{{ $limits[$key] }}" @endisset autocomplete="off"
                                    @if ($hint || $errors->has($key)) aria-describedby="h_{{ $key }}" @endif @error($key) aria-invalid="true" @enderror>
                                @isset($suggest[$key])<datalist id="s_{{ $key }}">@foreach ($suggest[$key] as $option)<option value="{{ $option }}">@endforeach</datalist>@endisset
                            @endif
                            <div id="h_{{ $key }}">
                                @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                @if ($hint)<div class="form-text">{{ $hint }}</div>@endif
                            </div>
                            <div class="form-text ap-live" data-live="{{ $key }}" aria-live="polite"></div>
                        </div>
                    @endforeach
                </div>
                @if ($id === 'ap-pay')
                    <div class="form-text mt-3">দুই পক্ষের স্বাক্ষরের পর "নিয়োগ দিন" চাপলে এই অঙ্কগুলোই <a href="{{ route('admin.registrations.pay', $user) }}">বেতন ও কমিশনের</a> হিসাবে বসবে।</div>
                @endif
            </section>
        @endforeach

        <section class="ap-card" id="ap-text" aria-labelledby="ap-text-h">
            <h2 id="ap-text-h"><i class="fa-solid fa-file-lines" aria-hidden="true"></i>{{ $sections['ap-text'] }}</h2>
            <p class="ap-easy">সাধারণত এখানে কিছু বদলাতে হয় না। বদলাতে চাইলে অংশটি খুলুন।</p>
            @if ($oldDefault)
                <p class="ap-easy">এই অংশগুলোর লেখা এখনকার ডিফল্ট লেখার চেয়ে আলাদা: <strong>{{ implode(', ', array_intersect_key(Appointment::WORDING, array_flip($oldDefault))) }}</strong>। ডিফল্ট নিতে চাইলে অংশ খুলে "ডিফল্ট লেখা বসান" চাপুন।</p>
            @endif

            @foreach (Appointment::WORDING as $key => $label)
                @php
                    $current = old($key, $data[$key]);
                @endphp
                <details class="ap-wording" data-wording="{{ $key }}" @if ($errors->has($key)) open @endif>
                    <summary><span>{{ $label }}</span><small data-count>{{ Bn::digits(count(Appointment::lines((string) $current, $data))) }}টি বিষয়</small></summary>
                    <div class="ap-wording-in">
                        <div class="ap-chips" data-chips hidden>
                            <span>লেখায় বসান:</span>
                            @foreach ($placeholderValues as $placeholder => $value)
                                <button type="button" data-insert="{{ $placeholder }}" title="ছাপা হবে: {{ $value }}">{{ trim($placeholder, '{}') }}</button>
                            @endforeach
                        </div>
                        <div data-items></div>
                        <label class="visually-hidden" for="f_{{ $key }}">{{ $label }} — প্রতি লাইনে একটি বিষয়, শিরোনাম: বিবরণ</label>
                        <textarea class="form-control ap-raw @error($key) is-invalid @enderror" rows="8" maxlength="6000" id="f_{{ $key }}" name="{{ $key }}"
                            data-default-fair="{{ $defaults['fair'][$key] }}" data-default-regular="{{ $defaults['regular'][$key] }}" data-site-fair="{{ $siteWording['fair'][$key] }}" data-site-regular="{{ $siteWording['regular'][$key] }}">{{ $current }}</textarea>
                        @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="ap-row">
                            <button type="button" class="ap-key k-green" data-add hidden><i class="fa-solid fa-plus" aria-hidden="true"></i>নতুন বিষয়</button>
                            <button type="button" class="ap-key k-slate" data-raw hidden>একসঙ্গে লেখা</button>
                            <button type="button" class="ap-key k-slate" data-undo hidden>ফিরিয়ে আনুন</button>
                            <button type="button" class="ap-key k-red" data-reset="default">ডিফল্ট লেখা বসান</button>
                            @if ($defaults['fair'][$key] !== $siteWording['fair'][$key] || $defaults['regular'][$key] !== $siteWording['regular'][$key])<button type="button" class="ap-key k-red" data-reset="site">সাইটের মূল লেখা বসান</button>@endif
                            <small data-size></small>
                        </div>
                        <div class="form-text">সব মুছে খালি রাখলে সংরক্ষণের সময় ডিফল্ট লেখা ফিরে আসবে।</div>
                    </div>
                </details>
            @endforeach
            <div class="ap-note is-warn" id="apOverlap" role="status" hidden></div>

            <label class="ap-check"><input type="checkbox" id="make_default" name="make_default" value="1" @checked(old('make_default'))>
                <span>এই তিন অংশের লেখা একই ধরনের পরের নতুন নিয়োগপত্রেরও ডিফল্ট করুন</span></label>
        </section>

        @if ($signed)
            <label class="ap-check is-warn" id="apResign" @unless ($errors->has('confirm_resign')) data-quiet @endunless>
                <input type="checkbox" name="confirm_resign" value="1" data-own>
                <span>আমি জানি: কিছু বদলালে প্রার্থীর স্বাক্ষর আর কার্যকর থাকবে না, আবার স্বাক্ষর নিতে হবে।</span></label>
        @endif

        @if (!$open && !$signed && $user->reg_status !== 'rejected')
            <fieldset class="ap-tell">
                <legend>পাঠানোর সময় প্রার্থীকে জানান</legend>
                <label class="ap-check"><input type="checkbox" name="tell_email" value="1" data-own @checked(!old() || old('tell_email'))><span>ইমেইলে</span></label>
                <label class="ap-check"><input type="checkbox" name="tell_sms" value="1" data-own @checked(old('tell_sms'))><span>এসএমএসে (গেটওয়ের খরচ লাগবে)</span></label>
            </fieldset>
        @endif
        <label class="ap-check is-warn" id="apName" @unless ($errors->has('name_ok')) data-quiet @endunless>
            <input type="checkbox" name="name_ok" value="1" data-own>
            <span>পত্রের নাম ও অ্যাকাউন্টের নাম আলাদা, তবে একই ব্যক্তি।</span></label>

        <div class="ap-actions">
            <div class="ap-blocked" id="apBlocked" role="alert" hidden></div>
            @if ($open && !$signed)
                <button class="ap-key is-big k-blue" name="then" value="stay"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>সংরক্ষণ, প্রার্থী দেখবেন</button>
                <button class="ap-key is-big k-amber" name="then" value="draft"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i>খসড়া রাখুন, প্রার্থীর কাছে বন্ধ</button>
            @elseif ($signed)
                <button class="ap-key is-big k-blue" name="then" value="stay"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>সংরক্ষণ</button>
            @else
                <button class="ap-key is-big k-blue" name="then" value="stay"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>{{ $hired ? 'সংরক্ষণ' : 'খসড়া সংরক্ষণ' }}</button>
                @if ($user->reg_status !== 'rejected')
                    <button class="ap-key is-big k-green" name="then" value="release"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i>সংরক্ষণ করে প্রার্থীকে পাঠান</button>
                @endif
            @endif
            <button class="ap-key is-big k-violet" formaction="{{ route('admin.registrations.appointment.preview', $user) }}" formtarget="apPreview" data-preview><i class="fa-solid fa-eye" aria-hidden="true"></i>পূর্বরূপ</button>
            <span class="ap-dirty" id="apDirty" role="status" hidden>সংরক্ষণ না করা বদল আছে</span>
        </div>
    </form>

    @if ($ready && $letter)
        <section class="ap-card" id="ap-issue" aria-labelledby="ap-issue-h">
            <h2 id="ap-issue-h"><i class="fa-solid fa-pen-nib" aria-hidden="true"></i>কর্তৃপক্ষের ডিজিটাল স্বাক্ষর</h2>
            @if ($letter->issuer_signature)
                <form method="POST" action="{{ route('admin.registrations.appointment.issue', $user) }}" class="ap-issued">
                    @csrf
                    <img class="ap-ink" src="{{ $letter->issuer_signature }}" alt="কর্তৃপক্ষের স্বাক্ষর">
                    <span><strong>{{ $data['signatory'] }}</strong>, {{ $data['signatory_title'] }}<br><small>{{ Bn::date($letter->issued_at, true) }}@if ($letter->issuer) · বসিয়েছেন {{ $letter->issuer->name }}@endif</small></span>
                    @if (!$signed)<button class="ap-key k-red" name="source" value="remove">সরিয়ে দিন</button>@endif
                </form>
            @elseif ($user->reg_status === 'rejected' || $ended)
                <p class="mb-0">{{ $ended ? 'পত্রের মেয়াদ শেষ' : 'আবেদনটি বাতিল করা আছে' }}, তাই স্বাক্ষর বসানো যাবে না।</p>
            @elseif ($missing)
                <p class="mb-0">আগে উপরের বাকি তথ্য পূরণ করে সংরক্ষণ করুন।</p>
            @else
                <form method="POST" action="{{ route('admin.registrations.appointment.issue', $user) }}" enctype="multipart/form-data" id="apIssueForm" data-no-loading>
                    @csrf
                    <input type="hidden" name="version" value="{{ $letter->version() }}">
                    <input type="hidden" name="signature">
                    <p>{{ $data['signatory'] }} ({{ $data['signatory_title'] }})-এর স্বাক্ষর। পত্রের লেখা বদলালে আবার দিতে হবে।</p>
                    @if ($keptSignature)
                        <div class="ap-issued"><img class="ap-ink" src="{{ $keptSignature }}" alt="রাখা স্বাক্ষর">
                            <span>রাখা স্বাক্ষর<br><small>{{ $keptName ?: 'কার, তা লেখা নেই' }}</small></span>
                            @if (preg_replace('/[\s.।]+/u', '', (string) $keptName) === preg_replace('/[\s.।]+/u', '', (string) $data['signatory']))
                                <button class="ap-key is-big k-green" name="source" value="kept">এই স্বাক্ষরই বসান</button>
                            @else<small>এই পত্রের স্বাক্ষরকারীর নয়, তাই বসানো যাবে না।</small>@endif
                            <button class="ap-key k-red" form="apForget">রাখা স্বাক্ষর মুছুন</button></div>
                        <p class="ap-or">অথবা নতুন স্বাক্ষর দিন</p>
                    @endif
                    <canvas id="issue-pad" width="1200" height="400" role="img" aria-label="কর্তৃপক্ষের স্বাক্ষরের ঘর"></canvas>
                    <div class="ap-row">
                        <button type="button" class="ap-key k-slate" data-pad="undo">এক দাগ পেছনে</button>
                        <button type="button" class="ap-key k-slate" data-pad="clear">মুছে আবার</button>
                        <label class="ap-key k-slate ap-file">ছবি থেকে নিন<input type="file" name="signature_file" accept="image/png,image/jpeg,image/webp"></label>
                        <small data-file-name></small>
                    </div>
                    <label class="ap-check"><input type="checkbox" name="keep" value="1"><span>{{ $data['signatory'] }}-এর পরের পত্রের জন্য স্বাক্ষরটি রেখে দিন</span></label>
                    <p class="ap-pad-error" role="alert" hidden>আগে ঘরে স্বাক্ষর আঁকুন অথবা ছবি বাছুন।</p>
                    <button class="ap-key is-big k-blue" name="source" value="new">পত্রে স্বাক্ষর বসান</button>
                </form>
            @endif
        </section>
    @endif

    @if ($ready && $keptSignature)
        <form method="POST" action="{{ route('admin.registrations.appointment.forget-signature', $user) }}" id="apForget" data-ask="রাখা স্বাক্ষরটি মুছে যাবে। আগের পত্রগুলো বদলাবে না। মুছবেন?">@csrf</form>
    @endif

    @if ($ready && $letter && $user->reg_status !== 'rejected')
        <section class="ap-card" id="ap-appoint" aria-labelledby="ap-appoint-h">
            <h2 id="ap-appoint-h"><i class="fa-solid fa-user-check" aria-hidden="true"></i>{{ $hired ? 'নিয়োগ ও হিসাব' : 'নিয়োগ চূড়ান্ত করুন' }}</h2>
            @include('seller.partials.appoint-form', ['seller' => $user, 'appointment' => $letter, 'key' => 'ap-key is-big k-green'])
        </section>
    @endif

    @if ($ready && $signed && $user->reg_status !== 'rejected')
        <section class="ap-card" id="ap-extend" aria-labelledby="ap-extend-h">
            <h2 id="ap-extend-h"><i class="fa-solid fa-calendar-plus" aria-hidden="true"></i>মেয়াদ বাড়ান</h2>
            <p>এখনকার শেষ দিন <strong>{{ Bn::date($lastDay) }}</strong>। মেলা বা কাজ বর্ধিত হলে নতুন স্বাক্ষর ছাড়াই মেয়াদ বাড়ানো যায়; পত্রের নিচে তা ছাপা থাকবে।</p>
            @php
                $termDays = (int) \Illuminate\Support\Carbon::parse($data['start_date'])->diffInDays(\Illuminate\Support\Carbon::parse($data['end_date'])) + 1;
                $perDay = $data['timing'] !== 'monthly' && (float) $data['salary'] > 0 ? (float) $data['salary'] / max(1, $termDays) : 0;
            @endphp
            <form method="POST" action="{{ route('admin.registrations.appointment.extend', $user) }}" class="row g-3 align-items-end" id="apExtend" data-from="{{ $data['end_date'] }}" data-per-day="{{ round($perDay, 4) }}"
                data-ask="মেয়াদ বাড়ালে তা সঙ্গে সঙ্গে পত্রে ও হিসাবে যোগ হবে। বাড়াবেন?">
                @csrf
                <div class="col-md-4"><label class="form-label" for="f_extended_to">নতুন শেষ তারিখ</label>
                    <input type="date" class="form-control @error('extended_to') is-invalid @enderror" id="f_extended_to" name="extended_to" min="{{ \Illuminate\Support\Carbon::parse($lastDay)->addDay()->toDateString() }}" value="{{ old('extended_to') }}" required></div>
                @if ($perDay > 0)
                    <div class="col-md-5"><label class="form-label" for="f_extended_pay">বাড়তি দিনগুলোর মোট সম্মানী (টাকা)</label>
                        <input class="form-control @error('extended_pay') is-invalid @enderror" id="f_extended_pay" name="extended_pay" inputmode="numeric" value="{{ old('extended_pay', Appointment::plain($letter->extended_pay ?: '')) }}" autocomplete="off">
                        <div class="form-text" data-extra aria-live="polite">দিনের হিসাবে প্রস্তাবিত অঙ্ক বসবে, বদলাতে পারেন</div></div>
                @endif
                <div class="col-md-3"><button class="ap-key is-big k-blue">মেয়াদ বাড়ান</button></div>
            </form>
        </section>
    @endif

    @if ($ready && $signed && !$hired)
        <form method="POST" action="{{ route('admin.registrations.appointment.withdraw', $user) }}" class="ap-close" data-ask="স্বাক্ষরিত পত্রটি প্রত্যাহার হবে; ওই কাগজ আর কার্যকর থাকবে না। কপি আগের সংস্করণে থাকবে। প্রত্যাহার করবেন?">
            @csrf
            <button class="ap-key k-red">স্বাক্ষরিত পত্র প্রত্যাহার করুন</button>
        </form>
    @endif

    @if ($versions->isNotEmpty())
        <section class="ap-card" id="ap-old" aria-labelledby="ap-old-h">
            <h2 id="ap-old-h"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>আগের সংস্করণ</h2>
            <ul class="ap-olds">
                @foreach ($versions as $old)
                    <li><span><strong>{{ Bn::digits($old->data['year'] ?? '') }} · সংস্করণ {{ Bn::digits($old->revision) }}</strong> <code>{{ $old->fingerprint() }}</code><br>
                        <small>{{ Bn::date($old->created_at, true) }} পর্যন্ত · {{ $old->consented_at ? 'প্রার্থী স্বাক্ষর করেছিলেন ' . Bn::date($old->consented_at) : 'স্বাক্ষর হয়নি' }}</small><br>
                        <small>{{ \App\Models\AppointmentLetterVersion::REASONS[$old->reason] ?? '' }}@if ($old->editor) · {{ $old->editor->name }}@endif @if ($old->changes) · বদলেছে: {{ implode(', ', array_map(fn ($f) => Appointment::FIELDS[$f] ?? $f, $old->changes)) }}@endif</small></span>
                        <a class="ap-key k-slate" target="_blank" rel="noopener" href="{{ route('admin.registrations.appointment.old', [$user, $old]) }}">দেখুন</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($open && !$signed && $user->reg_status === 'pending')
        <form method="POST" action="{{ route('admin.registrations.status', $user) }}" class="ap-close" data-ask="প্রার্থী আর পত্রটি দেখতে পাবেন না। বন্ধ করবেন?">
            @csrf
            <button class="ap-key k-red" name="status" value="pending">প্রার্থীর কাছে পত্রটি বন্ধ করুন</button>
        </form>
    @endif
    </div>
    </div>

    <dialog class="ap-dialog is-preview" id="apPreviewBox" aria-labelledby="apPreviewTitle">
        <div class="ap-dialog-head"><strong id="apPreviewTitle">পূর্বরূপ</strong><button type="button" class="ap-key k-slate" data-close>বন্ধ করুন</button></div>
        <iframe name="apPreview" title="নিয়োগপত্রের পূর্বরূপ"></iframe>
    </dialog>

    @if ($open && !$signed)
        <dialog class="ap-dialog" id="apShare" aria-labelledby="apShareTitle">
            <div class="ap-dialog-head"><strong id="apShareTitle">প্রার্থীকে জানান</strong><button type="button" class="ap-key k-slate" data-close>বন্ধ করুন</button></div>
            <div class="ap-dialog-body">
                <label class="form-label" for="apTell">বার্তা</label>
                <textarea class="form-control" id="apTell" rows="4">{{ $tell }}</textarea>
                <p class="form-text">নিচের বোতাম আপনার ফোন বা কম্পিউটারের অ্যাপ খুলবে; বার্তা আপনি নিজে পাঠাবেন।</p>
                <div class="ap-row">
                    @if (strlen($mobile) === 11)
                        <a class="ap-key is-big k-green" data-tell="https://wa.me/88{{ $mobile }}?text=" target="_blank" rel="noopener noreferrer" href="https://wa.me/88{{ $mobile }}?text={{ rawurlencode($tell) }}">হোয়াটসঅ্যাপ</a>
                        <a class="ap-key is-big k-blue" data-tell="sms:+88{{ $mobile }}?body=" href="sms:+88{{ $mobile }}?body={{ rawurlencode($tell) }}">এসএমএস</a>
                    @endif
                    @if ($user->email)<a class="ap-key is-big k-violet" data-tell="mailto:{{ $user->email }}?subject={{ rawurlencode('আপনার নিয়োগপত্র') }}&amp;body=" href="mailto:{{ $user->email }}?subject={{ rawurlencode('আপনার নিয়োগপত্র') }}&amp;body={{ rawurlencode($tell) }}">ইমেইল</a>@endif
                    <button type="button" class="ap-key is-big k-slate" data-copy>কপি করুন</button>
                </div>
            </div>
        </dialog>
    @endif
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/appointment-sign.js') }}?v={{ @filemtime(public_path('js/appointment-sign.js')) ?: 1 }}"></script>
<script src="{{ asset('js/appointment-editor.js') }}?v={{ @filemtime(public_path('js/appointment-editor.js')) ?: 1 }}"></script>
@endpush
