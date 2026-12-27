@extends('layouts.app')

@section('title', 'ড্যাশবোর্ড — ' . $shopName)

@php
    use App\Support\Bn;

    $hour = (int) now()->format('G');
    $greet = match (true) { $hour >= 5 && $hour < 12 => 'শুভ সকাল', $hour >= 12 && $hour < 16 => 'শুভ দুপুর', $hour >= 16 && $hour < 18 => 'শুভ বিকেল', default => 'শুভ সন্ধ্যা' };
    $who = $profile?->name ? explode(' ', trim($profile->name))[0] : null;

    // change against the same stretch of time before
    $delta = function (float $now, float $before): ?array {
        if ($before <= 0) {
            return null;
        }
        $pct = round(($now - $before) / $before * 100);
        return [$pct >= 0 ? 'up' : 'down', Bn::num(abs($pct)) . '%'];
    };
    $dayDelta   = $delta((float) $stats->today_sales, (float) $stats->yesterday_sales);
    $monthDelta = $delta((float) $stats->month_sales, (float) $stats->last_month_sales);
    $collectPct = $stats->sales > 0 ? min(100, round($stats->paid / $stats->sales * 100)) : 0;

    // 30-day chart geometry (SVG units)
    $W = 600; $H = 150; $top = 14; $slot = $W / 30; $barW = $slot - 6;
    $max = max(1, collect($days)->max('sales'));
    $sum30 = collect($days)->sum('sales');
    $bills30 = collect($days)->sum('bills');
    $peak = collect($days)->sortByDesc('sales')->first();
    $nice = function (float $v): float { $p = 10 ** floor(log10(max(1, $v))); foreach ([1, 2, 2.5, 5, 10] as $m) { if ($m * $p >= $v) return $m * $p; } return 10 * $p; };
    $scaleMax = $nice($max);
    $bd = fn ($d) => preg_replace('/\s+\S+$/u', '', Bn::date($d));   // ১৪ ডিসেম্বর
    $wd = ['রবিবার', 'সোমবার', 'মঙ্গলবার', 'বুধবার', 'বৃহস্পতিবার', 'শুক্রবার', 'শনিবার'];
    $short = fn (float $v) => $v >= 100000 ? Bn::num(round($v / 100000, 1)) . ' লাখ' : ($v >= 1000 ? Bn::num(round($v / 1000, 1)) . 'হা' : Bn::num($v));
