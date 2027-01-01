@extends('layouts.app')

@section('title', 'আমার অ্যাকাউন্ট')

@push('head')
<link rel="stylesheet" href="{{ asset('css/my-account.css') }}?v={{ @filemtime(public_path('css/my-account.css')) ?: time() }}">
<link rel="stylesheet" href="{{ \App\Support\AssetBundle::versioned('css/ebook-shelf.css') }}">
<meta name="ebook-shell" content="{{ \App\Support\EbookLicense::shell() }}">
@endpush

@section('content')
    @include('partials.appointment-notice', ['inBanner' => auth()->user()?->reg_status === 'pending'])
@php
    $activeTab = request('tab');
    $isAuthor = \App\Support\AccountRole::has($user, 'author') || !empty($author);
    $isPublisher = \App\Support\AccountRole::has($user, 'publisher');
    $isSeller = \App\Support\AccountRole::has($user, 'seller');
    $sellsHere = $isSeller && !$user->isAdmin() && in_array('seller', \App\Support\AccountRole::granted($user), true) && $user->isApproved() && Route::has('subadmin.books');
    $isAdmin = $user->isAdmin();
    $regData = is_array($user->reg_data) ? $user->reg_data : [];
    $portalRoles = ['author', 'publisher', 'seller'];
    $isApplicant = in_array($user->role, $portalRoles, true) || in_array($user->reg_type, $portalRoles, true);
    $isApproved = ($isApplicant && $user->reg_status === 'approved');   // a plain reader has nothing to be verified for
    $isPending = $isApplicant && !$isApproved && ($user->reg_status === 'pending' || !empty($regData['kyc_submitted_at']));

    $ordersCount = (int) ($totalOrdersCount ?? $myOrders->total() ?? 0);
    $ebooksCount = $myEbooks->count();
    $wishCount = $wishlistItems->count() + $wishProducts->count();
    $libraryCount = isset($myLibraryRegistrations) ? $myLibraryRegistrations->count() : 0;
    $hasAddress = filled($defaultAddress['address'] ?? null) && filled($defaultAddress['district'] ?? null);
    $phoneVerified = filled($user->phone_verified_at);
    $emailMissing = blank($user->email) || str_ends_with((string) $user->email, '@buyer.ideaabd.com') || str_ends_with((string) $user->email, '@customer.ideaabd.com');

    $hour = (int) now('Asia/Dhaka')->format('G');
    $greeting = $hour < 5 ? 'শুভ রাত্রি' : ($hour < 12 ? 'শুভ সকাল' : ($hour < 16 ? 'শুভ দুপুর' : ($hour < 19 ? 'শুভ বিকেল' : 'শুভ সন্ধ্যা')));

    $orderStatusBn = ['pending' => 'অপেক্ষমাণ', 'processing' => 'প্রক্রিয়াধীন', 'confirmed' => 'নিশ্চিত', 'shipped' => 'পথে আছে', 'delivered' => 'ডেলিভারি সম্পন্ন', 'cancelled' => 'বাতিল', 'returned' => 'ফেরত'];
    $orderTone = fn ($s) => match ($s) { 'delivered' => 'ok', 'cancelled', 'returned' => 'bad', 'shipped', 'confirmed' => 'info', default => 'wait' };
    $orderStage = fn ($s) => match ($s) { 'confirmed', 'processing' => 2, 'shipped' => 3, 'delivered' => 4, default => 1 };
    $coverUrl = fn ($path) => $path ? (str_starts_with($path, 'http') ? $path : asset('storage/' . ltrim($path, '/'))) : null;
    $initial = fn ($text) => mb_substr(trim((string) $text) ?: 'ব', 0, 1);

    $tabs = [
        'hub' => ['ড্যাশবোর্ড', null],
        'orders' => ['অর্ডার', $ordersCount],
        'digitalServices' => ['ই-বুক', $ebooksCount],
        'wishlist' => ['পছন্দের তালিকা', $wishCount],
        'kyc' => ['প্রোফাইল', $kycPercent < 100 ? $kycPercent . '%' : null],
        'addresses' => ['ঠিকানা', null],
        'loginSecurity' => ['নিরাপত্তা', null],
        'payments' => ['ওয়ালেট', null],
        'libraryGrant' => ['পাঠাগার', $libraryCount ?: null],
        'customerService' => ['সহায়তা', null],
    ];
    $currentTab = array_key_exists((string) $activeTab, $tabs) ? $activeTab : 'hub';
    $deliveredCount = (int) ($deliveredOrdersCount ?? 0);
@endphp

