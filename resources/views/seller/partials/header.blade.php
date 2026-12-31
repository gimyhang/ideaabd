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
    if (!$asAdmin && !request()->attributes->get('seller_assistant') && $me?->role === 'seller' && $me->hasPermission('pos.operate')) {
        array_splice($nav, 3, 0, [['admin.pos.index', [], 'fa-cash-register', 'বইমেলার বিল', 'indigo', false, false]]);
    }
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
    // the administrator can jump to another seller from any of these pages
    $pickList  = $asAdmin ? ($sellersList ?? \App\Models\User::whereIn('role', ['admin', 'sub_admin', 'seller'])->orderBy('name')->pluck('name', 'id')->all()) : [];
    $pickRoute = request()->routeIs('subadmin.bills.index', 'subadmin.bills.create', 'subadmin.customers', 'subadmin.accounts', 'subadmin.quick', 'subadmin.books', 'subadmin.stock', 'subadmin.money', 'subadmin.shop', 'subadmin.goals', 'subadmin.reports', 'subadmin.field', 'subadmin.office') ? request()->route()->getName() : 'subadmin.dashboard';
@endphp
<link rel="stylesheet" href="{{ asset('css/seller-panel.css') }}?v={{ @filemtime(public_path('css/seller-panel.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">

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
    </div>

    <nav class="sp-nav sp-nav-3d" aria-label="বিক্রেতার মেনু">
        @foreach($nav as [$route, $params, $icon, $label, $tone, $active, $fold])
            <a href="{{ route($route, $params) }}" class="sp-key sp-key--{{ $tone }} {{ $active ? 'active' : ($fold ? 'sp-fold' : '') }}" @if($active) aria-current="page" @endif>
                <span class="sp-key-icon"><i class="fas {{ $icon }}"></i></span>{{ $label }}
            </a>
        @endforeach
        <button type="button" class="sp-key sp-more" aria-expanded="false" onclick="this.setAttribute('aria-expanded', this.parentElement.classList.toggle('open')); this.lastElementChild.textContent = this.parentElement.classList.contains('open') ? 'কম দেখুন' : 'আরও'"><span class="sp-key-icon"><i class="fas fa-ellipsis"></i></span><span>আরও</span></button>
    </nav>
</header>
