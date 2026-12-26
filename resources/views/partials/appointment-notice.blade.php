{{-- Shown to a representative who has a letter to read and has not accepted it yet --}}
@auth
    @php
        $appointment = \App\Support\Appointment::appliesTo(auth()->user())
            ? \App\Models\AppointmentLetter::where('user_id', auth()->id())->first() : null;
        $appointment = $appointment?->visibleTo(auth()->user()) ? $appointment : null;
    @endphp
    @if ($appointment && !$appointment->consented_at)
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 m-3">
            <strong>আপনার নিয়োগপত্র প্রস্তুত। পড়ে ডিজিটাল স্বাক্ষর দিন।</strong>
            <a class="btn btn-sm btn-primary rounded-pill px-3" href="{{ route('appointment.mine') }}">নিয়োগপত্র দেখুন</a>
        </div>
    @elseif ($appointment)
        <p class="m-3"><a href="{{ route('appointment.mine') }}">আমার নিয়োগপত্র দেখুন</a></p>
    @endif
@endauth
