{{-- What this seller is paid, this month. $payPlan: SellerPayPlan|null, $pay: this month of SellerPayPlan::history()|null, $history --}}
@php
    use App\Support\Bn;
    $mine = $profile->id === auth()->id();
    $rate = fn ($v) => Bn::digits(rtrim(rtrim(number_format($v, 2), '0'), '.')) . '%';
    $signed = fn ($v) => ($v < 0 ? '−' : '') . '৳' . Bn::num(abs($v));
@endphp
<section class="s3d-card" style="--c:#8b5cf6" id="payCard">
    <h3>বেতন ও কমিশন — এ মাস</h3>
    @if(!$payPlan)
        <p class="small text-muted">{{ $mine ? 'আপনার' : 'এই সেলারের' }} বেতন / কমিশন এখনো ঠিক করা হয়নি। অ্যাডমিন ঠিক করলে এখানে দেখা যাবে।</p>
    @else
        <p class="small mb-3">
            <b>{{ \App\Models\SellerPayPlan::PAY_TYPES[$payPlan->pay_type] }}</b>
            @if($payPlan->hasCommission()) · কমিশন {{ $rate($pay['percent'] ?: $payPlan->commission_percent) }} ({{ \App\Models\SellerPayPlan::BASES[$payPlan->commission_base] }}) @endif
        </p>
        <div class="s3d-stats">
            @if($payPlan->hasCommission())
                <div class="s3d-stat s3d-stat--violet"><small>নিশ্চিত কমিশন</small><b>৳{{ Bn::num($pay['commission']) }}</b></div>
                @if($pay['expected'] > 0)<div class="s3d-stat"><small>অপেক্ষমাণ কমিশন</small><b>৳{{ Bn::num($pay['expected']) }}</b></div>@endif
                @if($payPlan->target_bonus > 0)
                    <div class="s3d-stat s3d-stat--amber"><small>টার্গেট বোনাস ৳{{ Bn::num($payPlan->target_bonus) }}</small><b>{{ $pay['met'] ? '৳' . Bn::num($pay['bonus']) : 'বাকি' }}</b></div>
                @endif
            @endif
            @if($payPlan->hasSalary())
                <div class="s3d-stat"><small>আজ পর্যন্ত সম্মানী (এ মাসে ৳{{ Bn::num($pay['salary']) }}@if($payPlan->forTerm()), {{ $payPlan->salaryText() }}@endif)</small><b>৳{{ Bn::num($pay['accrued']) }}</b></div>
            @endif
            <div class="s3d-stat s3d-stat--green"><small>{{ $pay['due_now'] < 0 ? 'বেশি নেওয়া হয়েছে' : 'এখন পাওনা' }}</small><b>৳{{ Bn::num(abs($pay['due_now'])) }}</b></div>
        </div>
        <p class="small mb-0 mt-2">
            পুরো মাসের হিসাব ৳{{ Bn::num($pay['total']) }}@if($pay['reimburse'] > 0) · খরচ ফেরত +৳{{ Bn::num($pay['reimburse']) }}@endif
            @if($pay['advance'] > 0) · অগ্রিম −৳{{ Bn::num($pay['advance']) }}@endif @if($pay['deduction'] > 0) · কর্তন −৳{{ Bn::num($pay['deduction']) }}@endif
            @if($pay['paid'] > 0) · পরিশোধ −৳{{ Bn::num($pay['paid']) }}@endif @if($pay['carry'] < 0) · আগের মাসের অতিরিক্ত {{ $signed($pay['carry']) }}@endif
        </p>
        @if($pay['target'] > 0)
            <div class="mt-3">
                <div class="d-flex justify-content-between small fw-semibold"><span>মাসিক টার্গেট ৳{{ Bn::num($pay['target']) }}</span><span>{{ Bn::num($pay['progress']) }}%</span></div>
                <div class="s3d-progress" role="progressbar" aria-valuenow="{{ $pay['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="টার্গেট অগ্রগতি"><i style="width: {{ $pay['progress'] }}%"></i></div>
                <div class="small text-muted">
                    @if($pay['met']) টার্গেট পূরণ হয়েছে।
                    @else আর ৳{{ Bn::num($pay['target'] - $pay['base']) }} হলে টার্গেট পূরণ হবে।@if($payPlan->target_rule === 'required') তার আগে কমিশন যোগ হবে না। @endif
                    @endif
                </div>
            </div>
        @endif
        @if($pay['pending'] > 0)<p class="small mb-0 mt-2 text-warning-emphasis">৳{{ Bn::num($pay['pending']) }} এখনো নিশ্চিত হয়নি। নগদ টাকা অফিসে জমা দিলে নিজে নিজে, আর বিকাশ, নগদ (Nagad), কার্ড ও ব্যাংকের টাকা অ্যাডমিন মিলিয়ে দেখলে কমিশনে যোগ হবে।</p>@endif
        @if($payPlan->hasSalary() && $payPlan->end_date)<p class="small mb-0 mt-2">সম্মানী চলবে {{ Bn::date($payPlan->start_date) }} থেকে {{ Bn::date($payPlan->end_date) }} পর্যন্ত।</p>@endif
        @if(($payPlan->daily_allowance ?? 0) > 0)<p class="small mb-0 mt-2">উপস্থিত প্রতিদিনের ভাতা ৳{{ Bn::num($payPlan->daily_allowance) }}; হাজিরা দেখে অ্যাডমিন হিসাবে যোগ করেন।</p>@endif
        @if($payPlan->note)<p class="small mb-0 mt-2">{{ $payPlan->note }}</p>@endif
        @include('seller.partials.month-chart')
    @endif
    <p class="mb-0 mt-3 d-flex flex-wrap gap-2">
        <a class="s3d-btn s3d-btn--green" href="{{ $mine || !auth()->user()->isAdmin() ? route('subadmin.pay') : route('admin.registrations.pay', $profile) }}">সব মাস, রসিদ ও আবেদন</a>
        <a class="s3d-btn s3d-btn--blue" href="{{ $mine ? route('subadmin.ledger') : route('admin.seller-ledger.show', $profile) }}">খরচ ও নগদ জমা</a>
    </p>
</section>