<div class="amz-page-wrapper" data-ui-brief>
    <div class="amz-container">

        {{-- Flash messages --}}
        @if(session('error'))
            <div class="acc-flash is-bad" role="alert">
                <span>{{ session('error') }}</span>
                <button type="button" class="acc-flash-close" onclick="this.parentElement.remove()" aria-label="বন্ধ করুন">বন্ধ</button>
            </div>
        @endif

        {{-- Pending approval notice for special roles --}}
        @if(($isAuthor || $isPublisher || $isSeller) && !$isApproved)
            <div class="acc-flash is-wait">
                <div>
                    <strong class="d-block">{{ $isAuthor ? 'লেখক' : ($isPublisher ? 'প্রকাশক' : 'সেলার') }} অ্যাকাউন্ট অনুমোদনের অপেক্ষায়</strong>
                    @php $myLetter = $isSeller && \App\Support\Appointment::appliesTo($user) ? \App\Models\AppointmentLetter::where('user_id', $user->id)->first() : null; @endphp
                    <span>{{ $myLetter?->consented_at ? 'আপনার স্বাক্ষর জমা হয়েছে। অফিস নিয়োগ চূড়ান্ত করলেই বিক্রি চালু হবে।' : 'অনুমোদনের পর পোর্টাল চালু হবে।' }}</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if($myLetter?->consented_at)<a class="amz-btn-silver acc-btn-sm text-decoration-none" href="{{ route('appointment.mine') }}">নিয়োগপত্র</a>@endif
                    @if($kycPercent < 100)
                        <button type="button" class="amz-btn-silver acc-btn-sm" onclick="openSectionPanel('kyc')">তথ্য দিন</button>
                    @endif
                </div>
            </div>
        @endif

        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        {{-- USER BAR + SECTION TABS                                                --}}
        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        <div class="amz-account-nav-bar">
            <div class="amz-nav-user-badge">
                <div class="amz-nav-user-avatar" style="--p: {{ $kycPercent }}">
                    @if(!empty($user->avatar))
                        <img src="{{ $coverUrl($user->avatar) }}" alt="{{ $user->name }}" class="w-100 h-100 object-fit-cover rounded-circle">
                    @else
                        <span>{{ $initial($user->name) }}</span>
                    @endif
                </div>
                <div class="min-w-0">
                    <div class="acc-user-name">{{ $user->name }}</div>
                    @if($isAdmin)
                        <span class="acc-role is-admin">অ্যাডমিন</span>
                    @elseif($isAuthor)
                        <span class="acc-role {{ $isApproved ? 'is-ok' : 'is-wait' }}">লেখক{{ $isApproved ? '' : ' · অপেক্ষমাণ' }}</span>
                    @elseif($isPublisher)
                        <span class="acc-role {{ $isApproved ? 'is-ok' : 'is-wait' }}">প্রকাশক{{ $isApproved ? '' : ' · অপেক্ষমাণ' }}</span>
                    @elseif($isSeller)
                        <span class="acc-role {{ $isApproved ? 'is-ok' : 'is-wait' }}">সেলার{{ $isApproved ? '' : ' · অপেক্ষমাণ' }}</span>
                    @else
                        <span class="acc-role">পাঠক অ্যাকাউন্ট</span>
                    @endif
                </div>
            </div>

            <div class="acc-nav-actions">
                @if($isAdmin)
                    <a href="{{ url('/admin') }}" class="amz-btn-silver acc-btn-sm">অ্যাডমিন প্যানেল</a>
                @endif
                @if($isAuthor && $isApproved && Route::has('author.dashboard'))
                    <a href="{{ route('author.dashboard') }}" class="amz-btn-silver acc-btn-sm">লেখক স্টুডিও</a>
                @endif
                @if($isPublisher && $isApproved && Route::has('publisher.dashboard'))
                    <a href="{{ route('publisher.dashboard') }}" class="amz-btn-silver acc-btn-sm">প্রকাশক পোর্টাল</a>
                @endif
                @if(($isSeller || $user->isSeller() || $user->isSubAdmin()) && $isApproved && Route::has('subadmin.dashboard'))
                    <a href="{{ route('subadmin.dashboard') }}" class="amz-btn-silver acc-btn-sm">সেলার ড্যাশবোর্ড</a>
                @endif
                <a href="{{ route('logout') }}" class="acc-btn-ghost acc-btn-sm" onclick="event.preventDefault(); document.getElementById('amzLogoutForm').submit();">সাইন আউট</a>
                <form id="amzLogoutForm" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
            </div>
        </div>

        <nav class="acc-tabs" id="accTabs" aria-label="অ্যাকাউন্টের অংশ">
            <div class="acc-tabs-track">
                @foreach($tabs as $key => [$label, $count])
                    <button type="button" class="acc-tab {{ $currentTab === $key ? 'is-active' : '' }}" data-panel="{{ $key }}"
                            onclick="openSectionPanel('{{ $key }}')" @if($currentTab === $key) aria-current="page" @endif>
                        {{ $label }}@if($count !== null && $count !== 0)<span class="acc-tab-count">{{ $count }}</span>@endif
                    </button>
                @endforeach
                <span class="acc-tabs-ink" aria-hidden="true"></span>
            </div>
        </nav>

        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        {{-- VIEW 1: MAIN ACCOUNT HUB                                              --}}
        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        <div id="mainAccountHubView" class="acc-hub" style="{{ $currentTab !== 'hub' ? 'display: none !important;' : 'display: block !important;' }}">

            <div class="amz-header-row">
                <div>
                    <p class="acc-greet">{{ $greeting }}, {{ \Illuminate\Support\Str::of($user->name)->explode(' ')->first() }}</p>
                    <h1 class="amz-main-title">আমার অ্যাকাউন্ট</h1>
                </div>
                <div class="acc-header-ctas">
                    @if(auth()->check() && $desk = \App\Http\Middleware\SellerDesk::home(auth()->user()))<a href="{{ $desk }}" class="amz-btn-gold">সেলারের কাজ শুরু করুন</a>@endif
                    @if(isset($lastOrder) && $lastOrder && !in_array($lastOrder->status, ['delivered', 'cancelled', 'returned'], true))
                        <a href="{{ route('order.track', ['order_number' => $lastOrder->order_number ?: $lastOrder->id]) }}" class="amz-btn-silver">অর্ডার ট্র্যাক</a>
                    @elseif($kycPercent < 100)
                        <button type="button" class="amz-btn-silver" onclick="openSectionPanel('kyc')">প্রোফাইল {{ $kycPercent }}%</button>
                    @endif
                    <a href="{{ route('book.index') }}" class="amz-btn-gold">বই খুঁজুন</a>
                </div>
            </div>

            @if($sellsHere)
                <section class="acc-sell" aria-label="সেলারের কাজ">
                    <div><b>বই বিক্রি করুন</b><small>বিল, বইয়ের তালিকা ও আপনার বিক্রির হিসাব সেলার প্যানেলে।</small></div>
                    <div class="acc-sell-keys">
                        <a href="{{ route('subadmin.quick') }}" class="amz-btn-gold">দ্রুত বিক্রি</a>
                        <a href="{{ route('subadmin.books') }}" class="amz-btn-silver">বইয়ের তালিকা</a>
                        <a href="{{ route('subadmin.bills.create') }}" class="amz-btn-silver">নতুন বিল</a>
                        <a href="{{ route('subadmin.bills.index') }}" class="amz-btn-silver">আমার বিক্রি</a>
                    </div>
                </section>
            @endif

            {{-- Live stats with animated sparkline graphics --}}
            <div class="amz-stats-strip">
                <button type="button" class="amz-stat-card" style="--i:0; --st:#2563eb" onclick="openSectionPanel('orders')">
                    <div class="acc-stat-top">
                        <span class="amz-stat-value" data-count="{{ $ordersCount }}">{{ $ordersCount }}</span>
                        <svg class="acc-spark" viewBox="0 0 64 24" aria-hidden="true"><path d="M2 19 C12 19, 16 10, 26 12 C36 14, 42 5, 52 7 L62 3"/></svg>
                    </div>
                    <span class="amz-stat-label">মোট অর্ডার</span>
                    <span class="amz-stat-sub">{{ $deliveredCount > 0 ? $deliveredCount . 'টি সম্পন্ন' : ($ordersCount > 0 ? 'চলমান অর্ডার' : 'এখনো অর্ডার নেই') }}</span>
                </button>
                <button type="button" class="amz-stat-card" style="--i:1; --st:#059669" onclick="openSectionPanel('digitalServices')">
                    <div class="acc-stat-top">
                        <span class="amz-stat-value" data-count="{{ $ebooksCount }}">{{ $ebooksCount }}</span>
                        <svg class="acc-spark" viewBox="0 0 64 24" aria-hidden="true"><path d="M2 16 C14 18, 22 6, 34 10 C44 13, 50 4, 62 6"/></svg>
                    </div>
                    <span class="amz-stat-label">ই-বুক সংগ্রহ</span>
                    <span class="amz-stat-sub">{{ $ebooksCount > 0 ? 'যেকোনো সময় পড়ুন' : 'ফ্রি ও প্রিমিয়াম' }}</span>
                </button>
                <button type="button" class="amz-stat-card" style="--i:2; --st:#db2777" onclick="openSectionPanel('wishlist')">
                    <div class="acc-stat-top">
                        <span class="amz-stat-value" data-count="{{ $wishCount }}">{{ $wishCount }}</span>
                        <svg class="acc-spark" viewBox="0 0 64 24" aria-hidden="true"><path d="M2 18 C12 12, 22 15, 32 8 C42 2, 52 10, 62 4"/></svg>
                    </div>
                    <span class="amz-stat-label">পছন্দের বই</span>
                    <span class="amz-stat-sub">{{ $wishCount > 0 ? 'সংরক্ষিত তালিকা' : 'পরে কেনার জন্য' }}</span>
                </button>
                <button type="button" class="amz-stat-card" style="--i:3; --st:#d97706" onclick="openSectionPanel('payments')">
                    <div class="acc-stat-top">
                        <span class="amz-stat-value" data-count="{{ (int) round($walletBalance) }}" data-prefix="৳">৳{{ number_format($walletBalance, 0) }}</span>
                        <svg class="acc-spark" viewBox="0 0 64 24" aria-hidden="true"><path d="M2 20 C14 14, 24 16, 36 9 C46 4, 54 7, 62 2"/></svg>
                    </div>
                    <span class="amz-stat-label">ওয়ালেট ও রয়্যালটি</span>
                    <span class="amz-stat-sub">{{ $monthlyRoyalty > 0 ? 'এ মাসে ৳' . number_format($monthlyRoyalty, 0) : 'পেমেন্ট হিসাব' }}</span>
                </button>
            </div>

            {{-- Profile completion with animated SVG gauge --}}
            <section class="acc-profile-card {{ $kycPercent >= 100 ? 'is-complete' : '' }}">
                <div class="acc-ring" style="--p: {{ $kycPercent }}" role="img" aria-label="প্রোফাইল {{ $kycPercent }}% সম্পন্ন">
                    <svg class="acc-ring-svg" viewBox="0 0 84 84" aria-hidden="true">
                        <circle class="acc-ring-bg" cx="42" cy="42" r="36"/>
                        <circle class="acc-ring-fg" cx="42" cy="42" r="36" stroke-dasharray="226.2" stroke-dashoffset="{{ round(226.2 * (1 - $kycPercent / 100), 2) }}"/>
                    </svg>
                    <span><b data-count="{{ $kycPercent }}">{{ $kycPercent }}</b>%</span>
                </div>
                <div class="acc-profile-body">
                    <h2 class="acc-card-title">
                        @if($kycPercent >= 100) প্রোফাইল সম্পূর্ণ @else প্রোফাইল {{ $kycPercent }}% সম্পন্ন @endif
                    </h2>
                    <p class="acc-muted mb-2">
                        {{ $kycPercent >= 100 ? 'সব তথ্য দেওয়া আছে।' : 'সম্পন্ন করলে ভেরিফায়েড ও রয়্যালটি সুবিধা চালু হবে।' }}
                    </p>
                    @if($kycPercent < 100 && !empty($kycMissing))
                        <div class="acc-chips" aria-label="বাকি তথ্য">
                            @foreach($kycMissing as $key => $missing)
                                <button type="button" class="acc-chip" data-missing="{{ $key }}" onclick="openKycField('{{ $key }}')">{{ $missing }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>
                <button type="button" class="{{ $kycPercent >= 100 ? 'amz-btn-silver' : 'amz-btn-gold' }} acc-profile-cta" onclick="openSectionPanel('kyc')">
                    {{ $kycPercent >= 100 ? 'প্রোফাইল দেখুন' : 'এখনই পূরণ করুন' }}
                </button>
            </section>

            {{-- Latest order with a live progress line --}}
            @if(isset($lastOrder) && $lastOrder)
                @php
                    $lastStatus = (string) $lastOrder->status;
                    $lastStage = $orderStage($lastStatus);
                    $lastStopped = in_array($lastStatus, ['cancelled', 'returned'], true);
                    $lastCover = $coverUrl($lastOrder->book?->cover_image);
                @endphp
                <section class="acc-feature-card">
                    <div class="acc-feature-head">
                        <span class="acc-eyebrow">সর্বশেষ অর্ডার</span>
                        <span class="acc-order-no">#{{ $lastOrder->order_number ?: $lastOrder->id }}</span>
                        <span class="acc-muted">{{ $lastOrder->created_at->format('d M, Y') }}</span>
                        <span class="acc-status is-{{ $orderTone($lastStatus) }}">{{ $orderStatusBn[$lastStatus] ?? ucfirst($lastStatus) }}</span>
                    </div>
                    <div class="acc-feature-body">
                        <div class="acc-media">
                            <div class="acc-cover">
                                @if($lastCover)
                                    <img src="{{ $lastCover }}" alt="{{ $lastOrder->book->title }}" loading="lazy">
                                @else
                                    <span>{{ $initial($lastOrder->book?->title) }}</span>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <h3 class="acc-item-title">{{ $lastOrder->book?->title ?? ($lastOrder->lineItems()[0]['title'] ?? 'অর্ডার') }}</h3>
                                <span class="acc-muted d-block">{{ $lastOrder->quantity ?? 1 }} কপি · ৳{{ number_format($lastOrder->total_amount ?? 0) }}</span>
                                @unless($lastStopped)
                                    <ol class="acc-track" style="--stage: {{ $lastStage }}" aria-label="অর্ডারের অগ্রগতি">
                                        @foreach(['অর্ডার', 'নিশ্চিত', 'পথে', 'পৌঁছেছে'] as $i => $step)
                                            <li class="{{ $i + 1 <= $lastStage ? 'is-done' : '' }}">{{ $step }}</li>
                                        @endforeach
                                    </ol>
                                @endunless
                            </div>
                        </div>
                        <div class="acc-actions">
                            <a href="{{ route('order.track', ['order_number' => $lastOrder->order_number ?: $lastOrder->id]) }}" class="amz-btn-gold">ট্র্যাক করুন</a>
                            <button type="button" class="amz-btn-silver" onclick="viewOrderModal({{ $lastOrder->id }})">বিবরণ</button>
                        </div>
                    </div>
                </section>
            @endif

            {{-- Continue reading --}}
            @if($recentReading && $recentReading->ebook)
                @php $readCover = $coverUrl($recentReading->ebook->cover_image); @endphp
                <section class="acc-feature-card is-reading">
                    <div class="acc-feature-body">
                        <div class="acc-media">
                            <div class="acc-cover">
                                @if($readCover)
                                    <img src="{{ $readCover }}" alt="{{ $recentReading->ebook->title }}" loading="lazy">
                                @else
                                    <span>{{ $initial($recentReading->ebook->title) }}</span>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <span class="acc-eyebrow is-green">পড়া চালিয়ে যান</span>
                                <h3 class="acc-item-title">{{ $recentReading->ebook->title }}</h3>
                                <span class="acc-muted">{{ $recentReading->ebook->author_name ?? $recentReading->ebook->author?->name ?? 'আইডিয়া প্রকাশন' }}</span>
                            </div>
                        </div>
                        <div class="acc-actions">
                            <a href="{{ route('ebook.read', $recentReading->ebook->slug ?: $recentReading->ebook->id) }}" class="amz-btn-gold">পড়ুন</a>
                            <button type="button" class="amz-btn-silver" onclick="openSectionPanel('digitalServices')">সব ই-বুক</button>
                        </div>
                    </div>
                </section>
            @endif

            {{-- Sections: each card shows its own live state & dynamic action label --}}
            @php
                $cards = [
                    ['orders', 'অর্ডার ও ট্র্যাকিং', 'অর্ডার, ট্র্যাকিং ও চালান', $ordersCount ? $ordersCount . 'টি অর্ডার' : 'অর্ডার নেই', $ordersCount ? 'info' : 'idle', '#2563eb', $ordersCount ? 'দেখুন' : 'খুলুন'],
                    ['digitalServices', 'ই-বুক ও লাইব্রেরি', 'সংগ্রহের ডিজিটাল বই', $ebooksCount ? $ebooksCount . 'টি ই-বুক' : 'সংগ্রহ খালি', $ebooksCount ? 'ok' : 'idle', '#059669', $ebooksCount ? 'পড়ুন' : 'দেখুন'],
                    ['wishlist', 'পছন্দের তালিকা', 'সংরক্ষিত বইয়ের তালিকা', $wishCount ? $wishCount . 'টি বই' : 'তালিকা খালি', $wishCount ? 'info' : 'idle', '#db2777', 'দেখুন'],
                    ['addresses', 'ডেলিভারি ঠিকানা', 'ঠিকানা যোগ ও পরিবর্তন', $hasAddress ? ($defaultAddress['district'] ?: 'ঠিকানা আছে') : 'ঠিকানা নেই', $hasAddress ? 'ok' : 'wait', '#0d9488', $hasAddress ? 'পরিবর্তন' : 'যোগ করুন'],
                    ['loginSecurity', 'লগইন ও নিরাপত্তা', 'নাম, মোবাইল, ইমেইল ও পাসওয়ার্ড', $phoneVerified ? 'যাচাইকৃত' : 'যাচাই বাকি', $phoneVerified ? 'ok' : 'wait', '#475569', $phoneVerified ? 'পরিচালনা' : 'যাচাই করুন'],
                    ['kyc', 'প্রোফাইল ও কেওয়াইসি', 'পরিচয়, ভূমিকা ও পেমেন্ট তথ্য', $kycPercent . '% সম্পন্ন', $kycPercent >= 100 ? 'ok' : 'wait', '#4f46e5', $kycPercent >= 100 ? 'দেখুন' : 'সম্পূর্ণ করুন'],
                    ['payments', 'ওয়ালেট ও রয়্যালটি', 'ব্যালেন্স ও রয়্যালটি হিসাব', '৳' . number_format($walletBalance, 0), $walletBalance > 0 ? 'ok' : 'idle', '#d97706', 'বিস্তারিত'],
                    ['libraryGrant', 'পাঠাগারে বই অনুদান', 'আবেদন ও প্রাপ্তিস্বীকার', $libraryCount ? $libraryCount . 'টি আবেদন' : 'আবেদন চালু', $libraryCount ? 'info' : 'idle', '#16a34a', $libraryCount ? 'দেখুন' : 'আবেদন করুন'],
                    ['customerService', 'গ্রাহক সেবা ও সহায়তা', 'ফোন, হোয়াটসঅ্যাপ ও সহায়তা', 'সর্বদা সচল', 'ok', '#9333ea', 'যোগাযোগ'],
                ];
            @endphp
            <div class="amz-cards-grid">
                @foreach($cards as $n => [$key, $title, $summary, $meta, $tone, $color, $ctaLabel])
                    <button type="button" class="amz-service-card" style="--i: {{ $n + 4 }}; --tone: {{ $color }}" onclick="openSectionPanel('{{ $key }}')">
                        <span class="acc-card-wave" aria-hidden="true"><span></span><span></span><span></span></span>
                        <span class="amz-card-headline">{{ $title }}</span>
                        <span class="amz-card-summary">{{ $summary }}</span>
                        <span class="acc-card-foot">
                            <span class="acc-meta is-{{ $tone }}">{{ $meta }}</span>
                            <span class="acc-open">{{ $ctaLabel }}</span>
                        </span>
                    </button>
                @endforeach
            </div>

            {{-- Recommended books --}}
            @if(isset($recommendedBooks) && $recommendedBooks->isNotEmpty())
                <section class="acc-reco">
                    <div class="acc-section-head">
                        <div>
                            <h2 class="acc-card-title">আপনার জন্য বাছাই করা বই</h2>
                            <span class="acc-muted">জনপ্রিয় ও নির্বাচিত প্রকাশনা</span>
                        </div>
                        <a href="{{ route('book.index') }}" class="amz-btn-silver acc-btn-sm">সব বই</a>
                    </div>
                    <div class="acc-reco-grid">
                        @foreach($recommendedBooks->take(4) as $recBook)
                            @php
                                $recCoverUrl = $coverUrl($recBook->cover_image);
                                $recBookUrl = route('book.show', $recBook->slug ?: $recBook->id);
                            @endphp
                            <article class="acc-book">
                                <a href="{{ $recBookUrl }}" class="acc-book-cover">
                                    @if($recCoverUrl)
                                        <img src="{{ $recCoverUrl }}" alt="{{ $recBook->title }}" loading="lazy">
                                    @else
                                        <span>{{ $initial($recBook->title) }}</span>
                                    @endif
                                </a>
                                <a href="{{ $recBookUrl }}" class="acc-book-title" title="{{ $recBook->title }}">{{ $recBook->title }}</a>
                                <span class="acc-muted acc-ellipsis">{{ $recBook->author_name ?? 'আইডিয়া প্রকাশন' }}</span>
                                <div class="acc-book-foot">
                                    <strong>৳{{ number_format($recBook->discount_price ?: $recBook->price) }}</strong>
                                    <a href="{{ $recBookUrl }}" class="amz-btn-gold acc-btn-sm">অর্ডার</a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

        </div> {{-- END mainAccountHubView --}}

        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        {{-- VIEW 2: SUB-PAGE PANELS                                               --}}
        {{-- ═════════════════════════════════════════════════════════════════════ --}}

        <!-- PANEL 1: Your Orders -->
        <div class="amz-subpage-panel {{ $activeTab === 'orders' ? 'active' : '' }}" id="panel_orders" style="{{ $activeTab === 'orders' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <div class="acc-panel-head">
                <div>
                    <h2 class="amz-main-title">অর্ডার ও ট্র্যাকিং</h2>
                </div>
                <span class="acc-count-pill">মোট {{ $myOrders->total() ?? 0 }}টি</span>
            </div>

            @if($sellsHere)
                <p class="acc-sell-note">এখানে শুধু আপনার নিজের কেনা অর্ডার থাকে। আপনার বিক্রি দেখতে <a href="{{ route('subadmin.bills.index') }}">আমার বিক্রি</a>, নতুন বিক্রি করতে <a href="{{ route('subadmin.quick') }}">দ্রুত বিক্রি</a> খুলুন।</p>
            @endif
            <form action="{{ route('my-account') }}" method="GET" class="acc-filter-bar">
                <input type="hidden" name="tab" value="orders">
                <input type="search" name="order_search" class="form-control form-control-sm acc-filter-input" aria-label="অর্ডার খুঁজুন" placeholder="অর্ডার নম্বর বা পণ্যের নাম" value="{{ $orderSearch ?? '' }}">
                <select name="order_status" class="form-select form-select-sm acc-filter-select" onchange="this.form.submit()">
                    <option value="all">সব অবস্থা</option>
                    @foreach($orderStatusBn as $stKey => $stLabel)
                        <option value="{{ $stKey }}" @selected(($orderStatus ?? '') === $stKey)>{{ $stLabel }}</option>
                    @endforeach
                </select>
                <button type="submit" class="amz-btn-gold acc-btn-sm">খুঁজুন</button>
                @if(!empty($orderSearch) || (!empty($orderStatus) && $orderStatus !== 'all'))
                    <a href="{{ route('my-account', ['tab' => 'orders']) }}" class="amz-btn-silver acc-btn-sm">রিসেট</a>
                @endif
            </form>

            @if($myOrders->count() > 0)
                <div class="d-flex flex-column gap-3">
                    @foreach($myOrders as $order)
                        <div class="amz-order-card">
                            <div class="amz-order-header">
                                <div>
                                    <span>অর্ডারের তারিখ</span>
                                    <strong>{{ \App\Support\Bn::date($order->created_at) }}</strong>
                                </div>
                                <div>
                                    <span>মোট মূল্য</span>
                                    <strong>৳@bn(number_format($order->total_amount ?? 0))</strong>
                                    <span>{{ in_array($order->status, \App\Support\OrderEffects::DEAD, true) ? '' : ['paid' => 'টাকা পেয়েছি', 'partial' => 'বাকি ৳' . \App\Support\Bn::num($order->amountDue()), 'verify' => 'TrxID মিলিয়ে দেখছি', 'refunded' => 'টাকা ফেরত দেওয়া হয়েছে', 'due' => ($order->payment_method ?: 'cod') === 'cod' ? 'হাতে পেয়ে দেবেন' : 'টাকা এখনো পাইনি'][\App\Support\OrderPayment::state($order)] }}</span>
                                </div>
                                <div>
                                    <span>প্রাপক</span>
                                    <strong>{{ $order->customer_name ?? $user->name }}</strong>
                                </div>
                                <div class="text-end">
                                    <span>অর্ডার নম্বর: {{ $order->order_number ?? $order->id }}</span>
                                    <span class="acc-status is-{{ $orderTone((string) $order->status) }} ms-2">{{ $orderStatusBn[$order->status] ?? ucfirst($order->status) }}</span>
                                </div>
                            </div>
                            <div class="amz-order-body">
                                <ul class="acc-lines">
                                    @foreach($orderLines[$order->id] ?? [] as $line)
                                        <li>
                                            <span class="acc-line-cover">@if($line['cover'])<img src="{{ $line['cover'] }}" alt="" loading="lazy">@else<span class="acc-cover-fallback">{{ $initial($line['title']) }}</span>@endif</span>
                                            <span class="min-w-0">
                                                @if($line['url'])<a href="{{ $line['url'] }}">{{ $line['title'] }}</a>@else<b>{{ $line['title'] }}</b>@endif
                                                <small>{{ $line['format'] === 'hardcover' ? 'হার্ডকভার · ' : '' }}@bn($line['qty'])টি{{ $line['price'] !== null ? ' × ৳' . \App\Support\Bn::num(number_format($line['price'])) : '' }}@if(! empty($line['arrives'])) · আসবে {{ $line['arrives'] }}@endif</small>
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                                <div class="d-flex flex-column gap-2 text-end flex-shrink-0">
                                    <button type="button" class="amz-btn-gold acc-btn-sm" onclick="viewOrderModal({{ $order->id }})">
                                        অর্ডারের বিবরণ
                                    </button>
                                    <a href="{{ route('order.track', ['order_number' => $order->order_number ?: $order->id]) }}" class="amz-btn-silver acc-btn-sm">
                                        {{ $order->amountDue() > 0 && ! in_array($order->payment_method ?: 'cod', ['cod'], true) ? 'টাকা দিন বা ট্র্যাক করুন' : 'কোথায় আছে দেখুন' }}
                                    </a>
                                    @php $again = array_values(array_filter(array_column($orderLines[$order->id] ?? [], 'cart'))); @endphp
                                    @if($again)
                                        <button type="button" class="amz-btn-silver acc-btn-sm" data-reorder="{{ json_encode($again, JSON_UNESCAPED_UNICODE) }}">আবার কিনুন</button>
                                    @endif
                                </div>
                            </div>
                            @if($order->cancel_reason && $order->status === 'cancelled')
                                <p class="acc-order-note">বাতিলের কারণ: {{ $order->cancel_reason }}</p>
                            @endif
                            @if($order->return_status)
                                <p class="acc-order-note">ফেরতের আবেদন: {{ ['asked' => 'দেখা হচ্ছে', 'approved' => 'মেনে নেওয়া হয়েছে', 'refused' => 'মানা হয়নি'][$order->return_status] ?? $order->return_status }}</p>
                            @endif
                            @if($order->canBeCancelledByBuyer() || $order->canAskForReturn())
                                @php $isCancel = $order->canBeCancelledByBuyer(); @endphp
                                <details class="acc-order-more">
                                    <summary>{{ $isCancel ? 'অর্ডার বাতিল করুন' : 'ফেরত দিতে চাই' }}</summary>
                                    <form method="POST" action="{{ route($isCancel ? 'order.cancel' : 'order.return', $order->order_number) }}">
                                        @csrf
                                        <input name="reason" class="form-control form-control-sm" maxlength="300" aria-label="কারণ" placeholder="{{ $isCancel ? 'কারণ (না লিখলেও চলবে)' : 'কী সমস্যা হয়েছে লিখুন' }}" @required(! $isCancel)>
                                        <button class="acc-btn-danger-soft acc-btn-sm">{{ $isCancel ? 'বাতিল করুন' : 'আবেদন পাঠান' }}</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @endforeach

                    <div class="mt-3">
                        {{ $myOrders->appends(array_merge(request()->query(), ['tab' => 'orders']))->links() }}
                    </div>
                </div>
            @else
                <div class="acc-empty-box">
                    <div class="acc-empty-orb" aria-hidden="true"><span></span></div>
                    <h5>কোনো অর্ডার পাওয়া যায়নি</h5>
                    <a href="{{ route('book.index') }}" class="amz-btn-gold">বই ব্রাউজ করুন</a>
                </div>
            @endif
        </div>

        <!-- PANEL 2: Login & Security -->
        <div class="amz-subpage-panel {{ $activeTab === 'loginSecurity' ? 'active' : '' }}" id="panel_loginSecurity" style="{{ $activeTab === 'loginSecurity' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <h2 class="amz-main-title mb-3">লগইন ও নিরাপত্তা</h2>
            
            <div class="card p-4 border rounded-3 bg-white" style="max-width: 760px;">
                <div class="amz-security-row">
                    <div>
                        <div class="amz-security-label">নাম</div>
                        <div class="amz-security-value">{{ $user->name }}</div>
                    </div>
                    <button type="button" class="amz-btn-silver acc-btn-sm" onclick="accToggle('editProfileBox', 'name')">সম্পাদনা</button>
                </div>

                <div class="amz-security-row">
                    <div>
                        <div class="amz-security-label">ইমেইল
                            @if($emailMissing)
                                <span class="acc-status is-wait">যুক্ত নেই</span>
                            @elseif(filled($user->email_verified_at))
                                <span class="acc-status is-ok">যাচাইকৃত</span>
                            @endif
                        </div>
                        <div class="amz-security-value">{{ $emailMissing ? 'যুক্ত নেই' : $user->email }}</div>
                    </div>
                    <button type="button" class="amz-btn-silver acc-btn-sm" onclick="accToggle('editProfileBox', 'email')">{{ $emailMissing ? 'যোগ করুন' : 'সম্পাদনা' }}</button>
                </div>

                <div class="amz-security-row">
                    <div>
                        <div class="amz-security-label">মোবাইল নম্বর
                            <span class="acc-status {{ $phoneVerified ? 'is-ok' : 'is-wait' }}">{{ $phoneVerified ? 'যাচাইকৃত' : 'যাচাই বাকি' }}</span>
                        </div>
                        <div class="amz-security-value">{{ $user->phone }}</div>
                    </div>
                    <button type="button" class="amz-btn-silver acc-btn-sm" onclick="accToggle('editProfileBox', 'phone')">সম্পাদনা</button>
                </div>

                <div class="amz-security-row">
                    <div>
                        <div class="amz-security-label">পাসওয়ার্ড</div>
                        <div class="amz-security-value">••••••••</div>
                    </div>
                    <button type="button" class="amz-btn-silver acc-btn-sm" onclick="accToggle('editPasswordBox', 'current_password')">পরিবর্তন</button>
                </div>
            </div>

            {{-- Inline Edit Profile Box --}}
            <div id="editProfileBox" class="card p-4 border rounded-3 bg-white mt-3 acc-collapse {{ $errors->hasAny(['name', 'phone', 'email', 'phone_otp', 'avatar']) ? 'is-open' : '' }}" style="max-width: 760px;">
                <h5 class="fw-semibold text-dark mb-3 border-bottom pb-2">নাম, ইমেইল ও ফোন নম্বর আপডেট</h5>
                <form action="{{ route('my-account.profile.update') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">প্রোফাইল ছবি</label>
                        <input type="file" name="avatar" class="form-control" accept="image/*">
                        @error('avatar')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">পূর্ণ নাম *</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name', $user->name) }}" required>
                        @error('name')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">মোবাইল ফোন নম্বর *</label>
                        <input type="text" name="phone" id="profilePhone" class="form-control" value="{{ old('phone', $user->phone) }}" data-original="{{ $user->phone }}" required>
                        @error('phone')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3" id="phoneOtpBox" style="display: none;">
                        <label class="form-label fw-semibold small text-dark">নতুন নম্বরের যাচাই কোড *</label>
                        <div class="input-group">
                            <input type="text" name="phone_otp" class="form-control" inputmode="numeric" maxlength="6" autocomplete="one-time-code">
                            <button type="button" class="amz-btn-silver acc-btn-sm" id="phoneOtpSend" data-url="{{ route('my-account.phone.send-otp') }}" data-token="{{ csrf_token() }}">কোড পাঠান</button>
                        </div>
                        <small class="text-muted d-block mt-1" id="phoneOtpMsg" style="font-size: 11px;">নতুন নম্বরে পাঠানো ৬ সংখ্যার কোড দিন।</small>
                        @error('phone_otp')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <script>
                        (function () {
                            var phone = document.getElementById('profilePhone'), box = document.getElementById('phoneOtpBox');
                            var send = document.getElementById('phoneOtpSend'), msg = document.getElementById('phoneOtpMsg');
                            if (!phone || !box) return;
                            var digits = function (v) { return String(v || '').replace(/\D/g, '').slice(-10); };
                            var toggle = function () { box.style.display = digits(phone.value) !== digits(phone.dataset.original) ? '' : 'none'; };
                            phone.addEventListener('input', toggle); toggle();
                            send.addEventListener('click', function () {
                                send.disabled = true;
                                send.classList.add('is-loading');
                                var fd = new FormData(); fd.append('_token', send.dataset.token); fd.append('phone', phone.value);
                                fetch(send.dataset.url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                                    .then(function (r) {
                                        return r.json().then(function (j) {
                                            msg.textContent = j.message || (r.ok ? 'কোড পাঠানো হয়েছে।' : 'কোড পাঠানো যায়নি।');
                                            msg.className = 'small d-block mt-1 ' + (r.ok && j.success !== false ? 'text-success' : 'text-danger');
                                        });
                                    })
                                    .catch(function () {
                                        msg.textContent = 'কোড পাঠানো যায়নি, আবার চেষ্টা করুন।';
                                        msg.className = 'small d-block mt-1 text-danger';
                                    })
                                    .then(function () {
                                        send.classList.remove('is-loading');
                                        setTimeout(function () { send.disabled = false; }, 30000);
                                    });
                            });
                        })();
                    </script>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">ইমেইল ঠিকানা</label>
                        <input type="email" name="email" class="form-control" value="{{ old('email', $emailMissing ? '' : $user->email) }}">
                        @error('email')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="amz-btn-gold">সংরক্ষণ করুন</button>
                        <button type="button" class="amz-btn-silver" onclick="accToggle('editProfileBox')">বাতিল</button>
                    </div>
                </form>
            </div>

            {{-- Inline Change Password Box --}}
            <div id="editPasswordBox" class="card p-4 border rounded-3 bg-white mt-3 acc-collapse {{ $errors->hasAny(['current_password', 'password']) ? 'is-open' : '' }}" style="max-width: 760px;">
                <h5 class="fw-semibold text-dark mb-3 border-bottom pb-2">পাসওয়ার্ড পরিবর্তন</h5>
                <form action="{{ route('my-account.password.update') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">বর্তমান পাসওয়ার্ড *</label>
                        <div class="input-group">
                            <input type="password" name="current_password" class="form-control" required>
                            <button type="button" class="amz-btn-silver acc-btn-sm" onclick="accTogglePass(this)">দেখুন</button>
                        </div>
                        @error('current_password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">নতুন পাসওয়ার্ড *</label>
                        <div class="input-group">
                            <input type="password" name="password" class="form-control" required>
                            <button type="button" class="amz-btn-silver acc-btn-sm" onclick="accTogglePass(this)">দেখুন</button>
                        </div>
                        @error('password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">নতুন পাসওয়ার্ড নিশ্চিত করুন *</label>
                        <div class="input-group">
                            <input type="password" name="password_confirmation" class="form-control" required>
                            <button type="button" class="amz-btn-silver acc-btn-sm" onclick="accTogglePass(this)">দেখুন</button>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="amz-btn-gold">পাসওয়ার্ড পরিবর্তন করুন</button>
                        <button type="button" class="amz-btn-silver" onclick="accToggle('editPasswordBox')">বাতিল</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- PANEL 3: Delivery Addresses -->
        <div class="amz-subpage-panel {{ $activeTab === 'addresses' ? 'active' : '' }}" id="panel_addresses" style="{{ $activeTab === 'addresses' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <h2 class="amz-main-title mb-3">ডেলিভারি ঠিকানা</h2>

            <div class="amz-address-grid mb-4">
                <!-- Add Address Card -->
                <button type="button" class="amz-add-address-card" onclick="toggleAddressForm()">
                    <span class="acc-add-title">{{ $hasAddress ? 'ঠিকানা পরিবর্তন' : 'নতুন ঠিকানা যোগ করুন' }}</span>
                </button>

                <!-- Default Address Card -->
                <div class="amz-address-card">
                    <span class="badge bg-light text-secondary border position-absolute top-0 end-0 m-3">ডিফল্ট</span>
                    <strong class="text-dark fs-6 d-block mb-1">{{ $defaultAddress['name'] ?? $user->name }}</strong>
                    <div class="text-secondary small mb-2">
                        {{ $defaultAddress['address'] ?: 'কোনো সড়ক ঠিকানা দেওয়া নেই' }}<br>
                        {{ $defaultAddress['thana'] ? $defaultAddress['thana'].', ' : '' }}{{ $defaultAddress['district'] }}<br>
                        ফোন: {{ $defaultAddress['phone'] ?? $user->phone }}
                    </div>
                    <div class="mt-auto pt-2 border-top">
                        <button type="button" class="amz-btn-silver acc-btn-sm" onclick="toggleAddressForm()">সম্পাদনা</button>
                    </div>
                </div>
            </div>

            <!-- Address Form Box -->
            <div id="amzAddressFormBox" class="card p-4 border rounded-3 bg-white acc-collapse {{ $errors->hasAny(['district', 'address', 'thana']) ? 'is-open' : '' }}" style="max-width: 700px;">
                <h5 class="fw-semibold text-dark mb-3 border-bottom pb-2">ডেলিভারি ঠিকানা আপডেট</h5>
                <form action="{{ route('my-account.address.update') }}" method="POST">
                    @csrf
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">পূর্ণ নাম *</label>
                            <input type="text" name="name" class="form-control" value="{{ old('name', $defaultAddress['name'] ?? $user->name) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">ফোন নম্বর *</label>
                            <input type="text" name="phone" class="form-control" value="{{ old('phone', $defaultAddress['phone'] ?? $user->phone) }}" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">জেলা *</label>
                            <input type="text" name="district" class="form-control" placeholder="জেলা" value="{{ old('district', $defaultAddress['district'] ?? '') }}" required>
                            @error('district')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">থানা / উপজেলা</label>
                            <input type="text" name="thana" class="form-control" placeholder="থানা / উপজেলা" value="{{ old('thana', $defaultAddress['thana'] ?? '') }}">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-dark">বিস্তারিত ঠিকানা *</label>
                        <textarea name="address" class="form-control" rows="3" placeholder="বিস্তারিত ঠিকানা" required>{{ old('address', $defaultAddress['address'] ?? '') }}</textarea>
                        @error('address')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="amz-btn-gold">ঠিকানা সংরক্ষণ করুন</button>
                        <button type="button" class="amz-btn-silver" onclick="toggleAddressForm()">বাতিল</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- PANEL 4: Digital Services & E-Books -->
        <div class="amz-subpage-panel {{ $activeTab === 'digitalServices' ? 'active' : '' }}" id="panel_digitalServices" style="{{ $activeTab === 'digitalServices' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <div class="acc-panel-head">
                <h2 class="amz-main-title">ই-বুক ও লাইব্রেরি</h2>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    @if($myEbooks->count() > 5)
                        <input type="search" id="ebookFilterInput" class="form-control form-control-sm acc-filter-input" placeholder="ই-বুক খুঁজুন" aria-label="ই-বুক খুঁজুন" oninput="accFilterEbooks(this.value)">
                    @endif
                    @if($myEbooks->contains('keep', true))
                        <a href="{{ route('ebook.offline', [], false) }}" class="rk-btn"><i class="fa-solid fa-book" aria-hidden="true"></i> অফলাইন তাক</a>
                    @endif
                    <a href="{{ route('ebook.index') }}" class="rk-btn"><i class="fa-solid fa-store" aria-hidden="true"></i> ই-বুক স্টোর</a>
                </div>
            </div>
            <div class="shelf-msg" id="shelfMsg" role="status" hidden></div>

            @foreach($waitingEbooks as $wb)
                <div class="shelf-wait"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> <span><strong>{{ $wb->title }}</strong>: পেমেন্ট যাচাই হচ্ছে। যাচাই হলেই এখানে খুলে যাবে।</span></div>
            @endforeach

            @if($myEbooks->isNotEmpty())
                <div class="shelf-grid" id="ebookCardsGrid">
                    @foreach($myEbooks as $item)
                        @php $eb = $item->ebook; $ebSlug = $eb->slug ?: $eb->id; $ebAuthor = $eb->author?->name ?: ($eb->author_name ?: 'আইডিয়া প্রকাশন'); @endphp
                        <article class="shelf-card acc-ebook-item" data-title="{{ mb_strtolower($eb->title . ' ' . $ebAuthor) }}">
                            <div class="shelf-cover">
                                @if($eb->cover_url)<img src="{{ $eb->cover_url }}" alt="" loading="lazy" width="96" height="144" onerror="this.remove()">@endif
                                <span aria-hidden="true">{{ $eb->title }}</span>
                            </div>
                            <div class="shelf-info">
                                <h3>{{ $eb->title }}</h3>
                                <p>{{ $ebAuthor }}{{ $item->kind ? ' · ' . strtoupper($item->kind) : '' }}</p>
                                @if($item->state === 'read')
                                    @if($item->percent > 0)
                                        <div class="shelf-bar" role="progressbar" aria-label="পড়া হয়েছে" aria-valuenow="{{ $item->percent }}" aria-valuemin="0" aria-valuemax="100"><i style="width: {{ $item->percent }}%"></i></div>
                                        <small>{{ $item->percent >= 100 ? 'পড়া শেষ' : \App\Support\Bn::num($item->percent) . '% পড়া হয়েছে' }}</small>
                                    @endif
                                    <small class="shelf-kept" data-vault-kept="{{ $eb->id }}" hidden></small>
                                @elseif($item->state === 'soon')
                                    <small>{{ $eb->preorder_release_date ? \App\Support\Bn::date($eb->preorder_release_date) . ' থেকে পড়া যাবে' : 'প্রকাশ হলেই পড়া যাবে' }}</small>
                                @else
                                    <small>ফাইল শিগগিরই যুক্ত হবে</small>
                                @endif
                            </div>
                            @if($item->state === 'read')
                                <div class="shelf-acts">
                                    <a href="{{ route('ebook.read', $ebSlug) }}" class="rk-btn rk-btn--pri"><i class="fa-solid fa-book-open" aria-hidden="true"></i> {{ $item->percent > 0 && $item->percent < 100 ? 'চালিয়ে যান' : 'পড়ুন' }}</a>
                                    @if($item->keep)<button type="button" class="rk-btn" data-vault="{{ $eb->id }}"><i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i> <span data-vault-text>অফলাইনে রাখুন</span></button>@endif
                                    @if($item->print)<a href="{{ route('ebook.read', [$ebSlug, 'print' => 1]) }}" class="rk-btn"><i class="fa-solid fa-print" aria-hidden="true"></i> প্রিন্ট</a>@endif
                                </div>
                                @if($item->marks)
                                    <details class="shelf-devices shelf-marks">
                                        <summary>@bn(count($item->marks))টি বুকমার্ক</summary>
                                        <ul>@foreach(array_reverse($item->marks) as $mk)<li><a href="{{ route('ebook.read', [$ebSlug, 'bm' => $mk['id']]) }}" data-color="{{ $mk['color'] }}"><strong>{{ \App\Support\EbookBookmarks::name($mk) }}</strong>@if($mk['page'] && \App\Support\EbookBookmarks::name($mk) !== 'পৃষ্ঠা ' . \App\Support\Bn::num($mk['page']))<small>পৃষ্ঠা {{ \App\Support\Bn::num($mk['page']) }}</small>@endif @if($mk['note'])<small>{{ \Illuminate\Support\Str::limit($mk['note'], 80) }}</small>@endif</a></li>@endforeach</ul>
                                    </details>
                                @endif
                                @if($item->devices)
                                    <details class="shelf-devices">
                                        <summary>@bn(count($item->devices))টি ডিভাইসে অফলাইনে আছে</summary>
                                        <ul>@foreach($item->devices as $dv)<li>{{ $dv['name'] ?? 'ডিভাইস' }} <small>{{ \App\Support\Bn::date(\Illuminate\Support\Carbon::createFromTimestamp($dv['at'] ?? time())) }}</small></li>@endforeach</ul>
                                        <button type="button" class="rk-btn rk-btn--bad" data-vault-all="{{ $eb->id }}">সব ডিভাইস থেকে সরান</button>
                                    </details>
                                @endif
                            @endif
                        </article>
                    @endforeach
                </div>
                <p class="shelf-tip">অফলাইনে রাখা বই ব্রাউজারের ভেতরেই থাকে, ফাইল হিসেবে নামে না। নেট ছাড়া পড়তে এই ব্রাউজারে <strong>{{ preg_replace('#^https?://#', '', route('ebook.offline')) }}</strong> খুলুন।</p>
            @elseif($waitingEbooks->isEmpty())
                <div class="acc-empty-box">
                    <div class="acc-empty-orb" aria-hidden="true"><span></span></div>
                    <h5>কোনো ই-বুক নেই</h5>
                    <a href="{{ route('ebook.index') }}" class="rk-btn rk-btn--pri">ই-বুক স্টোর দেখুন</a>
                </div>
            @endif
        </div>

        <!-- PANEL 5: Wishlist / Saved Books -->
        <div class="amz-subpage-panel {{ $activeTab === 'wishlist' ? 'active' : '' }}" id="panel_wishlist" style="{{ $activeTab === 'wishlist' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <div class="acc-panel-head">
                <h2 class="amz-main-title">পছন্দের তালিকা</h2>
                <span class="acc-count-pill" id="wishlistCountPill">@bn($wishCount)টি</span>
            </div>

            @if($wishlistItems->count() > 0 || $wishProducts->count() > 0)
                <div class="row g-3" id="wishlistGrid">
                    @foreach($wishProducts as $wp)
                        <div class="col-md-6 col-lg-4">
                            <div class="card h-100 border rounded-3 p-3 bg-white"><div class="d-flex gap-3">
                                <img src="{{ $wp->image_url }}" alt="" loading="lazy" style="width: 68px; height: 92px; object-fit: contain; border-radius: 6px; background: #f1f5f9;">
                                <div class="flex-grow-1 min-w-0">
                                    <h4 class="fw-semibold text-dark mb-1 text-truncate" style="font-size: 14.5px;">{{ $wp->title }}</h4>
                                    <div class="fw-bold text-dark mb-2">৳@bn(number_format($wp->final_price))</div>
                                    <div class="d-flex gap-2"><a href="{{ route('products.show', ['type' => $wp->type, 'slug' => $wp->slug]) }}" class="amz-btn-gold acc-btn-sm">দেখুন</a>
                                        <form method="POST" action="{{ route('products.wish', $wp->id) }}">@csrf<button class="acc-btn-danger-soft acc-btn-sm">বাদ দিন</button></form></div>
                                </div>
                            </div></div>
                        </div>
                    @endforeach
                    @foreach($wishlistItems as $item)
                        @if($item->book)
                            <div class="col-md-6 col-lg-4" data-wishlist-card="{{ $item->id }}">
                                <div class="card h-100 border rounded-3 p-3 bg-white">
                                    <div class="d-flex gap-3">
                                        <div style="width: 68px; height: 92px; background: #f1f5f9; border-radius: 6px; overflow: hidden; flex-shrink: 0;">
                                            @if($item->book->cover_image)
                                                <img src="{{ str_starts_with($item->book->cover_image, 'http') ? $item->book->cover_image : asset('storage/' . ltrim($item->book->cover_image, '/')) }}" alt="{{ $item->book->title }}" class="w-100 h-100 object-fit-cover">
                                            @else
                                                <div class="acc-cover-fallback">{{ $initial($item->book->title) }}</div>
                                            @endif
                                        </div>
                                        <div class="flex-grow-1 min-w-0">
                                            <h4 class="fw-semibold text-dark mb-1 text-truncate" style="font-size: 14.5px;">{{ $item->book->title }}</h4>
                                            <small class="text-muted d-block mb-1">{{ $item->book->author_name ?? 'আইডিয়া প্রকাশন' }}</small>
                                            <div class="fw-bold text-dark mb-2">৳{{ number_format($item->book->discount_price ?: $item->book->price) }}</div>
                                            <div class="d-flex gap-2">
                                                <a href="{{ route('book.show', $item->book->slug ?: $item->book->id) }}" class="amz-btn-gold acc-btn-sm">দেখুন</a>
                                                <form action="{{ route('my-account.wishlist.remove', $item->id) }}" method="POST" onsubmit="return accRemoveWishlist(event, this, {{ $item->id }})">
                                                    @csrf
                                                    <button type="submit" class="acc-btn-danger-soft acc-btn-sm">বাদ দিন</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @else
                <div class="acc-empty-box">
                    <div class="acc-empty-orb" aria-hidden="true"><span></span></div>
                    <h5>পছন্দের তালিকা খালি</h5>
                    <a href="{{ route('book.index') }}" class="amz-btn-gold">বই ব্রাউজ করুন</a>
                </div>
            @endif
        </div>

        <!-- PANEL 6: Payments & Royalties -->
        <div class="amz-subpage-panel {{ $activeTab === 'payments' ? 'active' : '' }}" id="panel_payments" style="{{ $activeTab === 'payments' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <h2 class="amz-main-title mb-3">ওয়ালেট, পয়েন্ট ও রয়্যালটি</h2>

            @php $pointWorth = (float) \App\Support\CartPricing::settings()['points_value']; @endphp
            <div class="card p-3 border rounded-3 bg-white mb-3" style="max-width: 760px;">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <div><small class="text-muted d-block">আমার পয়েন্ট</small><strong class="fs-4">@bn((int) $user->loyalty_points)</strong></div>
                    <div class="small text-secondary">প্রতি ৳১০০ কেনাকাটায় ৫ পয়েন্ট, টাকা পরিশোধ হলে জমা হয়।
                        @if($pointWorth > 0)<br>১ পয়েন্ট = ৳@bn(rtrim(rtrim(number_format($pointWorth, 2, '.', ''), '0'), '.')); কার্ট পাতায় খরচ করা যায়।@endif
                    </div>
                </div>
            </div>

            @if($partner)
            <div class="card p-3 border rounded-3 bg-white mb-3" style="max-width: 760px;">
                <h3 class="h6 fw-bold mb-2">অ্যাফিলিয়েট</h3>
                @if($partner->status !== 'active')<p class="small text-danger mb-2">আপনার অ্যাফিলিয়েট হিসাব এখন বন্ধ আছে। আমাদের সঙ্গে যোগাযোগ করুন।</p>@endif
                @php $refLink = route('home', ['ref' => $partner->affiliate_code]); @endphp
                <label class="small fw-semibold mb-1" for="accRefLink">আপনার লিংক (কমিশন @bn(rtrim(rtrim((string) $partner->commission_rate, '0'), '.'))%)</label>
                <div class="input-group mb-3"><input id="accRefLink" class="form-control" value="{{ $refLink }}" readonly><button type="button" class="amz-btn-silver" onclick="accCopyText('{{ $refLink }}', this)">কপি</button></div>
                <div class="row g-2 text-center">
                    <div class="col-4"><small class="text-muted d-block">এখন পাওনা</small><strong>৳@bn(number_format((float) $partner->balance))</strong></div>
                    <div class="col-4"><small class="text-muted d-block">মোট আয়</small><strong>৳@bn(number_format((float) $partner->total_earned))</strong></div>
                    <div class="col-4"><small class="text-muted d-block">টাকা আসার অপেক্ষায়</small><strong>৳@bn(number_format((float) $affiliateOrders->filter(fn ($o) => \App\Support\OrderEffects::isLive($o) && $o->payment_status !== 'paid')->sum('commission_amount')))</strong></div>
                </div>
                @if((float) $partner->balance >= \App\Models\Affiliate::MIN_PAYOUT)
                    <form method="POST" action="{{ route('my-account.affiliate.withdraw') }}" class="d-flex flex-wrap gap-2 mt-3">@csrf
                        <input name="number" class="form-control" style="max-width: 220px" inputmode="numeric" maxlength="20" placeholder="বিকাশ নম্বর" aria-label="বিকাশ নম্বর" value="{{ $partner->payout_details }}" required>
                        <button class="amz-btn-gold">টাকা চাই</button>
                    </form>
                @else
                    <p class="small text-secondary mt-3 mb-0">৳@bn((int) \App\Models\Affiliate::MIN_PAYOUT) জমলে টাকা তোলা যাবে।</p>
                @endif
            </div>
            @endif

            <div class="acc-wallet-hero mb-3" style="max-width: 760px;">
                <div>
                    <span class="acc-wallet-eyebrow">মোট ব্যালেন্স</span>
                    <div class="acc-wallet-amount">৳{{ number_format($walletBalance, 2) }}</div>
                </div>
                <span class="acc-status is-ok">সক্রিয় হিসাব</span>
            </div>

            <div class="card p-4 border rounded-3 bg-white" style="max-width: 760px;">

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded-3 border">
                            <small class="text-muted d-block">পেমেন্ট মেথড</small>
                            <strong class="text-dark fs-6">{{ strtoupper($regData['payout_type'] ?? 'bKash') }}</strong>
                            <div class="text-secondary small">{{ $regData['payout_details'] ?? 'যুক্ত নেই' }}</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded-3 border">
                            <small class="text-muted d-block">চলতি মাসের রয়্যালটি</small>
                            <strong class="text-success fs-6">৳{{ number_format($monthlyRoyalty, 2) }}</strong>
                            <div class="text-secondary small">{{ now()->format('F Y') }}</div>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="amz-btn-gold" onclick="openSectionPanel('kyc')">
                        পেমেন্ট তথ্য আপডেট
                    </button>
                    @if(Route::has('author.royalties'))
                        <a href="{{ route('author.royalties') }}" class="amz-btn-silver">
                            রয়্যালটি বিবরণী
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <!-- PANEL 7: KYC Verification -->
        <div class="amz-subpage-panel {{ $activeTab === 'kyc' ? 'active' : '' }}" id="panel_kyc" style="{{ $activeTab === 'kyc' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <div class="card p-4 border rounded-3 bg-white" style="max-width: 820px;">
                <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                    <div>
                        <h2 class="acc-card-title">প্রোফাইল ও কেওয়াইসি</h2>
                        <span class="acc-muted">পরিচয়, ভূমিকা ও যোগাযোগের তথ্য</span>
                    </div>
                    @if($isApproved)
                        <span class="acc-status is-ok">ভেরিফায়েড অ্যাকাউন্ট</span>
                    @elseif($isPending)
                        <span class="acc-status is-wait">পর্যালোচনায় রয়েছে</span>
                    @else
                        <span class="acc-status is-idle">অসম্পূর্ণ</span>
                    @endif
                </div>

                {{-- Live meter: shows what the profile will reach once this form is saved --}}
                <div class="acc-meter" id="kycMeter"
                     data-server='@json($kycItems)'
                     data-nid-file="{{ empty($regData['nid_file']) && empty($regData['nid_back_file']) ? 0 : 1 }}"
                     data-saved="{{ $kycPercent }}">
                    <div class="acc-meter-top">
                        <span><b id="kycMeterValue">{{ $kycPercent }}</b>% সম্পন্ন</span>
                        <span class="acc-muted" id="kycMeterHint">{{ $kycPercent >= 100 ? 'সব তথ্য দেওয়া আছে' : 'নিচের তথ্য দিলে বাড়বে' }}</span>
                    </div>
                    <div class="acc-meter-bar"><span id="kycMeterFill" style="width: {{ $kycPercent }}%"></span></div>
                    <div class="acc-chips" id="kycMeterChips" aria-live="polite"></div>
                </div>

                @if($activeTab === 'kyc' && $errors->any())
                    <div class="alert alert-danger" role="alert"><ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="alert alert-danger d-none" id="kycErrorBox" role="alert" tabindex="-1"></div>

                <form action="{{ route('my-account.kyc.update') }}" method="POST" enctype="multipart/form-data" id="kycForm">
                    @csrf
                    
                    {{-- Role Selection --}}
                    @php
                        $currentRole = $user->reg_type ?: ($user->role ?: 'buyer');
                        if ($currentRole === 'customer') $currentRole = 'buyer';
                    @endphp
                    <div class="p-3 bg-light rounded-3 border mb-4">
                        <label class="form-label fw-semibold text-dark small mb-1" for="kycRequestedRoleSelect">
                            অ্যাকাউন্ট ভূমিকা *
                        </label>
                        <select name="requested_role" id="kycRequestedRoleSelect" class="form-select fw-semibold" onchange="toggleKycRoleFields(this.value)">
                            <option value="buyer" @selected($currentRole === 'buyer')>সাধারণ পাঠক / ক্রেতা</option>
                            <option value="author" @selected($currentRole === 'author')>লেখক ও গবেষক</option>
                            <option value="publisher" @selected($currentRole === 'publisher')>প্রকাশক ও প্রকাশনী</option>
                            <option value="seller" @selected($currentRole === 'seller')>সেলার / বুকশপ</option>
                        </select>
                        @error('requested_role')<div class="s3d-error">{{ $message }}</div>@enderror
                        @if($isApproved && in_array($user->role, $portalRoles, true))
                            <label class="kyc-confirm d-none" id="kycRoleConfirm" data-locked-role="{{ $user->role }}">
                                <input type="checkbox" name="confirm_role_change" value="1">
                                <span>আমি জানি, ভূমিকা বদলালে এডমিন অনুমোদন না দেওয়া পর্যন্ত আমার বর্তমান ড্যাশবোর্ড বন্ধ থাকবে।</span>
                            </label>
                        @endif
                    </div>

                    {{-- Profile Photo --}}
                    <div class="mb-4 d-flex align-items-center gap-3 p-3 rounded-3 border bg-light">
                        <div style="width: 64px; height: 64px; border-radius: 50%; overflow: hidden; background: #e2e8f0; border: 1.5px solid #cbd5e1; flex-shrink: 0;" class="d-flex align-items-center justify-content-center">
                            @if($user->avatar)
                                <img src="{{ str_starts_with($user->avatar, 'http') ? $user->avatar : asset('storage/' . ltrim($user->avatar, '/')) }}" alt="{{ $user->name }}" id="kycAvatarPreview" class="w-100 h-100 object-fit-cover">
                            @else
                                <img id="kycAvatarPreview" class="w-100 h-100 object-fit-cover d-none" alt="Preview">
                                <span id="kycAvatarPlaceholder" class="fs-4 text-secondary fw-semibold">{{ $initial($user->name) }}</span>
                            @endif
                        </div>
                        <div class="flex-grow-1">
                            <label class="form-label fw-semibold text-dark small mb-1">প্রোফাইল ছবি</label>
                            <input type="file" name="avatar" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.gif,.avif" onchange="previewKycPhoto(this)">
                            <div class="small text-muted mt-1">JPG, PNG বা WebP ছবি, সর্বোচ্চ ১০ MB</div>
                            @error('avatar')<div class="s3d-error">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    {{-- Names --}}
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold text-dark small">পুরো নাম (বাংলায়)</label>
                            <input type="text" name="name_bn" class="form-control" placeholder="বাংলা নাম" value="{{ old('name_bn', $regData['name_bn'] ?? (preg_match('/\p{Bengali}/u', (string) $user->name) ? $user->name : '')) }}">
                            <div class="small text-muted mt-1">অ্যাকাউন্টের মূল নাম বদলায় নিরাপত্তা ট্যাব থেকে।</div>
                            @error('name_bn')<div class="s3d-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold text-dark small">পুরো নাম (ইংরেজিতে)</label>
                            <input type="text" name="name_en" class="form-control" placeholder="ইংরেজি বড় বা ছোট হাতের অক্ষরে" value="{{ old('name_en', $regData['name_en'] ?? '') }}">
                            @error('name_en')<div class="s3d-error">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    {{-- Author Fields --}}
                    @php
                        $oldGenres = old('genres');
                        $genresValue = is_array($oldGenres)
                            ? implode(', ', $oldGenres)
                            : ($oldGenres ?? (is_array($regData['genres'] ?? null) ? implode(', ', $regData['genres']) : ($regData['genres'] ?? '')));
                    @endphp
                    <div id="kycAuthorFields" class="{{ $currentRole === 'author' ? '' : 'd-none' }} p-3 rounded-3 mb-3 border bg-light">
                        <div class="mb-2 pb-1 border-bottom">
                            <strong class="text-dark small">লেখক পরিচিতি</strong>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-dark small">কলমনাম / ছদ্মনাম</label>
                            <input type="text" name="pen_name" class="form-control" placeholder="ছদ্মনাম (ঐচ্ছিক)" value="{{ old('pen_name', $regData['pen_name'] ?? '') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-dark small">সাহিত্য শাখা</label>
                            <input type="text" name="genres[]" class="form-control" placeholder="কবিতা, কথাসাহিত্য, গবেষণা" value="{{ $genresValue }}">
                        </div>
                        <div class="mb-1">
                            <label class="form-label fw-semibold text-dark small">লেখক বায়ো</label>
                            <textarea name="bio" class="form-control" rows="3" placeholder="সংক্ষিপ্ত পরিচিতি">{{ old('bio', $regData['bio'] ?? '') }}</textarea>
                        </div>
                    </div>

                    {{-- Publisher Fields --}}
                    <div id="kycPublisherFields" class="{{ $currentRole === 'publisher' ? '' : 'd-none' }} p-3 rounded-3 mb-3 border bg-light">
                        <div class="mb-2 pb-1 border-bottom">
                            <strong class="text-dark small">প্রকাশনা প্রতিষ্ঠানের তথ্য</strong>
                        </div>
                        <div class="row g-3 mb-2">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold text-dark small">প্রকাশনীর নাম</label>
                                <input type="text" name="publisher_name" class="form-control" placeholder="প্রকাশনীর নাম" value="{{ old('publisher_name', $regData['publisher_name'] ?? ($regData['publishing_house_name'] ?? '')) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold text-dark small">প্রতিষ্ঠার সাল</label>
                                <input type="text" name="established" class="form-control" placeholder="প্রতিষ্ঠার সাল" value="{{ old('established', $regData['established'] ?? '') }}">
                            </div>
                        </div>
                        <div class="mb-1">
                            <label class="form-label fw-semibold text-dark small">ট্রেড লাইসেন্স নম্বর</label>
                            <input type="text" name="trade_license" class="form-control" placeholder="লাইসেন্স নম্বর" value="{{ old('trade_license', $regData['trade_license'] ?? '') }}">
                        </div>
                    </div>

                    {{-- Seller Fields --}}
                    <div id="kycSellerFields" class="{{ $currentRole === 'seller' ? '' : 'd-none' }} mb-3">
                        @include('partials.seller-fields', ['regData' => $regData, 'licenseName' => 'seller_trade_license'])
                    </div>

                    {{-- Delivery & Business Location Address --}}
                    <div class="mb-3">
                        <div class="fw-semibold text-dark small mb-2">যোগাযোগের ঠিকানা</div>
                        <div class="row g-2 mb-2">
                            @php
                                $districtValue = (string) old('district', $regData['district'] ?? ($defaultAddress['district'] ?? ''));
                                $districts = collect(\App\Support\BangladeshGeo::DIVISIONS)->flatten();
                                $districtKnown = \App\Support\BangladeshGeo::normalizeDistrict($districtValue);
                                $districtPick = $districtKnown && $districts->contains($districtKnown) ? $districtKnown : $districtValue;
                            @endphp
                            <div class="col-md-6">
                                <label class="form-label small text-muted" for="kycDistrict">জেলা</label>
                                <select name="district" id="kycDistrict" class="form-select">
                                    <option value="">জেলা বেছে নিন</option>
                                    @if($districtPick !== '' && !$districts->contains($districtPick))
                                        <option value="{{ $districtPick }}" selected>{{ $districtPick }}</option>
                                    @endif
                                    @foreach(\App\Support\BangladeshGeo::DIVISIONS as $division => $list)
                                        <optgroup label="{{ $division }} বিভাগ">
                                            @foreach($list as $district)
                                                <option value="{{ $district }}" @selected($districtPick === $district)>{{ $district }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                @error('district')<div class="s3d-error">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted" for="kycThana">থানা / উপজেলা</label>
                                <input type="text" name="thana" id="kycThana" class="form-control" list="kycThanaList" autocomplete="off" placeholder="লিখুন বা তালিকা থেকে নিন" value="{{ old('thana', $regData['thana'] ?? ($defaultAddress['thana'] ?? '')) }}">
                                <datalist id="kycThanaList"></datalist>
                                @error('thana')<div class="s3d-error">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div>
                            <label class="form-label small text-muted">বিস্তারিত সড়ক ঠিকানা</label>
                            <textarea name="address" class="form-control" rows="2" placeholder="বিস্তারিত ঠিকানা">{{ old('address', $regData['address'] ?? ($defaultAddress['address'] ?? '')) }}</textarea>
                        </div>
                    </div>

                    {{-- National ID Verification --}}
                    <div class="row g-3 mb-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold text-dark small" for="kycNid">জাতীয় পরিচয়পত্র (NID) নম্বর</label>
                            <input type="text" name="nid" id="kycNid" class="form-control" inputmode="numeric" maxlength="25" placeholder="১০, ১৩ বা ১৭ ডিজিট" value="{{ old('nid', $regData['nid'] ?? '') }}">
                            @error('nid')<div class="s3d-error">{{ $message }}</div>@enderror
                        </div>
                        @foreach(['nid_file' => 'NID-র সামনের পিঠ', 'nid_back_file' => 'NID-র পেছনের পিঠ'] as $doc => $docLabel)
                            <div class="col-md-6">
                                <label class="form-label fw-semibold text-dark small" for="kyc_{{ $doc }}">{{ $docLabel }}</label>
                                <input type="file" name="{{ $doc }}" id="kyc_{{ $doc }}" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
                                @if(!empty($regData[$doc]))
                                    <small class="text-success d-block mt-1">জমা আছে; বদলাতে চাইলে নতুন ফাইল দিন।</small>
                                @else
                                    <small class="text-muted d-block mt-1">ছবি বা PDF, সর্বোচ্চ ১০ MB</small>
                                @endif
                                @error($doc)<div class="s3d-error">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>

                    {{-- Payout Settings --}}
                    @php $payoutValue = old('payout_account_type', $regData['payout_type'] ?? ''); @endphp
                    <div class="row g-3 mb-4">
                        <div class="col-md-5">
                            <label class="form-label fw-semibold text-dark small" for="kycPayoutType">পেমেন্ট মাধ্যম</label>
                            <select name="payout_account_type" id="kycPayoutType" class="form-select">
                                <option value="">বেছে নিন</option>
                                @foreach(['bkash' => 'বিকাশ (bKash)', 'nagad' => 'নগদ (Nagad)', 'rocket' => 'রকেট (Rocket)', 'bank' => 'ব্যাংক অ্যাকাউন্ট'] as $value => $label)
                                    <option value="{{ $value }}" @selected($payoutValue === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('payout_account_type')<div class="s3d-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-7">
                            <label class="form-label fw-semibold text-dark small" for="kycPayoutDetails">অ্যাকাউন্ট নম্বর ও বিবরণ</label>
                            <input type="text" name="payout_account_details" id="kycPayoutDetails" class="form-control" placeholder="মোবাইল বা ব্যাংক অ্যাকাউন্ট নম্বর" value="{{ old('payout_account_details', $regData['payout_details'] ?? '') }}">
                            @error('payout_account_details')<div class="s3d-error">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 kyc-savebar">
                        <button type="submit" class="s3d-btn s3d-btn--green">
                            কেওয়াইসি তথ্য সংরক্ষণ করুন
                        </button>
                        <button type="button" class="s3d-btn s3d-btn--slate" id="kycCancel">
                            বাতিল
                        </button>
                    </div>
                </form>
                <link rel="stylesheet" href="{{ asset('css/kyc-form.css') }}?v={{ @filemtime(public_path('css/kyc-form.css')) ?: 1 }}">
                <script src="{{ asset('js/bd-geo-data.js') }}?v={{ @filemtime(public_path('js/bd-geo-data.js')) ?: 1 }}" defer></script>
                <script src="{{ asset('js/kyc-form.js') }}?v={{ @filemtime(public_path('js/kyc-form.js')) ?: 1 }}" defer></script>
            </div>
        </div>

        <!-- PANEL 8: Library Grant -->
        <div class="amz-subpage-panel {{ $activeTab === 'libraryGrant' ? 'active' : '' }}" id="panel_libraryGrant" style="{{ $activeTab === 'libraryGrant' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <div class="acc-panel-head">
                <h2 class="amz-main-title">পাঠাগার ও বই অনুদান</h2>
                <a href="{{ url('/pathagar') }}" target="_blank" rel="noopener" class="amz-btn-gold acc-btn-sm">নতুন আবেদন</a>
            </div>

            <div class="p-0">
                @if(isset($myLibraryRegistrations) && $myLibraryRegistrations->isNotEmpty())
                    <div class="d-flex flex-column gap-3">
                        @foreach($myLibraryRegistrations as $reg)
                            @php
                                $fd = $reg->form_data ?? [];
                                $allocated = intval($fd['books_allocated'] ?? 0);
                                $dispatchedDate = $fd['dispatched_date'] ?? null;
                                $receivedCount = intval($fd['received_books_count'] ?? 0);
                                $receivedDate = $fd['received_date'] ?? null;
                                $isAck = $reg->isAcknowledged();
                                $libName = $reg->institution_or_org ?: ($fd['library_name'] ?? 'পাঠাগার');
                            @endphp
                            <div class="card border rounded-3 p-4 bg-white">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                    <div>
                                        <h5 class="fw-semibold mb-1 text-dark" style="font-size: 16px;">{{ $libName }}</h5>
                                        <div class="d-flex align-items-center gap-2 flex-wrap small">
                                            <span class="badge bg-light text-secondary border">#{{ $reg->registration_number }}</span>
                                            <span class="text-muted">{{ $reg->district ?? '' }}{{ $reg->thana ? ', ' . $reg->thana : '' }}</span>
                                        </div>
                                    </div>
                                    <div>
                                        @if(in_array($reg->status, ['confirmed', 'selected', 'approved']))
                                            <span class="badge bg-success-subtle text-success border px-3 py-1.5 rounded-pill fw-semibold">
                                                অনুমোদিত
                                            </span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning-emphasis border px-3 py-1.5 rounded-pill fw-semibold">
                                                অপেক্ষমাণ
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                <div class="row g-3 p-3 rounded-3 bg-light mb-3">
                                    <div class="col-6 col-md-3">
                                        <span class="text-muted small d-block">বরাদ্দকৃত বই</span>
                                        <strong class="text-success fs-6">{{ $allocated > 0 ? $allocated . ' টি' : 'যাচাইাধীন' }}</strong>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <span class="text-muted small d-block">বিতরণের তারিখ</span>
                                        <strong class="text-dark">{{ $dispatchedDate ? date('d M, Y', strtotime($dispatchedDate)) : '—' }}</strong>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <span class="text-muted small d-block">প্রাপ্তিস্বীকার</span>
                                        @if($isAck)
                                            <span class="badge bg-success text-white">নিশ্চিত ({{ $receivedCount ?: $allocated }} টি)</span>
                                        @elseif($allocated > 0)
                                            <span class="badge bg-warning text-dark">প্রেরিত (প্রাপ্তিস্বীকার দিন)</span>
                                        @else
                                            <span class="badge bg-secondary text-white">অপেক্ষমাণ</span>
                                        @endif
                                    </div>
                                    <div class="col-6 col-md-3 text-md-end">
                                        <a href="{{ $reg->securedUrl() }}" target="_blank" rel="noopener" class="amz-btn-silver">
                                            স্লিপ ডাউনলোড
                                        </a>
                                    </div>
                                </div>

                                @if(!$isAck)
                                    <div class="border-top pt-3 mt-2">
                                        <h6 class="fw-semibold text-dark mb-2">বই প্রাপ্তিস্বীকার নিশ্চিতকরণ</h6>
                                        <form action="{{ url('/pathagar/acknowledgment/' . $reg->registration_number) }}" method="POST" class="row g-2 align-items-center">
                                            @csrf
                                            <div class="col-md-3">
                                                <input type="number" name="received_books_count" class="form-control form-control-sm" placeholder="প্রাপ্ত বই সংখ্যা" value="{{ $allocated > 0 ? $allocated : '' }}" required min="1">
                                            </div>
                                            <div class="col-md-3">
                                                <input type="date" name="received_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" required>
                                            </div>
                                            <div class="col-md-4">
                                                <input type="text" name="acknowledgment_notes" class="form-control form-control-sm" placeholder="মন্তব্য (ঐচ্ছিক)">
                                            </div>
                                            <div class="col-md-2">
                                                <button type="submit" class="amz-btn-gold w-100">
                                                    জমা দিন
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                @else
                                    <div class="alert alert-success rounded-3 p-2.5 small mb-0">
                                        {{ $receivedDate ? date('d M, Y', strtotime($receivedDate)) : '' }} তারিখে <strong>{{ $receivedCount ?: $allocated }} টি বই</strong> প্রাপ্তিস্বীকার নিশ্চিত করা হয়েছে।
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="acc-empty-box">
                        <div class="acc-empty-orb" aria-hidden="true"><span></span></div>
                        <h5>কোনো পাঠাগার আবেদন নেই</h5>
                        <a href="{{ url('/pathagar') }}" target="_blank" rel="noopener" class="amz-btn-gold">আবেদন করুন</a>
                    </div>
                @endif
            </div>
        </div>

        <!-- PANEL 9: Customer Service -->
        <div class="amz-subpage-panel {{ $activeTab === 'customerService' ? 'active' : '' }}" id="panel_customerService" style="{{ $activeTab === 'customerService' ? 'display: block !important;' : 'display: none !important;' }}">
            <button type="button" class="amz-back-link" onclick="closeAllPanels()">ড্যাশবোর্ডে ফিরুন</button>
            <h2 class="amz-main-title mb-3">গ্রাহক সেবা ও সহায়তা</h2>
            @php
                $helplinePhone = \App\Support\SiteSetting::helplinePhone();
                $whatsappNum = \App\Support\SiteSetting::whatsappNumber();
                $cleanWhatsapp = preg_replace('/[^0-9]/', '', $whatsappNum);
                if (!str_starts_with($cleanWhatsapp, '88') && strlen($cleanWhatsapp) === 11) {
                    $cleanWhatsapp = '88' . $cleanWhatsapp;
                }
            @endphp
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="card p-4 border rounded-3 text-center bg-white h-100 acc-support-card" style="--sc:#0f766e">
                        <span class="acc-signal" aria-hidden="true"><span></span></span>
                        <h6 class="fw-semibold mb-1 text-dark">ফোন কল</h6>
                        <small class="text-muted d-block mb-3">সরাসরি কথা বলুন</small>
                        <a href="tel:{{ $helplinePhone }}" class="amz-btn-silver mt-auto">{{ $helplinePhone }}</a>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-4 border rounded-3 text-center bg-white h-100 acc-support-card" style="--sc:#16a34a">
                        <span class="acc-signal" aria-hidden="true"><span></span></span>
                        <h6 class="fw-semibold mb-1 text-dark">হোয়াটসঅ্যাপ</h6>
                        <small class="text-muted d-block mb-3">তাৎক্ষণিক সহায়তা</small>
                        <a href="https://wa.me/{{ $cleanWhatsapp }}" target="_blank" rel="noopener" class="amz-btn-gold mt-auto">WhatsApp মেসেজ</a>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-4 border rounded-3 text-center bg-white h-100 acc-support-card" style="--sc:#2563eb">
                        <span class="acc-signal" aria-hidden="true"><span></span></span>
                        <h6 class="fw-semibold mb-1 text-dark">হেল্পডেস্ক</h6>
                        <small class="text-muted d-block mb-3">অনলাইন মেসেজ</small>
                        <a href="{{ route('contact') }}" class="amz-btn-silver mt-auto">যোগাযোগ ফর্ম</a>
                    </div>
                </div>
            </div>
            <div class="card p-3 p-md-4 border rounded-3 bg-white mt-3">
                <h3 class="h6 fw-bold mb-3">আমাদের লিখুন</h3>
                @if($activeTab === 'customerService' && $errors->any())<div class="acc-flash is-bad mb-3">{{ $errors->first() }}</div>@endif
                <form method="POST" action="{{ route('my-account.tickets.store') }}" class="row g-2">
                    @csrf
                    <div class="col-md-6"><label class="small fw-semibold" for="tkSubject">কী নিয়ে</label><input id="tkSubject" name="subject" class="form-control" maxlength="150" value="{{ old('subject') }}" required></div>
                    <div class="col-md-6"><label class="small fw-semibold" for="tkDept">বিভাগ</label>
                        <select id="tkDept" name="department" class="form-select"><option value="general">সাধারণ</option><option value="orders">অর্ডার ও ডেলিভারি</option><option value="payments">টাকা ও ফেরত</option><option value="technical">ই-বুক ও সাইট</option></select></div>
                    <div class="col-12"><label class="small fw-semibold" for="tkMsg">বিস্তারিত</label><textarea id="tkMsg" name="message" class="form-control" rows="3" maxlength="3000" required>{{ old('message') }}</textarea></div>
                    <div class="col-12"><button class="amz-btn-gold">পাঠান</button></div>
                </form>
            </div>
            @foreach($tickets as $ticket)
                <details class="card p-3 border rounded-3 bg-white mt-2 acc-ticket" @if($loop->first && $ticket->messages->last()?->is_admin_reply) open @endif>
                    <summary><b>{{ $ticket->subject }}</b> <span class="acc-status is-{{ in_array($ticket->status, ['closed', 'resolved'], true) ? 'ok' : 'wait' }}">{{ in_array($ticket->status, ['closed', 'resolved'], true) ? 'শেষ' : ($ticket->messages->last()?->is_admin_reply ? 'উত্তর এসেছে' : 'চলছে') }}</span></summary>
                    @foreach($ticket->messages as $msg)
                        <div class="acc-msg {{ $msg->is_admin_reply ? 'is-shop' : '' }}"><small>{{ $msg->is_admin_reply ? 'আইডিয়া প্রকাশন' : 'আপনি' }} · @bn($msg->created_at->format('d/m/Y h:i A'))</small>{!! nl2br(e($msg->message)) !!}</div>
                    @endforeach
                    <form method="POST" action="{{ route('my-account.tickets.reply', $ticket->id) }}" class="d-flex gap-2 mt-2">@csrf
                        <input name="message" class="form-control" maxlength="3000" aria-label="উত্তর" placeholder="আর কিছু লিখুন" required><button class="amz-btn-silver">পাঠান</button>
                    </form>
                </details>
            @endforeach
        </div>

        {{-- Order Detail Live Modal --}}
        <div class="modal fade" id="amzOrderDetailModal" tabindex="-1" aria-labelledby="amzOrderDetailModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content rounded-4 border-0 shadow-lg">
                    <div class="modal-header border-bottom py-3 px-4 bg-light">
                        <h5 class="modal-title fw-bold text-dark" id="amzOrderDetailModalLabel">অর্ডার বিবরণী ও ট্র্যাকিং</h5>
                        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4" id="amzOrderDetailModalBody">
                        {{-- Populated dynamically via viewOrderModal() --}}
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

@push('scripts')
<script src="{{ asset('js/my-account.js') }}?v={{ @filemtime(public_path('js/my-account.js')) ?: time() }}"></script>
<script src="{{ \App\Support\AssetBundle::versioned('js/ebook-vault.js') }}"></script>
<script src="{{ \App\Support\AssetBundle::versioned('js/ebook-shelf.js') }}"></script>
@endpush
@endsection
