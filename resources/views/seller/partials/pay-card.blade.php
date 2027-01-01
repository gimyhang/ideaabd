{{-- What this seller is paid, this month. $payPlan: SellerPayPlan|null, $pay: this month of SellerPayPlan::history()|null, $history --}}
@php
    use App\Support\Bn;
    $mine = $profile->id === auth()->id();
    $rate = fn ($v) => Bn::digits(rtrim(rtrim(number_format($v, 2), '0'), '.')) . '%';
    $signed = fn ($v) => ($v < 0 ? '−' : '') . '৳' . Bn::num(abs($v));
@endphp
<section class="s3d-card" style="--c:#8b5cf6" id="payCard">
    <h3>বেতন ও কমিশন</h3>
    @if(!$payPlan)
        <p class="small text-muted">{{ $mine ? 'আপনার' : 'এই সেলারের' }} বেতন / কমিশন এখনো ঠিক করা হয়নি। অ্যাডমিন ঠিক করলে এখানে দেখা যাবে।</p>
    @else
        <div class="s3d-stats">
            <div class="s3d-stat s3d-stat--green"><small>{{ $pay['due_now'] < 0 ? 'বেশি নেওয়া হয়েছে' : 'এখন পাওনা' }}</small><b>৳{{ Bn::num(abs($pay['due_now'])) }}</b></div>
            @if($payPlan->hasCommission())<div class="s3d-stat s3d-stat--violet"><small>নিশ্চিত কমিশন</small><b>৳{{ Bn::num($pay['commission']) }}</b></div>@endif
        </div>
        <details class="mt-3"><summary class="fw-semibold">বিস্তারিত</summary>
        <p class="small my-3">
            <b>{{ \App\Models\SellerPayPlan::PAY_TYPES[$payPlan->pay_type] }}</b>
            @if($payPlan->hasCommission()) · কমিশন {{ $rate($pay['percent'] ?: $payPlan->commission_percent) }} ({{ \App\Models\SellerPayPlan::BASES[$payPlan->commission_base] }}) @endif
        </p>
        <div class="s3d-stats">
            @if($payPlan->hasCommission())
                @if($pay['held'] > 0)<div class="s3d-stat s3d-stat--amber"><small>টার্গেটের অপেক্ষায়</small><b>৳{{ Bn::num($pay['held']) }}</b></div>@endif
                @if($pay['expected'] > 0)<div class="s3d-stat"><small>অপেক্ষমাণ কমিশন</small><b>৳{{ Bn::num($pay['expected']) }}</b></div>@endif
                @if($payPlan->target_bonus > 0)
                    <div class="s3d-stat s3d-stat--amber"><small>টার্গেট বোনাস ৳{{ Bn::num($payPlan->target_bonus) }}</small><b>{{ $pay['met'] ? '৳' . Bn::num($pay['bonus']) : 'বাকি' }}</b></div>
                @endif
            @endif
            @if($payPlan->hasSalary())
                <div class="s3d-stat"><small>আজ পর্যন্ত সম্মানী (এ মাসে ৳{{ Bn::num($pay['salary']) }}@if($payPlan->forTerm()), {{ $payPlan->salaryText() }}@endif)</small><b>৳{{ Bn::num($pay['accrued']) }}</b></div>
            @endif
        </div>
        <p class="small mb-0 mt-2">
            পুরো মাসের হিসাব ৳{{ Bn::num($pay['total']) }}@if($pay['reimburse'] > 0) · খরচ ফেরত +৳{{ Bn::num($pay['reimburse']) }}@endif
            @if($pay['advance'] > 0) · অগ্রিম −৳{{ Bn::num($pay['advance']) }}@endif @if($pay['deduction'] > 0) · কর্তন −৳{{ Bn::num($pay['deduction']) }}@endif
            @if($pay['paid'] > 0) · পরিশোধ −৳{{ Bn::num($pay['paid']) }}@endif @if($pay['carry'] < 0) · আগের মাসের অতিরিক্ত {{ $signed($pay['carry']) }}@endif
        </p>
        @if($pay['pending'] > 0)<p class="small mb-0 mt-2 text-warning-emphasis">৳{{ Bn::num($pay['pending']) }} এখনো নিশ্চিত হয়নি। নগদ টাকা অফিসে জমা দিলে, বিকাশ, নগদ (Nagad), কার্ড ও ব্যাংকের টাকা অ্যাডমিন মেলালে, আর প্রি-অর্ডারের বই দেওয়া হলে কমিশনে যোগ হবে।</p>@endif
        @if($pay['clawback'] < 0)<p class="small mb-0 mt-2 text-danger-emphasis">বন্ধ মাসের বাতিল বিক্রির কমিশন ফেরত ৳{{ Bn::num(-$pay['clawback']) }} কাটা হয়েছে।</p>@endif
        @if($pay['outside'] > 0)<p class="small mb-0 mt-2">নিয়োগের মেয়াদের বাইরের বিক্রি ৳{{ Bn::num($pay['outside']) }}, এতে কমিশন নেই।</p>@endif
        @if($payPlan->hasSalary() && $payPlan->end_date)<p class="small mb-0 mt-2">সম্মানী চলবে {{ Bn::date($payPlan->start_date) }} থেকে {{ Bn::date($payPlan->end_date) }} পর্যন্ত।</p>@endif
        @if(($payPlan->daily_allowance ?? 0) > 0)<p class="small mb-0 mt-2">উপস্থিত প্রতিদিনের ভাতা ৳{{ Bn::num($payPlan->daily_allowance) }}; হাজিরা দেখে অ্যাডমিন হিসাবে যোগ করেন।</p>@endif
        @if($payPlan->note)<p class="small mb-0 mt-2">{{ $payPlan->note }}</p>@endif
        @include('seller.partials.month-chart')
        </details>
    @endif
    <p class="mb-0 mt-3 d-flex flex-wrap gap-2">
        <a class="s3d-btn s3d-btn--green" href="{{ $mine || !auth()->user()->isAdmin() ? route('subadmin.pay') : route('admin.registrations.pay', $profile) }}">সব মাস ও রসিদ</a>
        <a class="s3d-btn s3d-btn--blue" href="{{ $mine ? route('subadmin.ledger') : route('admin.seller-ledger.show', $profile) }}">নগদ জমা</a>
        @if($mine && ($letter = \App\Models\AppointmentLetter::where('user_id', $profile->id)->first()) && ($letter->visibleTo(auth()->user()) || $letter->inForce()))<a class="s3d-btn s3d-btn--slate" href="{{ route('appointment.mine') }}">নিয়োগপত্র</a>@endif
    </p>
</section>