@endphp

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1280px;">

    @include('seller.partials.header')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ"></button></div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ"></button></div>
    @endif

    @if($isAdmin && $profile && !$profile->isAdmin() && \App\Support\Appointment::appliesTo($profile))
        @include('seller.partials.appoint', ['seller' => $profile])
    @endif

    {{-- The seller's own profile: how complete it is and what is still missing --}}
    @php
        $completion = !$isAdmin && $profile ? \App\Support\ProfileCompletion::of($profile) : null;
        $itemBn = ['Photo' => 'ছবি', 'Name' => 'নাম', 'Mobile' => 'মোবাইল যাচাই', 'Email' => 'ইমেইল', 'Address' => 'ঠিকানা ও জেলা',
                   'Shop' => 'দোকানের নাম', 'License' => 'ট্রেড লাইসেন্স', 'NID' => 'এনআইডি',
                   'Emergency contact' => 'জরুরি যোগাযোগ', 'Guarantor' => 'জামিনদার', 'Payout' => 'পেমেন্ট অ্যাকাউন্ট'];
    @endphp
    @if($completion && $completion['percent'] < 100)
        <section class="sd-profile">
            <div class="sd-profile-ring" style="--p: {{ $completion['percent'] }}">
                <span>{{ Bn::num($completion['percent']) }}%</span>
            </div>
            <div class="sd-profile-body">
                <h2>দোকানের প্রোফাইল সম্পূর্ণ করুন</h2>
                <p>বাকি আছে:
                    @foreach($completion['missing'] as $label)
                        <span class="sd-chip">{{ $itemBn[$label] ?? $label }}</span>
                    @endforeach
                </p>
            </div>
            <a href="{{ route('my-account', ['tab' => 'kyc']) }}" class="s3d-btn s3d-btn--amber">এখনই পূরণ করুন</a>
        </section>
    @endif

    {{-- Salary / commission: the seller reads it, only the admin sets it --}}
    @if($profile && !$profile->isAdmin() && ($profile->role === 'seller' || $profile->reg_type === 'seller'))
        @include('seller.partials.pay-card')
        @if($profile && ($profile->role === 'seller' || $profile->reg_type === 'seller') && \App\Support\SellerLedger::ready())
            <p><a class="s3d-btn s3d-btn--blue" href="{{ $profile->id === auth()->id() ? route('subadmin.ledger') : route('admin.seller-ledger.show', $profile) }}">আয়-ব্যয়, খরচ ও নগদ জমা</a></p>
        @endif
    @endif

    {{-- Feature keys: everything a seller does, one click away --}}
    @php
        $billScope = $sellerId ? ['seller_id' => $sellerId] : [];
        $features = [
            ['green',  'fa-file-circle-plus',     'নতুন বিল',      'ইনভয়েস, চালান বা কোটেশন', route('subadmin.bills.create')],
            ['indigo', 'fa-file-invoice-dollar',  'সব বিল',        Bn::num($stats->bills) . 'টি বিল',     route('subadmin.bills.index', $billScope)],
            ['rose',   'fa-hand-holding-dollar',  'বকেয়া আদায়',   '৳' . Bn::num($stats->due) . ' বাকি',  route('subadmin.bills.index', $billScope + ['payment_status' => 'unpaid'])],
            ['amber',  'fa-wallet',               'হিসাব-নিকাশ',    'আয়, আদায় ও লেজার',      route('subadmin.accounts', $billScope)],
            ['cyan',   'fa-file-arrow-down',      'বিল ডাউনলোড',    'এক্সেলে খোলার মতো CSV',  route('subadmin.bills.export', $billScope)],
            ['violet', 'fa-book-open',            'বইয়ের তালিকা',   'দাম ও স্টক দেখুন',       route('book.index')],
            ['teal',   'fa-id-card',              'দোকানের প্রোফাইল', $completion ? 'প্রোফাইল ' . Bn::num($completion['percent']) . '% পূর্ণ' : 'তথ্য ও কাগজপত্র', route('my-account', ['tab' => 'kyc'])],
            ['slate',  'fa-headset',              'সহায়তা',        'প্রশ্ন বা সমস্যা জানান',  route('contact')],
        ];
    @endphp
    <nav class="sd-features" aria-label="দ্রুত কাজ">
        @foreach($features as [$tone, $icon, $title, $sub, $href])
            <a href="{{ $href }}" class="sd-feature sd-feature--{{ $tone }}">
                <span class="sd-feature-icon"><i class="fas {{ $icon }}"></i></span>
                <span class="sd-feature-text"><b>{{ $title }}</b><small>{{ $sub }}</small></span>
            </a>
        @endforeach
    </nav>

    {{-- Admin: look at one seller or at everyone --}}
    @if($isAdmin && count($sellersList))
        <form method="GET" action="{{ route('subadmin.dashboard') }}" class="d-flex align-items-center gap-2 mb-3">
            <label for="sellerFilter" class="small fw-semibold text-muted mb-0">বিক্রেতা</label>
            <select id="sellerFilter" name="seller_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                <option value="">সকল বিক্রেতা</option>
                @foreach($sellersList as $id => $name)
                    <option value="{{ $id }}" @selected($sellerId === $id)>{{ $name }}</option>
                @endforeach
            </select>
            <noscript><button class="btn btn-sm btn-primary">দেখুন</button></noscript>
        </form>
    @endif

    {{-- Today + the last 30 days --}}
    <div class="sd-top">
        <section class="sd-today">
            <div class="sd-greet">{{ $greet }}{{ $who ? ', ' . $who : '' }} <span>· {{ $bd(now()) }}, {{ $wd[now()->dayOfWeek] }}</span></div>
            <span class="sp-label">আজ</span>
            <span class="sp-value">৳@bn($stats->today_sales)</span>
            <span class="sp-sub">@bn($stats->today_bills)টি বিল</span>
            <div class="sd-today-foot">
                @if($dayDelta)
                    <span class="sd-delta sd-{{ $dayDelta[0] }}"><i class="fas fa-arrow-{{ $dayDelta[0] === 'up' ? 'up' : 'down' }}"></i> {{ $dayDelta[1] }}</span>
                    <span>গতকাল এই সময়ের তুলনায়</span>
                @else
                    <span>গতকাল এই সময় পর্যন্ত বিক্রি ছিল না</span>
                @endif
            </div>
            <div class="sd-today-foot">আজ আদায় <b>৳@bn($stats->today_paid)</b></div>
            <div class="sd-actions">
                <a href="{{ route('subadmin.bills.create') }}" class="btn btn-success rounded-pill px-3"><i class="fas fa-plus me-1"></i>নতুন বিল</a>
                <a href="{{ route('subadmin.bills.index', array_filter(['seller_id' => $sellerId, 'payment_status' => 'unpaid'])) }}" class="btn btn-light rounded-pill px-3">বকেয়া বিল</a>
            </div>
        </section>

        <section class="sd-chart-card">
            <div class="sd-chart-head">
                <div>
                    <h2>গত ৩০ দিনের বিক্রি</h2>
                    <div class="sd-chart-sum">৳@bn($sum30) <span>· @bn($bills30)টি বিল</span></div>
                </div>
                @if($peak && $peak['sales'] > 0)
                    <div class="sd-chart-note">সেরা দিন <b>{{ $bd($peak['date']) }}</b> · ৳@bn($peak['sales'])</div>
                @endif
            </div>
            <div class="sd-chart" id="sdChart">
                <svg viewBox="0 0 {{ $W }} {{ $H + 22 }}" preserveAspectRatio="none" role="img" aria-label="গত ৩০ দিনে মোট বিক্রি ৳{{ Bn::num($sum30) }}">
                    <line x1="0" x2="{{ $W }}" y1="{{ $top }}" y2="{{ $top }}" class="sd-grid" />
                    <line x1="0" x2="{{ $W }}" y1="{{ $top + ($H - $top) / 2 }}" y2="{{ $top + ($H - $top) / 2 }}" class="sd-grid" />
                    @foreach($days as $i => $d)
                        @php
                            $h = $d['sales'] > 0 ? max(3, ($d['sales'] / $scaleMax) * ($H - $top)) : 0;
                            $x = $i * $slot + 3; $y = $H - $h; $r = min(4, $h, $barW / 2);
                        @endphp
                        @if($h > 0)
                            <path class="sd-bar {{ $i === 29 ? 'sd-bar-today' : '' }}"
                                  d="M{{ $x }},{{ $H }} V{{ $y + $r }} Q{{ $x }},{{ $y }} {{ $x + $r }},{{ $y }} H{{ $x + $barW - $r }} Q{{ $x + $barW }},{{ $y }} {{ $x + $barW }},{{ $y + $r }} V{{ $H }} Z" />
                        @endif
                        <rect class="sd-hit" x="{{ $i * $slot }}" y="0" width="{{ $slot }}" height="{{ $H }}"
                              data-d="{{ $bd($d['date']) }}, {{ $wd[$d['date']->dayOfWeek] }}" data-v="৳{{ Bn::num($d['sales']) }}" data-b="{{ Bn::num($d['bills']) }}টি বিল"><title>{{ $bd($d['date']) }}: ৳{{ Bn::num($d['sales']) }}</title></rect>
                    @endforeach
                    <line x1="0" x2="{{ $W }}" y1="{{ $H }}" y2="{{ $H }}" class="sd-base" />
                </svg>
                <span class="sd-ylab" style="top: 0">{{ $short($scaleMax) }}</span>
                <span class="sd-ylab" style="top: calc({{ (($top + ($H - $top) / 2) / ($H + 22)) * 100 }}% - 9px)">{{ $short($scaleMax / 2) }}</span>
                <div class="sd-xlab"><span>{{ $bd($days[0]['date']) }}</span><span>{{ $bd($days[15]['date']) }}</span><span>আজ</span></div>
                <div class="sd-tip" hidden></div>
            </div>
        </section>
    </div>

    {{-- Numbers --}}
    <div class="sp-grid sd-grid">
        <div class="sp-tile">
            <span class="sp-label">মোট বিক্রি</span>
            <span class="sp-value">৳@bn($stats->sales)</span>
            <span class="sp-sub">@bn($stats->bills)টি বিল</span>
        </div>
        <div class="sp-tile">
            <span class="sp-label">আদায়</span>
            <span class="sp-value text-success">৳@bn($stats->paid)</span>
            <span class="sp-sub">@bn($stats->paid_bills)টি পরিশোধিত বিল</span>
            <div class="sd-meter" title="বিক্রির {{ Bn::num($collectPct) }}% আদায় হয়েছে"><i style="width: {{ $collectPct }}%"></i></div>
        </div>
        <div class="sp-tile">
            <span class="sp-label">বকেয়া</span>
            <span class="sp-value {{ $stats->due > 0 ? 'text-danger' : '' }}">৳@bn($stats->due)</span>
            <span class="sp-sub">@bn($stats->open_bills)টি অপরিশোধিত বিল</span>
        </div>
        <div class="sp-tile">
            <span class="sp-label">এ মাস</span>
            <span class="sp-value">৳@bn($stats->month_sales)</span>
            <span class="sp-sub">চলতি মাস</span>
            @if($monthDelta)
                <span class="sd-delta sd-{{ $monthDelta[0] }} sd-delta-sm"><i class="fas fa-arrow-{{ $monthDelta[0] === 'up' ? 'up' : 'down' }}"></i> {{ $monthDelta[1] }} গত মাসের এ সময়ের তুলনায়</span>
            @endif
        </div>
        <div class="sp-tile">
            <span class="sp-label">বিক্রিত কপি</span>
            <span class="sp-value">@bn($itemsSold)</span>
            <span class="sp-sub">সব বিল মিলিয়ে</span>
        </div>
    </div>

    {{-- Admin, all sellers: who sells how much --}}
    @if($leaders->isNotEmpty())
        <section class="sp-card mb-3">
            <div class="sp-card-head"><h2>বিক্রেতাদের অবস্থা</h2><span class="small text-muted">মোট বিক্রি অনুযায়ী</span></div>
            @php $lead = max(1, (float) $leaders->max('sales')); @endphp
            @foreach($leaders as $l)
                <a href="{{ route('subadmin.dashboard', ['seller_id' => $l->seller_id]) }}" class="sd-leader">
                    <span class="sd-leader-name text-truncate">{{ $l->name }}</span>
                    <span class="sd-leader-bar"><i style="width: {{ round($l->sales / $lead * 100, 1) }}%"></i></span>
                    <span class="sd-leader-num">৳@bn($l->sales)<small>এ মাস ৳@bn($l->month)@if($l->due > 0) · <em>বাকি ৳@bn($l->due)</em>@endif</small></span>
                </a>
            @endforeach
        </section>
    @endif

    <div class="row g-3">
        {{-- Latest bills --}}
        <div class="col-12 col-lg-8">
            <section class="sp-card h-100">
                <div class="sp-card-head">
                    <h2>সাম্প্রতিক বিল</h2>
                    <a href="{{ route('subadmin.bills.index', $sellerId ? ['seller_id' => $sellerId] : []) }}" class="small text-decoration-none">সব বিল (@bn($stats->bills)) →</a>
                </div>

                @if($recentBills->isEmpty())
                    <div class="sp-empty">
                        <i class="fas fa-file-invoice fs-3 d-block mb-2 opacity-50"></i>
                        এখনো কোনো বিল নেই।
                        <div class="mt-2"><a href="{{ route('subadmin.bills.create') }}" class="btn btn-sm btn-success rounded-pill px-3">প্রথম বিল তৈরি করুন</a></div>
                    </div>
                @else
                    <div class="sd-bills">
                        @foreach($recentBills as $bill)
                            @php
                                $tone = match ($bill->payment_status) { 'paid' => ['paid', 'পরিশোধিত'], 'partial' => ['part', 'আংশিক'], default => ['due', 'বকেয়া'] };
                            @endphp
                            <div class="sd-bill sd-{{ $tone[0] }}">
                                <a href="{{ route('subadmin.bills.show', $bill->id) }}" class="sd-bill-main">
                                    <span class="sd-bill-who text-truncate">{{ $bill->customer_name ?: 'নগদ গ্রাহক' }}</span>
                                    <span class="sd-bill-meta"><span class="font-monospace">{{ $bill->bill_no }}</span> · {{ $bd($bill->created_at) }}@if($isAdmin && !$sellerId) · {{ $bill->seller?->name ?? '—' }}@endif</span>
                                </a>
                                <div class="sd-bill-amt">
                                    <b>৳@bn($bill->total, 2)</b>
                                    @if($bill->payment_status !== 'paid' && (float) $bill->due_amount > 0)
                                        <small class="text-danger">বাকি ৳@bn($bill->due_amount, 2)</small>
                                    @else
                                        <small class="sd-ok">{{ $tone[1] }}</small>
                                    @endif
                                </div>
                                <div class="sd-bill-act">
                                    <a href="{{ route('subadmin.bills.receipt', $bill->id) }}" target="_blank" rel="noopener" class="sd-icon" title="রসিদ প্রিন্ট" aria-label="রসিদ প্রিন্ট"><i class="fas fa-print"></i></a>
                                    @if($bill->payment_status !== 'paid')
                                        <form action="{{ route('subadmin.bills.quick-pay', $bill->id) }}" method="POST" onsubmit="return confirm('বিলটি পরিশোধিত হিসেবে চিহ্নিত করবেন?')">
                                            @csrf
                                            <button type="submit" class="sd-icon sd-icon-ok" title="পরিশোধিত করুন" aria-label="পরিশোধিত করুন"><i class="fas fa-check"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <div class="col-12 col-lg-4 d-flex flex-column gap-3">
            {{-- Who owes --}}
            <section class="sp-card">
                <div class="sp-card-head"><h2>পাওনা আদায় করুন</h2>@if($owed->isNotEmpty())<span class="small text-danger fw-semibold">৳@bn($stats->due)</span>@endif</div>
                @forelse($owed as $o)
                    @php $age = $o->since ? (int) \Illuminate\Support\Carbon::parse($o->since)->diffInDays(now()) : 0; @endphp
                    <div class="sp-book">
                        <div class="min-w-0">
                            <div class="fw-semibold text-truncate">{{ $o->name }}</div>
                            <small class="text-muted">@bn($o->bills)টি বিল · {{ $age > 0 ? Bn::num($age) . ' দিন ধরে' : 'আজ থেকে' }}</small>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <div class="fw-semibold text-danger">৳@bn($o->due)</div>
                            @if($o->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $o->phone) }}" class="small text-decoration-none"><i class="fas fa-phone"></i> কল</a>@endif
                        </div>
                    </div>
                @empty
                    <div class="sp-empty py-4"><i class="fas fa-circle-check text-success fs-4 d-block mb-2"></i>কারও কাছে বাকি নেই</div>
                @endforelse
            </section>

            {{-- Best sellers from this seller's own bills --}}
            <section class="sp-card">
                <div class="sp-card-head"><h2>আপনার সেরা বই</h2><span class="small text-muted">বিক্রিত কপি</span></div>
                @php $topQty = max(1, (int) $topBooks->max('qty')); @endphp
                @forelse($topBooks as $b)
                    <div class="sd-top-book">
                        <div class="d-flex justify-content-between gap-2">
                            <span class="fw-semibold text-truncate">{{ $b['title'] }}</span>
                            <span class="flex-shrink-0 fw-semibold">@bn($b['qty'])</span>
                        </div>
                        <div class="sd-meter"><i style="width: {{ round($b['qty'] / $topQty * 100) }}%"></i></div>
                        <div class="d-flex justify-content-between small text-muted">
                            <span>৳@bn($b['amount'])</span>
                            @if($b['stock'] !== null)
                                @if($b['stock'] <= 0)<span class="sd-stock sd-stock-out"><i class="fas fa-circle-exclamation"></i> স্টক নেই</span>
                                @elseif($b['stock'] <= 5)<span class="sd-stock sd-stock-low"><i class="fas fa-triangle-exclamation"></i> স্টক @bn($b['stock'])</span>
                                @else<span>স্টক @bn($b['stock'])</span>@endif
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="sp-empty py-4">বিল করলে এখানে আপনার বেশি বিক্রি হওয়া বই দেখাবে।</div>
                @endforelse
            </section>
        </div>
    </div>
</div>

<script>
(function () {
    var box = document.getElementById('sdChart');
    if (!box) return;
    var tip = box.querySelector('.sd-tip');
    function show(r) {
        tip.innerHTML = '<b>' + r.dataset.v + '</b><span>' + r.dataset.d + ' · ' + r.dataset.b + '</span>';
        tip.hidden = false;
        var a = r.getBoundingClientRect(), b = box.getBoundingClientRect();
        var x = a.left - b.left + a.width / 2;
        tip.style.left = Math.max(tip.offsetWidth / 2, Math.min(b.width - tip.offsetWidth / 2, x)) + 'px';
        box.querySelectorAll('.sd-hit.on').forEach(function (o) { o.classList.remove('on'); });
        r.classList.add('on');
    }
    box.querySelectorAll('.sd-hit').forEach(function (r) {
        r.addEventListener('mouseenter', function () { show(r); });
        r.addEventListener('click', function () { show(r); });
    });
    box.addEventListener('mouseleave', function () { tip.hidden = true; box.querySelectorAll('.sd-hit.on').forEach(function (o) { o.classList.remove('on'); }); });
})();
</script>
@endsection
