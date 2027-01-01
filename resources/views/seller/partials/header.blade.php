{{-- Shared by the seller dashboard and the billing pages. The dashboard passes $shopName, $profile …; other pages work out whose shop it is.
     The administrator keeps the chosen seller (?seller_id=) on every key of the menu. --}}
@php
    $me          = auth()->user();
    $asAdmin     = (bool) $me?->isAdmin();
    $hasProfile  = array_key_exists('profile', get_defined_vars());   // the dashboard says whose shop this is (or null = all sellers)
    $picked      = $asAdmin && !$hasProfile ? (($bill ?? null)?->seller ?? (request()->integer('seller_id') ? \App\Models\User::find(request()->integer('seller_id')) : null)) : null;
    $owner       = $hasProfile ? $profile : ($asAdmin ? $picked : $me);
    $shop        = $shopName ?? ($owner ? (($owner->reg_data['shop_name'] ?? null) ?: ($owner->name . ' - বুকশপ')) : 'সকল বিক্রেতা');
    $address     = $shopAddress ?? ($owner ? ($owner->reg_data['address'] ?? $owner->address ?? null) : null);
    $license     = $tradeLicense ?? ($owner ? ($owner->reg_data['trade_license'] ?? null) : null);
    $unpaidView  = request()->routeIs('subadmin.bills.index') && in_array(request('payment_status'), ['due', 'unpaid'], true);
    $of          = $asAdmin && $owner ? ['seller_id' => $owner->id] : [];
    $isRep       = $owner && !$owner->isAdmin() && \App\Support\AccountRole::has($owner, 'seller');
    $own         = !$asAdmin || $isRep;   // pages of one seller; the administrator needs to have chosen one
    // [route, params, icon, label, colour, is this the current page, folded away on a phone]
    $on  = fn (string ...$r) => request()->routeIs(...$r);
    $nav = [
        ['subadmin.dashboard',    $of,                               'fa-gauge-high',          'ড্যাশবোর্ড', 'blue',   $on('subadmin.dashboard'), false],
        ['subadmin.quick',        $of,                               'fa-bolt',                'দ্রুত বিক্রি', 'rose',   $on('subadmin.quick'), !$own],
        ['subadmin.bills.create', $of,                               'fa-plus',                'নতুন বিল', 'green',  $on('subadmin.bills.create'), false],
        ['subadmin.bills.index',  $of,                               'fa-file-invoice-dollar', 'সব বিল', 'indigo', $on('subadmin.bills.index', 'subadmin.bills.show', 'subadmin.bills.edit') && !$unpaidView, false],
        ['subadmin.bills.index',  $of + ['payment_status' => 'due'], 'fa-hand-holding-dollar', 'বাকি', 'rose',   $unpaidView, false],
        ['subadmin.customers',    $of,                               'fa-users',               'ক্রেতা', 'cyan',  $on('subadmin.customers*'), false],
    ];
    if ($own) {
        array_splice($nav, 2, 0, [['subadmin.books', $of, 'fa-book', 'বইয়ের তালিকা', 'teal', $on('subadmin.books'), false]]);
        $nav[] = ['subadmin.stock',   $of, 'fa-boxes-stacked',     'স্টক', 'teal',            $on('subadmin.stock'), false];
        $nav[] = ['subadmin.money',   $of, 'fa-sack-dollar',       'আমার টাকা', 'amber',      $on('subadmin.money'), false];
        $nav[] = ['subadmin.shop',    $of, 'fa-globe',             'অনলাইন দোকান', 'blue',    $on('subadmin.shop'), true];
        $nav[] = ['subadmin.goals',   $of, 'fa-trophy',            'লক্ষ্য', 'green',          $on('subadmin.goals'), true];
        $nav[] = ['subadmin.reports', $of, 'fa-chart-column',      'রিপোর্ট', 'indigo',        $on('subadmin.reports'), true];
        $nav[] = ['subadmin.field',   $of, 'fa-route',             'মাঠের কাজ', 'rose',       $on('subadmin.field'), true];
        $nav[] = ['subadmin.office',  $of, 'fa-comments',          'অফিস', 'cyan',            $on('subadmin.office'), true];
    }
    $nav[] = ['subadmin.accounts', $of, 'fa-wallet', 'হিসাব', 'amber', $on('subadmin.accounts'), true];
    if (!$asAdmin) {
        $nav[] = ['subadmin.pay', [], 'fa-money-check-dollar', 'বেতন', 'green', $on('subadmin.pay'), true];
        if ($isRep) {
            $nav[] = ['subadmin.ledger', [], 'fa-scale-balanced', 'আয়-ব্যয়', 'indigo', $on('subadmin.ledger'), true];
        }
        $nav[] = ['my-account', ['tab' => 'kyc'], 'fa-id-card', 'প্রোফাইল', 'teal', false, true];
    } elseif ($isRep) {
        $nav[] = ['admin.registrations.pay', [$owner->id], 'fa-money-check-dollar', 'বেতন ও কমিশন', 'green', false, true];
        $nav[] = ['admin.seller-ledger.show', [$owner->id], 'fa-scale-balanced', 'আয়-ব্যয়', 'indigo', false, true];
        $nav[] = ['admin.seller-control.show', [$owner->id], 'fa-sliders', 'সীমা ও অনুমতি', 'rose', false, true];
        $nav[] = ['admin.registrations.show', [$owner->id], 'fa-id-card', 'প্রোফাইল', 'teal', false, true];
    } else {
        $nav[] = ['admin.seller-control.index', [], 'fa-sliders', 'সেলার নিয়ন্ত্রণ', 'rose', false, true];
        $nav[] = ['admin.seller-ledger.index', [], 'fa-scale-balanced', 'আয়-ব্যয়', 'indigo', false, true];
        $nav[] = ['admin.registrations.sellers', [], 'fa-id-card', 'সেলার তালিকা', 'teal', false, true];
    }
    $helper = request()->attributes->get('seller_assistant');
    if ($helper) {   // an assistant sees only what the seller has opened for them
        $nav = array_filter($nav, fn ($n) => \App\Http\Middleware\SellerDesk::open($n[0]));
    }
    // The fair's bill is the one key always in sight; everything else opens from the photo. An applicant not yet approved has no such key.
    $fair = !$helper && $me?->hasPermission('pos.operate') && ($asAdmin ? (!$owner || !$isRep || $owner->isApproved()) : $me?->role === 'seller' && $me->isApproved());
    $quick = $fair ? [] : array_slice(array_values(array_filter($nav, fn ($n) => !$n[6])), 0, 4);
    $here = collect($nav)->firstWhere(5, true);
    $groupOf = fn (string $r) => match (true) {
        in_array($r, ['subadmin.dashboard', 'subadmin.quick', 'subadmin.bills.create', 'subadmin.bills.index', 'subadmin.customers'], true) => 'বিক্রি ও বিল',
        in_array($r, ['subadmin.books', 'subadmin.stock', 'subadmin.shop'], true) => 'বই ও দোকান',
        in_array($r, ['subadmin.money', 'subadmin.accounts', 'subadmin.pay', 'subadmin.ledger', 'admin.registrations.pay', 'admin.seller-ledger.show', 'admin.seller-ledger.index'], true) => 'টাকা ও হিসাব',
        default => 'অন্যান্য',
    };
    $groups = collect($nav)->groupBy(fn ($n) => $groupOf($n[0]));
    $person = $helper ?: ($owner ?? $me);
    $photo = $person?->avatar_url;
    // the administrator can jump to another seller from any of these pages
    $pickList  = $asAdmin ? ($sellersList ?? \App\Models\User::whereIn('role', ['admin', 'sub_admin', 'seller'])->orderBy('name')->pluck('name', 'id')->all()) : [];
    $pickRoute = request()->routeIs('subadmin.bills.index', 'subadmin.bills.create', 'subadmin.customers', 'subadmin.accounts', 'subadmin.quick', 'subadmin.books', 'subadmin.stock', 'subadmin.money', 'subadmin.shop', 'subadmin.goals', 'subadmin.reports', 'subadmin.field', 'subadmin.office') ? request()->route()->getName() : 'subadmin.dashboard';
