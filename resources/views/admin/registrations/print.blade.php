@php
    use App\Support\Bn;
    use App\Support\RegistrationSheet;
    use App\Support\SiteSetting;

    $canManage = (bool) auth()->user()?->hasPermission('users.manage');
    $orgName = SiteSetting::name();

    if (!$document) {
        $reg = is_array($user->reg_data) ? $user->reg_data : [];
        $type = \App\Support\AccountRole::main($user);
        $typeLabel = RegistrationSheet::typeLabel($type);
        $sections = RegistrationSheet::sections($user, $reg, $canManage, true);
        // how a seller is paid is the administrator's business
        $payPlan = $type === 'seller' && auth()->user()?->isAdmin() ? $user->payPlan : null;
        $orgAddress = SiteSetting::get('contact_address');
        $orgPhone = SiteSetting::get('contact_phone');
        $orgEmail = SiteSetting::get('contact_email');

        // This page's CSP only allows images from this site: use the logo's own path, and only if the file is here.
        $logoPath = parse_url((string) SiteSetting::logoUrl(), PHP_URL_PATH);
        $logoUrl = $logoPath && is_file(public_path(ltrim(rawurldecode($logoPath), '/'))) ? url($logoPath) : null;

        $author = method_exists($user, 'getAuthorRecord') ? $user->getAuthorRecord() : null;
        $rawPhoto = $user->avatar ?: ($author?->avatar ?: ($reg['avatar'] ?? ($reg['logo'] ?? null)));
        $photoUrl = null;
        if (is_string($rawPhoto) && $rawPhoto !== '' && !preg_match('#^((https?:)?//|private:|data:)#i', $rawPhoto)) {
            $photoUrl = preg_match('#^/?storage/#', $rawPhoto) ? url(ltrim($rawPhoto, '/'))
                : (str_starts_with($rawPhoto, '/') ? url($rawPhoto) : url('storage/' . $rawPhoto));
        }

        $nidFile = is_string($reg['nid_file'] ?? null) && $reg['nid_file'] !== '' ? $reg['nid_file'] : null;
        $canSeeNid = $nidFile && $canManage;
        $nidIsPdf = $nidFile && str_ends_with(strtolower($nidFile), '.pdf');

        $letters = ['ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ', 'ছ', 'জ'];
        $status = $user->reg_status;
    }
@endphp
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $document ? 'এনআইডি প্রিভিউ' : 'নিবন্ধনের আবেদন ফরম' }} #{{ $user->id }}</title>
    <link rel="stylesheet" href="{{ url('css/registration-print.css') }}?v={{ @filemtime(public_path('css/registration-print.css')) ?: 1 }}">
    <script src="{{ url('js/registration-print.js') }}?v={{ @filemtime(public_path('js/registration-print.js')) ?: 1 }}" defer></script>
