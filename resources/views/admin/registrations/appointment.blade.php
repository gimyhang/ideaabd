@extends('layouts.admin')

@php
    use App\Support\Appointment;
    use App\Support\Bn;
    use Illuminate\Support\Str;

    $signed = (bool) $letter?->consented_at;
    $missing = Appointment::missing($data);
    $open = $letter && $letter->released_at && $user->reg_status !== 'rejected';
    $hired = $user->reg_status === 'approved';
    $icons = ['ap-person' => 'user', 'ap-term' => 'calendar-days', 'ap-pay' => 'coins', 'ap-sign' => 'signature', 'ap-text' => 'file-lines'];
    // title, done, one line on when or what is left
    $steps = [
        ['তথ্য পূরণ', $letter && !$missing, !$letter ? 'এখনও সংরক্ষণ হয়নি' : ($missing ? Bn::digits(count($missing)) . 'টি বাকি' : 'সম্পূর্ণ')],
        ['প্রার্থীকে পাঠানো', $open || $signed, $letter?->released_at ? Bn::date($letter->released_at) : 'এখনও পাঠানো হয়নি'],
        ['প্রার্থীর স্বাক্ষর', $signed, $signed ? Bn::date($letter->consented_at) : ($letter?->viewed_at ? 'পড়েছেন ' . Bn::date($letter->viewed_at) : 'এখনও খোলেননি')],
        ['নিয়োগ চূড়ান্ত', $hired, $hired ? 'ড্যাশবোর্ড চালু' : ($signed ? 'এখন নিয়োগ দিতে পারেন' : 'স্বাক্ষরের পর')],
    ];
    $next = collect($steps)->search(fn ($step) => !$step[1]);
    $letterLink = route('appointment.mine');
    $tell = "{$user->name}, আপনার নিয়োগপত্র প্রস্তুত। নিজের অ্যাকাউন্টে লগইন করে পড়ুন ও ডিজিটাল স্বাক্ষর দিন: {$letterLink}";
    $mobile = substr(preg_replace('/\D/', '', (string) $user->phone), -11);
    $sections = ['ap-person' => 'প্রার্থী', 'ap-term' => 'মেলা ও মেয়াদ', 'ap-pay' => 'সম্মানী', 'ap-sign' => 'স্বাক্ষরকারী', 'ap-text' => 'পত্রের লেখা'];
    $defaults = Appointment::defaultWording();
    $siteWording = Appointment::siteWording();
    // what each placeholder turns into with the figures shown now
    $placeholderValues = collect(Appointment::PLACEHOLDERS)->mapWithKeys(fn ($p) => [$p => Appointment::lines($p, $data)[0][1] ?? '']);
    $suggest = [
        'signatory_title' => ['প্রকাশক', 'ব্যবস্থাপনা পরিচালক', 'পরিচালক', 'ব্যবস্থাপক', 'মেলা সমন্বয়ক'],
        'allowance' => ['প্রতিদিন দুপুরের খাবার দেওয়া হবে', 'প্রতিদিন যাতায়াত ভাতা ১০০ টাকা দেওয়া হবে', 'প্রতিদিন খাবার ও যাতায়াত ভাতা দেওয়া হবে'],
        'arrive_minutes' => ['15', '30', '45', '60'],
    ];
    $limits = ['name' => 150, 'guardian' => 250, 'address' => 500, 'phone' => 40, 'publisher' => 150, 'target' => 250, 'allowance' => 300, 'signatory' => 150, 'signatory_title' => 150];
    // name => [label, type, width, required, hint]
    $groups = [
        'ap-person' => [
            'name'       => ['প্রার্থীর নাম', 'text', 'col-md-6', true, trim($data['name']) !== trim($user->name) ? 'অ্যাকাউন্টের নাম: ' . $user->name : null],
            'guardian'   => ['পিতা / মাতা', 'text', 'col-md-6', false, null],
            'phone'      => ['মোবাইল', 'tel', 'col-md-6', false, $user->phone && preg_replace('/\D/', '', $user->phone) !== preg_replace('/\D/', '', (string) $data['phone']) ? 'অ্যাকাউন্টের নম্বর: ' . $user->phone : null],
            'salutation' => ['সম্বোধন', ['' => 'বাছুন', 'জনাব' => 'জনাব', 'জনাবা' => 'জনাবা'], 'col-md-6', true, null],
            'address'    => ['ঠিকানা', 'text', 'col-12', false, null],
        ],
        'ap-term' => [
            'publisher'   => ['প্রকাশনীর নাম', 'text', 'col-md-8', true, null],
            'year'        => ['বইমেলার সাল', 'text', 'col-md-4', true, null],
            'letter_date' => ['পত্রের তারিখ', 'date', 'col-md-4', true, null],
            'start_date'  => ['শুরুর তারিখ', 'date', 'col-md-4', true, null],
            'end_date'    => ['শেষের তারিখ', 'date', 'col-md-4', true, null],
        ],
        'ap-pay' => [
            'salary'             => ['সম্মানী (টাকা)', 'numeric', 'col-md-4', false, 'সম্মানী বা কমিশন — অন্তত একটি লাগবে'],
            'timing'             => ['সম্মানী কখন দেওয়া হবে', Appointment::TIMINGS, 'col-md-4', true, null],
            'commission_percent' => ['কমিশন (%)', 'decimal', 'col-md-4', false, null],
            'target'             => ['কমিশনের টার্গেট / শর্ত', 'text', 'col-md-8', false, null],
            'arrive_minutes'     => ['কত মিনিট আগে উপস্থিতি', 'numeric', 'col-md-4', false, null],
            'allowance'          => ['খাবার / যাতায়াত ভাতা', 'text', 'col-12', false, 'না থাকলে খালি রাখুন'],
        ],
        'ap-sign' => [
            'signatory'       => ['স্বাক্ষরকারীর নাম', 'text', 'col-md-6', false, 'প্রার্থীর স্বাক্ষরের আগে লাগবে'],
            'signatory_title' => ['পদবি', 'text', 'col-md-6', false, 'প্রার্থীর স্বাক্ষরের আগে লাগবে'],
        ],
    ];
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
                    @if ($letter) · নথি কোড <code>{{ $letter->fingerprint() }}</code> · শেষ বদল {{ Bn::date($letter->updated_at, true) }}@endif</p>
            </div>
        </div>
        <ol class="ap-steps" aria-label="নিয়োগের ধাপ">
            @foreach ($steps as $i => [$title, $done, $note])
                <li class="{{ $done ? 'is-done' : ($i === $next ? 'is-now' : '') }}" @if ($i === $next) aria-current="step" @endif>
                    <b>@if ($done)<i class="fa-solid fa-check" aria-hidden="true"></i><span class="visually-hidden">হয়েছে:</span>@else{{ Bn::digits($i + 1) }}@endif</b>
                    <span>{{ $title }}<small>{{ $note }}</small></span>
                </li>
            @endforeach
        </ol>
    </header>

    {{-- everything that can be opened from here --}}
    <nav class="ap-menu" aria-label="নিয়োগপত্রের মেনু">
        <button type="submit" form="apForm" class="ap-key k-violet" data-preview formaction="{{ route('admin.registrations.appointment.preview', $user) }}" formtarget="apPreview"><i class="fa-solid fa-eye" aria-hidden="true"></i>পূর্বরূপ</button>
        @if ($letter)
            <a class="ap-key k-blue" href="{{ route('admin.registrations.appointment-print', $user) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>প্রিন্ট / PDF</a>
        @endif
        @if ($open && !$signed)
            <button type="button" class="ap-key k-green" data-open="apShare"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i>প্রার্থীকে জানান</button>
        @endif
        @if ($ready && $letter)
            <a class="ap-key k-pink" href="#ap-issue"><i class="fa-solid fa-pen-nib" aria-hidden="true"></i>কর্তৃপক্ষের স্বাক্ষর</a>
        @endif
        <a class="ap-key k-teal" href="{{ route('subadmin.dashboard', ['seller_id' => $user->id]) }}"><i class="fa-solid fa-user-check" aria-hidden="true"></i>ড্যাশবোর্ড ও নিয়োগ</a>
        <a class="ap-key k-amber" href="{{ route('admin.registrations.pay', $user) }}"><i class="fa-solid fa-coins" aria-hidden="true"></i>বেতন ও কমিশন</a>
        <a class="ap-key k-slate" href="{{ route('admin.registrations.show', $user) }}"><i class="fa-solid fa-id-card" aria-hidden="true"></i>আবেদন</a>
        <a class="ap-key k-slate" href="{{ route('admin.registrations.index') }}"><i class="fa-solid fa-list" aria-hidden="true"></i>তালিকা</a>
    </nav>

    @unless ($ready)
        <div class="ap-note is-warn" role="status"><span>কর্তৃপক্ষের স্বাক্ষর, আগের সংস্করণ ও প্রার্থীর প্রশ্ন চালু করতে একবার ডেটাবেজ আপডেট দিন।</span></div>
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
            <button class="ap-key k-slate">দেখা হয়েছে</button>
        </form>
    @endif

    @if ($user->reg_status === 'rejected')
        <div class="ap-note is-bad" role="status"><span>আবেদনটি বাতিল করা আছে। প্রার্থী এই পত্র দেখতে পাচ্ছেন না।</span></div>
    @elseif (Appointment::expired($data))
        <div class="ap-note is-warn" role="status"><span>পত্রের মেয়াদ শেষ। {{ $signed ? '' : 'প্রার্থী আর স্বাক্ষর করতে পারবেন না; ' }}নতুন মেলার জন্য সাল ও তারিখ বদলান।</span></div>
    @elseif ($missing)
        <div class="ap-note is-warn" role="status"><span><strong>প্রার্থী এখনও স্বাক্ষর করতে পারবেন না।</strong> বাকি:
            @foreach ($missing as $field => $what)<a href="#f_{{ $field }}">{{ $what }}</a>@if (!$loop->last), @endif @endforeach।</span></div>
    @endif

    @if ($signed)
        <div class="ap-note is-good" role="status">
            <span><strong>প্রার্থী সম্মতি দিয়েছেন</strong> — {{ Bn::date($letter->consented_at, true) }}@if ($letter->consent_ip) · আইপি {{ $letter->consent_ip }}@endif
                @if ($letter->consent_agent)<br><small>{{ Str::limit($letter->consent_agent, 110) }}</small>@endif</span>
            <span class="ap-note-side"><img class="ap-ink" src="{{ $letter->signature }}" alt="প্রার্থীর স্বাক্ষর">
                @if ($letter->verify_token)<a class="ap-key k-green" href="{{ route('appointment.verify', $letter->verify_token) }}" target="_blank" rel="noopener">যাচাই পাতা</a>@endif</span>
        </div>
    @endif

    <div class="ap-body">
    <nav class="ap-nav" aria-label="ফর্মের অংশ">
        @foreach ($sections as $id => $title)<a href="#{{ $id }}" data-section="{{ $id }}"><i class="fa-solid fa-{{ $icons[$id] }}" aria-hidden="true"></i>{{ $title }}</a>@endforeach
        @if ($ready && $letter)<a href="#ap-issue" data-section="ap-issue"><i class="fa-solid fa-pen-nib" aria-hidden="true"></i>কর্তৃপক্ষের স্বাক্ষর</a>@endif
        @if ($versions->isNotEmpty())<a href="#ap-old" data-section="ap-old"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>আগের সংস্করণ</a>@endif
    </nav>
    <div class="ap-main">

    <form method="POST" action="{{ route('admin.registrations.appointment.save', $user) }}" id="apForm" data-no-loading
        data-signed="{{ $signed ? 1 : 0 }}" data-hired="{{ $user->reg_status === 'approved' ? 1 : 0 }}" data-unsaved="{{ old('name') !== null || !$letter ? 1 : 0 }}">
        @csrf
        <input type="hidden" name="base_version" value="{{ $letter?->version() ?? 'new' }}" data-own>
        @foreach ($groups as $id => $fields)
            <section class="ap-card" id="{{ $id }}" aria-labelledby="{{ $id }}-h">
                <h2 id="{{ $id }}-h"><i class="fa-solid fa-{{ $icons[$id] }}" aria-hidden="true"></i>{{ $sections[$id] }}</h2>
                <div class="row g-3">
                    @foreach ($fields as $key => [$label, $type, $width, $required, $hint])
                        <div class="{{ $width }}">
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
                    <div class="form-text mt-3">এখানকার অঙ্ক শুধু পত্রে ছাপা হয়। সম্মানী-কমিশনের হিসাব বদলাতে
                        <a href="{{ route('admin.registrations.pay', $user) }}">বেতন ও কমিশন</a> পাতা ব্যবহার করুন।</div>
                @endif
            </section>
        @endforeach

        <section class="ap-card" id="ap-text" aria-labelledby="ap-text-h">
            <h2 id="ap-text-h"><i class="fa-solid fa-file-lines" aria-hidden="true"></i>{{ $sections['ap-text'] }}</h2>
            <p class="ap-easy">সাধারণত এখানে কিছু বদলাতে হয় না। বদলাতে চাইলে অংশটি খুলুন।</p>

            @foreach (Appointment::WORDING as $key => $label)
                @php($current = old($key, $data[$key]))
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
                            data-default="{{ $defaults[$key] }}" data-site="{{ $siteWording[$key] }}">{{ $current }}</textarea>
                        @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="ap-row">
                            <button type="button" class="ap-key k-green" data-add hidden><i class="fa-solid fa-plus" aria-hidden="true"></i>নতুন বিষয়</button>
                            <button type="button" class="ap-key k-slate" data-raw hidden>একসঙ্গে লেখা</button>
                            <button type="button" class="ap-key k-slate" data-undo hidden>ফিরিয়ে আনুন</button>
                            <button type="button" class="ap-key k-red" data-reset="default">মূল লেখা বসান</button>
                            @if ($defaults[$key] !== $siteWording[$key])<button type="button" class="ap-key k-red" data-reset="site">সাইটের প্রথম লেখা বসান</button>@endif
                            <small data-size></small>
                        </div>
                        <div class="form-text">সব মুছে খালি রাখলে সংরক্ষণের সময় মূল লেখা ফিরে আসবে।</div>
                    </div>
                </details>
            @endforeach
            <div class="ap-note is-warn" id="apOverlap" role="status" hidden></div>

            <label class="ap-check"><input type="checkbox" id="make_default" name="make_default" value="1" @checked(old('make_default'))>
                <span>এই তিন অংশের লেখা পরের সব নতুন নিয়োগপত্রেও ব্যবহার করুন</span></label>
        </section>

        @if ($signed)
            <label class="ap-check is-warn" id="apResign" @unless ($errors->has('confirm_resign')) data-quiet @endunless>
                <input type="checkbox" name="confirm_resign" value="1" data-own>
                <span>আমি জানি: কিছু বদলালে প্রার্থীর স্বাক্ষর আর কার্যকর থাকবে না, আবার স্বাক্ষর নিতে হবে।</span></label>
        @endif

        <div class="ap-actions">
            @if ($open || $signed)
                <button class="ap-key is-big k-blue" name="then" value="stay"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>সংরক্ষণ</button>
            @else
                <button class="ap-key is-big k-blue" name="then" value="stay"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>খসড়া সংরক্ষণ</button>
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
                    <span><strong>{{ $data['signatory'] }}</strong>, {{ $data['signatory_title'] }}<br><small>{{ Bn::date($letter->issued_at, true) }}</small></span>
                    <button class="ap-key k-red" name="source" value="remove">সরিয়ে দিন</button>
                </form>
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
                            <button class="ap-key is-big k-green" name="source" value="kept">এই স্বাক্ষরই বসান</button></div>
                        <p class="ap-or">অথবা নতুন স্বাক্ষর দিন</p>
                    @endif
                    <canvas id="issue-pad" width="1200" height="400" role="img" aria-label="কর্তৃপক্ষের স্বাক্ষরের ঘর"></canvas>
                    <div class="ap-row">
                        <button type="button" class="ap-key k-slate" data-pad="undo">এক দাগ পেছনে</button>
                        <button type="button" class="ap-key k-slate" data-pad="clear">মুছে আবার</button>
                        <label class="ap-key k-slate ap-file">ছবি থেকে নিন<input type="file" name="signature_file" accept="image/png,image/jpeg,image/webp"></label>
                        <small data-file-name></small>
                    </div>
                    <label class="ap-check"><input type="checkbox" name="keep" value="1" checked><span>পরের পত্রের জন্য স্বাক্ষরটি রেখে দিন</span></label>
                    <p class="ap-pad-error" role="alert" hidden>আগে ঘরে স্বাক্ষর আঁকুন অথবা ছবি বাছুন।</p>
                    <button class="ap-key is-big k-blue" name="source" value="new">পত্রে স্বাক্ষর বসান</button>
                </form>
            @endif
        </section>
    @endif

    @if ($versions->isNotEmpty())
        <section class="ap-card" id="ap-old" aria-labelledby="ap-old-h">
            <h2 id="ap-old-h"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>আগের সংস্করণ</h2>
            <ul class="ap-olds">
                @foreach ($versions as $old)
                    <li><span><strong>সংস্করণ {{ Bn::digits($old->revision) }}</strong> <code>{{ $old->fingerprint() }}</code><br>
                        <small>{{ Bn::date($old->created_at, true) }} পর্যন্ত · {{ $old->consented_at ? 'প্রার্থী স্বাক্ষর করেছিলেন ' . Bn::date($old->consented_at) : 'স্বাক্ষর হয়নি' }}</small></span>
                        <a class="ap-key k-slate" target="_blank" rel="noopener" href="{{ route('admin.registrations.appointment.old', [$user, $old->revision]) }}">দেখুন</a></li>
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
                <p class="form-text">সাইট নিজে কিছু পাঠায় না; নিচের বোতাম আপনার ফোন বা কম্পিউটারের অ্যাপ খুলবে।</p>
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
