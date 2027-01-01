{{-- Admin view of one seller: their invoices, and how they are paid. $seller: User --}}
@php
    use App\Models\Bill;
    use App\Models\SellerPayPlan;

    $plan = $seller->payPlan;
    $summary = $plan?->monthSummary();
    $all = Bill::where('seller_id', $seller->id);
    $billCount = (clone $all)->count();
    $sales = (float) (clone $all)->sales()->sum('total');
    $due = (float) (clone $all)->sales()->sum('due_amount');
    $canSet = auth()->user()->isAdmin();
    $val = fn (string $key, $default = '') => old($key, $plan?->{$key} ?? $default);
@endphp
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">

<div class="s3d-card" style="--c:#0369a1">
    <h3>সেলারের ইনভয়েস</h3>
    <p class="mb-3">মোট <b>{{ \App\Support\Bn::text($billCount) }}</b>টি বিল · বিক্রি <b>৳{{ \App\Support\Bn::text(number_format($sales, 2)) }}</b> · বকেয়া <b class="text-danger">৳{{ \App\Support\Bn::text(number_format($due, 2)) }}</b></p>
    <div class="d-flex flex-wrap gap-2">
        <a class="s3d-btn s3d-btn--blue" href="{{ route('subadmin.bills.index', ['seller_id' => $seller->id]) }}">সব ইনভয়েস</a>
        <a class="s3d-btn s3d-btn--green" href="{{ route('subadmin.dashboard', ['seller_id' => $seller->id]) }}">সেলার ড্যাশবোর্ড</a>
        <a class="s3d-btn s3d-btn--amber" href="{{ route('subadmin.accounts', ['seller_id' => $seller->id]) }}">হিসাব-নিকাশ</a>
    </div>
</div>

@php $files = array_filter(\App\Support\SellerProfile::FILES, fn ($k) => !empty($seller->reg_data[$k]), ARRAY_FILTER_USE_KEY); @endphp
@if($files && auth()->user()->hasPermission('users.manage'))
    <div class="s3d-card" style="--c:#be123c">
        <h3>জমা দেওয়া কাগজ</h3>
        <div class="d-flex flex-wrap gap-2">
            @foreach($files as $key => [$fileLabel])
                <a class="s3d-btn s3d-btn--rose" href="{{ route('admin.registrations.seller-document', [$seller, $key]) }}" target="_blank" rel="noopener noreferrer">{{ $fileLabel }}</a>
            @endforeach
        </div>
    </div>
@endif