</head>
<body data-mode="{{ $document ? 'document' : 'application' }}">
    <nav class="toolbar" aria-label="প্রিন্ট নিয়ন্ত্রণ">
        <a href="{{ route('admin.registrations.show', $user) }}">আবেদনের বিস্তারিত</a>
        <button type="button" id="print-copy" @disabled($document)>{{ $document ? 'এনআইডি প্রিন্ট' : 'আবেদন ফরম প্রিন্ট' }}</button>
    </nav>

    @if ($document)
        <main>
            <header class="doc-head">
                <p>{{ $orgName }} · আবেদন #{{ Bn::digits($user->id) }}</p>
                <h1>পরিচয়পত্রের কপি</h1>
            </header>
            <h2>{{ $user->name }}</h2>
            <img id="identity-image" src="{{ route('admin.registrations.document', $user) }}" alt="আবেদনকারীর দাখিলকৃত পরিচয়পত্র">
            <p role="alert" id="image-error" hidden>নথি লোড হয়নি। আবার চেষ্টা করতে পৃষ্ঠাটি রিফ্রেশ করুন।</p>
            <footer>গোপনীয় · অভ্যন্তরীণ ব্যবহার · কর্মী #{{ auth()->id() }} · {{ now()->format('d-m-Y H:i T') }}</footer>
        </main>
    @else
        <main class="form-sheet">
            {{-- Letterhead with the photo box on the right --}}
            <header class="form-head">
                <div class="form-head-main">
                <div class="form-org">
                    @if ($logoUrl)<img class="form-logo" src="{{ $logoUrl }}" alt="">@endif
                    <div>
                        <div class="form-org-name">{{ $orgName }}</div>
                        @if ($orgAddress)<div class="form-org-line">{{ $orgAddress }}</div>@endif
                        @if ($orgPhone || $orgEmail)<div class="form-org-line">{{ collect([$orgPhone ? 'ফোন: ' . $orgPhone : null, $orgEmail ? 'ইমেইল: ' . $orgEmail : null])->filter()->implode(' · ') }}</div>@endif
                    </div>
                </div>
            <h1 class="form-title"><span>{{ $typeLabel }} নিবন্ধনের আবেদন ফরম</span></h1>

            <table class="form-ref">
                <tr>
                    <th>আবেদন নং</th><td>{{ Bn::digits(str_pad((string) $user->id, 5, '0', STR_PAD_LEFT)) }}</td>
                    <th>আবেদনের তারিখ</th><td>{{ $user->created_at ? Bn::digits($user->created_at->format('d-m-Y')) : '' }}</td>
                    <th>অবস্থা</th><td>{{ RegistrationSheet::statusLabel($status) }}</td>
                </tr>
            </table>
                </div>
                <div class="form-photo">
                    @if ($photoUrl)
                        <img src="{{ $photoUrl }}" alt="{{ $user->name }}-এর ছবি">
                    @else
                        <span>পাসপোর্ট সাইজ<br>ছবি</span>
                    @endif
                </div>
            </header>


            {{-- ক. Applicant: name and contact always come first --}}
            @php
                $first = array_filter(['আবেদনকারীর নাম' => $user->name, 'মোবাইল নম্বর' => $user->phone, 'ইমেইল' => $user->email], fn ($v) => filled($v))
                    + ($sections['ব্যক্তিগত তথ্য'] ?? []);
                $sections = ['ব্যক্তিগত তথ্য' => $first] + $sections;
                $n = 0;
            @endphp
            @foreach ($sections as $title => $rows)
                <table class="form-table">
                    <caption>{{ $letters[$loop->index] ?? Bn::digits($loop->iteration) }}. {{ $title }}</caption>
                    <colgroup><col class="c-no"><col class="c-label"><col class="c-value"><col class="c-no"><col class="c-label"><col class="c-value"></colgroup>
                    <tbody>
                        @php
                            // two short answers share a line so the whole form fits two A4 pages; long ones get a full line
                            $lines = [];
                            $half = null;
                            foreach ($rows as $label => $value) {
                                $cell = [Bn::digits(++$n), $label, $value];
                                if (mb_strlen((string) $value) > 34 || str_contains((string) $value, "\n") || str_contains($label, 'ঠিকানা')) {
                                    if ($half) { $lines[] = [$half]; $half = null; }
                                    $lines[] = [$cell];
                                } elseif ($half) {
                                    $lines[] = [$half, $cell];
                                    $half = null;
                                } else {
                                    $half = $cell;
                                }
                            }
                            if ($half) { $lines[] = [$half]; }
                        @endphp
                        @foreach ($lines as $line)
                            <tr>
                                @foreach ($line as [$no, $label, $value])
                                    <td class="no">{{ $no }}</td>
                                    <th scope="row">{{ $label }}</th>
                                    <td @if (count($line) === 1) colspan="4" @endif>{{ $value }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endforeach

            @if ($user->rejection_reason)
                <table class="form-table">
                    <caption>বাতিলের কারণ</caption>
                    <tbody><tr><td>{{ $user->rejection_reason }}</td></tr></tbody>
                </table>
            @endif

            {{-- Declaration and signatures --}}
            <section class="form-declare">
                <h2>অঙ্গীকারনামা</h2>
                <p>আমি এই মর্মে অঙ্গীকার করছি যে, এই আবেদন ফরমে প্রদত্ত সকল তথ্য সত্য ও সঠিক। কোনো তথ্য মিথ্যা বা ভুল প্রমাণিত হলে কর্তৃপক্ষ আমার আবেদন ও অ্যাকাউন্ট বাতিল করতে পারবে এবং {{ $orgName }}-এর নীতিমালা মেনে চলতে আমি বাধ্য থাকব।</p>
                <div class="form-signs">
                    <div><span></span>আবেদনকারীর স্বাক্ষর</div>
                    <div><span></span>তারিখ</div>
                </div>
            </section>

            @if ($payPlan)
                <table class="form-table">
                    <caption>বেতন ও কমিশন</caption>
                    <colgroup><col class="c-label"><col></colgroup>
                    <tbody>
                        <tr><th scope="row">পদ্ধতি</th><td>{{ \App\Models\SellerPayPlan::PAY_TYPES[$payPlan->pay_type] }}</td></tr>
                        @if ($payPlan->hasSalary())<tr><th scope="row">সম্মানী</th><td>{{ $payPlan->forTerm() ? 'পুরো মেয়াদে' : 'মাসে' }} ৳{{ Bn::num($payPlan->monthly_salary) }}</td></tr>@endif
                        @if ($payPlan->hasCommission())
                            <tr><th scope="row">কমিশন</th><td>{{ Bn::digits((string) $payPlan->commission_percent) }}% · {{ \App\Models\SellerPayPlan::BASES[$payPlan->commission_base] }}</td></tr>
                            <tr><th scope="row">মাসিক টার্গেট</th><td>{{ $payPlan->monthly_target > 0 ? '৳' . Bn::num($payPlan->monthly_target) . ' · বোনাস ৳' . Bn::num($payPlan->target_bonus) : 'নেই' }}</td></tr>
                        @endif
                    </tbody>
                </table>
            @endif

            {{-- Office use --}}
            <table class="form-table form-office">
                <caption>শুধুমাত্র অফিসের ব্যবহারের জন্য</caption>
                <colgroup><col class="c-label"><col></colgroup>
                <tbody>
                    <tr><th scope="row">তথ্য যাচাই</th><td><span class="box"></span> সঠিক &nbsp;&nbsp; <span class="box"></span> সংশোধন প্রয়োজন</td></tr>
                    <tr><th scope="row">সিদ্ধান্ত</th><td><span class="box"></span> অনুমোদিত &nbsp;&nbsp; <span class="box"></span> বাতিল</td></tr>
                    <tr><th scope="row">মন্তব্য</th><td class="blank"></td></tr>
                </tbody>
            </table>
            <div class="form-signs form-signs--office">
                <div><span></span>যাচাইকারীর স্বাক্ষর</div>
                <div><span></span>অনুমোদনকারীর স্বাক্ষর ও সিল</div>
            </div>

            <footer>গোপনীয় · অভ্যন্তরীণ ব্যবহার · প্রিন্ট করেছেন কর্মী #{{ Bn::digits(auth()->id()) }} · {{ Bn::digits(now()->format('d-m-Y h:i A')) }}</footer>

            {{-- Attachment: NID copy on its own page --}}
            @if ($canSeeNid)
                <section class="identity-copy">
                    <h2>সংযুক্তি: জাতীয় পরিচয়পত্রের কপি</h2>
                    <p class="identity-of">{{ $user->name }} · আবেদন নং {{ Bn::digits(str_pad((string) $user->id, 5, '0', STR_PAD_LEFT)) }}</p>
                    @if ($nidIsPdf)
                        <p>পরিচয়পত্রটি PDF ফাইল। <a href="{{ route('admin.registrations.document-preview', $user) }}" target="_blank" rel="noopener">আলাদা খুলে প্রিন্ট করুন</a>।</p>
                    @else
                        <img id="identity-image" src="{{ route('admin.registrations.document', $user) }}" alt="আবেদনকারীর দাখিলকৃত পরিচয়পত্র">
                        <p role="alert" id="image-error" hidden>পরিচয়পত্রের ছবি লোড হয়নি। পৃষ্ঠাটি রিফ্রেশ করুন।</p>
                    @endif
                    @if (!empty($reg['nid_back_file']))
                        @if (str_ends_with(strtolower($reg['nid_back_file']), '.pdf'))
                            <p>পেছনের পিঠ PDF ফাইল। <a href="{{ route('admin.registrations.document-preview', [$user, 'side' => 'back']) }}" target="_blank" rel="noopener">আলাদা খুলে প্রিন্ট করুন</a>।</p>
                        @else
                            <img class="identity-back" src="{{ route('admin.registrations.document', [$user, 'side' => 'back']) }}" alt="পরিচয়পত্রের পেছনের পিঠ">
                        @endif
                    @endif
                </section>
            @elseif ($nidFile)
                <p class="identity-note">পরিচয়পত্রের কপি দেখার অনুমতি আপনার নেই।</p>
            @else
                <p class="identity-note">আবেদনকারী পরিচয়পত্রের কপি জমা দেননি।</p>
            @endif
        </main>
    @endif
</body>
</html>
