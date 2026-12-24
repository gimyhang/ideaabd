{{-- What this seller is paid, this month. $payPlan: SellerPayPlan|null, $pay: array|null --}}
@php use App\Support\Bn; @endphp
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">
<section class="s3d-card" style="--c:#8b5cf6" id="payCard">
    <h3>বেতন ও কমিশন — এ মাস</h3>
    @if(!$payPlan)
        <p class="mb-0 small text-muted">আপনার বেতন / কমিশন এখনো ঠিক করা হয়নি। অ্যাডমিন ঠিক করলে এখানে দেখা যাবে।</p>
    @else
        <p class="small mb-3">
            <b>{{ \App\Models\SellerPayPlan::PAY_TYPES[$payPlan->pay_type] }}</b>
            @if($payPlan->hasCommission()) · কমিশন {{ Bn::digits(rtrim(rtrim(number_format($payPlan->commission_percent, 2), '0'), '.')) }}% ({{ \App\Models\SellerPayPlan::BASES[$payPlan->commission_base] }}) @endif
        </p>
        <div class="s3d-stats">
            @if($payPlan->hasSalary())
                <div class="s3d-stat"><small>মাসিক বেতন</small><b>৳{{ Bn::num($pay['salary']) }}</b></div>
            @endif
            @if($payPlan->hasCommission())
                <div class="s3d-stat s3d-stat--violet"><small>কমিশন</small><b>৳{{ Bn::num($pay['commission']) }}</b></div>
                @if($payPlan->target_bonus > 0)
                    <div class="s3d-stat s3d-stat--amber"><small>টার্গেট বোনাস ৳{{ Bn::num($payPlan->target_bonus) }}</small><b>{{ $pay['met'] ? '৳' . Bn::num($pay['bonus']) : 'বাকি' }}</b></div>
                @endif
            @endif
            <div class="s3d-stat s3d-stat--green"><small>মোট প্রাপ্য (হিসাব)</small><b>৳{{ Bn::num($pay['total']) }}</b></div>
        </div>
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
        @if($pay['pending'] > 0)<p class="small mb-0 mt-2 text-warning-emphasis">৳{{ Bn::num($pay['pending']) }} অ্যাডমিন যাচাইয়ের অপেক্ষায় — যাচাই হলে কমিশনে যোগ হবে।</p>@endif
        @if($payPlan->note)<p class="small mb-0 mt-2">{{ $payPlan->note }}</p>@endif
        @if($profile->id === auth()->id())<p class="mb-0 mt-3"><a class="s3d-btn s3d-btn--green" href="{{ route('subadmin.pay') }}">আগের মাস ও রসিদ</a></p>@endif
    @endif
</section>
