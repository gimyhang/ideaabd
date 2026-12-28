{{-- Administrator only: the candidate's consent, then "Appoint" with the pay and the sales target --}}
@php
    $appointment = \App\Models\AppointmentLetter::where('user_id', $seller->id)->first();
    $plan = $seller->payPlan;
    $terms = $appointment?->data ?? [];
    $approved = $seller->reg_status === 'approved';
@endphp
<section class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 fw-bold mb-3">নিয়োগ — {{ $seller->name }}</h2>
        <p class="mb-3">
            @if (!$appointment)
                <span class="badge bg-secondary">নিয়োগপত্র তৈরি হয়নি</span>
            @elseif ($appointment->consented_at)
                <span class="badge bg-success">প্রার্থী সম্মতি দিয়েছেন · {{ \App\Support\Bn::date($appointment->consented_at, true) }}</span>
            @else
                <span class="badge bg-warning text-dark">{{ $appointment->released_at ? 'প্রার্থীর সম্মতির অপেক্ষায়' : 'প্রার্থীকে এখনও পাঠানো হয়নি' }}</span>
            @endif
            @if ($appointment?->request_at)<span class="badge bg-danger">প্রার্থীর প্রশ্ন আছে</span>@endif
            <a class="ms-2" href="{{ route('admin.registrations.appointment', $seller) }}">নিয়োগপত্র {{ $appointment ? 'দেখুন / সম্পাদনা' : 'তৈরি করুন' }}</a>
        </p>

        @if ($approved)
            <p class="mb-0"><span class="badge bg-success">অনুমোদিত</span>
                <a class="ms-2" href="{{ route('admin.registrations.pay', $seller) }}">বেতন, কমিশন ও বিক্রয় টার্গেট বদলান</a></p>
        @else
            <form method="POST" action="{{ route('admin.registrations.appoint', $seller) }}" class="row g-3 align-items-end"
                  onsubmit="return confirm('নিয়োগ দেবেন? সেলার ড্যাশবোর্ড চালু হবে।')">
                @csrf
                @foreach ([
                    ['monthly_salary', 'মাসিক বেতন (৳)', $terms['salary'] ?? $plan?->monthly_salary],
                    ['commission_percent', 'কমিশন (%)', $terms['commission_percent'] ?? $plan?->commission_percent],
                    ['monthly_target', 'মাসিক বিক্রয় টার্গেট (৳)', $plan?->monthly_target],
                    ['target_bonus', 'টার্গেট বোনাস (৳)', $plan?->target_bonus],
                ] as [$key, $label, $value])
                    <div class="col-6 col-md-3">
                        <label class="form-label small" for="ap_{{ $key }}">{{ $label }}</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="ap_{{ $key }}" name="{{ $key }}" value="{{ old($key, $value) }}">
                    </div>
                @endforeach
                <div class="col-md-4">
                    <label class="form-label small" for="ap_base">কমিশন কিসের ওপর</label>
                    <select class="form-select" id="ap_base" name="commission_base">
                        @foreach (\App\Models\SellerPayPlan::BASES as $value => $label)<option value="{{ $value }}" @selected(old('commission_base', $plan?->commission_base) === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small" for="ap_rule">টার্গেটের নিয়ম</label>
                    <select class="form-select" id="ap_rule" name="target_rule">
                        @foreach (\App\Models\SellerPayPlan::TARGET_RULES as $value => $label)<option value="{{ $value }}" @selected(old('target_rule', $plan?->target_rule) === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 d-grid">
                    <button class="btn btn-success fw-bold" @disabled(!$appointment?->consented_at)>নিয়োগ দিন</button>
                </div>
                <p class="small text-muted mb-0">বেতন ও কমিশন পত্র থেকে বসানো হয়েছে। পত্রের সঙ্গে না মিললে নিয়োগ হবে না; আগে পত্র বদলে আবার স্বাক্ষর নিন।</p>
            </form>
            @if ($errors->any())<div class="alert alert-danger mt-3 mb-0">{{ $errors->first() }}</div>@endif
        @endif
    </div>
</section>