<div class="s3d-card" style="--c:#6d3fd6">
    <h3>বেতন / কমিশন</h3>
    @if($summary)
        <p class="small mb-2">এ মাসে প্রাপ্য (হিসাব অনুযায়ী): <b>৳{{ \App\Support\Bn::text(number_format($summary['total'], 2)) }}</b>
            @if($summary['target'] > 0) · নিজের টার্গেট {{ \App\Support\Bn::tk($summary['target']) }}-এর {{ \App\Support\Bn::num($summary['progress']) }}%@endif
            @if($summary['team_target'] > 0) · সবার মিলে {{ \App\Support\Bn::tk($summary['team_target']) }}-এর {{ \App\Support\Bn::num($summary['team_progress']) }}%@endif
            @if($summary['held'] > 0) · টার্গেটের অপেক্ষায় {{ \App\Support\Bn::tk($summary['held']) }}@endif</p>
    @endif
    @php $payDiffers = $canSet && !session('pay_differs') ? app(\App\Services\AppointmentFlow::class)->payDiffers($seller) : []; @endphp
    @if($payDiffers)
        <div class="alert alert-warning py-2 small" data-keep>হিসাব স্বাক্ষরিত নিয়োগপত্রের চেয়ে আলাদা: {{ implode('; ', $payDiffers) }}। <a href="{{ route('admin.registrations.appointment', $seller) }}#ap-appoint">পত্রের অঙ্কে ফেরান</a></div>
    @endif
    @if($canSet)
        <p><a class="s3d-btn s3d-btn--green" href="{{ route('admin.registrations.pay', $seller) }}">বিল যাচাই · পরিশোধ · ইতিহাস</a></p>
        @if($errors->hasAny(['pay_type', 'monthly_salary', 'commission_percent', 'monthly_target', 'target_bonus', 'start_date', 'end_date', 'salary_mode', 'daily_allowance', 'tiers.*', 'category_rates.*', 'book_rates.*']))
            <div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('admin.registrations.pay-plan', $seller) }}" class="row g-3">
            @csrf
            <div class="col-12">
                <button type="button" class="s3d-btn s3d-btn--green s3d-btn--sm" onclick="var f = this.form.elements, set = {pay_type: 'both', salary_mode: 'monthly', commission_base: 'sales', target_rule: 'required', target_bonus: ''}; for (var k in set) if (f[k]) f[k].value = set[k]; if (!(+f.commission_percent.value)) f.commission_percent.value = 2; f[+f.monthly_salary.value ? 'monthly_target' : 'monthly_salary'].focus();">মাসিক বেতন + টার্গেট পূরণে ২%</button>
                <span class="form-text">চাপলে নিয়মগুলো বসে যাবে, আপনি শুধু বেতন ও টার্গেটের টাকা লিখুন।</span>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="pay_type">পদ্ধতি</label>
                <select name="pay_type" id="pay_type" class="form-select">
                    @foreach(SellerPayPlan::PAY_TYPES as $k => $label)<option value="{{ $k }}" @selected($val('pay_type', 'salary') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="monthly_salary">সম্মানী (৳)</label>
                <input type="number" step="0.01" min="0" name="monthly_salary" id="monthly_salary" class="form-control" value="{{ $val('monthly_salary') }}">
            </div>
            @if(SellerPayPlan::termsReady())
                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="salary_mode">সম্মানী কিসের</label>
                    <select name="salary_mode" id="salary_mode" class="form-select">
                        @foreach(SellerPayPlan::SALARY_MODES as $k => $label)<option value="{{ $k }}" @selected($val('salary_mode', 'monthly') === $k)>{{ $label }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="commission_percent">কমিশন (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="commission_percent" id="commission_percent" class="form-control" value="{{ $val('commission_percent') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="rate_from">হার বদলালে নতুন হার</label>
                <select name="rate_from" id="rate_from" class="form-select"><option value="today">আজ থেকে</option><option value="month" @selected(old('rate_from') === 'month')>মাসের শুরু থেকে</option></select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="commission_base">কমিশনের ভিত্তি</label>
                <select name="commission_base" id="commission_base" class="form-select">
                    @foreach(SellerPayPlan::BASES as $k => $label)<option value="{{ $k }}" @selected($val('commission_base', 'collected') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="monthly_target">মাসিক টার্গেট (৳)</label>
                <input type="number" step="0.01" min="0" name="monthly_target" id="monthly_target" class="form-control" value="{{ $val('monthly_target') }}" placeholder="না থাকলে ফাঁকা">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="target_bonus">টার্গেট বোনাস (নির্দিষ্ট ৳)</label>
                <input type="number" step="0.01" min="0" name="target_bonus" id="target_bonus" class="form-control" value="{{ $val('target_bonus') }}">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="target_rule">টার্গেটের নিয়ম</label>
                <select name="target_rule" id="target_rule" class="form-select">
                    @foreach(SellerPayPlan::TARGET_RULES as $k => $label)<option value="{{ $k }}" @selected($val('target_rule', 'bonus') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="pay_note">মন্তব্য (সেলার দেখতে পাবেন)</label>
                <input type="text" name="note" id="pay_note" class="form-control" maxlength="500" value="{{ $val('note') }}">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="effective_month">কোন মাস থেকে কার্যকর</label>
                <input type="month" name="effective_month" id="effective_month" class="form-control" max="{{ now()->format('Y-m') }}" value="{{ old('effective_month', now()->format('Y-m')) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="start_date">কাজে যোগদানের তারিখ</label>
                <input type="date" name="start_date" id="start_date" class="form-control" value="{{ old('start_date', $plan ? $plan->start_date?->toDateString() : $seller->approved_at?->toDateString()) }}">
                <div class="form-text">বেতন, কমিশন ও টার্গেট এই দিন থেকে হিসাব হবে।</div>
            </div>
            @if(SellerPayPlan::termsReady())
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="plan_end">নিয়োগের শেষ দিন</label>
                    <input type="date" name="end_date" id="plan_end" class="form-control" value="{{ old('end_date', $plan?->end_date?->toDateString()) }}">
                    <div class="form-text">এর পরে বেতন ও কমিশন জমবে না। শেষ না থাকলে খালি রাখুন।</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="daily_allowance">উপস্থিত প্রতিদিনের ভাতা (৳)</label>
                    <input type="number" step="0.01" min="0" name="daily_allowance" id="daily_allowance" class="form-control" value="{{ $val('daily_allowance') }}">
                </div>
            @endif
            @include('admin.partials.seller-rates')
            @if(session('pay_differs'))
                <div class="col-12"><div class="alert alert-warning mb-0" data-keep>
                    <strong>স্বাক্ষরিত নিয়োগপত্রের সঙ্গে মিলছে না:</strong> {{ implode('; ', session('pay_differs')) }}।
                    <label class="d-block mt-2"><input type="checkbox" class="form-check-input" name="differs_ok" value="1"> জেনেশুনে পত্রের চেয়ে আলাদা হিসাব রাখছি</label>
                </div></div>
            @endif
            <div class="col-12"><button type="submit" class="s3d-btn">বেতন / কমিশন সংরক্ষণ করুন</button></div>
        </form>
    @else
        <p class="mb-0 small text-muted">{{ $plan ? SellerPayPlan::PAY_TYPES[$plan->pay_type] : 'এখনো ঠিক করা হয়নি।' }} — পরিবর্তন করতে পারেন শুধু অ্যাডমিন।</p>
    @endif
</div>