@endphp
<link rel="stylesheet" href="{{ asset('css/seller-panel.css') }}?v={{ @filemtime(public_path('css/seller-panel.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/seller-mobile.css') }}?v={{ @filemtime(public_path('css/seller-mobile.css')) ?: 1 }}">
<script>document.body.classList.add('sp-on'{!! request()->routeIs('subadmin.dashboard') ? ", 'sp-home'" : '' !!});</script>

<header class="sp-head">
    <div class="sp-head-top">
        <div class="sp-logo"><i class="fas fa-store"></i></div>
        <div class="me-auto min-w-0">
            <h1 class="sp-shop text-truncate">
                {{ $shop }}
                @if($owner && $owner->isApproved())
                    <span class="sp-verified" title="এডমিন অনুমোদিত বিক্রেতা"><i class="fas fa-circle-check"></i> যাচাই করা</span>
                @endif
            </h1>
            <div class="sp-meta">
                @if($owner)
                    <span><i class="fas fa-user me-1"></i>{{ $owner->name }}</span>
                    @if($owner->phone)<span><i class="fas fa-phone me-1"></i>{{ $owner->phone }}</span>@endif
                @endif
                @if($helper)<span><i class="fas fa-user-group me-1"></i>সহকারী: {{ $helper->name }}</span>@endif
                @if($address)<span><i class="fas fa-location-dot me-1"></i>{{ $address }}</span>@endif
                @if($license)<span><i class="fas fa-id-card me-1"></i>লাইসেন্স {{ $license }}</span>@endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($asAdmin)
                @if(count($pickList))
                    <form method="GET" action="{{ route($pickRoute) }}" class="d-flex align-items-center gap-2 mb-0">
                        <label for="sellerFilter" class="small fw-semibold text-muted mb-0">বিক্রেতা</label>
                        <select id="sellerFilter" name="seller_id" class="form-select form-select-sm w-auto" style="max-width: 220px" onchange="this.form.submit()">
                            <option value="">সকল বিক্রেতা</option>
                            @foreach($pickList as $id => $name)
                                <option value="{{ $id }}" @selected($owner?->id === $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <noscript><button class="btn btn-sm btn-primary">দেখুন</button></noscript>
                    </form>
                @endif
                <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3"><i class="fas fa-gauge-high me-1"></i>এডমিন</a>
            @endif
        </div>
        @if($groups->isNotEmpty())
            <details class="sp-menu" id="spMenu">
                <summary><span class="sp-face">@if($photo)<img src="{{ $photo }}" alt="" width="40" height="40" onerror="this.remove()">@endif<b aria-hidden="true">{{ mb_substr(trim((string) $person?->name), 0, 1) }}</b></span><span>মেনু</span><i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
                <nav class="sp-drop" aria-label="বিক্রেতার মেনু">
                    @foreach($groups as $title => $links)
                        <div><small>{{ $title }}</small>
                            @foreach($links as [$route, $params, $icon, $label, $tone, $active])
                                <a href="{{ route($route, $params) }}" class="sp-key--{{ $tone }}{{ $active ? ' active' : '' }}" @if($active) aria-current="page" @endif><span class="sp-key-icon"><i class="fas {{ $icon }}"></i></span>{{ $label }}</a>
                            @endforeach
                        </div>
                    @endforeach
                </nav>
            </details>
        @endif
    </div>

    @if($fair || $quick)
        <div class="sp-bar">
            @if($fair)
                <a href="{{ route('admin.pos.index') }}" class="sp-fair"><i class="fas fa-cash-register" aria-hidden="true"></i>বইমেলার বিল</a>
                @if($here)<span class="sp-here"><i class="fas {{ $here[2] }}" aria-hidden="true"></i>{{ $here[3] }}</span>@endif
            @else
                <nav class="sp-nav sp-nav-3d" aria-label="বেশি লাগে">
                    @foreach($quick as [$route, $params, $icon, $label, $tone, $active])
                        <a href="{{ route($route, $params) }}" class="sp-key sp-key--{{ $tone }}{{ $active ? ' active' : '' }}" @if($active) aria-current="page" @endif><span class="sp-key-icon"><i class="fas {{ $icon }}"></i></span>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
    @endif
</header>
{{-- on a phone: the keys used most, always under the thumb --}}
@php
    $has = fn (string $r) => collect($nav)->first(fn ($n) => $n[0] === $r && !isset($n[1]['payment_status']));
    $main = $fair ? [route('admin.pos.index'), 'fa-cash-register', 'বইমেলার বিল', false] : (($n = $has('subadmin.quick') ?? $has('subadmin.bills.create')) ? [route($n[0], $n[1]), $n[2], $n[3], $n[5]] : null);
    $side = array_values(array_filter([$has('subadmin.dashboard'), $has('subadmin.bills.index'), $has('subadmin.money') ?? $has('subadmin.customers')]));
@endphp
<nav class="sp-tabs" aria-label="নিচের মেনু" @if(count($side) < 3 || !$main) style="grid-template-columns: repeat({{ count($side) + ($main ? 2 : 1) }}, minmax(0, 1fr))" @endif>
    @foreach($side as $i => [$route, $params, $icon, $label, $tone, $active])
        @if($i === 2 && $main)<a href="{{ $main[0] }}" @class(['sp-tab-main', 'active' => $main[3]])><i class="fas {{ $main[1] }}" aria-hidden="true"></i>{{ $main[2] }}</a>@endif
        <a href="{{ route($route, $params) }}" @class(['active' => $active]) @if($active) aria-current="page" @endif><i class="fas {{ $icon }}" aria-hidden="true"></i>{{ $route === 'subadmin.dashboard' ? 'হোম' : $label }}</a>
    @endforeach
    @if(count($side) < 3 && $main)<a href="{{ $main[0] }}" @class(['sp-tab-main', 'active' => $main[3]])><i class="fas {{ $main[1] }}" aria-hidden="true"></i>{{ $main[2] }}</a>@endif
    <button type="button" id="spMenuKey" aria-controls="spMenu" aria-expanded="false"><i class="fas fa-bars" aria-hidden="true"></i>মেনু</button>
</nav>
<div class="sp-shade"></div>
<script src="{{ asset('js/seller-mobile.js') }}?v={{ @filemtime(public_path('js/seller-mobile.js')) ?: 1 }}" defer></script>
<script>
    (function (menu) {   // a click outside or Esc closes the menu
        if (!menu) return;
        document.addEventListener('click', function (e) { if (menu.open && !menu.contains(e.target)) menu.open = false; });
        menu.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); } });
    })(document.getElementById('spMenu'));
</script>
