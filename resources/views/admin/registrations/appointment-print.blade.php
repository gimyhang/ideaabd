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
        <a href="{{ route('admin.registrations.appointment', $user) }}">তথ্য সম্পাদনা</a>
        <button type="button" id="print-copy">নিয়োগপত্র প্রিন্ট</button>
    </nav>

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

        <p>{{ $data['salutation'] }},</p>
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
            <div class="form-signs"><div><span></span>প্রার্থীর স্বাক্ষর</div><div><span></span>তারিখ</div></div>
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
            <div class="form-signs"><div><span></span>প্রার্থীর স্বাক্ষর</div><div><span></span>কর্তৃপক্ষের স্বাক্ষর</div></div>
        </section>
    </main>
</body>
</html>
