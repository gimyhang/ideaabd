@php
    use App\Support\Appointment;
    use App\Support\Bn;

    $data = $letter->data;
@endphp
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>নিয়োগপত্র যাচাই</title>
    <link rel="stylesheet" href="{{ url('css/registration-print.css') }}?v={{ @filemtime(public_path('css/registration-print.css')) ?: 1 }}">
</head>
<body>
    <div class="consent verify">
        <h1>নিয়োগপত্র যাচাই</h1>
        @if (!$shown)
            <p>প্রার্থীর সাইটে দেওয়া মোবাইল নম্বরটি লিখুন।</p>
            <form method="POST" action="{{ route('appointment.verify', $token) }}">
                @csrf
                @if ($error)<p role="alert">{{ $error }}</p>@endif
                <label for="phone">মোবাইল নম্বর</label>
                <input type="tel" id="phone" name="phone" autocomplete="tel" required>
                <button type="submit">দেখুন</button>
            </form>
        @elseif (!$letter->consented_at)
            <p role="alert">এই পত্রে বর্তমানে কোনো বৈধ সম্মতি নেই। পত্র সংশোধন হলে আবার স্বাক্ষর লাগে।</p>
        @else
            <p class="verify-ok">প্রার্থী সম্মতি দিয়ে স্বাক্ষর করেছেন</p>
            <dl>
                <dt>নাম</dt><dd>{{ $data['name'] }}</dd>
                <dt>প্রতিষ্ঠান</dt><dd>{{ $data['publisher'] }}</dd>
                <dt>পদ</dt><dd>বিক্রয় প্রতিনিধি, অমর একুশে বইমেলা {{ Bn::digits($data['year']) }}</dd>
                <dt>মেয়াদ</dt><dd>{{ Appointment::date($data['start_date']) }} থেকে {{ Appointment::date($data['end_date']) }}</dd>
                <dt>সম্মতির সময়</dt><dd>{{ Bn::date($letter->consented_at, true) }}</dd>
                <dt>নিয়োগের অবস্থা</dt><dd>{{ $user->reg_status === 'approved' ? 'নিয়োগ অনুমোদিত' : 'চূড়ান্ত অনুমোদনের অপেক্ষায়' }}</dd>
            </dl>
            <img class="signature signature--big" src="{{ $letter->signature }}" alt="প্রার্থীর স্বাক্ষর">
        @endif
    </div>
</body>
</html>
