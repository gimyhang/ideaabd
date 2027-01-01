{{-- Shown to a representative who has a letter to read and has not accepted it yet --}}
@auth
    @php
        $appointment = \App\Support\Appointment::appliesTo(auth()->user())
            ? \App\Models\AppointmentLetter::where('user_id', auth()->id())->first() : null;
        $signedBefore = $appointment && !$appointment->consented_at && auth()->user()->reg_status === 'approved' ? $appointment->inForce() : null;
        $appointment = $appointment && ($signedBefore || $appointment->visibleTo(auth()->user())) ? $appointment : null;
    @endphp
    @if ($appointment && !$appointment->consented_at && $appointment->released_at)
        <div data-keep class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 m-3">
            <strong>{{ $signedBefore ? 'আপনার নিয়োগপত্র বদলেছে। নতুন পত্র পড়ে আবার স্বাক্ষর দিন; ততদিন আগেরটি কার্যকর।' : 'আপনার নিয়োগপত্র প্রস্তুত। পড়ে ডিজিটাল স্বাক্ষর দিন।' }}</strong>
            <a class="btn btn-sm btn-primary rounded-pill px-3" href="{{ route('appointment.mine') }}">নিয়োগপত্র দেখুন</a>
        </div>
    @elseif ($appointment && !($inBanner ?? false))
        <div class="my-3 mx-auto px-3 text-end" style="max-width: 1080px"><a class="btn btn-sm btn-outline-primary rounded-pill px-3" href="{{ route('appointment.mine') }}">আমার নিয়োগপত্র দেখুন</a></div>
    @endif
@endauth
