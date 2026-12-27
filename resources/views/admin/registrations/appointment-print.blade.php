@php
    use App\Support\Appointment;
    use App\Support\Bn;
    use App\Support\SiteSetting;

    $orgAddress = SiteSetting::get('contact_address');
    $orgPhone = SiteSetting::get('contact_phone');
    $orgEmail = SiteSetting::get('contact_email');
    // This page's CSP only allows images from this site: use the logo's own path, and only if the file is here.
    $logoPath = parse_url((string) SiteSetting::logoUrl(), PHP_URL_PATH);
    $logoUrl = $logoPath && is_file(public_path(ltrim(rawurldecode($logoPath), '/'))) ? url($logoPath) : null;
    $year = Bn::digits($data['year']);
    $signed = $letter?->consented_at ? $letter->signature : null;
    $qr = $letter?->consented_at && $letter->verify_token
        ? \App\Services\BarcodeService::generateQrCodeDataUri(route('appointment.verify', $letter->verify_token), 160) : null;
@endphp
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>নিয়োগপত্র — {{ $data['name'] }}</title>
    <link rel="stylesheet" href="{{ url('css/registration-print.css') }}?v={{ @filemtime(public_path('css/registration-print.css')) ?: 1 }}">
    <script src="{{ url('js/registration-print.js') }}?v={{ @filemtime(public_path('js/registration-print.js')) ?: 1 }}" defer></script>
