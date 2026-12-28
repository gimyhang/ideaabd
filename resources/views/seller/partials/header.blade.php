{{-- Shared by the seller dashboard and the billing pages. The dashboard passes $shopName, $profile …; other pages fall back to the signed-in user. --}}
@php
    $me          = auth()->user();
    $hasProfile  = array_key_exists('profile', get_defined_vars());   // the dashboard says whose shop this is (or null = all sellers)
    $owner       = $hasProfile ? $profile : $me;
    $shop        = $shopName ?? ($owner ? (($owner->reg_data['shop_name'] ?? null) ?: ($owner->name . ' - Bookshop')) : 'All sellers');
    $address     = $shopAddress ?? ($owner ? ($owner->reg_data['address'] ?? $owner->address ?? null) : null);
    $license     = $tradeLicense ?? ($owner ? ($owner->reg_data['trade_license'] ?? null) : null);
    $unpaidView  = request()->routeIs('subadmin.bills.index') && in_array(request('payment_status'), ['due', 'unpaid'], true);
    // [route, params, icon, label, colour, is this the current page]
    $nav = [
        ['subadmin.dashboard',    [],                             'fa-gauge-high',          'Dashboard', 'blue',   request()->routeIs('subadmin.dashboard')],
        ['subadmin.bills.create', [],                             'fa-plus',                'New Bill', 'green',  request()->routeIs('subadmin.bills.create')],
        ['subadmin.bills.index',  [],                             'fa-file-invoice-dollar', 'Bills', 'indigo', request()->routeIs('subadmin.bills.index', 'subadmin.bills.show', 'subadmin.bills.edit') && !$unpaidView],
        ['subadmin.bills.index',  ['payment_status' => 'due'],    'fa-hand-holding-dollar', 'Dues', 'rose',   $unpaidView],
        ['subadmin.customers',    [],                             'fa-users',               'Customers', 'cyan',  request()->routeIs('subadmin.customers')],
        ['subadmin.accounts',     [],                             'fa-wallet',              'Accounts', 'amber',  request()->routeIs('subadmin.accounts')],
        ...($me && !$me->isAdmin() ? [['subadmin.pay', [], 'fa-money-check-dollar', 'Salary', 'green', request()->routeIs('subadmin.pay')]] : []),
        ...($me && !$me->isAdmin() && $me->role === 'seller' ? [['subadmin.ledger', [], 'fa-scale-balanced', 'Ledger', 'indigo', request()->routeIs('subadmin.ledger')]] : []),
        ['my-account',            ['tab' => 'kyc'],               'fa-id-card',             'Profile', 'teal',   false],
    ];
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
                    <span class="sp-verified" title="এডমিন অনুমোদিত বিক্রেতা"><i class="fas fa-circle-check"></i> Verified</span>
                @endif
            </h1>
            <div class="sp-meta">
                @if($owner)
                    <span><i class="fas fa-user me-1"></i>{{ $owner->name }}</span>
                    @if($owner->phone)<span><i class="fas fa-phone me-1"></i>{{ $owner->phone }}</span>@endif
                @endif
                @if($address)<span><i class="fas fa-location-dot me-1"></i>{{ $address }}</span>@endif
                @if($license)<span><i class="fas fa-id-card me-1"></i>License {{ $license }}</span>@endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($me && $me->isAdmin())
                <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3"><i class="fas fa-gauge-high me-1"></i>Admin</a>
            @endif
        </div>
    </div>

    <nav class="sp-nav sp-nav-3d" aria-label="Seller menu">
        @foreach($nav as [$route, $params, $icon, $label, $tone, $active])
            <a href="{{ route($route, $params) }}" class="sp-key sp-key--{{ $tone }} {{ $active ? 'active' : '' }}" @if($active) aria-current="page" @endif>
                <span class="sp-key-icon"><i class="fas {{ $icon }}"></i></span>{{ $label }}
            </a>
        @endforeach
    </nav>
</header>
