{{-- Administrator only: where the letter of this representative stands, then "Appoint" with the pay that was signed --}}
@php $appointment = \App\Models\AppointmentLetter::where('user_id', $seller->id)->first(); @endphp
<section class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 fw-bold mb-3">নিয়োগ — {{ $seller->name }}</h2>
        <p class="mb-3">
            @if (!$appointment)
                <span class="badge bg-secondary">নিয়োগপত্র তৈরি হয়নি</span>
            @elseif ($appointment->consented_at)
                <span class="badge bg-success">প্রার্থী স্বাক্ষর করেছেন · {{ \App\Support\Bn::date($appointment->consented_at, true) }}</span>
                @if (\App\Support\Appointment::past($appointment->lastDay()))<span class="badge bg-danger">মেয়াদ শেষ</span>@endif
            @else
                <span class="badge bg-warning text-dark">{{ $appointment->released_at ? 'প্রার্থীর স্বাক্ষরের অপেক্ষায়' : 'প্রার্থীকে এখনও পাঠানো হয়নি' }}</span>
            @endif
            @if ($appointment?->request_at)<span class="badge bg-danger">প্রার্থীর প্রশ্ন আছে</span>@endif
            <a class="ms-2" href="{{ route('admin.registrations.appointment', $seller) }}">নিয়োগপত্র {{ $appointment ? 'দেখুন / সম্পাদনা' : 'তৈরি করুন' }}</a>
        </p>
        @include('seller.partials.appoint-form')
        @if ($seller->reg_status === 'approved' && \App\Support\FairStall::ready())
            @php $at = \App\Support\FairStall::posting($seller->id); $soon = $at ? null : \App\Support\FairStall::next($seller->id); @endphp
            <p class="mb-0 mt-3">বইমেলার কাউন্টার: @if ($at)<strong>{{ $at->stall?->name }}</strong>, আজ খোলা @elseif ($soon)<strong>{{ $soon->stall?->name }}</strong>, {{ \App\Support\Bn::date($soon->from_on) }} থেকে খুলবে @else<strong>স্টলে বসানো নেই</strong>@endif
                · <a href="{{ ($at ?? $soon) ? route('admin.pos.stalls.show', ($at ?? $soon)->location_id) : route('admin.pos.stalls.index') }}">স্টল দেখুন</a></p>
        @endif
        @if ($seller->reg_status === 'approved')
            <p class="mb-0 mt-3"><a href="{{ route('admin.registrations.pay', $seller) }}">বেতন, কমিশন ও বিক্রয় টার্গেটের হিসাব</a></p>
        @endif
        @if ($errors->any())<div class="alert alert-danger mt-3 mb-0">{{ $errors->first() }}</div>@endif
    </div>
</section>
