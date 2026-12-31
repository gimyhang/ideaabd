@php
    use App\Support\Appointment;
    use App\Support\Bn;

    $preview = !empty($preview);
    $old = !empty($old);
    $inForce = !empty($inForce);        // the owner's signed text, shown while a new one is being written
    $form = Appointment::form($data);
    $consented = (bool) $letter?->consented_at;
    // a letter signed on the earlier form, or under an earlier address, keeps what was read then
    $digital = !$consented || $form >= 2;
    $fair = Appointment::isFair($data);
    $head = ($consented ? array_intersect_key($data, array_flip(Appointment::OWN_NOTES)) : []) + Appointment::letterhead();
    [$orgAddress, $orgPhone, $orgEmail] = [$head['org_address'], $head['org_phone'], $head['org_email']];
    $ready = \App\Models\AppointmentLetter::ready();
    $reference = Appointment::reference($user, $data, $revision ?? $letter?->revision);
    $issuer = $letter?->issuer_signature;
    $missing = Appointment::missing($data);
    $expired = Appointment::expired($data);
    $canSign = $own && !$consented && !$missing && !$expired;
    // a signed letter keeps the line about the papers and the logo as they were at the signing
    $papersSent = $consented && isset($data['papers']) ? $data['papers'] === '1' : !app(\App\Services\AppointmentFlow::class)->papersLeft($user);
    $logoUrl = $consented && isset($data['org_logo']) ? Appointment::keptLogo((string) $data['org_logo']) : Appointment::logo();
    $lastDay = $letter?->lastDay();
    $year = Bn::digits($data['year']);
    $signed = $letter?->consented_at ? $letter->signature : null;
    // an old signed paper has its own QR: it leads to what that paper is worth now
    $qr = $consented && $letter->verify_token
        ? \App\Services\BarcodeService::generateQrCodeDataUri(route('appointment.verify', $letter->verify_token), 160) : null;
@endphp
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>নিয়োগপত্র-{{ Bn::digits($data['year']) }}-{{ $data['name'] }}</title>
    <link rel="stylesheet" href="{{ url('css/registration-print.css') }}?v={{ @filemtime(public_path('css/registration-print.css')) ?: 1 }}">
    <script src="{{ url('js/registration-print.js') }}?v={{ @filemtime(public_path('js/registration-print.js')) ?: 1 }}" defer></script>
