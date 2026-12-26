@extends('layouts.admin')

@section('title', $user->name . ' — নিয়োগপত্র')
@section('heading', 'বিক্রয় প্রতিনিধির নিয়োগপত্র')

@section('content')
    <p class="d-flex flex-wrap gap-2 align-items-center">
        <a class="btn btn-outline-secondary btn-sm rounded-pill" href="{{ route('admin.registrations.show', $user) }}">← {{ $user->name }}</a>
        @if ($letter?->consented_at)
            <span class="badge bg-success">প্রার্থী সম্মতি দিয়েছেন</span>
        @elseif ($letter)
            <span class="badge bg-warning text-dark">প্রার্থীর সম্মতির অপেক্ষায়</span>
        @endif
        <a class="btn btn-success btn-sm rounded-pill" href="{{ route('subadmin.dashboard', ['seller_id' => $user->id]) }}">সেলার ড্যাশবোর্ড ও নিয়োগ</a>
        @if ($letter)
            <a class="btn btn-outline-primary btn-sm rounded-pill" href="{{ route('admin.registrations.appointment-print', $user) }}" target="_blank" rel="noopener">সংরক্ষিত পত্র দেখুন ও প্রিন্ট করুন</a>
        @endif
    </p>

    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @if ($user->reg_status !== 'approved' && !$letter?->released_at && !$letter?->consented_at)
        <form method="POST" action="{{ route('admin.registrations.status', $user) }}" class="alert alert-info d-flex flex-wrap gap-2 align-items-center justify-content-between">
            @csrf
            <span>প্রাথমিক অনুমোদন না দিলে প্রার্থী শর্তাবলি দেখতে পাবেন না। আগে তথ্য ঠিক করে সংরক্ষণ করুন।</span>
            <button class="btn btn-info btn-sm rounded-pill px-3" name="status" value="preliminary">প্রাথমিক অনুমোদন দিন</button>
        </form>
    @endif

    <form method="POST" action="{{ route('admin.registrations.appointment.save', $user) }}" class="card shadow-sm border-0">
        @csrf
        <div class="card-body">
            <h2 class="h6 fw-bold">প্রার্থী</h2>
            <div class="row g-3 mb-4">
                @foreach ([['name', 'প্রার্থীর নাম', 'col-md-4'], ['guardian', 'পিতা / মাতা', 'col-md-4'], ['phone', 'মোবাইল', 'col-md-2']] as [$key, $label, $width])
                    <div class="{{ $width }}">
                        <label class="form-label" for="f_{{ $key }}">{{ $label }}</label>
                        <input class="form-control" id="f_{{ $key }}" name="{{ $key }}" value="{{ old($key, $data[$key]) }}">
                    </div>
                @endforeach
                <div class="col-md-2">
                    <label class="form-label" for="f_salutation">সম্বোধন</label>
                    <select class="form-select" id="f_salutation" name="salutation">
                        @foreach (['জনাব', 'জনাবা', 'জনাব/জনাবা'] as $option)
                            <option @selected(old('salutation', $data['salutation']) === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="f_address">ঠিকানা</label>
                    <input class="form-control" id="f_address" name="address" value="{{ old('address', $data['address']) }}">
                </div>
            </div>

            <h2 class="h6 fw-bold">মেলা ও মেয়াদ</h2>
            <div class="row g-3 mb-4">
                @foreach ([['publisher', 'প্রকাশনীর নাম', 'text', 'col-md-4'], ['year', 'বইমেলার সাল', 'text', 'col-md-2'], ['letter_date', 'পত্রের তারিখ', 'date', 'col-md-2'], ['start_date', 'শুরুর তারিখ', 'date', 'col-md-2'], ['end_date', 'শেষের তারিখ', 'date', 'col-md-2']] as [$key, $label, $type, $width])
                    <div class="{{ $width }}">
                        <label class="form-label" for="f_{{ $key }}">{{ $label }}</label>
                        <input type="{{ $type }}" class="form-control" id="f_{{ $key }}" name="{{ $key }}" value="{{ old($key, $data[$key]) }}">
                    </div>
                @endforeach
            </div>

            <h2 class="h6 fw-bold">বেতন, কমিশন ও ভাতা</h2>
            <div class="row g-3 mb-2">
                <div class="col-md-3">
                    <label class="form-label" for="f_salary">সম্মানী (টাকা)</label>
                    <input class="form-control" inputmode="numeric" id="f_salary" name="salary" value="{{ old('salary', $data['salary']) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="f_timing">কখন দেওয়া হবে</label>
                    <select class="form-select" id="f_timing" name="timing">
                        @foreach (\App\Support\Appointment::TIMINGS as $value => $label)
                            <option value="{{ $value }}" @selected(old('timing', $data['timing']) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="f_commission_percent">কমিশন (%)</label>
                    <input class="form-control" inputmode="decimal" id="f_commission_percent" name="commission_percent" value="{{ old('commission_percent', $data['commission_percent']) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="f_target">কমিশনের টার্গেট / শর্ত</label>
                    <input class="form-control" id="f_target" name="target" value="{{ old('target', $data['target']) }}">
                </div>
                <div class="col-md-10">
                    <label class="form-label" for="f_allowance">খাবার / যাতায়াত ভাতা (না থাকলে খালি রাখুন)</label>
                    <input class="form-control" id="f_allowance" name="allowance" value="{{ old('allowance', $data['allowance']) }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="f_arrive_minutes">কত মিনিট আগে উপস্থিতি</label>
                    <input class="form-control" inputmode="numeric" id="f_arrive_minutes" name="arrive_minutes" value="{{ old('arrive_minutes', $data['arrive_minutes']) }}">
                </div>
            </div>
            <p class="small text-muted mb-4">এখানকার অঙ্ক শুধু পত্রে ছাপা হয়। বেতন-কমিশনের হিসাব বদলাতে
                <a href="{{ route('admin.registrations.pay', $user) }}">বেতন ও কমিশন</a> পাতা ব্যবহার করুন।</p>

            <h2 class="h6 fw-bold">স্বাক্ষরকারী কর্তৃপক্ষ</h2>
            <div class="row g-3 mb-4">
                <div class="col-md-6"><label class="form-label" for="f_signatory">নাম</label><input class="form-control" id="f_signatory" name="signatory" value="{{ old('signatory', $data['signatory']) }}"></div>
                <div class="col-md-6"><label class="form-label" for="f_signatory_title">পদবি</label><input class="form-control" id="f_signatory_title" name="signatory_title" value="{{ old('signatory_title', $data['signatory_title']) }}"></div>
            </div>

            <h2 class="h6 fw-bold">পত্রের লেখা</h2>
            <p class="small text-muted">প্রতি লাইনে একটি করে বিষয়, "শিরোনাম: বিবরণ" আকারে। এই চিহ্নগুলোর জায়গায় তথ্য নিজে থেকে বসবে:
                @foreach (\App\Support\Appointment::PLACEHOLDERS as $placeholder)<code class="me-1">{{ $placeholder }}</code>@endforeach
            </p>
            @foreach (\App\Support\Appointment::WORDING as $key => $label)
                <div class="mb-3">
                    <label class="form-label" for="f_{{ $key }}">{{ $label }}</label>
                    <textarea class="form-control" rows="8" id="f_{{ $key }}" name="{{ $key }}">{{ old($key, $data[$key]) }}</textarea>
                </div>
            @endforeach
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="make_default" name="make_default" value="1" @checked(old('make_default'))>
                <label class="form-check-label" for="make_default">এই লেখাগুলো পরের নতুন নিয়োগপত্রগুলোতেও ব্যবহার করুন</label>
            </div>

            <p class="small text-muted">প্রাথমিক অনুমোদনের পর প্রার্থী নিজের অ্যাকাউন্টে পত্রটি দেখে স্বাক্ষর করতে পারবেন। স্বাক্ষরের পর কিছু বদলালে আবার স্বাক্ষর লাগবে।</p>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-primary rounded-pill px-4" name="then" value="print">সংরক্ষণ করে প্রিন্ট দেখুন</button>
                <button class="btn btn-outline-secondary rounded-pill px-4" name="then" value="stay">শুধু সংরক্ষণ</button>
            </div>
        </div>
    </form>
@endsection