</head>
<body data-mode="document">
    <nav class="toolbar" aria-label="প্রিন্ট নিয়ন্ত্রণ">
        @if ($own)
            <a href="{{ route('my-account') }}">আমার অ্যাকাউন্ট</a>
        @elseif (empty($preview))
            <a href="{{ route('admin.registrations.appointment', $user) }}">তথ্য সম্পাদনা</a>
        @endif
        @if (empty($preview))<button type="button" id="print-copy">নিয়োগপত্র প্রিন্ট</button>@endif
    </nav>

    @if (!empty($preview))
        <p class="consent" role="status">পূর্বরূপ — এখনও সংরক্ষণ হয়নি। দেখা শেষে এই ট্যাব বন্ধ করে ফর্মে ফিরে যান।</p>
    @endif

    @if ($letter?->consented_at)
        <p class="consent consent--done">প্রার্থী অনলাইনে সম্মতি জানিয়েছেন: {{ Bn::date($letter->consented_at, true) }}।
            @if ($own && $user->reg_status !== 'approved') অ্যাডমিন নিয়োগ অনুমোদন দিলে সেলার ড্যাশবোর্ড চালু হবে। @endif</p>
    @endif

    <main class="letter">
        <header class="letter-head">
            @if ($logoUrl)<img class="form-logo" src="{{ $logoUrl }}" alt="">@endif
            <div>
                <div class="form-org-name">{{ $data['publisher'] }}</div>
                @if ($orgAddress)<div class="form-org-line">{{ $orgAddress }}</div>@endif
                @if ($orgPhone || $orgEmail)<div class="form-org-line">{{ collect([$orgPhone ? 'ফোন: ' . $orgPhone : null, $orgEmail ? 'ইমেইল: ' . $orgEmail : null])->filter()->implode(' · ') }}</div>@endif
            </div>
        </header>

        <div class="letter-ref">
            <span>স্মারক: নিয়োগ-{{ $year }}-{{ Bn::digits(str_pad((string) $user->id, 5, '0', STR_PAD_LEFT)) }}</span>
            <span>তারিখ: {{ Appointment::date($data['letter_date']) }}</span>
        </div>

        <div class="letter-to">
            প্রতি,<br>
            <strong>{{ $data['name'] }}</strong><br>
            @if ($data['guardian'])পিতা/মাতা: {{ $data['guardian'] }}<br>@endif
            @if ($data['address'])ঠিকানা: {{ $data['address'] }}<br>@endif
            @if ($data['phone'])মোবাইল: {{ Bn::digits($data['phone']) }}@endif
        </div>

        <p class="letter-subject">বিষয়: অমর একুশে বইমেলা {{ $year }}-এর জন্য অস্থায়ী বিক্রয় প্রতিনিধি হিসেবে নিয়োগপত্র।</p>

        <p>{{ $data['salutation'] ?: 'প্রিয় প্রার্থী' }},</p>
        <p>আপনাকে আনন্দের সাথে জানানো যাচ্ছে যে, {{ $data['publisher'] }}-এর স্টলে আগামী অমর একুশে বইমেলা {{ $year }} উপলক্ষে আপনাকে বিক্রয় প্রতিনিধি হিসেবে অস্থায়ী ভিত্তিতে নিয়োগ প্রদান করা হলো। আপনার নিয়োগ নিম্নলিখিত শর্তাবলি সাপেক্ষে কার্যকর হবে:</p>

        <ol class="letter-points">
            @foreach (Appointment::lines($data['clauses'], $data) as [$head, $body])
                <li>@if ($head)<strong>{{ $head }}:</strong> @endif{{ $body }}</li>
            @endforeach
        </ol>

        <p>উপরোক্ত শর্তাবলিতে আপনি সম্মত থাকলে নিচে স্বাক্ষর করে নিয়োগপত্রের একটি কপি অফিসে জমা দেওয়ার জন্য অনুরোধ করা হলো।</p>

        <div class="letter-authority">
            বিনীত,
            <div class="letter-seal">স্বাক্ষর ও সিল</div>
            @if ($data['signatory'])<strong>{{ $data['signatory'] }}</strong><br>@endif
            @if ($data['signatory_title']){{ $data['signatory_title'] }}<br>@endif
            {{ $data['publisher'] }}
        </div>

        <section class="letter-accept">
            <p>আমি উপরোক্ত সকল শর্তাবলি এবং সংযুক্ত দায়িত্ব ও শর্তাবলি পড়ে ও বুঝে সম্মত হয়ে স্বাক্ষর করলাম।</p>
            <div class="form-signs">
                <div>@if ($signed)<img class="signature" src="{{ $signed }}" alt="প্রার্থীর স্বাক্ষর">@endif<span></span>প্রার্থীর স্বাক্ষর</div>
                <div>@if ($signed){{ Bn::date($letter->consented_at, true) }}@endif<span></span>তারিখ</div>
                @if ($qr)<figure class="verify-qr"><img src="{{ $qr }}" alt="সম্মতি যাচাইয়ের কিউআর কোড"><figcaption>স্ক্যান করে যাচাই</figcaption></figure>@endif
            </div>
            <p class="letter-enclosure">সংযুক্তি: জাতীয় পরিচয়পত্রের ফটোকপি ও ১ কপি পাসপোর্ট সাইজের ছবি।</p>
        </section>

        <section class="letter-annex">
            <h2>সংযুক্তি: বিক্রয় প্রতিনিধির দায়িত্ব ও শর্তাবলি — {{ $data['name'] }}</h2>
            @foreach (['duties' => '১. দায়িত্বসমূহ', 'terms' => '২. প্রধান শর্তাবলি'] as $key => $title)
                <h3>{{ $title }}</h3>
                <ul>
                    @foreach (Appointment::lines($data[$key], $data) as [$head, $body])
                        <li>@if ($head)<strong>{{ $head }}:</strong> @endif{{ $body }}</li>
                    @endforeach
                </ul>
            @endforeach
            <div class="form-signs"><div>@if ($signed)<img class="signature" src="{{ $signed }}" alt="প্রার্থীর স্বাক্ষর">@endif<span></span>প্রার্থীর স্বাক্ষর</div><div><span></span>কর্তৃপক্ষের স্বাক্ষর</div></div>
        </section>
    </main>

    @if ($own && !$letter->consented_at && Appointment::missing($data))
        <p class="consent" role="status">নিয়োগপত্রটি এখনও সম্পূর্ণ হয়নি। অ্যাডমিন পূরণ করলে এখানেই স্বাক্ষর করতে পারবেন।</p>
    @elseif ($own && !$letter->consented_at)
        <form class="consent" method="POST" action="{{ route('appointment.accept') }}">
            @csrf
            <input type="hidden" name="version" value="{{ $letter->version() }}">
            @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
            <p class="sign-label">নিচের ঘরে আঙুল বা মাউস দিয়ে আপনার স্বাক্ষর দিন:</p>
            <canvas id="sign-pad" width="600" height="200" aria-label="স্বাক্ষরের ঘর"></canvas>
            <input type="hidden" name="signature" id="sign-value">
            <p><button type="button" id="sign-clear">মুছে আবার দিন</button></p>
            <p role="alert" id="sign-missing" hidden>আগে ঘরের ভেতরে স্বাক্ষর দিন।</p>
            <label><input type="checkbox" name="agree" value="1" required> আমি নিয়োগপত্র, দায়িত্ব ও সকল শর্ত পড়ে ও বুঝে সম্মতি জানাচ্ছি।</label>
            <button type="submit">সম্মতি জানাই</button>
        </form>
        <script src="{{ url('js/appointment-sign.js') }}?v={{ @filemtime(public_path('js/appointment-sign.js')) ?: 1 }}" defer></script>
    @endif
</body>
</html>