</head>
<body data-mode="document" class="letter-page">
    @unless ($preview)
        <nav class="toolbar" aria-label="প্রিন্ট নিয়ন্ত্রণ">
            @if ($own)
                <a href="{{ route('my-account') }}">আমার অ্যাকাউন্ট</a>
                @if ($canSign)<a class="key-go" href="#sign">স্বাক্ষর করুন</a>@endif
            @else
                <a href="{{ route('admin.registrations.appointment', $user) }}">তথ্য সম্পাদনা</a>
            @endif
            <button type="button" id="print-copy">প্রিন্ট / PDF সেভ</button>
        </nav>
    @endunless

    @if ($preview)
        <p class="consent" role="status">পূর্বরূপ — এখনও সংরক্ষণ হয়নি।</p>
    @elseif ($old)
        <p class="consent consent--old" role="status">পুরোনো সংস্করণ — {{ Bn::date($letter->created_at, true) }} তারিখে বদলানো হয়েছে। এটি এখন কার্যকর নয়।</p>
    @endif

    @if ($inForce)
        <p class="consent consent--done" role="status">এটি আপনার স্বাক্ষর করা কার্যকর পত্র। নতুন পত্র তৈরি হচ্ছে; প্রস্তুত হলে এখানেই দেখতে পাবেন।</p>
    @elseif ($own && !$consented && $user->reg_status === 'approved' && $letter->inForce())
        <p class="consent" role="status">আপনার পত্রের লেখা বদলেছে। নতুন পত্রে স্বাক্ষর না দেওয়া পর্যন্ত আগের স্বাক্ষরিত পত্রই কার্যকর।</p>
    @endif

    @if ($own && !$old && !$inForce)
        @php $stage = $user->reg_status === 'approved' && $consented ? 4 : ($consented ? 3 : 2); @endphp
        <ol class="letter-steps" aria-label="নিয়োগের ধাপ">
            @foreach (Appointment::OWN_STEPS as $i => $step)
                <li class="{{ $i + 1 < $stage || $stage === 4 ? 'is-done' : ($i + 1 === $stage ? 'is-now' : '') }}" @if ($i + 1 === $stage) aria-current="step" @endif>
                    <b>{{ Bn::digits($i + 1) }}</b> {{ $step }}</li>
            @endforeach
        </ol>
    @endif

    @if ($consented && !$old && !$inForce)
        <p class="consent consent--done">{{ $own ? 'আপনি' : 'প্রার্থী' }} অনলাইনে স্বাক্ষর করেছেন: {{ Bn::date($letter->consented_at, true) }}।
            @if ($own && $user->reg_status !== 'approved') অ্যাডমিন নিয়োগ অনুমোদন দিলে সেলার ড্যাশবোর্ড চালু হবে। @endif</p>
    @endif
    <main class="letter{{ !$consented && ($missing || !$letter) ? ' is-draft' : '' }}">
        <header class="letter-head">
            @if ($logoUrl)<img class="form-logo" src="{{ $logoUrl }}" alt="">@endif
            <div>
                <div class="form-org-name">{{ $data['publisher'] }}</div>
                @if ($orgAddress)<div class="form-org-line">{{ $orgAddress }}</div>@endif
                @if ($orgPhone || $orgEmail)<div class="form-org-line">{{ collect([$orgPhone ? 'ফোন: ' . $orgPhone : null, $orgEmail ? 'ইমেইল: ' . $orgEmail : null])->filter()->implode(' · ') }}</div>@endif
            </div>
        </header>

        <div class="letter-ref">
            <span>স্মারক: {{ $reference }}</span>
            <span>তারিখ: {{ Appointment::date($data['letter_date']) }}</span>
        </div>

        <div class="letter-to">
            প্রতি,<br>
            <strong>{{ $data['name'] }}</strong><br>
            @if ($form < 3)
                @if ($data['guardian'] ?? null)পিতা/মাতা: {{ $data['guardian'] }}<br>@endif
            @else
                @if ($data['father'])পিতা: {{ $data['father'] }}<br>@endif
                @if ($data['mother'])মাতা: {{ $data['mother'] }}<br>@endif
            @endif
            @if ($data['address'])ঠিকানা: {{ $data['address'] }}<br>@endif
            @if ($data['phone'])মোবাইল: {{ Bn::digits($data['phone']) }}@endif
        </div>

        <p class="letter-subject">বিষয়: @if ($form < 3)অমর একুশে বইমেলা {{ $year }}-এর জন্য অস্থায়ী@elseif ($fair){{ Appointment::eventName($data) }}-এর জন্য অস্থায়ী@else{{ 'নির্দিষ্ট মেয়াদের জন্য' }}@endif বিক্রয় প্রতিনিধি হিসেবে নিয়োগপত্র।</p>

        <p>{{ $data['salutation'] ?: 'প্রিয় প্রার্থী' }},</p>
        @if ($form >= 3)
        <p>আপনাকে আনন্দের সাথে জানানো যাচ্ছে যে, @if ($fair){{ $data['publisher'] }}-এর স্টলে {{ Appointment::eventName($data) }} উপলক্ষে আপনাকে বিক্রয় প্রতিনিধি হিসেবে অস্থায়ী ভিত্তিতে@else{{ $data['publisher'] }}-এর বিক্রয় প্রতিনিধি হিসেবে আপনাকে নির্দিষ্ট মেয়াদের জন্য@endif নিয়োগ প্রদান করা হলো। আপনার নিয়োগ নিম্নলিখিত শর্তাবলি সাপেক্ষে কার্যকর হবে:</p>
        @else
        <p>আপনাকে আনন্দের সাথে জানানো যাচ্ছে যে, {{ $data['publisher'] }}-এর স্টলে আগামী অমর একুশে বইমেলা {{ $year }} উপলক্ষে আপনাকে বিক্রয় প্রতিনিধি হিসেবে অস্থায়ী ভিত্তিতে নিয়োগ প্রদান করা হলো। আপনার নিয়োগ নিম্নলিখিত শর্তাবলি সাপেক্ষে কার্যকর হবে:</p>
        @endif

        <ol class="letter-points">
            @foreach (Appointment::lines($data['clauses'], $data) as [$head, $body])
                <li>@if ($head)<strong>{{ $head }}:</strong> @endif{{ $body }}</li>
            @endforeach
        </ol>

        @if ($consented && $form >= 3)
            <p>উপরোক্ত শর্তাবলিতে সম্মত হয়ে প্রার্থী নিচে ডিজিটাল স্বাক্ষর দিয়েছেন। এটি ডিজিটাল নিয়োগপত্র; আলাদা কাগজের কপি জমা দিতে হবে না।</p>
        @elseif ($digital)
            <p>উপরোক্ত শর্তাবলিতে আপনি সম্মত থাকলে নিচে ডিজিটাল স্বাক্ষর দেওয়ার জন্য অনুরোধ করা হলো। এটি ডিজিটাল নিয়োগপত্র; আলাদা কাগজের কপি জমা দিতে হবে না।</p>
        @else
            <p>উপরোক্ত শর্তাবলিতে আপনি সম্মত থাকলে নিচে স্বাক্ষর করে নিয়োগপত্রের একটি কপি অফিসে জমা দেওয়ার জন্য অনুরোধ করা হলো।</p>
        @endif

        <div class="letter-authority">
            বিনীত,
            @if ($issuer)<img class="signature signature--issuer" src="{{ $issuer }}" alt="কর্তৃপক্ষের স্বাক্ষর">@endif
            <div class="letter-seal{{ $issuer ? ' has-signature' : '' }}">{{ $issuer ? 'ডিজিটাল স্বাক্ষর · ' . Bn::date($letter->issued_at) : ($form >= 3 ? 'ডিজিটাল স্বাক্ষর বাকি' : 'স্বাক্ষর ও সিল') }}</div>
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
            @if (!$digital)
                <p class="letter-enclosure">সংযুক্তি: জাতীয় পরিচয়পত্রের ফটোকপি ও ১ কপি পাসপোর্ট সাইজের ছবি।</p>
            @elseif (!$papersSent)
                <p class="letter-enclosure">জাতীয় পরিচয়পত্র ও পাসপোর্ট সাইজের ছবি নিজের অ্যাকাউন্ট থেকে অনলাইনে জমা দিন।</p>
            @endif
        </section>

        <section class="letter-annex">
            <h2>সংযুক্তি: বিক্রয় প্রতিনিধির দায়িত্ব ও শর্তাবলি — {{ $data['name'] }}</h2>
            @foreach (['duties' => '১. দায়িত্বসমূহ', 'terms' => $form >= 3 ? '২. ' . Appointment::WORDING['terms'] : '২. প্রধান শর্তাবলি'] as $key => $title)
                <h3>{{ $title }}</h3>
                <ul>
                    @foreach (Appointment::lines($data[$key], $data) as [$head, $body])
                        <li>@if ($head)<strong>{{ $head }}:</strong> @endif{{ $body }}</li>
                    @endforeach
                </ul>
            @endforeach
            <div class="form-signs"><div>@if ($signed)<img class="signature" src="{{ $signed }}" alt="প্রার্থীর স্বাক্ষর">@endif<span></span>প্রার্থীর স্বাক্ষর</div><div>@if ($issuer)<img class="signature" src="{{ $issuer }}" alt="কর্তৃপক্ষের স্বাক্ষর">@endif<span></span>কর্তৃপক্ষের স্বাক্ষর</div></div>
        </section>
        @if ($letter?->extended_to)
            <p class="letter-extended"><strong>মেয়াদ বৃদ্ধি:</strong> কর্তৃপক্ষের সিদ্ধান্তে এই নিয়োগের মেয়াদ {{ Bn::date($letter->extended_to) }} পর্যন্ত বাড়ানো হয়েছে।@if ((float) $letter->extended_pay > 0) বাড়তি দিনগুলোর জন্য মোট {{ Bn::tk($letter->extended_pay) }} সম্মানী দেওয়া হবে।@endif</p>
        @endif
        @if ($letter)
            <footer class="letter-foot">স্মারক {{ $reference }} · নথি কোড <b>{{ $letter->fingerprint() }}</b>@if ($qr) · QR স্ক্যান করলে একই কোড দেখা যাবে@endif</footer>
        @endif
    </main>

    @if ($own && !$consented)
        @if (!$ready)
            <p class="consent" role="status">সাইটের হালনাগাদ চলছে। কিছুক্ষণ পরে এখানেই স্বাক্ষর করতে পারবেন।</p>
        @elseif ($missing)
            <p class="consent" role="status">নিয়োগপত্রটি এখনও সম্পূর্ণ হয়নি। অ্যাডমিন পূরণ করলে এখানেই স্বাক্ষর করতে পারবেন।</p>
        @elseif ($expired)
            <p class="consent consent--old" role="status">এই পত্রের মেয়াদ শেষ হয়ে গেছে, তাই আর স্বাক্ষর করা যাবে না। নতুন পত্রের জন্য অ্যাডমিনের সঙ্গে যোগাযোগ করুন।</p>
        @else
            <form class="consent sign-box" id="sign" method="POST" action="{{ route('appointment.accept') }}" data-names="{{ json_encode([$data['name'], $user->name], JSON_UNESCAPED_UNICODE) }}">
                @csrf
                <h2>আপনার ডিজিটাল স্বাক্ষর</h2>
                <input type="hidden" name="version" value="{{ $letter->version() }}">
                <input type="hidden" name="signature" id="sign-value">
                <input type="hidden" name="typed_name" id="sign-typed-name">
                @if ($errors->any())<p class="sign-error" role="alert">{{ $errors->first() }}</p>@endif
                <p class="sign-label" id="sign-help">ঘরের ভেতরে আঙুল, কলম বা মাউস দিয়ে স্বাক্ষর করুন:</p>
                <canvas id="sign-pad" width="1200" height="400" role="img" aria-label="স্বাক্ষরের ঘর" aria-describedby="sign-help"></canvas>
                <div class="sign-tools">
                    <button type="button" id="sign-undo" class="key-light" disabled>এক দাগ পেছনে</button>
                    <button type="button" id="sign-clear" class="key-light" disabled>মুছে আবার দিন</button>
                </div>
                <details class="sign-typed">
                    <summary>আঁকতে না পারলে নাম লিখে স্বাক্ষর করুন</summary>
                    <label for="sign-name">পত্রে যেমন আছে, পুরো নাম লিখুন: {{ $data['name'] }}</label>
                    <div class="sign-tools">
                        <input type="text" id="sign-name" maxlength="60" autocomplete="name">
                        <button type="button" id="sign-type" class="key-light">ঘরে বসান</button>
                    </div>
                </details>
                <p class="sign-error" role="alert" id="sign-missing" hidden>আগে ঘরের ভেতরে স্বাক্ষর দিন।</p>
                <label class="sign-agree"><input type="checkbox" name="agree" value="1" required> আমি নিয়োগপত্র, দায়িত্ব ও সকল শর্ত পড়ে ও বুঝে সম্মতি জানাচ্ছি।</label>
                <button type="submit" class="key-go">স্বাক্ষর দিয়ে সম্মতি জানাই</button>
                <p class="sign-note">স্বাক্ষরের সঙ্গে তারিখ, সময়, আইপি ঠিকানা ও ডিভাইসের নাম রাখা হবে।</p>
            </form>
            <script src="{{ url('js/appointment-sign.js') }}?v={{ @filemtime(public_path('js/appointment-sign.js')) ?: 1 }}" defer></script>
        @endif

        @if ($ready)
            <section class="consent" id="ask">
                @foreach (array_filter($letter->conversation(), fn ($t) => isset($t['reply_at'])) as $t)
                    <p class="ask-past">আপনি লিখেছিলেন ({{ Bn::date($t['at']) }}): {{ $t['note'] }}<br><strong>অ্যাডমিনের উত্তর:</strong> {{ ($t['reply'] ?? '') !== '' ? $t['reply'] : 'দেখা হয়েছে।' }}</p>
                @endforeach
                @if ($letter->request_at)
                    <p role="status"><strong>আপনার কথা অ্যাডমিনের কাছে গেছে</strong> ({{ Bn::date($letter->request_at, true) }}): {{ $letter->request_note }}</p>
                @endif
                <details @if ($errors->ask->any()) open @endif>
                    <summary>{{ $letter->request_at ? 'লেখাটি বদলাতে চান?' : 'কোনো ভুল আছে বা কিছু জানতে চান?' }}</summary>
                    <form method="POST" action="{{ route('appointment.ask') }}">
                        @csrf
                        <label for="note">কী বদলাতে হবে বা কী জানতে চান</label>
                        <textarea id="note" name="note" rows="4" minlength="5" maxlength="1000" required>{{ old('note', $letter->request_note) }}</textarea>
                        @if ($errors->ask->any())<p class="sign-error" role="alert">{{ $errors->ask->first() }}</p>@endif
                        <button type="submit" class="key-light">অ্যাডমিনকে পাঠান</button>
                    </form>
                </details>
            </section>
        @endif
    @endif
</body>
</html>
