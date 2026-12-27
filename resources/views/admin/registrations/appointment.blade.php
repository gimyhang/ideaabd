@extends('layouts.admin')

@php
    use App\Support\Appointment;

    $signed = (bool) $letter?->consented_at;
    $missing = Appointment::missing($data);
    $sections = ['ap-person' => 'প্রার্থী', 'ap-term' => 'মেলা ও মেয়াদ', 'ap-pay' => 'সম্মানী', 'ap-sign' => 'স্বাক্ষরকারী', 'ap-text' => 'পত্রের লেখা'];
    $defaults = Appointment::defaultWording();
    // what each placeholder turns into with the figures shown now
    $placeholderValues = collect(Appointment::PLACEHOLDERS)->mapWithKeys(fn ($p) => [$p => Appointment::lines($p, $data)[0][1] ?? '']);
    // name => [label, type, width, required, hint]
    $groups = [
        'ap-person' => [
            'name'       => ['প্রার্থীর নাম', 'text', 'col-md-6', true, null],
            'guardian'   => ['পিতা / মাতা', 'text', 'col-md-6', false, null],
            'phone'      => ['মোবাইল', 'tel', 'col-md-6', false, null],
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
<style>
    #admGlobalSearchForm { display: none !important; }
    .ap { max-width: 1040px; }
    .ap-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px; }
    .ap-note { border: 1px solid; border-radius: 14px; padding: 12px 16px; margin-bottom: 14px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; }
    .ap-note.is-gate { background: #ecfeff; border-color: #67e8f9; color: #155e75; }
    .ap-note.is-warn { background: #fffbeb; border-color: #fcd34d; color: #92400e; }
    .ap-nav { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 6px; margin-bottom: 10px; }
    .ap-nav a { white-space: nowrap; font-size: 13px; font-weight: 700; padding: 6px 14px; border-radius: 999px; border: 1px solid #c7d2fe; text-decoration: none; }
    .ap-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; box-shadow: 0 4px 0 #e2e8f0; padding: 18px; margin-bottom: 18px; scroll-margin-top: 90px; }
    .ap-card > h2 { font-size: 17px; font-weight: 800; margin: 0 0 14px; padding-left: 10px; border-left: 4px solid #6366f1; }
    .ap-req { color: #dc2626; }
    .ap-chips { width: 100%; font-size: 13px; }
    .ap-chips td { padding: 4px 8px 4px 0; vertical-align: top; border-bottom: 1px dashed #e2e8f0; }
    .ap-chips code { white-space: nowrap; }
    .ap-wording { margin-bottom: 22px; }
    .ap-wording-head { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; margin-bottom: 8px; }
    .ap-wording-head h3 { font-size: 15px; font-weight: 800; margin: 0; }
    .ap-item { border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px; margin-bottom: 8px; background: #f8fafc; }
    .ap-item-top { display: flex; gap: 6px; margin-bottom: 6px; }
    .ap-item-top input { font-weight: 700; min-width: 0; }
    .ap-item textarea { resize: none; overflow: hidden; }
    .ap-raw { overflow: hidden; }
    .ap-actions { position: sticky; bottom: 0; z-index: 20; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 12px 70px 12px 14px;
        background: #fff; border: 1px solid #c7d2fe; border-radius: 16px 16px 0 0; box-shadow: 0 -10px 24px -18px rgba(15, 23, 42, .5); }
    .ap-dirty { font-size: 12.5px; font-weight: 700; color: #b45309; }
    body.dark-mode .ap-card, body.dark-mode .ap-actions { background: #111a2c; border-color: #27344d; box-shadow: none; }
    body.dark-mode .ap-item { background: #0b1222; border-color: #27344d; }
    body.dark-mode .ap-chips td { border-color: #27344d; }
    body.dark-mode .ap-note.is-gate { background: #083344; color: #cffafe; border-color: #155e75; }
    body.dark-mode .ap-note.is-warn { background: #3b2a06; color: #fde68a; border-color: #92400e; }
    @media (max-width: 767.98px) {
        /* the pop-ups would cover the form on a phone; they still show on the other pages */
        .bkr, #orderAlertToasts { display: none !important; }
        .ap-card { padding: 14px 12px; }
        .ap-actions { padding: 10px; }
        .ap-actions .btn { flex: 1 1 46%; font-size: 13px; padding-inline: 8px !important; }
        .ap-actions .ap-dirty { flex: 1 1 100%; }
    }
</style>
@endpush

@section('content')
<div class="ap" data-no-brief>
    <div class="ap-bar">
        @if ($signed)
            <span class="badge bg-success">প্রার্থী সম্মতি দিয়েছেন</span>
        @elseif ($letter)
            <span class="badge bg-warning text-dark">প্রার্থীর সম্মতির অপেক্ষায়</span>
        @else
            <span class="badge bg-secondary">এখনও সংরক্ষণ হয়নি</span>
        @endif
        <a class="btn btn-outline-secondary btn-sm rounded-pill" href="{{ route('admin.registrations.index') }}">নিবন্ধন তালিকায় ফিরুন</a>
        <a class="btn btn-outline-secondary btn-sm rounded-pill" href="{{ route('admin.registrations.show', $user) }}">আবেদনটি দেখুন</a>
        <a class="btn btn-success btn-sm rounded-pill" href="{{ route('subadmin.dashboard', ['seller_id' => $user->id]) }}">সেলার ড্যাশবোর্ড ও নিয়োগ</a>
        @if ($letter)
            <a class="btn btn-outline-primary btn-sm rounded-pill" href="{{ route('admin.registrations.appointment-print', $user) }}" target="_blank" rel="noopener">সংরক্ষিত পত্র প্রিন্ট</a>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>{{ \App\Support\Bn::digits($errors->count()) }}টি ঘর ঠিক করুন:</strong>
            @foreach ($errors->keys() as $field)<div><a class="alert-link" href="#f_{{ $field }}">{{ $errors->first($field) }}</a></div>@endforeach
        </div>
    @endif

    @if ($missing)
        <div class="ap-note is-warn" role="status">
            <span><strong>প্রার্থী এখনও স্বাক্ষর করতে পারবেন না।</strong> বাকি: {{ implode(', ', $missing) }}।</span>
        </div>
    @endif

    @if ($user->reg_status !== 'approved' && !$letter?->released_at && !$signed)
        <form method="POST" action="{{ route('admin.registrations.status', $user) }}" class="ap-note is-gate">
            @csrf
            <span>প্রাথমিক অনুমোদন না দিলে প্রার্থী শর্তাবলি দেখতে পাবেন না। আগে তথ্য ঠিক করে সংরক্ষণ করুন।</span>
            <button class="btn btn-info btn-sm rounded-pill px-3" name="status" value="preliminary">প্রাথমিক অনুমোদন দিন</button>
        </form>
    @endif

    <nav class="ap-nav" aria-label="ফর্মের অংশ">
        @foreach ($sections as $id => $title)<a href="#{{ $id }}">{{ $title }}</a>@endforeach
    </nav>

    <form method="POST" action="{{ route('admin.registrations.appointment.save', $user) }}" id="apForm" data-no-loading
        data-signed="{{ $signed ? 1 : 0 }}" data-unsaved="{{ old('name') !== null ? 1 : 0 }}">
        @csrf
        @foreach ($groups as $id => $fields)
            <section class="ap-card" id="{{ $id }}">
                <h2>{{ $sections[$id] }}</h2>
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
                                    type="{{ in_array($type, ['date', 'tel']) ? $type : 'text' }}" @if (in_array($type, ['numeric', 'decimal'])) inputmode="{{ $type }}" @endif @required($required)>
                            @endif
                            @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @if ($hint)<div class="form-text">{{ $hint }}</div>@endif
                        </div>
                    @endforeach
                </div>
                @if ($id === 'ap-pay')
                    <div class="form-text mt-3">এখানকার অঙ্ক শুধু পত্রে ছাপা হয়। সম্মানী-কমিশনের হিসাব বদলাতে
                        <a href="{{ route('admin.registrations.pay', $user) }}">বেতন ও কমিশন</a> পাতা ব্যবহার করুন।</div>
                @endif
            </section>
        @endforeach

        <section class="ap-card" id="ap-text">
            <h2>{{ $sections['ap-text'] }}</h2>
            <p class="small mb-2">প্রতিটি বিষয়ের একটি শিরোনাম ও বিবরণ। বিবরণে নিচের চিহ্ন লিখলে সেখানে তথ্য নিজে থেকে বসবে।</p>
            <details class="mb-3">
                <summary class="fw-bold small">কোন চিহ্নের জায়গায় কী বসবে</summary>
                <table class="ap-chips mt-2" data-no-wrap data-rsp="off">
                    @foreach ($placeholderValues as $placeholder => $value)
                        <tr><td><code>{{ $placeholder }}</code></td><td>{{ $value }}</td></tr>
                    @endforeach
                </table>
                <div class="form-text">বর্তমান তথ্য অনুযায়ী। বদলের পর দেখতে "পূর্বরূপ" চাপুন।</div>
            </details>
            <div class="ap-note is-warn" id="apOverlap" role="status" hidden></div>

            @foreach (Appointment::WORDING as $key => $label)
                <div class="ap-wording" data-wording="{{ $key }}">
                    <div class="ap-wording-head">
                        <h3><label for="f_{{ $key }}">{{ $label }}</label></h3>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill" data-raw hidden>সরাসরি লেখা</button>
                            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill" data-reset>মূল লেখায় ফিরুন</button>
                        </div>
                    </div>
                    <div data-items></div>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill" data-add hidden>নতুন বিষয় যোগ করুন</button>
                    <textarea class="form-control ap-raw @error($key) is-invalid @enderror" rows="8" id="f_{{ $key }}" name="{{ $key }}"
                        data-default="{{ $defaults[$key] }}">{{ old($key, $data[$key]) }}</textarea>
                    @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            @endforeach

            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="make_default" name="make_default" value="1" @checked(old('make_default'))>
                <label class="form-check-label" for="make_default">এই লেখাগুলো পরের নতুন নিয়োগপত্রগুলোতেও ব্যবহার করুন</label>
            </div>
        </section>

        <p class="small">প্রাথমিক অনুমোদনের পর প্রার্থী নিজের অ্যাকাউন্টে পত্রটি দেখে স্বাক্ষর করতে পারবেন। স্বাক্ষরের পর কিছু বদলালে আবার স্বাক্ষর লাগবে।</p>

        <div class="ap-actions">
            <button class="btn btn-primary rounded-pill px-4" name="then" value="stay">সংরক্ষণ</button>
            <button class="btn btn-outline-primary rounded-pill px-4" name="then" value="print">সংরক্ষণ ও প্রিন্ট</button>
            <button class="btn btn-outline-secondary rounded-pill px-4" formaction="{{ route('admin.registrations.appointment.preview', $user) }}"
                formtarget="_blank" data-preview>পূর্বরূপ</button>
            <span class="ap-dirty" id="apDirty" role="status" hidden>সংরক্ষণ না করা বদল আছে</span>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/appointment-editor.js') }}?v={{ @filemtime(public_path('js/appointment-editor.js')) ?: 1 }}"></script>
@endpush
