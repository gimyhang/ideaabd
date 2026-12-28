@php
    use App\Support\Appointment;
    use App\Support\Bn;

    $replaced = !empty($replaced);
    if (!$replaced && $shown) {
        $data = $letter->data;
        // one plain answer first: is this letter good or not
        [$tone, $answer] = match (true) {
            !$letter->consented_at             => ['bad', 'এই পত্রে বর্তমানে কোনো বৈধ সম্মতি নেই। পত্র সংশোধন হলে আবার স্বাক্ষর লাগে।'],
            $user->reg_status === 'rejected'   => ['bad', 'এই নিয়োগ বাতিল করা হয়েছে'],
            $user->reg_status !== 'approved'   => ['wait', 'প্রার্থী সম্মতি দিয়ে স্বাক্ষর করেছেন, চূড়ান্ত অনুমোদন বাকি'],
            !$user->is_active                  => ['bad', 'এই প্রতিনিধির অ্যাকাউন্ট এখন বন্ধ আছে'],
            Appointment::expired($data)        => ['wait', 'পত্রটি সঠিক, তবে নিয়োগের মেয়াদ শেষ হয়েছে'],
            default                            => ['good', 'পত্রটি সঠিক, নিয়োগ অনুমোদিত'],
        };
    }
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
<body class="letter-page">
    <main class="consent verify">
        <p class="verify-org">{{ \App\Support\SiteSetting::name() }}</p>
        <h1>নিয়োগপত্র যাচাই</h1>
        @if ($replaced)
            <p class="verify-answer is-bad" role="alert">এই কাগজটি পুরোনো</p>
            <p>পত্রটি পরে সংশোধন হয়েছে, তাই এই কপি আর কার্যকর নয়। প্রার্থীর কাছে নতুন কপি চান।</p>
        @elseif (!$shown)
            <p>পত্রটি আসল কি না দেখতে প্রার্থীর মোবাইল নম্বর লিখুন।</p>
            <form method="POST" action="{{ route('appointment.verify', $token) }}">
                @csrf
                @if ($error)<p class="sign-error" role="alert" id="phone-error">{{ $error }}</p>@endif
                <label for="phone">মোবাইল নম্বর</label>
                <input type="tel" id="phone" name="phone" inputmode="tel" autocomplete="off" placeholder="01XXXXXXXXX" required autofocus @if ($error) aria-describedby="phone-error" aria-invalid="true" @endif>
                <button type="submit" class="key-go">যাচাই করুন</button>
            </form>
        @else
            <p class="verify-answer is-{{ $tone }}" role="status">{{ $answer }}</p>
            @if ($letter->consented_at)
                <dl>
                    <div><dt>নাম</dt><dd>{{ $data['name'] }}</dd></div>
                    <div><dt>পদ</dt><dd>বিক্রয় প্রতিনিধি, অমর একুশে বইমেলা {{ Bn::digits($data['year']) }}</dd></div>
                    <div><dt>প্রতিষ্ঠান</dt><dd>{{ $data['publisher'] }}</dd></div>
                    <div><dt>মেয়াদ</dt><dd>{{ Appointment::date($data['start_date']) }} থেকে {{ Appointment::date($data['end_date']) }}</dd></div>
                    <div><dt>স্মারক</dt><dd>{{ Appointment::reference($user, $data, $letter->revision) }}</dd></div>
                    <div><dt>সম্মতির সময়</dt><dd>{{ Bn::date($letter->consented_at, true) }}</dd></div>
                    @if ($letter->issued_at)<div><dt>কর্তৃপক্ষের স্বাক্ষর</dt><dd>{{ $data['signatory'] }}, {{ $data['signatory_title'] }}</dd></div>@endif
                    <div class="is-wide"><dt>নথি কোড — কাগজের নিচে লেখা কোডের সঙ্গে মিলিয়ে দেখুন</dt><dd class="verify-code">{{ $letter->fingerprint() }}</dd></div>
                </dl>
                <img class="signature signature--big" src="{{ $letter->signature }}" alt="প্রার্থীর স্বাক্ষর">
            @endif
        @endif
    </main>
</body>
</html>
