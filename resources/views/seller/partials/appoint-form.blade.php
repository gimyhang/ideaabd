{{-- What is left before the appointment, or the button for it. $seller, $appointment: AppointmentLetter|null, $key: class of the button --}}
@php
    use App\Support\Appointment;
    use App\Support\Bn;

    $flow = app(\App\Services\AppointmentFlow::class);
    $approved = $seller->reg_status === 'approved';
    $blocked = $flow->blocks($seller, false);
    $left = $flow->papersLeft($seller);
    $terms = $appointment?->data ?? [];
    $earlier = $appointment && Appointment::form($terms) < 3;
    $plan = $seller->payPlan;
    // only the office's own signature is missing
    $unsigned = $blocked && $appointment?->consented_at && !$appointment->issuer_signature && !Appointment::past($appointment->lastDay());
    $oneStep = $unsigned && !$flow->keptProblem($seller);
    // the figures of this very letter are in the accounts already
    $running = $approved && $appointment?->consented_at && $plan?->letter_code === $appointment->fingerprint();
@endphp
@if ($unsigned && !$oneStep)
    <div class="d-flex flex-wrap align-items-center gap-3"><span>{{ $blocked }}</span>
        <a class="{{ $key ?? 'btn btn-success fw-bold' }}" href="{{ route('admin.registrations.appointment', $seller) }}#ap-issue">স্বাক্ষর দিন</a></div>
@elseif ($blocked && !$oneStep)
    <p class="mb-0">{{ $approved ? 'এই সেলার আগের অনুমোদনে কাজ করছেন। ' : '' }}<strong>{{ $approved ? 'নতুন পত্রের অঙ্ক চালু করার আগে:' : 'নিয়োগ দেওয়ার আগে:' }}</strong> {{ $blocked }}</p>
@elseif ($running)
    <p class="mb-0">নিয়োগ চূড়ান্ত। পত্রের সম্মানী ও কমিশন হিসাবে চালু আছে।</p>
@else
    <form method="POST" action="{{ route('admin.registrations.appoint', $seller) }}" class="row g-3 align-items-end"
          data-confirm="{{ ($oneStep ? 'পত্রে কর্তৃপক্ষের রাখা স্বাক্ষর বসবে। ' : '') . ($approved ? 'পত্রের সম্মানী ও কমিশন হিসাবে চালু হবে। চালু করবেন?' : 'নিয়োগ দেবেন? পত্রের সম্মানী হিসাবে বসবে এবং সেলার ড্যাশবোর্ড চালু হবে।') }}">
        @csrf
        @if ($oneStep)<input type="hidden" name="sign" value="kept"><input type="hidden" name="version" value="{{ $appointment->version() }}">@endif
        <div class="col-12"><strong>স্বাক্ষরিত পত্র অনুযায়ী:</strong> {{ Appointment::paySentence($terms) }}
            <div class="small">মেয়াদ {{ Appointment::date($terms['start_date']) }} থেকে {{ Bn::date($appointment->lastDay()) }}</div></div>
        @if ($earlier)
            {{-- the earlier letters gave these only in words, or not at all --}}
            <div class="col-6 col-md-3"><label class="form-label small" for="ap_monthly_target">মাসিক টার্গেট (৳)</label>
                <input type="number" step="0.01" min="0" class="form-control" id="ap_monthly_target" name="monthly_target" value="{{ old('monthly_target', $plan?->monthly_target) }}"></div>
            <div class="col-6 col-md-3"><label class="form-label small" for="ap_target_bonus">টার্গেট বোনাস (৳)</label>
                <input type="number" step="0.01" min="0" class="form-control" id="ap_target_bonus" name="target_bonus" value="{{ old('target_bonus', $plan?->target_bonus) }}"></div>
            <div class="col-md-3"><label class="form-label small" for="ap_base">কমিশন কিসের ওপর</label>
                <select class="form-select" id="ap_base" name="commission_base">@foreach (\App\Models\SellerPayPlan::BASES as $value => $label)<option value="{{ $value }}" @selected(old('commission_base', $plan?->commission_base ?? 'sales') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small" for="ap_rule">টার্গেটের নিয়ম</label>
                <select class="form-select" id="ap_rule" name="target_rule">@foreach (\App\Models\SellerPayPlan::TARGET_RULES as $value => $label)<option value="{{ $value }}" @selected(old('target_rule', $plan?->target_rule ?? (filled($terms['target'] ?? null) ? 'required' : 'bonus')) === $value)>{{ $label }}</option>@endforeach</select></div>
        @endif
        @if (!$approved && $left)
            <div class="col-12"><label><input type="checkbox" class="form-check-input" name="papers_later" value="1" @checked(old('papers_later'))> প্রার্থী এখনও জমা দেননি: <strong>{{ implode(', ', $left) }}</strong>। কাগজ পরে নেব।</label></div>
        @endif
        <div class="col-12"><button class="{{ $key ?? 'btn btn-success fw-bold' }}">{{ ($oneStep ? 'স্বাক্ষর বসিয়ে ' : '') . ($approved ? 'পত্রের বেতন চালু করুন' : 'নিয়োগ দিন') }}</button>
            @if ($oneStep)<span class="small ms-2">{{ $terms['signatory'] }}-এর রাখা স্বাক্ষর বসবে</span>@endif</div>
    </form>
@endif
