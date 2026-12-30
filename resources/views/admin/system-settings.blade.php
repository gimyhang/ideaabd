@extends('layouts.admin')

@section('title', 'সেটিংস')
@section('heading', 'সেটিংস')

@section('breadcrumb')
    <li class="breadcrumb-item active">সেটিংস</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="st-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" id="stSearch" placeholder="সেটিং খুঁজুন" autocomplete="off" aria-label="সেটিং খুঁজুন">
            <span id="stSearchCount" class="st-search-count" hidden></span>
        </div>
        <button type="submit" form="systemSettingsForm" class="btn btn-primary btn-sm rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center gap-2 shadow-xs" id="stSaveTop">
            সেভ
        </button>
        <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-2" data-cache-quick="all">
            <i class="fa-solid fa-broom"></i> ক্যাশ
        </button>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-2">
            সাইট
        </a>
    </div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-settings.css') }}?v={{ @filemtime(public_path('css/admin-settings.css')) }}">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css" />
@endpush

@php
    $logoUrl = \App\Support\SiteSetting::logoUrl();
    $banner1Url = \App\Support\SiteSetting::banner1Url();
    $banner2Url = \App\Support\SiteSetting::banner2Url();
    $faviconUrl = \App\Support\SiteSetting::faviconUrl();
    $blogOgBannerUrl = \App\Support\SiteSetting::blogOgBannerUrl();
    $aboutSettings = \App\Support\SiteSetting::aboutCustomizer();
    $contactSettings = \App\Support\SiteSetting::contactCustomizer();
    $webzineSettings = \App\Support\SiteSetting::webzineCustomizer();
@endphp

@section('content')
<div class="system-settings-wrapper pb-4">

    <!-- Main Settings Form -->
    <form action="{{ route('admin.system-settings.update') }}" method="POST" enctype="multipart/form-data" id="systemSettingsForm">
        @csrf
        <input type="hidden" name="_version" id="stVersion" value="{{ $settingsVersion ?? '' }}">

        <!-- Hidden Inputs for Cropped Base64 Images & Dynamic Menus -->
        <input type="hidden" name="site_logo_cropped" id="site_logo_cropped">
        <input type="hidden" name="site_favicon_cropped" id="site_favicon_cropped">
        <input type="hidden" name="banner_1_cropped" id="banner_1_cropped">
        <input type="hidden" name="banner_2_cropped" id="banner_2_cropped">
        <input type="hidden" name="site_login_logo_cropped" id="site_login_logo_cropped">
        <input type="hidden" name="blog_og_banner_cropped" id="blog_og_banner_cropped">
        <input type="hidden" name="board_sent" value="1">
        <input type="hidden" name="header_menu_items" id="header_menu_items">
        <input type="hidden" name="home_hero_slides" id="home_hero_slides">

        <div class="st-shell">

            <!-- Navigation: grouped list on wide screens, one scrollable row on phones -->
            <aside class="st-side">
                <ul class="nav st-nav" id="settingsTab" role="tablist" aria-orientation="vertical">
                    <li class="st-nav-group" role="presentation">সাইট</li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-brand-btn" data-bs-toggle="pill" data-bs-target="#tab-brand" type="button" role="tab" aria-controls="tab-brand" aria-selected="true">
                            <i class="fa-solid fa-crop-simple"></i>
                            <span>ব্র্যান্ড</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-hero-btn" data-bs-toggle="pill" data-bs-target="#tab-hero" type="button" role="tab" aria-controls="tab-hero" aria-selected="false">
                            <i class="fa-solid fa-images"></i>
                            <span>স্লাইডার</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-menu-btn" data-bs-toggle="pill" data-bs-target="#tab-menu" type="button" role="tab" aria-controls="tab-menu" aria-selected="false">
                            <i class="fa-solid fa-compass"></i>
                            <span>মেনু</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-theme-btn" data-bs-toggle="pill" data-bs-target="#tab-theme" type="button" role="tab" aria-controls="tab-theme" aria-selected="false">
                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                            <span>থিম</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-notice-btn" data-bs-toggle="pill" data-bs-target="#tab-notice" type="button" role="tab" aria-controls="tab-notice" aria-selected="false">
                            <i class="fa-solid fa-bullhorn"></i>
                            <span>নোটিশ</span>
                        </button>
                    </li>
                    <li class="st-nav-group" role="presentation">দোকান</li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-ecom-btn" data-bs-toggle="pill" data-bs-target="#tab-ecom" type="button" role="tab" aria-controls="tab-ecom" aria-selected="false">
                            <i class="fa-solid fa-truck-fast"></i>
                            <span>ডেলিভারি ও অফার</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-invoice-btn" data-bs-toggle="pill" data-bs-target="#tab-invoice" type="button" role="tab" aria-controls="tab-invoice" aria-selected="false">
                            <i class="fa-solid fa-file-invoice-dollar"></i>
                            <span>ইনভয়েস</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-payment-btn" data-bs-toggle="pill" data-bs-target="#tab-payment" type="button" role="tab" aria-controls="tab-payment" aria-selected="false">
                            <i class="fa-solid fa-credit-card"></i>
                            <span>পেমেন্ট</span>
                        </button>
                    </li>
                    <li class="st-nav-group" role="presentation">পাতা</li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-editorial-btn" data-bs-toggle="pill" data-bs-target="#tab-editorial" type="button" role="tab" aria-controls="tab-editorial" aria-selected="false">
                            <i class="fa-solid fa-feather-pointed"></i>
                            <span>সম্পাদনা</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-about-btn" data-bs-toggle="pill" data-bs-target="#tab-about" type="button" role="tab" aria-controls="tab-about" aria-selected="false">
                            <i class="fa-solid fa-circle-info"></i>
                            <span>আমাদের সম্পর্কে</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-contact-btn" data-bs-toggle="pill" data-bs-target="#tab-contact" type="button" role="tab" aria-controls="tab-contact" aria-selected="false">
                            <i class="fa-solid fa-headset"></i>
                            <span>যোগাযোগ</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-webzine-btn" data-bs-toggle="pill" data-bs-target="#tab-webzine" type="button" role="tab" aria-controls="tab-webzine" aria-selected="false">
                            <i class="fa-solid fa-newspaper"></i>
                            <span>ওয়েবজিন</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-terms-btn" data-bs-toggle="pill" data-bs-target="#tab-terms" type="button" role="tab" aria-controls="tab-terms" aria-selected="false">
                            <i class="fa-solid fa-scale-balanced"></i>
                            <span>শর্তাবলি</span>
                        </button>
                    </li>
                    <li class="st-nav-group" role="presentation">সিস্টেম</li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-system-btn" data-bs-toggle="pill" data-bs-target="#tab-system" type="button" role="tab" aria-controls="tab-system" aria-selected="false">
                            <i class="fa-solid fa-server"></i>
                            <span>সিস্টেম</span>
                        </button>
                    </li>
                </ul>
            </aside>

            <!-- Tabs Body -->
            <div class="st-main">
                <div class="tab-content" id="settingsTabContent">
                    
                    <!-- Tab 1: Branding & Visuals (Logo, Banners, Favicon + Cropper) -->
                    <div class="tab-pane fade show active" id="tab-brand" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>ব্র্যান্ড</h2><p>নাম, লোগো, ফেভিকন, ব্যানার ও শেয়ারের ছবি</p></div>
                        </header>
                        <div class="row g-4">
                            
                            <!-- Left: Site Name & Tagline & Favicon -->
                            <div class="col-lg-6">
                                <h6 class="fw-bold text-dark mb-3">পরিচয়</h6>
                                
                                <div class="mb-3">
                                    <label for="f_site_name" class="form-label small fw-semibold text-muted">সাইটের নাম</label>
                                    <input id="f_site_name" type="text" name="site_name" value="{{ \App\Support\SiteSetting::name() }}" class="form-control rounded-3" maxlength="100" required>
                                </div>

                                <div class="mb-4">
                                    <label for="f_site_tagline" class="form-label small fw-semibold text-muted">ট্যাগলাইন</label>
                                    <input id="f_site_tagline" type="text" name="site_tagline" value="{{ \App\Support\SiteSetting::tagline() }}" class="form-control rounded-3" maxlength="200">
                                    <div class="form-text small">খালি রাখলে সাইটে ট্যাগলাইন দেখাবে না।</div>
                                </div>

                                <!-- Favicon Upload Box with Fixed Container & Cropper -->
                                <div class="p-3 bg-light rounded-4 border mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <label for="faviconInput" class="form-label small fw-bold text-dark mb-0">ফেভিকন (ট্যাবের আইকন)</label>
                                        <span class="badge bg-white text-muted border rounded-pill px-2.5 py-0.5 small">বর্গাকার ১:১</span>
                                    </div>
                                    <div class="d-flex align-items-center gap-3">
                                        <!-- Fixed 1:1 Favicon Preview Container -->
                                        <div class="fixed-preview-container favicon-preview-box shadow-xs" id="faviconContainer">
                                            @if($faviconUrl)
                                                <img src="{{ $faviconUrl }}" alt="Favicon" class="w-100 h-100 object-fit-contain" id="faviconPreviewImg">
                                            @else
                                                <i class="fa-solid fa-globe fs-4 text-muted" id="faviconPreviewImg"></i>
                                            @endif
                                        </div>
                                        <div class="flex-grow-1">
                                            <input type="file" id="faviconInput" name="site_favicon" class="form-control form-control-sm rounded-3 mb-1" accept="image/*" onchange="initCropper(this, 'favicon', 1)">
                                            <div class="form-text small text-muted">PNG, ICO বা SVG, সর্বোচ্চ ১ MB</div>
                                            @if($faviconUrl)
                                                <div class="form-check mt-1">
                                                    <input class="form-check-input" type="checkbox" name="remove_site_favicon" value="1" id="rmFavicon">
                                                    <label class="form-check-label small text-danger fw-semibold" for="rmFavicon">সরান</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Login Page Dedicated Logo Box -->
                                @php
                                    $loginLogoUrl = \App\Support\SiteSetting::loginLogoUrl();
                                    $customLoginLogo = \App\Support\SiteSetting::get('site_login_logo');
                                @endphp
                                <div class="p-3 bg-light rounded-4 border mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div>
                                            <label for="siteLoginLogoInput" class="form-label small fw-bold text-dark mb-0">
                                                <i class="fa-solid fa-right-to-bracket text-primary me-1"></i> লগইন পাতার লোগো
                                            </label>
                                        </div>
                                        <span class="badge bg-white text-muted border rounded-pill px-2.5 py-0.5 small">1:1 / 4:3</span>
                                    </div>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="fixed-preview-container shadow-xs bg-white rounded-circle p-1.5 d-flex align-items-center justify-content-center" 
                                             style="width: 54px; height: 54px; border: 1px solid #e2e8f0;" id="siteLoginLogoContainer">
                                            <img src="{{ $loginLogoUrl }}" alt="Login Logo" class="w-100 h-100 object-fit-contain" id="site_login_logoPreviewImg">
                                        </div>
                                        <div class="flex-grow-1">
                                            <input type="file" id="siteLoginLogoInput" name="site_login_logo" class="form-control form-control-sm rounded-3 mb-1" accept="image/*" onchange="initCropper(this, 'site_login_logo', 1)">
                                            <div class="form-text small text-muted" style="font-size: 12px;">PNG, JPG, WEBP বা SVG, সর্বোচ্চ ৩ MB</div>
                                            @if($customLoginLogo)
                                                <div class="form-check mt-1">
                                                    <input class="form-check-input" type="checkbox" name="remove_site_login_logo" value="1" id="rmLoginLogo">
                                                    <label class="form-check-label small text-danger fw-semibold" for="rmLoginLogo">লগইন লোগো সরান</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Designer Attribution & Author Profile Customization Card -->
                                @php
                                    $designerAuthorId = \App\Support\SiteSetting::designerAuthorId();
                                    $designerName = \App\Support\SiteSetting::designerName();
                                    $designerSlug = \App\Support\SiteSetting::designerSlug();
                                    $designerUrl = \App\Support\SiteSetting::designerUrl();
                                    $showDesignerCredit = \App\Support\SiteSetting::showDesignerCredit();
                                @endphp
                                <div class="p-3 bg-light rounded-4 border mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div>
                                            <div class="form-label small fw-bold text-dark mb-0 d-flex align-items-center gap-1.5">
                                                <i class="fa-solid fa-compass-drafting text-primary"></i> 
                                                <span>ডিজাইনারের নাম</span>
                                            </div>
                                            <div class="small text-muted" style="font-size: 12px;"> ফুটারে "ডিজাইন বাই" লেখা </div>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" name="show_designer_credit" value="1" id="chkShowDesignerCredit" {{ $showDesignerCredit ? 'checked' : '' }} onchange="updateDesignerPreview()">
                                            <label class="form-check-label small fw-semibold text-dark" for="chkShowDesignerCredit">দেখান</label>
                                        </div>
                                    </div>

                                    <!-- Author Directory Selector -->
                                    <div class="mb-2">
                                        <label for="designerAuthorSelect" class="form-label small fw-semibold text-muted mb-1">
                                            <i class="fa-solid fa-user-pen text-secondary me-1"></i>লেখকের তালিকা থেকে
                                        </label>
                                        <select name="designer_author_id" id="designerAuthorSelect" class="form-select form-select-sm rounded-3" onchange="onDesignerAuthorChange(this)">
                                            <option value="" data-name="" data-slug="">-- স্বাভাবিক --</option>
                                            @if(isset($authors) && $authors->count() > 0)
                                                @foreach($authors as $authItem)
                                                    <option value="{{ $authItem->id }}" 
                                                            data-name="{{ $authItem->name }}" 
                                                            data-slug="{{ $authItem->slug }}" 
                                                            {{ $designerAuthorId == $authItem->id ? 'selected' : '' }}>
                                                        {{ $authItem->name }} @if(!empty($authItem->name_bn) && $authItem->name_bn !== $authItem->name) ({{ $authItem->name_bn }}) @endif — [slug: {{ $authItem->slug }}]
                                                    </option>
                                                @endforeach
                                            @endif
                                        </select>
                                    </div>

                                    <!-- Custom Overrides (Optional) -->
                                    <div class="row g-2 mb-2">
                                        <div class="col-sm-6">
                                            <label for="inputDesignerName" class="form-label small fw-semibold text-muted mb-1">নাম</label>
                                            <input type="text" name="designer_name" id="inputDesignerName" value="{{ \App\Support\SiteSetting::get('designer_name') }}" class="form-control form-control-sm rounded-3" placeholder="Masud Rana Shakil" oninput="updateDesignerPreview()">
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="inputDesignerSlug" class="form-label small fw-semibold text-muted mb-1">স্লাগ</label>
                                            <input type="text" name="designer_slug" id="inputDesignerSlug" value="{{ \App\Support\SiteSetting::get('designer_slug') }}" class="form-control form-control-sm rounded-3" placeholder="shakil-masud" oninput="updateDesignerPreview()">
                                        </div>
                                    </div>

                                    <div class="mb-2">
                                        <label for="inputDesignerUrl" class="form-label small fw-semibold text-muted mb-1">লিংক</label>
                                        <input type="url" name="designer_url" id="inputDesignerUrl" value="{{ \App\Support\SiteSetting::get('designer_url') }}" class="form-control form-control-sm rounded-3" placeholder="https://www.ideaabd.com/authors/shakil-masud (খালি রাখলে নিজে বসবে)" oninput="updateDesignerPreview()">
                                    </div>

                                    <!-- Live Attribution Preview Banner -->
                                    <div class="p-2.5 rounded-3 border" style="background: #090d16; color: #94a3b8; font-size: 12px;">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="badge bg-dark text-info border border-info-subtle rounded-pill px-2 py-0.5" style="font-size: 12px;">
                                                <i class="fa-solid fa-eye me-1"></i>ফুটারে যেমন দেখাবে
                                            </span>
                                            <span id="designerPreviewStatus" class="badge {{ $showDesignerCredit ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-muted' }}" style="font-size: 12px;">
                                                {{ $showDesignerCredit ? 'দেখাচ্ছে' : 'লুকানো' }}
                                            </span>
                                        </div>
                                        <div id="designerPreviewLine" style="{{ $showDesignerCredit ? '' : 'opacity: 0.4;' }}">
                                            &copy; ২০২৬ {{ $settings['site_name'] ?? 'আইডিয়া প্রকাশন' }} । ডিজিটাল বুক ও প্রকাশনা প্ল্যাটফর্ম । সর্বস্বত্ব সংরক্ষিত। 
                                            <span id="designerCreditTextWrapper" class="ms-1" style="color: #64748b;">
                                                ডিজাইন বাই <a role="presentation" tabindex="-1" href="#" id="previewDesignerLink" class="text-info text-decoration-none fw-semibold" style="pointer-events: none;"><span id="previewDesignerNameText">{{ $designerName }}</span></a>
                                            </span>
                                        </div>
                                        <div class="mt-1 font-monospace text-truncate text-white-50" style="font-size: 12px;" id="previewTargetUrl">
                                            লিংক: {{ $designerUrl }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Right: Modern World-Class Logo Sizing, Navbar Simulator & Cropper -->
                            <div class="col-lg-6">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                        
                                        <span>লোগো</span>
                                    </h6>
                                    <div class="btn-group btn-group-sm shadow-2xs rounded-pill p-0.5 bg-light border" role="group" aria-label="প্রিভিউর পটভূমি">
                                        <button type="button" class="btn btn-sm btn-white active rounded-pill px-2.5 py-1 text-dark fw-semibold" onclick="setLogoBg('white', this)" title="হালকা হেডার">
                                            <i class="fa-solid fa-sun text-warning me-1"></i> হালকা
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light rounded-pill px-2.5 py-1 text-dark fw-semibold" onclick="setLogoBg('dark', this)" title="গাঢ় হেডার">
                                            <i class="fa-solid fa-moon text-info me-1"></i> গাঢ়
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light rounded-pill px-2.5 py-1 text-dark fw-semibold" onclick="setLogoBg('grid', this)" title="স্বচ্ছ ছক">
                                            <i class="fa-solid fa-border-none text-muted me-1"></i> ছক
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="card p-3.5 bg-white rounded-4 border shadow-sm">
                                    
                                    {{-- Live Navbar Simulator Box --}}
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 small fw-bold">
                                                <i class="fa-solid fa-desktop me-1"></i> প্রিভিউ
                                            </span>
                                            <span class="text-muted small" id="logoDimBadge">
                                                উচ্চতা: <strong id="lblHeight">{{ \App\Support\SiteSetting::logoHeight() }}px</strong> | প্রস্থ: <strong id="lblWidth">{{ \App\Support\SiteSetting::logoWidth() }}px</strong> | আকার: <strong id="lblScale">{{ \App\Support\SiteSetting::logoScale() }}%</strong>
                                            </span>
                                        </div>

                                        <div class="navbar-simulator p-2.5 rounded-3 border d-flex align-items-center justify-content-between transition-all" 
                                             id="logoContainer" 
                                             style="background: #ffffff; min-height: 74px; border-color: #cbd5e1;">
                                            
                                            <!-- Logo Target Box -->
                                            <div class="d-flex align-items-center gap-2" id="simBrandBox">
                                                <div class="d-flex align-items-center justify-content-center overflow-hidden flex-shrink-0" 
                                                     id="logoWrapper"
                                                     style="height: {{ \App\Support\SiteSetting::logoHeight() }}px; max-height: {{ \App\Support\SiteSetting::logoHeight() }}px; max-width: {{ \App\Support\SiteSetting::logoWidth() }}px; padding: {{ \App\Support\SiteSetting::logoPaddingY() }}px {{ \App\Support\SiteSetting::logoPaddingX() }}px; transition: all 0.15s ease;">
                                                    @if($logoUrl)
                                                        <img src="{{ $logoUrl }}" alt="Site Logo" id="logoPreviewImg" 
                                                             style="max-height: 100%; max-width: 100%; width: auto; height: auto; object-fit: contain; transform: scale({{ \App\Support\SiteSetting::logoScale() / 100 }}); transition: all 0.15s ease;">
                                                    @else
                                                        <div class="d-flex align-items-center gap-2 text-primary" id="logoPreviewImg" style="transform: scale({{ \App\Support\SiteSetting::logoScale() / 100 }});">
                                                            <span class="badge bg-primary text-white p-2 rounded fs-5">ID</span>
                                                        </div>
                                                    @endif
                                                </div>
                                                <div class="site-brand__text d-flex flex-column justify-content-center" id="simBrandText" style="{{ \App\Support\SiteSetting::showBrandText() ? '' : 'display: none !important;' }}">
                                                    <span class="fw-bold text-primary fs-5 lh-1" id="simSiteName">{{ \App\Support\SiteSetting::name() }}</span>
                                                    <small class="text-muted" style="font-size: 12px;">{{ \App\Support\SiteSetting::tagline() }}</small>
                                                </div>
                                            </div>

                                            <!-- Mock Navbar Navigation elements on the right -->
                                            <div class="d-none d-sm-flex align-items-center gap-2 opacity-50 pe-1">
                                                <span class="badge bg-light text-muted border rounded-pill px-2.5 py-1 small"><i class="fa-solid fa-magnifying-glass me-1"></i>সার্চ</span>
                                                <span class="badge bg-light text-muted border rounded-pill px-2.5 py-1 small"><i class="fa-solid fa-cart-shopping me-1"></i>কার্ট (০)</span>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Sliders for Height, Width, Scale, and Padding --}}
                                    <div class="p-3 bg-light rounded-3 border mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                            <span class="fw-bold text-dark small"><i class="fa-solid fa-sliders text-primary me-1"></i> মাপ</span>
                                            <button type="button" class="btn btn-sm btn-link text-primary p-0 text-decoration-none small fw-semibold" onclick="resetLogoSliders()">
                                                <i class="fa-solid fa-rotate-left me-1"></i> আগের মতো
                                            </button>
                                        </div>

                                        <div class="row g-2 mb-2">
                                            <!-- Height Slider -->
                                            <div class="col-md-4">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label for="sliderLogoHeight" class="form-label small fw-semibold text-muted mb-0">উচ্চতা</label>
                                                    <span class="badge bg-white text-dark border px-2 py-0.5 small" id="badgeHeight">{{ \App\Support\SiteSetting::logoHeight() }}px</span>
                                                </div>
                                                <input type="range" class="form-range" name="site_logo_height" id="sliderLogoHeight" 
                                                       min="30" max="100" step="2" value="{{ \App\Support\SiteSetting::logoHeight() }}" 
                                                       oninput="updateLogoDimensions()">
                                            </div>

                                            <!-- Width Slider -->
                                            <div class="col-md-4">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label for="sliderLogoWidth" class="form-label small fw-semibold text-muted mb-0">প্রস্থ</label>
                                                    <span class="badge bg-white text-dark border px-2 py-0.5 small" id="badgeWidth">{{ \App\Support\SiteSetting::logoWidth() }}px</span>
                                                </div>
                                                <input type="range" class="form-range" name="site_logo_width" id="sliderLogoWidth" 
                                                       min="80" max="360" step="5" value="{{ \App\Support\SiteSetting::logoWidth() }}" 
                                                       oninput="updateLogoDimensions()">
                                            </div>

                                            <!-- Scale Slider -->
                                            <div class="col-md-4">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label for="sliderLogoScale" class="form-label small fw-semibold text-muted mb-0">আকার</label>
                                                    <span class="badge bg-white text-dark border px-2 py-0.5 small" id="badgeScale">{{ \App\Support\SiteSetting::logoScale() }}%</span>
                                                </div>
                                                <input type="range" class="form-range" name="site_logo_scale" id="sliderLogoScale" 
                                                       min="50" max="150" step="5" value="{{ \App\Support\SiteSetting::logoScale() }}" 
                                                       oninput="updateLogoDimensions()">
                                            </div>
                                        </div>

                                        <div class="row g-2 pt-2 border-top">
                                            <!-- Vertical Padding (Y) -->
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label for="sliderLogoPadY" class="form-label small fw-semibold text-muted mb-0">ওপর-নিচের ফাঁকা</label>
                                                    <span class="badge bg-white text-dark border px-2 py-0.5 small" id="badgePadY">{{ \App\Support\SiteSetting::logoPaddingY() }}px</span>
                                                </div>
                                                <input type="range" class="form-range" name="site_logo_padding_y" id="sliderLogoPadY" 
                                                       min="0" max="25" step="1" value="{{ \App\Support\SiteSetting::logoPaddingY() }}" 
                                                       oninput="updateLogoDimensions()">
                                            </div>

                                            <!-- Horizontal Padding (X) -->
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label for="sliderLogoPadX" class="form-label small fw-semibold text-muted mb-0">পাশের ফাঁকা</label>
                                                    <span class="badge bg-white text-dark border px-2 py-0.5 small" id="badgePadX">{{ \App\Support\SiteSetting::logoPaddingX() }}px</span>
                                                </div>
                                                <input type="range" class="form-range" name="site_logo_padding_x" id="sliderLogoPadX" 
                                                       min="0" max="30" step="1" value="{{ \App\Support\SiteSetting::logoPaddingX() }}" 
                                                       oninput="updateLogoDimensions()">
                                            </div>
                                        </div>

                                        <div class="pt-2 mt-2 border-top">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" name="site_logo_show_text" value="1" id="chkShowBrandText" {{ \App\Support\SiteSetting::showBrandText() ? 'checked' : '' }} onchange="updateLogoDimensions()">
                                                <label class="form-check-label small fw-semibold text-dark" for="chkShowBrandText">
                                                    লোগোর পাশে নাম দেখান
                                                </label>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Upload & Cropper Actions -->
                                    <div class="text-start mb-2">
                                        <label for="logoInput" class="form-label small fw-bold text-dark mb-1">লোগো আপলোড</label>
                                        <div class="input-group">
                                            <input type="file" id="logoInput" name="site_logo" class="form-control rounded-start-3" accept="image/*" onchange="initCropper(this, 'logo', 0)">
                                            <button type="button" class="btn btn-outline-primary fw-semibold" onclick="document.getElementById('logoInput').click()">
                                                <i class="fa-solid fa-crop-simple me-1"></i> বাছুন
                                            </button>
                                        </div>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <span class="small text-muted">
                                            <i class="fa-solid fa-circle-info text-primary me-1"></i> PNG, JPG, WEBP বা SVG, সর্বোচ্চ ৩ MB
                                        </span>
                                        @if($logoUrl)
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="remove_site_logo" value="1" id="rmLogo">
                                                <label class="form-check-label small text-danger fw-semibold" for="rmLogo">সরান</label>
                                            </div>
                                        @endif
                                    </div>

                                </div>
                            </div>

                            <!-- Promotional Banners Section with 3:1 Cropper & Fixed Container -->
                            <div class="col-12 pt-3 border-top">
                                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                                    <div>
                                        <h6 class="fw-bold text-dark mb-1">ব্যানার</h6>
                                        <p class="small text-muted mb-0">হোমপেজের দুটি ব্যানার</p>
                                    </div>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1.5 fw-bold">
                                        ১২০০ × ৪০০ px (৩:১)
                                    </span>
                                </div>
                                
                                <div class="row g-4">
                                    
                                    <!-- Banner 1 -->
                                    <div class="col-md-6">
                                        <div class="p-3 bg-light rounded-4 border h-100">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <label for="banner1Input" class="form-label small fw-bold text-dark mb-0">ব্যানার ১</label>
                                                <span class="badge bg-white text-muted border small">৩:১</span>
                                            </div>
                                            
                                            <!-- Fixed Aspect Ratio 3:1 Box -->
                                            <div class="fixed-preview-container banner-preview-box mb-3" id="banner1Container">
                                                @if($banner1Url)
                                                    <img src="{{ $banner1Url }}" alt="Banner 1" class="w-100 h-100 object-fit-cover" id="banner1PreviewImg">
                                                @else
                                                    <div class="text-muted small text-center p-3" id="banner1PreviewImg">
                                                        <i class="fa-solid fa-image display-6 opacity-25 d-block mb-1"></i>
                                                        ছবি নেই
                                                    </div>
                                                @endif
                                            </div>

                                            <input type="file" id="banner1Input" name="banner_1" class="form-control form-control-sm rounded-3 mb-1" accept="image/*" onchange="initCropper(this, 'banner_1', 3/1)">
                                            <div class="form-text small text-muted">JPG, PNG বা WEBP, সর্বোচ্চ ৩ MB</div>
                                            @if($banner1Url)
                                                <div class="form-check mt-1">
                                                    <input class="form-check-input" type="checkbox" name="remove_banner_1" value="1" id="rmBanner1">
                                                    <label class="form-check-label small text-danger fw-semibold" for="rmBanner1">ব্যানারটি সরান</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Banner 2 -->
                                    <div class="col-md-6">
                                        <div class="p-3 bg-light rounded-4 border h-100">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <label for="banner2Input" class="form-label small fw-bold text-dark mb-0">ব্যানার ২</label>
                                                <span class="badge bg-white text-muted border small">৩:১</span>
                                            </div>
                                            
                                            <!-- Fixed Aspect Ratio 3:1 Box -->
                                            <div class="fixed-preview-container banner-preview-box mb-3" id="banner2Container">
                                                @if($banner2Url)
                                                    <img src="{{ $banner2Url }}" alt="Banner 2" class="w-100 h-100 object-fit-cover" id="banner2PreviewImg">
                                                @else
                                                    <div class="text-muted small text-center p-3" id="banner2PreviewImg">
                                                        <i class="fa-solid fa-image display-6 opacity-25 d-block mb-1"></i>
                                                        ছবি নেই
                                                    </div>
                                                @endif
                                            </div>

                                            <input type="file" id="banner2Input" name="banner_2" class="form-control form-control-sm rounded-3 mb-1" accept="image/*" onchange="initCropper(this, 'banner_2', 3/1)">
                                            <div class="form-text small text-muted">JPG, PNG বা WEBP, সর্বোচ্চ ৩ MB</div>
                                            @if($banner2Url)
                                                <div class="form-check mt-1">
                                                    <input class="form-check-input" type="checkbox" name="remove_banner_2" value="1" id="rmBanner2">
                                                    <label class="form-check-label small text-danger fw-semibold" for="rmBanner2">ব্যানারটি সরান</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Social Media & Open Graph Banner Section -->
                                <div class="col-12 pt-4 border-top mt-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-1">
                                                শেয়ারের ছবি
                                            </h6>
                                            <p class="small text-muted mb-0"></p>
                                        </div>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1.5 fw-bold">
                                            ১২০০ × ৬৩০ px (১.৯১:১)
                                        </span>
                                    </div>

                                    <div class="p-4 bg-light rounded-4 border">
                                        <div class="row g-3 align-items-center">
                                            <div class="col-lg-6">
                                                <!-- Fixed Aspect Ratio 16:9 Preview Box -->
                                                <div class="fixed-preview-container og-preview-box shadow-sm mx-auto" id="blogOgContainer" style="max-height: 240px; border-radius: 14px; overflow: hidden; background: #0f172a;">
                                                    @if($blogOgBannerUrl)
                                                        <img src="{{ $blogOgBannerUrl }}" alt="Social Share Banner" class="w-100 h-100 object-fit-cover" id="blog_ogPreviewImg">
                                                    @else
                                                        <div class="text-muted small text-center p-3 text-white-50" id="blog_ogPreviewImg">
                                                            <i class="fa-solid fa-image display-6 opacity-25 d-block mb-1"></i>
                                                            ছবি নেই
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="col-lg-6">
                                                <label for="blogOgInput" class="form-label small fw-bold text-dark mb-1">ছবি</label>
                                                <input type="file" id="blogOgInput" name="blog_og_banner" class="form-control rounded-3 mb-2" accept="image/*" onchange="initCropper(this, 'blog_og', 1200/630)">
                                                <div class="form-text small text-muted mb-3">
                                                    <i class="fa-solid fa-lightbulb text-warning me-1"></i>
                                                    ফেসবুক ও হোয়াটসঅ্যাপে লিংক শেয়ার করলে এই ছবি দেখায়। মাপ ১২০০ × ৬৩০।
                                                </div>
                                                <div class="d-flex align-items-center gap-2">
                                                    @if($blogOgBannerUrl)
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="checkbox" name="remove_blog_og_banner" value="1" id="rmBlogOg">
                                                            <label class="form-check-label small text-danger fw-semibold" for="rmBlogOg">আগের মতো</label>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: Hero Carousel & Slides Customizer -->
                    <div class="tab-pane fade" id="tab-hero" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>স্লাইডার</h2><p>হোমপেজের স্লাইডার</p></div>
                        </header>
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 pb-3 border-bottom">
                            <div>
                                <h6 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    
                                    <span>স্লাইড</span>
                                </h6>
                                <p class="text-muted small mb-0"></p>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 py-1.5 fw-semibold shadow-2xs" onclick="resetHeroSlidesToDefaults()">
                                    <i class="fa-solid fa-rotate-left me-1"></i> শুরুর অবস্থা
                                </button>
                                <button type="button" class="btn btn-warning btn-sm rounded-pill px-3.5 py-1.5 fw-bold shadow-xs text-dark d-inline-flex align-items-center gap-1.5" onclick="addNewHeroSlide()">
                                    যোগ করুন
                                </button>
                            </div>
                        </div>

                        <!-- Live Slide Simulator Preview -->
                        <div class="card p-3.5 bg-light rounded-4 border shadow-2xs mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-white text-dark border px-2.5 py-1 small fw-bold d-inline-flex align-items-center gap-1">
                                    <i class="fa-solid fa-eye text-primary"></i> প্রিভিউ
                                </span>
                                <span class="text-muted small" id="liveSlideCountBadge">চালু</span>
                            </div>
                            <div class="rounded-4 overflow-hidden shadow-sm p-4 text-white position-relative" id="liveHeroSlideSimulator" style="background: linear-gradient(135deg, #003366 0%, #0066cc 100%); min-height: 200px; transition: all 0.3s ease;">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <span class="badge bg-warning text-dark fw-bold px-3 py-1 mb-2 rounded-pill shadow-sm small" id="simSlideBadge">বইমেলা বিশেষ ছাড়</span>
                                        <h4 class="fw-bold mb-2 text-white" id="simSlideTitle">জ্ঞানের আলোয় উদ্ভাসিত হোক প্রতিটি মন</h4>
                                        <p class="small opacity-90 mb-3" id="simSlideSubtitle" style="max-width: 480px;">আইডিয়া প্রকাশনীর সকল নতুন ও জনপ্রিয় বইয়ে পাচ্ছেন আকর্ষণীয় মূল্যছাড়।</p>
                                        <button type="button" class="btn btn-light btn-sm fw-bold rounded-pill px-3 py-1.5 text-primary shadow-sm d-inline-flex align-items-center gap-1.5" id="simSlideBtn">
                                            <i class="fa-solid fa-cart-shopping" id="simSlideBtnIcon"></i>
                                            <span id="simSlideBtnText">বই কিনুন</span>
                                        </button>
                                    </div>
                                    <div class="col-md-4 text-center d-none d-md-flex align-items-center justify-content-center">
                                        <div class="rounded-circle d-flex align-items-center justify-content-center shadow-lg position-relative" 
                                             style="width: 120px; height: 120px; background: rgba(255, 255, 255, 0.15); border: 2px solid rgba(255, 255, 255, 0.4); backdrop-filter: blur(8px);">
                                            <i class="fa-solid fa-book-open-reader text-white" id="simSlideIcon" style="font-size: 3.8rem; filter: drop-shadow(0 4px 12px rgba(0,0,0,0.3));"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 1-Click Quick Preset Insert Bar for all 6 core banners -->
                        <div class="card p-3 bg-white rounded-4 border shadow-2xs mb-4">
                            <div class="form-label small fw-bold text-dark mb-2 d-flex align-items-center gap-1.5">
                                <i class="fa-solid fa-bolt text-warning"></i>
                                <span>তৈরি নমুনা</span>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3 py-1.5 fw-semibold" onclick="addHeroSlidePreset('bookshop')">
                                    <i class="fa-solid fa-book-open-reader me-1"></i>+ বই
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-dark rounded-pill px-3 py-1.5 fw-semibold" onclick="addHeroSlidePreset('ideapatra')">
                                    <i class="fa-solid fa-pen-nib text-danger me-1"></i>+ ব্লগ
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-success rounded-pill px-3 py-1.5 fw-semibold" onclick="addHeroSlidePreset('ebook')">
                                    <i class="fa-solid fa-mobile-screen-button me-1"></i>+ ই-বুক
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-info rounded-pill px-3 py-1.5 fw-semibold text-dark" onclick="addHeroSlidePreset('webzine')">
                                    <i class="fa-solid fa-newspaper text-info me-1"></i>+ ম্যাগাজিন
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-3 py-1.5 fw-semibold" onclick="addHeroSlidePreset('authors')">
                                    <i class="fa-solid fa-user-pen text-primary me-1"></i>+ লেখক
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-danger rounded-pill px-3 py-1.5 fw-semibold" onclick="addHeroSlidePreset('publishers')">
                                    <i class="fa-solid fa-building-columns me-1"></i>+ প্রকাশক
                                </button>
                            </div>
                        </div>

                        <!-- Dynamic Slide Cards Container -->
                        <div id="heroSlidesContainer" class="d-flex flex-column gap-3 mb-4">
                            <!-- Injected via JavaScript -->
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <button type="button" class="btn btn-outline-warning text-dark btn-sm rounded-pill px-3 fw-bold shadow-2xs" onclick="addNewHeroSlide()">
                                যোগ করুন
                            </button>
                            <span class="small text-muted">
                                <i class="fa-solid fa-circle-info text-primary me-1"></i>  বদলানোর পর ওপরের <strong>সেভ</strong> বাটন চাপুন।
                            </span>
                        </div>
                    </div>

                    <!-- Tab: Dynamic Header & Navigation Menu Builder -->
                    <div class="tab-pane fade" id="tab-menu" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>মেনু</h2><p>হেডারের মেনু ও লিংক</p></div>
                        </header>
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 pb-3 border-bottom">
                            <div>
                                <h6 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    
                                    <span>মেনু</span>
                                </h6>
                                <p class="text-muted small mb-0"></p>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 py-1.5 fw-semibold shadow-2xs" onclick="resetMenuToDefaults()">
                                    <i class="fa-solid fa-rotate-left me-1"></i> শুরুর অবস্থা
                                </button>
                                <button type="button" class="btn btn-success btn-sm rounded-pill px-3.5 py-1.5 fw-bold shadow-xs d-inline-flex align-items-center gap-1.5" onclick="addCustomMenuItem()">
                                    যোগ করুন
                                </button>
                            </div>
                        </div>

                        <!-- Live Navbar Simulator Preview -->
                        <div class="card p-3.5 bg-light rounded-4 border shadow-2xs mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-white text-dark border px-2.5 py-1 small fw-bold d-inline-flex align-items-center gap-1">
                                    <i class="fa-solid fa-eye text-primary"></i> প্রিভিউ
                                </span>
                                <span class="text-muted small" id="liveMenuCountBadge">চালু</span>
                            </div>
                            <div class="bg-white p-2.5 rounded-3 border d-flex align-items-center justify-content-center overflow-x-auto scrollbar-none shadow-2xs" style="min-height: 48px;">
                                <ul class="nav align-items-center justify-content-center gap-1 my-0 py-0 flex-nowrap" id="liveHeaderNavPreview">
                                    <!-- Live items injected via JS -->
                                </ul>
                            </div>
                        </div>

                        <!-- Quick Preset Insert Bar -->
                        <div class="card p-3 bg-white rounded-4 border shadow-2xs mb-4">
                            <div class="form-label small fw-bold text-dark mb-2 d-flex align-items-center gap-1.5">
                                <i class="fa-solid fa-bolt text-warning"></i>
                                <span>তৈরি নমুনা</span>
                            </div>
                            <div class="d-flex flex-wrap gap-1.5">
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('হোম', 'home', '/', 'house', '')">+ হোম</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('বইসমূহ', 'book.index', '/books', 'book', '')">+ বইসমূহ</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('ই-বুক', 'ebook.index', '/ebooks', 'tablet-screen-button', 'নতুন')">+ ই-বুক</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('লেখক', 'authors.index', '/authors', 'pen-fancy', '')">+ লেখক</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('প্রকাশক', 'publishers.index', '/publishers', 'building', '')">+ প্রকাশক</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('আইডিয়াপত্র', 'blog.index', '/blog', 'newspaper', '')">+ আইডিয়াপত্র</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('ওয়েবজিন', 'webzine.index', '/webzines', 'book-open', '')">+ ওয়েবজিন</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('গবেষণা', 'research.index', '/research', 'flask', '')">+ গবেষণা</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('আইডিয়া হাব', 'hub', '/hub', 'compass', '')">+ আইডিয়া হাব</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('আমাদের সম্পর্কে', 'about', '/about', 'circle-info', '')">+ আমাদের সম্পর্কে</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 fw-semibold" onclick="addMenuItemPreset('যোগাযোগ', 'contact', '/contact', 'envelope', '')">+ যোগাযোগ</button>
                            </div>
                        </div>

                        <!-- Interactive Menu Items Table -->
                        <div class="table-responsive rounded-4 border bg-white shadow-2xs mb-4">
                            <table class="table table-hover align-middle mb-0" id="menuItemsTable">
                                <thead class="table-light">
                                    <tr class="text-uppercase text-muted" style="font-size: 12px; letter-spacing: 0.5px;">
                                        <th class="ps-3" style="width: 50px;">ক্রম</th>
                                        <th style="min-width: 150px;">নাম</th>
                                        <th style="min-width: 160px;">লিংক</th>
                                        <th style="min-width: 110px;">আইকন</th>
                                        <th style="min-width: 90px;">ব্যাজ</th>
                                        <th style="min-width: 150px;">কোথায় খুলবে</th>
                                        <th class="text-center" style="width: 80px;">অবস্থা</th>
                                        <th class="text-end pe-3" style="width: 140px;">কাজ</th>
                                    </tr>
                                </thead>
                                <tbody id="menuItemsTableBody">
                                    <!-- Dynamic Rows rendered via JS -->
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold" onclick="addCustomMenuItem()">
                                যোগ করুন
                            </button>
                            <span class="small text-muted">
                                <i class="fa-solid fa-circle-info text-primary me-1"></i>  বদলানোর পর ওপরের <strong>সেভ</strong> বাটন চাপুন।
                            </span>
                        </div>
                    </div>

                    <!-- Tab 2: Theme & Colors Customizer -->
                    <div class="tab-pane fade" id="tab-theme" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>থিম</h2><p>রং ও লাইট/ডার্ক মোড</p></div>
                        </header>
                        <div class="row g-4">
                            
                            <div class="col-lg-6">
                                <h6 class="fw-bold text-dark mb-3">রং</h6>
                                <p class="small text-muted mb-3">থিম</p>

                                <div class="d-flex flex-column gap-2 mb-4">
                                    <button type="button" class="btn btn-outline-light text-dark p-3 rounded-4 border d-flex align-items-center justify-content-between hover-lift transition-all" 
                                            onclick="applyPresetTheme('#0066cc', '#0099ff')">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded-circle shadow-xs" style="width: 28px; height: 28px; background: #0066cc;"></div>
                                            <div class="text-start">
                                                <div class="fw-bold fs-6">রয়্যাল নীল</div>
                                                <div class="small text-muted">সাধারণ</div>
                                            </div>
                                        </div>
                                        <span class="badge bg-primary rounded-pill px-3 py-1.5">স্বাভাবিক</span>
                                    </button>

                                    <button type="button" class="btn btn-outline-light text-dark p-3 rounded-4 border d-flex align-items-center justify-content-between hover-lift transition-all" 
                                            onclick="applyPresetTheme('#059669', '#10b981')">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded-circle shadow-xs" style="width: 28px; height: 28px; background: #059669;"></div>
                                            <div class="text-start">
                                                <div class="fw-bold fs-6">পান্না সবুজ</div>
                                                <div class="small text-muted">প্রাকৃতিক</div>
                                            </div>
                                        </div>
                                    </button>

                                    <button type="button" class="btn btn-outline-light text-dark p-3 rounded-4 border d-flex align-items-center justify-content-between hover-lift transition-all" 
                                            onclick="applyPresetTheme('#4f46e5', '#818cf8')">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded-circle shadow-xs" style="width: 28px; height: 28px; background: #4f46e5;"></div>
                                            <div class="text-start">
                                                <div class="fw-bold fs-6">গাঢ় বেগুনি</div>
                                                <div class="small text-muted">আধুনিক</div>
                                            </div>
                                        </div>
                                    </button>

                                    <button type="button" class="btn btn-outline-light text-dark p-3 rounded-4 border d-flex align-items-center justify-content-between hover-lift transition-all" 
                                            onclick="applyPresetTheme('#be123c', '#f43f5e')">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded-circle shadow-xs" style="width: 28px; height: 28px; background: #be123c;"></div>
                                            <div class="text-start">
                                                <div class="fw-bold fs-6">লাল গোলাপি</div>
                                                <div class="small text-muted">উজ্জ্বল</div>
                                            </div>
                                        </div>
                                    </button>
                                </div>

                                <!-- Custom Color Hex Inputs -->
                                <div class="p-3 bg-light rounded-4 border">
                                    <div class="form-label small fw-bold text-dark mb-2">নিজের পছন্দের রং</div>
                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label for="primaryColorPicker" class="small text-muted">প্রধান রং</label>
                                            <div class="d-flex align-items-center gap-2">
                                                <input type="color" id="primaryColorPicker" value="{{ $themeSetting['primary_color'] ?? '#0066cc' }}" class="form-control form-control-color border-0 p-0 rounded-circle" style="width: 36px; height: 36px;" oninput="syncColor('primary', this.value)">
                                                <input type="text" name="primary_color" id="primaryColorInput" aria-label="প্রধান রঙের কোড" value="{{ $themeSetting['primary_color'] ?? '#0066cc' }}" class="form-control form-control-sm rounded-3 font-monospace" required maxlength="7" pattern="#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})" title="#0066cc-এর মতো করে লিখুন" oninput="syncColor('primary', this.value)">
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <label for="secondaryColorPicker" class="small text-muted">দ্বিতীয় রং</label>
                                            <div class="d-flex align-items-center gap-2">
                                                <input type="color" id="secondaryColorPicker" value="{{ $themeSetting['secondary_color'] ?? '#0099ff' }}" class="form-control form-control-color border-0 p-0 rounded-circle" style="width: 36px; height: 36px;" oninput="syncColor('secondary', this.value)">
                                                <input type="text" name="secondary_color" id="secondaryColorInput" aria-label="দ্বিতীয় রঙের কোড" value="{{ $themeSetting['secondary_color'] ?? '#0099ff' }}" class="form-control form-control-sm rounded-3 font-monospace" required maxlength="7" pattern="#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})" title="#0066cc-এর মতো করে লিখুন" oninput="syncColor('secondary', this.value)">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Right: Live Theme Mode & Sidebar Switch -->
                            <div class="col-lg-6">
                                <h6 class="fw-bold text-dark mb-3">মোড</h6>
                                
                                <div class="p-3 bg-light rounded-4 border mb-3">
                                    <div class="row g-2">
                                        <div class="col-4">
                                            <label class="card p-2.5 border-2 rounded-3 text-center cursor-pointer hover-lift transition-all {{ ($themeSetting['default_mode'] ?? 'light') === 'light' ? 'border-primary bg-white shadow-xs' : 'border-transparent bg-white' }}">
                                                <input type="radio" name="default_mode" value="light" class="d-none" {{ ($themeSetting['default_mode'] ?? 'light') === 'light' ? 'checked' : '' }}>
                                                <i class="fa-solid fa-sun fs-4 text-warning mb-1"></i>
                                                <div class="fw-bold small">হালকা</div>
                                            </label>
                                        </div>
                                        <div class="col-4">
                                            <label class="card p-2.5 border-2 rounded-3 text-center cursor-pointer hover-lift transition-all {{ ($themeSetting['default_mode'] ?? '') === 'dark' ? 'border-primary bg-white shadow-xs' : 'border-transparent bg-white' }}">
                                                <input type="radio" name="default_mode" value="dark" class="d-none" {{ ($themeSetting['default_mode'] ?? '') === 'dark' ? 'checked' : '' }}>
                                                <i class="fa-solid fa-moon fs-4 text-primary mb-1"></i>
                                                <div class="fw-bold small">গাঢ়</div>
                                            </label>
                                        </div>
                                        <div class="col-4">
                                            <label class="card p-2.5 border-2 rounded-3 text-center cursor-pointer hover-lift transition-all {{ ($themeSetting['default_mode'] ?? '') === 'auto' ? 'border-primary bg-white shadow-xs' : 'border-transparent bg-white' }}">
                                                <input type="radio" name="default_mode" value="auto" class="d-none" {{ ($themeSetting['default_mode'] ?? '') === 'auto' ? 'checked' : '' }}>
                                                <i class="fa-solid fa-desktop fs-4 text-info mb-1"></i>
                                                <div class="fw-bold small">ডিভাইস অনুযায়ী</div>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- Sidebar Theme Preset -->
                                <div class="p-3 bg-light rounded-4 border mb-3">
                                    <label for="f_sidebar_theme" class="form-label small fw-bold text-dark mb-2"><i class="fa-solid fa-table-columns text-primary me-1.5"></i>সাইডবারের রং</label>
                                    <select id="f_sidebar_theme" name="sidebar_theme" class="form-select form-select-sm rounded-3">
                                        <option value="theme-deep-navy" {{ ($themeSetting['sidebar_theme'] ?? '') === 'theme-deep-navy' ? 'selected' : '' }}>নেভি নীল</option>
                                        <option value="theme-midnight-slate" {{ ($themeSetting['sidebar_theme'] ?? '') === 'theme-midnight-slate' ? 'selected' : '' }}>স্লেট</option>
                                        <option value="theme-emerald-forest" {{ ($themeSetting['sidebar_theme'] ?? '') === 'theme-emerald-forest' ? 'selected' : '' }}>সবুজ</option>
                                        <option value="theme-royal-purple" {{ ($themeSetting['sidebar_theme'] ?? '') === 'theme-royal-purple' ? 'selected' : '' }}>বেগুনি</option>
                                        <option value="theme-crimson-night" {{ ($themeSetting['sidebar_theme'] ?? '') === 'theme-crimson-night' ? 'selected' : '' }}>লাল</option>
                                        <option value="theme-minimal-light" {{ ($themeSetting['sidebar_theme'] ?? '') === 'theme-minimal-light' ? 'selected' : '' }}>হালকা</option>
                                    </select>
                                </div>

                                <!-- Bengali Font Family -->
                                <div class="p-3 bg-light rounded-4 border">
                                    <label for="f_font_family" class="form-label small fw-bold text-dark mb-2"><i class="fa-solid fa-font text-primary me-1.5"></i>ফন্ট</label>
                                    <select id="f_font_family" name="font_family" class="form-select form-select-sm rounded-3">
                                        <option value="Kalpurush" {{ ($themeSetting['font_family'] ?? '') === 'Kalpurush' ? 'selected' : '' }}>কালপুরুষ</option>
                                        <option value="Nikosh" {{ ($themeSetting['font_family'] ?? '') === 'Nikosh' ? 'selected' : '' }}>নিকষ</option>
                                        <option value="Inter" {{ ($themeSetting['font_family'] ?? '') === 'Inter' ? 'selected' : '' }}>Inter</option>
                                    </select>
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Tab 3: System Notice & Announcement -->
                    <div class="tab-pane fade" id="tab-notice" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>নোটিশ</h2><p>সাইটজুড়ে ঘোষণার বার</p></div>
                        </header>
                        <div class="row g-4">
                            
                            <div class="col-lg-7">
                                <h6 class="fw-bold text-dark mb-3">নোটিশ</h6>
                                
                                <div class="mb-3">
                                    <label for="noticeTextInput" class="form-label small fw-semibold text-muted">নোটিশের লেখা</label>
                                    <textarea name="notice_text" id="noticeTextInput" class="form-control rounded-3" rows="4" oninput="updateLiveNoticePreview()">{{ $noticeSetting['text'] ?? '' }}</textarea>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label for="noticeTypeSelect" class="form-label small fw-semibold text-muted">ধরন</label>
                                        <select name="notice_type" id="noticeTypeSelect" class="form-select rounded-3" onchange="updateLiveNoticePreview()">
                                            <option value="info" {{ ($noticeSetting['type'] ?? '') === 'info' ? 'selected' : '' }}>তথ্য</option>
                                            <option value="warning" {{ ($noticeSetting['type'] ?? '') === 'warning' ? 'selected' : '' }}>ঘোষণা</option>
                                            <option value="success" {{ ($noticeSetting['type'] ?? '') === 'success' ? 'selected' : '' }}>অফার</option>
                                            <option value="danger" {{ ($noticeSetting['type'] ?? '') === 'danger' ? 'selected' : '' }}>জরুরি</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-label small fw-semibold text-muted">অবস্থা</div>
                                        <div class="form-check form-switch p-2 bg-light rounded-3 px-3 d-flex align-items-center justify-content-between border">
                                            <label class="form-check-label small fw-bold text-dark cursor-pointer ms-0 me-2" for="noticeActiveSwitch">
                                                দেখান
                                            </label>
                                            <input class="form-check-input cursor-pointer" type="checkbox" role="switch" id="noticeActiveSwitch" name="notice_active" value="1" {{ !empty($noticeSetting['active']) ? 'checked' : '' }} onchange="updateLiveNoticePreview()">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Right: Live Notice Preview -->
                            <div class="col-lg-5">
                                <h6 class="fw-bold text-dark mb-3">প্রিভিউ</h6>
                                
                                <div class="p-4 bg-light rounded-4 border">
                                    <div id="noticePreviewBox" class="alert alert-{{ $noticeSetting['type'] ?? 'info' }} rounded-3 shadow-xs d-flex align-items-center gap-2 mb-0 {{ empty($noticeSetting['active']) ? 'opacity-50' : '' }}">
                                        <i class="fa-solid fa-circle-info fs-5" id="noticePreviewIcon"></i>
                                        <span id="noticePreviewText">{{ $noticeSetting['text'] ?? 'নোটিশের লেখা এখানে দেখা যাবে।' }}</span>
                                    </div>
                                    <span class="small text-muted mt-2 d-block" id="noticeStatusText">
                                        {{ !empty($noticeSetting['active']) ? 'সাইটে দেখাচ্ছে' : 'নোটিশ এখন বন্ধ' }}
                                    </span>
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Tab 4: E-commerce & Delivery Configuration -->
                    <div class="tab-pane fade" id="tab-ecom" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>ডেলিভারি ও অফার</h2><p>ডেলিভারি চার্জ, হেল্পলাইন, কুপন ও অফার</p></div>
                        </header>
                        <div class="row g-4">
                            
                            <!-- Delivery Charges -->
                            <div class="col-lg-6">
                                <h6 class="fw-bold text-dark mb-3">ডেলিভারি চার্জ</h6>
                                
                                <div class="mb-3">
                                    <label for="f_delivery_dhaka" class="form-label small fw-semibold text-muted">ঢাকার ভেতরে</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold">৳</span>
                                        <input id="f_delivery_dhaka" type="number" min="0" step="any" required name="delivery_dhaka" value="{{ $ecomSetting['delivery_dhaka'] ?? 50 }}" class="form-control rounded-end-3">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_delivery_sub" class="form-label small fw-semibold text-muted">ঢাকার আশপাশে</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold">৳</span>
                                        <input id="f_delivery_sub" type="number" min="0" step="any" required name="delivery_sub" value="{{ $ecomSetting['delivery_sub'] ?? 100 }}" class="form-control rounded-end-3">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_delivery_outside" class="form-label small fw-semibold text-muted">ঢাকার বাইরে</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold">৳</span>
                                        <input id="f_delivery_outside" type="number" min="0" step="any" required name="delivery_outside" value="{{ $ecomSetting['delivery_outside'] ?? 120 }}" class="form-control rounded-end-3">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_gift_wrap_fee" class="form-label small fw-semibold text-muted">গিফট র‍্যাপের খরচ</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold">৳</span>
                                        <input id="f_gift_wrap_fee" type="number" min="0" step="any" required name="gift_wrap_fee" value="{{ $ecomSetting['gift_wrap_fee'] ?? 20 }}" class="form-control rounded-end-3">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_free_delivery_threshold" class="form-label small fw-semibold text-muted">ফ্রি ডেলিভারির সীমা</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light fw-bold">৳</span>
                                        <input id="f_free_delivery_threshold" type="number" min="0" step="any" required name="free_delivery_threshold" value="{{ $ecomSetting['free_delivery_threshold'] ?? 1500 }}" class="form-control rounded-end-3">
                                    </div>
                                    <div class="form-text small">এই টাকার বেশি অর্ডারে ডেলিভারি ফ্রি। 0 দিলে সব অর্ডারেই ফ্রি।</div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label for="f_weight_free_kg" class="form-label small fw-semibold text-muted">যত কেজি পর্যন্ত বাড়তি খরচ নেই</label>
                                        <input id="f_weight_free_kg" type="number" min="0" step="any" name="weight_free_kg" value="{{ $ecomSetting['weight_free_kg'] ?? 2 }}" class="form-control">
                                    </div>
                                    <div class="col-6">
                                        <label for="f_weight_fee_per_kg" class="form-label small fw-semibold text-muted">তার বেশি হলে প্রতি কেজি ৳</label>
                                        <input id="f_weight_fee_per_kg" type="number" min="0" step="any" name="weight_fee_per_kg" value="{{ $ecomSetting['weight_fee_per_kg'] ?? 0 }}" class="form-control">
                                    </div>
                                    <div class="form-text small">প্রতি কেজির ঘরে 0 থাকলে ওজন ধরা হবে না।</div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_points_value" class="form-label small fw-semibold text-muted">১ লয়্যালটি পয়েন্টের দাম (৳)</label>
                                    <input id="f_points_value" type="number" min="0" max="100" step="any" name="points_value" value="{{ $ecomSetting['points_value'] ?? 0 }}" class="form-control">
                                    <div class="form-text small">0 থাকলে ক্রেতা পয়েন্ট খরচ করতে পারবেন না।</div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_order_alert_phone" class="form-label small fw-semibold text-muted">নতুন অর্ডার এলে এসএমএস যাবে যে নম্বরে</label>
                                    <input id="f_order_alert_phone" type="tel" name="order_alert_phone" maxlength="20" value="{{ $ecomSetting['order_alert_phone'] ?? '' }}" class="form-control" placeholder="01XXXXXXXXX">
                                    <div class="form-text small">খালি রাখলে এসএমএস যাবে না। প্রতি অর্ডারে একটি এসএমএসের খরচ লাগে।</div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_order_alert_emails" class="form-label small fw-semibold text-muted">নতুন অর্ডারের খবর আর যে ই-মেইলে যাবে</label>
                                    <input id="f_order_alert_emails" type="text" name="order_alert_emails" maxlength="500" value="{{ $ecomSetting['order_alert_emails'] ?? '' }}" class="form-control" placeholder="একাধিক হলে কমা দিয়ে লিখুন">
                                    <div class="form-text small">যোগাযোগের ই-মেইলে এমনিতেই যায়।</div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_grocery_slots" class="form-label small fw-semibold text-muted">গ্রোসারি পৌঁছানোর সময়</label>
                                    <textarea id="f_grocery_slots" name="grocery_slots" rows="3" maxlength="600" class="form-control" placeholder="সকাল ১০টা – দুপুর ১টা">{{ $ecomSetting['grocery_slots'] ?? '' }}</textarea>
                                    <div class="form-text small">প্রতি লাইনে একটি। কার্টে গ্রোসারি থাকলে ক্রেতা এখান থেকে বাছবেন।</div>
                                </div>
                            </div>

                            <!-- Customer Support Contacts -->
                            <div class="col-lg-6">
                                <h6 class="fw-bold text-dark mb-3">গ্রাহক সেবা</h6>
                                
                                <div class="mb-3">
                                    <label for="f_helpline_phone" class="form-label small fw-semibold text-muted">হেল্পলাইন নম্বর</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="fa-solid fa-phone text-success"></i></span>
                                        <input id="f_helpline_phone" type="text" name="helpline_phone" required data-sync="phone" value="{{ $ecomSetting['helpline_phone'] ?? '01726976982' }}" class="form-control rounded-end-3">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_whatsapp_number" class="form-label small fw-semibold text-muted">হোয়াটসঅ্যাপ</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="fa-brands fa-whatsapp text-success"></i></span>
                                        <input id="f_whatsapp_number" type="text" name="whatsapp_number" required data-sync="whatsapp" value="{{ $ecomSetting['whatsapp_number'] ?? '01726976982' }}" class="form-control rounded-end-3">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="f_helpline_email" class="form-label small fw-semibold text-muted">ইমেইল</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="fa-solid fa-envelope text-primary"></i></span>
                                        <input id="f_helpline_email" type="email" name="helpline_email" required data-sync="email" value="{{ $ecomSetting['helpline_email'] ?? 'ideapbd@gmail.com' }}" class="form-control rounded-end-3">
                                    </div>
                                </div>

                                <div class="p-3 bg-white rounded-3 border border-2 border-danger-subtle mt-3">
                                    <h6 class="fw-bold text-dark mb-2"><i class="fa-solid fa-mobile-screen-button text-danger me-1"></i> মোবাইল ব্যাংকিং</h6>
                                    
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-6">
                                            <label for="f_bkash_number" class="form-label small fw-semibold text-muted mb-1">বিকাশ নম্বর</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text text-white fw-bold" style="background:#d82a6f;">বিকাশ</span>
                                                <input id="f_bkash_number" type="text" name="bkash_number" data-sync="bkash" value="{{ $ecomSetting['bkash_number'] ?? '01558712810' }}" class="form-control rounded-end-3 font-monospace">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="f_nagad_number" class="form-label small fw-semibold text-muted mb-1">নগদ নম্বর</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text text-white fw-bold" style="background:#e8590c;">নগদ</span>
                                                <input id="f_nagad_number" type="text" name="nagad_number" data-sync="nagad" value="{{ $ecomSetting['nagad_number'] ?? '01558712810' }}" class="form-control rounded-end-3 font-monospace">
                                            </div>
                                        </div>
                                    </div>

                                    <div>
                                        <label for="f_payment_instruction" class="form-label small fw-semibold text-muted mb-1">ক্রেতার জন্য নির্দেশনা</label>
                                        <input id="f_payment_instruction" type="text" name="payment_instruction" value="{{ $ecomSetting['payment_instruction'] ?? 'Send money to the provided number and enter TrxID and sending number.' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>

                        </div>

                        <!-- Coupon & Special Threshold Offers Row -->
                        <div class="row g-4 mt-2 pt-3 border-top">
                            <!-- Coupon Code Settings -->
                            <div class="col-lg-6">
                                <div class="p-3.5 bg-light rounded-4 border">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                            কুপন
                                        </h6>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input cursor-pointer" type="checkbox" name="coupon_enabled" value="1" id="couponEnabledSwitch" {{ !empty($ecomSetting['coupon_enabled']) ? 'checked' : '' }}>
                                            <label class="form-check-label small fw-bold text-dark cursor-pointer ms-1" for="couponEnabledSwitch">চালু</label>
                                        </div>
                                    </div>
                                    <p class="small text-muted mb-3"></p>

                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <label for="f_coupon_code" class="form-label small fw-semibold text-muted mb-1">কুপন কোড</label>
                                            <input id="f_coupon_code" type="text" name="coupon_code" value="{{ $ecomSetting['coupon_code'] ?? 'IDEA2026' }}" class="form-control rounded-3 font-monospace text-uppercase fw-bold">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="f_coupon_type" class="form-label small fw-semibold text-muted mb-1">ছাড়ের ধরন</label>
                                            <select id="f_coupon_type" name="coupon_type" class="form-select rounded-3">
                                                <option value="percent" {{ ($ecomSetting['coupon_type'] ?? 'percent') === 'percent' ? 'selected' : '' }}>শতাংশ (%)</option>
                                                <option value="fixed" {{ ($ecomSetting['coupon_type'] ?? '') === 'fixed' ? 'selected' : '' }}>নির্দিষ্ট টাকা (৳)</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <label for="f_coupon_discount" class="form-label small fw-semibold text-muted mb-1">ছাড়ের পরিমাণ (% বা ৳)</label>
                                            <input id="f_coupon_discount" type="number" min="0" step="any" required name="coupon_discount" value="{{ $ecomSetting['coupon_discount'] ?? 10 }}" class="form-control rounded-3">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="f_coupon_min_order" class="form-label small fw-semibold text-muted mb-1">সর্বনিম্ন অর্ডার (৳)</label>
                                            <input id="f_coupon_min_order" type="number" min="0" step="any" required name="coupon_min_order" value="{{ $ecomSetting['coupon_min_order'] ?? 500 }}" class="form-control rounded-3">
                                        </div>
                                    </div>

                                    <div>
                                        <label for="f_coupon_description" class="form-label small fw-semibold text-muted mb-1">বিবরণ</label>
                                        <input id="f_coupon_description" type="text" name="coupon_description" value="{{ $ecomSetting['coupon_description'] ?? 'Special Promo Discount' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>

                            <!-- Special Threshold-based Offer Settings -->
                            <div class="col-lg-6">
                                <div class="p-3.5 bg-light rounded-4 border">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                            বড় অর্ডারে অফার
                                        </h6>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input cursor-pointer" type="checkbox" name="threshold_offer_enabled" value="1" id="thresholdOfferSwitch" {{ !empty($ecomSetting['threshold_offer_enabled']) ? 'checked' : '' }}>
                                            <label class="form-check-label small fw-bold text-dark cursor-pointer ms-1" for="thresholdOfferSwitch">চালু</label>
                                        </div>
                                    </div>
                                    <p class="small text-muted mb-3"></p>

                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <label for="f_threshold_offer_amount" class="form-label small fw-semibold text-muted mb-1">কত টাকার অর্ডারে (৳)</label>
                                            <input id="f_threshold_offer_amount" type="number" min="0" step="any" required name="threshold_offer_amount" value="{{ $ecomSetting['threshold_offer_amount'] ?? 1000 }}" class="form-control rounded-3">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="f_threshold_offer_type" class="form-label small fw-semibold text-muted mb-1">কী পাবেন</label>
                                            <select id="f_threshold_offer_type" name="threshold_offer_type" class="form-select rounded-3">
                                                <option value="free_delivery" {{ ($ecomSetting['threshold_offer_type'] ?? 'free_delivery') === 'free_delivery' ? 'selected' : '' }}>ফ্রি ডেলিভারি</option>
                                                <option value="flat_discount" {{ ($ecomSetting['threshold_offer_type'] ?? '') === 'flat_discount' ? 'selected' : '' }}>নির্দিষ্ট টাকা ছাড় (৳)</option>
                                                <option value="percent_discount" {{ ($ecomSetting['threshold_offer_type'] ?? '') === 'percent_discount' ? 'selected' : '' }}>শতাংশ (%)</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label for="f_threshold_offer_discount" class="form-label small fw-semibold text-muted mb-1">ছাড়ের পরিমাণ (% বা ৳)</label>
                                        <input id="f_threshold_offer_discount" type="number" min="0" step="any" required name="threshold_offer_discount" value="{{ $ecomSetting['threshold_offer_discount'] ?? 100 }}" class="form-control rounded-3">
                                    </div>

                                    <div>
                                        <label for="f_threshold_offer_title" class="form-label small fw-semibold text-muted mb-1">অফারের শিরোনাম</label>
                                        <input id="f_threshold_offer_title" type="text" name="threshold_offer_title" value="{{ $ecomSetting['threshold_offer_title'] ?? 'Free on Orders Over ৳1000!' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: Invoice & Sender Details -->
                    <div class="tab-pane fade" id="tab-invoice" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>ইনভয়েস</h2><p>ইনভয়েসের প্রেরক, শিরোনাম ও শর্ত</p></div>
                        </header>
                        <div class="row g-4">
                            
                            <!-- Sender Information Form -->
                            <div class="col-lg-7">
                                <h6 class="fw-bold text-dark mb-3">প্রেরক</h6>
                                <p class="small text-muted mb-3"></p>

                                <div class="mb-3">
                                    <label for="invSenderName" class="form-label small fw-semibold text-muted">প্রতিষ্ঠানের নাম <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="fa-solid fa-book-open text-primary"></i></span>
                                        <input type="text" name="invoice_sender_name" id="invSenderName" value="{{ $invoiceSetting['sender_name'] ?? 'Idea Prakashan' }}" class="form-control rounded-end-3" required oninput="updateInvoicePreview()">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="invSenderAddress" class="form-label small fw-semibold text-muted">ঠিকানা <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="fa-solid fa-location-dot text-danger"></i></span>
                                        <input type="text" name="invoice_sender_address" id="invSenderAddress" value="{{ $invoiceSetting['sender_address'] ?? 'Central Road, Rangpur 5400, Bangladesh' }}" class="form-control rounded-end-3" required oninput="updateInvoicePreview()">
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label for="invSenderPhone" class="form-label small fw-semibold text-muted">ফোন <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light"><i class="fa-solid fa-phone text-success"></i></span>
                                            <input type="text" name="invoice_sender_phone" id="invSenderPhone" value="{{ $invoiceSetting['sender_phone'] ?? '01558712870' }}" class="form-control rounded-end-3" required oninput="updateInvoicePreview()">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="invSenderEmail" class="form-label small fw-semibold text-muted">ইমেইল</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light"><i class="fa-solid fa-envelope text-primary"></i></span>
                                            <input type="email" name="invoice_sender_email" id="invSenderEmail" value="{{ $invoiceSetting['sender_email'] ?? 'ideapbd@gmail.com' }}" class="form-control rounded-end-3" oninput="updateInvoicePreview()">
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label for="invSenderWebsite" class="form-label small fw-semibold text-muted">ওয়েবসাইট</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light"><i class="fa-solid fa-globe text-info"></i></span>
                                            <input type="text" name="invoice_sender_website" id="invSenderWebsite" value="{{ $invoiceSetting['sender_website'] ?? 'www.ideaabd.com' }}" class="form-control rounded-end-3" oninput="updateInvoicePreview()">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="invTitle" class="form-label small fw-semibold text-muted">ইনভয়েসের শিরোনাম</label>
                                        <input type="text" name="invoice_title" id="invTitle" value="{{ $invoiceSetting['invoice_title'] ?? 'Cash Memo / Invoice' }}" class="form-control rounded-3" oninput="updateInvoicePreview()">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="invTerms" class="form-label small fw-semibold text-muted">শর্ত</label>
                                    <textarea name="invoice_terms" id="invTerms" rows="2" class="form-control rounded-3" oninput="updateInvoicePreview()">{{ $invoiceSetting['invoice_terms'] ?? 'Please inspect books upon delivery. For queries, contact helpline immediately.' }}</textarea>
                                </div>

                                <div class="mb-3">
                                    <label for="invFooter" class="form-label small fw-semibold text-muted">নিচের লেখা</label>
                                    <input type="text" name="invoice_footer" id="invFooter" value="{{ $invoiceSetting['invoice_footer'] ?? 'Thank you for choosing ideaabd!' }}" class="form-control rounded-3" oninput="updateInvoicePreview()">
                                </div>
                            </div>

                            <!-- Live Invoice Sender Preview -->
                            <div class="col-lg-5">
                                <h6 class="fw-bold text-dark mb-3">প্রিভিউ</h6>
                                <div class="p-4 bg-light rounded-4 border">
                                    <div class="card border border-2 border-primary-subtle rounded-3 shadow-xs overflow-hidden">
                                        <div class="card-header bg-primary text-white py-2 px-3 d-flex justify-content-between align-items-center">
                                            <span class="small fw-bold" id="prevInvTitle">{{ $invoiceSetting['invoice_title'] ?? 'Cash Memo / Invoice' }}</span>
                                            <span class="badge bg-white text-primary font-monospace small">#IDP-2026-1001</span>
                                        </div>
                                        <div class="card-body p-3 bg-white">
                                            <div class="d-flex align-items-center gap-2 mb-2 pb-2 border-bottom">
                                                <img src="{{ \App\Support\SiteSetting::billLogoUrl($invoiceSetting['logo'] ?? null) }}" alt="Logo" style="height: 28px; width: auto;" onerror="this.style.display='none'">
                                                <div>
                                                    <div class="fw-bold text-dark fs-6 mb-0" id="prevSenderName">{{ $invoiceSetting['sender_name'] ?? 'Idea Prakashan' }}</div>
                                                    <div class="small text-muted" id="prevSenderWebsite">{{ $invoiceSetting['sender_website'] ?? 'www.ideaabd.com' }}</div>
                                                </div>
                                            </div>
                                            <div class="small text-secondary mb-1">
                                                <i class="fa-solid fa-location-dot text-danger me-1"></i>
                                                <span id="prevSenderAddress">{{ $invoiceSetting['sender_address'] ?? 'Central Road, Rangpur 5400, Bangladesh' }}</span>
                                            </div>
                                            <div class="small text-secondary mb-1">
                                                <i class="fa-solid fa-phone text-success me-1"></i>
                                                <span id="prevSenderPhone">{{ $invoiceSetting['sender_phone'] ?? '01558712870' }}</span>
                                            </div>
                                            <div class="small text-secondary mb-2">
                                                <i class="fa-solid fa-envelope text-primary me-1"></i>
                                                <span id="prevSenderEmail">{{ $invoiceSetting['sender_email'] ?? 'ideapbd@gmail.com' }}</span>
                                            </div>
                                            <div class="p-2 bg-light rounded text-muted" style="font-size: 0.75rem;">
                                                <i class="fa-solid fa-circle-info text-info me-1"></i>
                                                <span id="prevInvTerms">{{ $invoiceSetting['invoice_terms'] ?? 'Please inspect books upon delivery.' }}</span>
                                            </div>
                                        </div>
                                        <div class="card-footer bg-light py-1.5 px-3 text-center border-top">
                                            <span class="text-muted small" style="font-size: 12px;" id="prevInvFooter">{{ $invoiceSetting['invoice_footer'] ?? 'Thank you for choosing ideaabd!' }}</span>
                                        </div>
                                    </div>
                                    <small class="text-muted d-block text-center mt-2"></small>
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Tab 5: Customizable Payment Gateways -->
                    <div class="tab-pane fade" id="tab-payment" role="tabpanel">
                        <header class="st-pane-head">
                            <span class="st-pane-icon"><i class="fa-solid fa-credit-card"></i></span>
                            <div><h2>পেমেন্ট</h2><p>বিকাশ, নগদ, ব্যাংক ও ক্যাশ অন ডেলিভারি</p></div>
                        </header>
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h6 class="fw-bold text-dark mb-1"><i class="fa-solid fa-credit-card text-danger me-2"></i>পেমেন্টের উপায়</h6>
                                <p class="small text-muted mb-0"></p>
                            </div>
                        </div>

                        <div class="row g-4">
                            <!-- bKash Box -->
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded-4 border h-100 border-2" style="border-color: #fce7f3 !important;">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge text-white px-2.5 py-1 fw-bold" style="background:#d82a6f;">বিকাশ</span>
                                            <span class="fw-bold text-dark small">বিকাশ পেমেন্ট</span>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="gateways[bkash][enabled]" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" aria-label="বিকাশ চালু" name="gateways[bkash][enabled]" value="1" {{ !empty($paymentGateways['bkash']['enabled']) ? 'checked' : '' }}>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-2">
                                        <div class="col-7">
                                            <label for="f_gateways_bkash_number" class="form-label small fw-semibold text-muted mb-1">বিকাশ নম্বর</label>
                                            <input id="f_gateways_bkash_number" type="text" name="gateways[bkash][number]" data-sync="bkash" value="{{ $paymentGateways['bkash']['number'] ?? '01558712810' }}" class="form-control form-control-sm font-monospace rounded-3">
                                        </div>
                                        <div class="col-5">
                                            <label for="f_gateways_bkash_type" class="form-label small fw-semibold text-muted mb-1">অ্যাকাউন্টের ধরন</label>
                                            <select id="f_gateways_bkash_type" name="gateways[bkash][type]" class="form-select form-select-sm rounded-3">
                                                <option value="personal" {{ ($paymentGateways['bkash']['type'] ?? '') === 'personal' ? 'selected' : '' }}>পার্সোনাল</option>
                                                <option value="merchant" {{ ($paymentGateways['bkash']['type'] ?? '') === 'merchant' ? 'selected' : '' }}>মার্চেন্ট</option>
                                                <option value="agent" {{ ($paymentGateways['bkash']['type'] ?? '') === 'agent' ? 'selected' : '' }}>এজেন্ট</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="f_gateways_bkash_instructions" class="form-label small fw-semibold text-muted mb-1">ক্রেতার জন্য নির্দেশনা</label>
                                        <input id="f_gateways_bkash_instructions" type="text" name="gateways[bkash][instructions]" value="{{ $paymentGateways['bkash']['instructions'] ?? 'Use Send Money in bKash app to transfer bill total to the provided number.' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>

                            <!-- Nagad Box -->
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded-4 border h-100 border-2" style="border-color: #ffedd5 !important;">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge text-white px-2.5 py-1 fw-bold" style="background:#e8590c;">নগদ</span>
                                            <span class="fw-bold text-dark small">নগদ পেমেন্ট</span>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="gateways[nagad][enabled]" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" aria-label="নগদ চালু" name="gateways[nagad][enabled]" value="1" {{ !empty($paymentGateways['nagad']['enabled']) ? 'checked' : '' }}>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-2">
                                        <div class="col-7">
                                            <label for="f_gateways_nagad_number" class="form-label small fw-semibold text-muted mb-1">নগদ নম্বর</label>
                                            <input id="f_gateways_nagad_number" type="text" name="gateways[nagad][number]" data-sync="nagad" value="{{ $paymentGateways['nagad']['number'] ?? '01558712810' }}" class="form-control form-control-sm font-monospace rounded-3">
                                        </div>
                                        <div class="col-5">
                                            <label for="f_gateways_nagad_type" class="form-label small fw-semibold text-muted mb-1">অ্যাকাউন্টের ধরন</label>
                                            <select id="f_gateways_nagad_type" name="gateways[nagad][type]" class="form-select form-select-sm rounded-3">
                                                <option value="personal" {{ ($paymentGateways['nagad']['type'] ?? '') === 'personal' ? 'selected' : '' }}>পার্সোনাল</option>
                                                <option value="merchant" {{ ($paymentGateways['nagad']['type'] ?? '') === 'merchant' ? 'selected' : '' }}>মার্চেন্ট</option>
                                                <option value="agent" {{ ($paymentGateways['nagad']['type'] ?? '') === 'agent' ? 'selected' : '' }}>এজেন্ট</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="f_gateways_nagad_instructions" class="form-label small fw-semibold text-muted mb-1">ক্রেতার জন্য নির্দেশনা</label>
                                        <input id="f_gateways_nagad_instructions" type="text" name="gateways[nagad][instructions]" value="{{ $paymentGateways['nagad']['instructions'] ?? 'Use Send Money in Nagad app to transfer bill total to the provided number.' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>

                            <!-- Rocket Box -->
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded-4 border h-100">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge text-white px-2.5 py-1 fw-bold" style="background:#8b5cf6;">রকেট</span>
                                            <span class="fw-bold text-dark small">রকেট পেমেন্ট</span>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="gateways[rocket][enabled]" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" aria-label="রকেট চালু" name="gateways[rocket][enabled]" value="1" {{ !empty($paymentGateways['rocket']['enabled']) ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-7">
                                            <label for="f_gateways_rocket_number" class="form-label small fw-semibold text-muted mb-1">রকেট নম্বর</label>
                                            <input id="f_gateways_rocket_number" type="text" name="gateways[rocket][number]" value="{{ $paymentGateways['rocket']['number'] ?? '01558712810' }}" class="form-control form-control-sm font-monospace rounded-3">
                                        </div>
                                        <div class="col-5">
                                            <label for="f_gateways_rocket_type" class="form-label small fw-semibold text-muted mb-1">অ্যাকাউন্টের ধরন</label>
                                            <select id="f_gateways_rocket_type" name="gateways[rocket][type]" class="form-select form-select-sm rounded-3">
                                                @foreach(\App\Support\CartPricing::ACCOUNTS as $tk => [$tw])<option value="{{ $tk }}" @selected(($paymentGateways['rocket']['type'] ?? '') === $tk)>{{ $tw }}</option>@endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="f_gateways_rocket_instructions" class="form-label small fw-semibold text-muted mb-1">ক্রেতার জন্য নির্দেশনা</label>
                                        <input id="f_gateways_rocket_instructions" type="text" name="gateways[rocket][instructions]" value="{{ $paymentGateways['rocket']['instructions'] ?? 'Transfer bill amount via Rocket Send Money.' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>

                            <!-- Cash on Delivery (COD) Box -->
                            <div class="col-md-6">
                                <div class="p-3 bg-light rounded-4 border h-100 border-2" style="border-color: #dcfce7 !important;">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-success text-white px-2.5 py-1 fw-bold">ক্যাশ অন ডেলিভারি</span>
                                            <span class="fw-bold text-dark small">হাতে পেয়ে টাকা</span>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="gateways[cod][enabled]" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" aria-label="ক্যাশ অন ডেলিভারি চালু" name="gateways[cod][enabled]" value="1" {{ !empty($paymentGateways['cod']['enabled']) ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <p class="small text-muted mb-2">বন্ধ রাখলে ক্রেতাকে আগে টাকা পাঠিয়ে TrxID দিয়ে অর্ডার করতে হবে। পেমেন্ট পাতার সুইচটিও এটিই।</p>
                                    <div class="mb-2">
                                        <label for="f_gateways_cod_name" class="form-label small fw-semibold text-muted mb-1">ক্রেতাকে যে নাম দেখাবে</label>
                                        <input id="f_gateways_cod_name" type="text" name="gateways[cod][name]" value="{{ $paymentGateways['cod']['name'] ?? 'Cash on Delivery (COD)' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                    <div>
                                        <label for="f_gateways_cod_instructions" class="form-label small fw-semibold text-muted mb-1">ক্রেতার জন্য নির্দেশনা</label>
                                        <input id="f_gateways_cod_instructions" type="text" name="gateways[cod][instructions]" value="{{ $paymentGateways['cod']['instructions'] ?? 'Pay cash directly upon book delivery.' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>

                            <!-- Bank Transfer Box -->
                            <div class="col-12">
                                <div class="p-3 bg-light rounded-4 border">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-secondary text-white px-2.5 py-1 fw-bold"><i class="fa-solid fa-building-columns me-1"></i> ব্যাংক ট্রান্সফার</span>
                                            <span class="fw-bold text-dark small">ব্যাংক জমা</span>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="gateways[bank][enabled]" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" aria-label="ব্যাংক চালু" name="gateways[bank][enabled]" value="1" {{ !empty($paymentGateways['bank']['enabled']) ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-3">
                                            <label for="f_gateways_bank_bank_name" class="form-label small fw-semibold text-muted mb-1">ব্যাংকের নাম</label>
                                            <input id="f_gateways_bank_bank_name" type="text" name="gateways[bank][bank_name]" value="{{ $paymentGateways['bank']['bank_name'] ?? 'Islami Bank Bangladesh Ltd' }}" class="form-control form-control-sm rounded-3">
                                        </div>
                                        <div class="col-md-3">
                                            <label for="f_gateways_bank_account_name" class="form-label small fw-semibold text-muted mb-1">অ্যাকাউন্টের নাম</label>
                                            <input id="f_gateways_bank_account_name" type="text" name="gateways[bank][account_name]" value="{{ $paymentGateways['bank']['account_name'] ?? 'Idea Prakashan' }}" class="form-control form-control-sm rounded-3">
                                        </div>
                                        <div class="col-md-3">
                                            <label for="f_gateways_bank_account_no" class="form-label small fw-semibold text-muted mb-1">অ্যাকাউন্ট নম্বর</label>
                                            <input id="f_gateways_bank_account_no" type="text" name="gateways[bank][account_no]" value="{{ $paymentGateways['bank']['account_no'] ?? '2050XXXXXXXXX' }}" class="form-control form-control-sm font-monospace rounded-3">
                                        </div>
                                        <div class="col-md-3">
                                            <label for="f_gateways_bank_branch" class="form-label small fw-semibold text-muted mb-1">শাখা</label>
                                            <input id="f_gateways_bank_branch" type="text" name="gateways[bank][branch]" value="{{ $paymentGateways['bank']['branch'] ?? 'Rangpur Branch' }}" class="form-control form-control-sm rounded-3">
                                        </div>
                                    </div>
                                    <div>
                                        <label for="f_gateways_bank_instructions" class="form-label small fw-semibold text-muted mb-1">ক্রেতার জন্য নির্দেশনা</label>
                                        <input id="f_gateways_bank_instructions" type="text" name="gateways[bank][instructions]" value="{{ $paymentGateways['bank']['instructions'] ?? 'Deposit amount in bank and provide receipt slip or reference number.' }}" class="form-control form-control-sm rounded-3">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 6: Server Diagnostics & Maintenance -->
                    <div class="tab-pane fade" id="tab-system" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>সিস্টেম</h2><p>স্বাস্থ্য পরীক্ষা, মেইনটেন্যান্স, ক্যাশ, ব্যাকআপ ও হিস্ট্রি</p></div>
                        </header>
                        <div class="row g-4">

                            <!-- Health (live) -->
                            <div class="col-lg-7">
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <h6 class="fw-bold text-dark mb-0">সাইটের স্বাস্থ্য <span class="st-score" id="stScore"></span></h6>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="stHealthRefresh" data-health-url="{{ route('admin.system-settings.health') }}"><i class="fa-solid fa-rotate me-1"></i> আবার দেখুন</button>
                                </div>
                                <div id="stHealth" class="st-health"><div class="st-skel"></div><div class="st-skel"></div><div class="st-skel"></div><div class="st-skel"></div></div>
                                <div id="stMeta" class="small text-muted mt-3 d-flex flex-wrap gap-3"></div>
                            </div>

                            <div class="col-lg-5 d-flex flex-column gap-4">

                                <!-- Maintenance -->
                                <div>
                                    <h6 class="fw-bold text-dark mb-3">মেইনটেন্যান্স</h6>
                                    <div class="p-4 bg-light rounded-4 border">
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input cursor-pointer" type="checkbox" name="maintenance_mode" value="1" id="maintSwitch" {{ !empty($maintSetting['enabled']) ? 'checked' : '' }}>
                                            <label class="form-check-label fw-bold text-dark cursor-pointer" for="maintSwitch">মেইনটেন্যান্স</label>
                                        </div>
                                        <div class="mb-2">
                                            <label for="f_maintenance_reason" class="form-label small text-muted">দর্শকদের জন্য বার্তা</label>
                                            <textarea id="f_maintenance_reason" name="maintenance_reason" class="form-control rounded-3" rows="3" maxlength="300" placeholder="সাইটের কাজ চলছে। কিছুক্ষণ পর আবার আসুন।">{{ $maintSetting['reason'] ?? '' }}</textarea>
                                        </div>
                                        <div class="small text-muted"><i class="fa-solid fa-shield-halved me-1"></i></div>
                                    </div>
                                </div>

                                <!-- Cache -->
                                <div>
                                    <h6 class="fw-bold text-dark mb-3">ক্যাশ</h6>
                                    <div class="d-flex flex-wrap gap-2" id="stCache" data-url="{{ route('admin.system-settings.clear-cache') }}">
                                        <button type="button" class="btn btn-sm btn-danger rounded-pill px-3 fw-bold" data-cache="all"><i class="fa-solid fa-broom me-1"></i> সব</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-cache="views">পাতা</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-cache="config">কনফিগ</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-cache="routes">রুট</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-cache="app">ডেটা</button>
                                    </div>
                                </div>

                                <!-- Backup -->
                                <div>
                                    <h6 class="fw-bold text-dark mb-3">ব্যাকআপ</h6>
                                    <div class="p-3 bg-light rounded-4 border d-flex flex-column gap-2">
                                        <a href="{{ route('admin.system-settings.export') }}" class="btn btn-sm btn-outline-primary rounded-pill fw-semibold"><i class="fa-solid fa-download me-1"></i> ডাউনলোড</a>
                                        <div class="d-flex gap-2">
                                            <input type="file" id="stImport" aria-label="ব্যাকআপ ফাইল" class="form-control form-control-sm" accept=".json,application/json" data-url="{{ route('admin.system-settings.import') }}">
                                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" id="stImportBtn"><i class="fa-solid fa-upload me-1"></i> ফেরান</button>
                                        </div>
                                        <div class="small text-muted"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- History -->
                            <div class="col-12">
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <h6 class="fw-bold text-dark mb-0">পরিবর্তনের হিস্ট্রি <span class="text-muted fw-normal small"></span></h6>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="stHistoryRefresh" data-url="{{ route('admin.system-settings.history') }}" data-restore-url="{{ url('/admin/system-settings/history') }}"><i class="fa-solid fa-rotate me-1"></i> আবার দেখুন</button>
                                </div>
                                <div id="stHistory" class="st-history"><div class="st-skel"></div></div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: Editorial & Publishing Board (আইডিয়াপত্র ও সম্পাদনা পরিষদ) -->
                    <div class="tab-pane fade" id="tab-editorial" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>সম্পাদনা</h2><p>প্রকাশক, সম্পাদক ও সম্পাদনা পরিষদ</p></div>
                        </header>
                        <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
                            <div>
                                <h5 class="fw-bold text-dark mb-1">সম্পাদনা পর্ষদ</h5>
                                <p class="small text-muted mb-0"></p>
                            </div>
                        </div>

                        <div class="row g-4">
                            <div class="col-lg-6">
                                <div class="p-3.5 bg-light rounded-4 border mb-3">
                                    <label for="f_editorial_publisher" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-building text-primary me-1"></i> প্রকাশক
                                    </label>
                                    <input id="f_editorial_publisher" type="text" name="editorial_publisher" required class="form-control rounded-3" 
                                           value="{{ $settings['editorial_publisher'] ?? 'আইডিয়া প্রকাশন' }}">
                                </div>
                                
                                <div class="p-3.5 bg-light rounded-4 border">
                                    <label for="f_editorial_editor" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-user-pen text-success me-1"></i> সম্পাদক
                                    </label>
                                    <input id="f_editorial_editor" type="text" name="editorial_editor" required class="form-control rounded-3" 
                                           value="{{ $settings['editorial_editor'] ?? 'সাকিল মাসুদ' }}">
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="p-3.5 bg-white rounded-4 border shadow-2xs">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <div class="form-label fw-bold text-dark small mb-0">
                                            <i class="fa-solid fa-users text-info me-1"></i> সদস্য
                                        </div>
                                        <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-2.5 py-1" onclick="addBoardMemberRow()">
                                            যোগ করুন
                                        </button>
                                    </div>
                                    
                                    <div id="boardMembersContainer" class="d-flex flex-column gap-2">
                                        @php
                                            $savedBoard = $settings['editorial_board'] ?? [];
                                        @endphp
                                        @if(is_array($savedBoard) && count($savedBoard) > 0)
                                            @foreach($savedBoard as $idx => $m)
                                                <div class="d-flex align-items-center gap-2 board-row">
                                                    <input type="text" name="board_role[]" maxlength="80" aria-label="সদস্যের পদ" class="form-control form-control-sm rounded-3" placeholder="পদ" value="{{ $m['role'] ?? '' }}" style="flex: 1;">
                                                    <input type="text" name="board_name[]" maxlength="120" aria-label="সদস্যের নাম" class="form-control form-control-sm rounded-3" placeholder="নাম" value="{{ $m['name'] ?? '' }}" style="flex: 1.2;">
                                                    <button type="button" class="btn btn-outline-danger btn-sm rounded-3 px-2" aria-label="সদস্য বাদ দিন" onclick="this.closest('.board-row').remove()"><i class="fa-solid fa-trash"></i></button>
                                                </div>
                                            @endforeach
                                        @else
                                            <div class="d-flex align-items-center gap-2 board-row">
                                                <input type="text" name="board_role[]" maxlength="80" aria-label="সদস্যের পদ" class="form-control form-control-sm rounded-3" placeholder="পদ" style="flex: 1;">
                                                <input type="text" name="board_name[]" maxlength="120" aria-label="সদস্যের নাম" class="form-control form-control-sm rounded-3" placeholder="নাম" style="flex: 1.2;">
                                                <button type="button" class="btn btn-outline-danger btn-sm rounded-3 px-2" aria-label="সদস্য বাদ দিন" onclick="this.closest('.board-row').remove()"><i class="fa-solid fa-trash"></i></button>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ideapatra Homepage Section Customization -->
                        <div class="mt-4 pt-4 border-top">
                            <h6 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                হোমপেজের আইডিয়াপত্র অংশ
                            </h6>
                            <p class="small text-muted mb-3"></p>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_ideapatra_section_badge" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-tag text-success me-1"></i> ব্যাজ
                                        </label>
                                        <input id="f_ideapatra_section_badge" type="text" name="ideapatra_section_badge" class="form-control rounded-3" 
                                               value="{{ $settings['ideapatra_section_badge'] ?? 'আইডিয়াপত্র সাময়িকী ও ব্লগ' }}" 
>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_ideapatra_section_title" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-heading text-primary me-1"></i> শিরোনাম
                                        </label>
                                        <input id="f_ideapatra_section_title" type="text" name="ideapatra_section_title" class="form-control rounded-3" 
                                               value="{{ $settings['ideapatra_section_title'] ?? 'সমকালীন সাহিত্য, প্রবন্ধ ও মুক্তচিন্তার পোস্ট' }}" 
>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_ideapatra_section_subtitle" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-align-left text-info me-1"></i> উপশিরোনাম
                                        </label>
                                        <textarea id="f_ideapatra_section_subtitle" name="ideapatra_section_subtitle" class="form-control rounded-3" rows="2" 
>{{ $settings['ideapatra_section_subtitle'] ?? 'আইডিয়া প্রকাশনের লেখক ও গবেষকদের সমকালীন সাহিত্যকর্ম ও পাঠপ্রতিক্রিয়া' }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: Terms, Return Policy & Legal Framework (ব্যবহারের শর্তাবলী ও প্রাতিষ্ঠানিক পলিসি) -->
                    <div class="tab-pane fade" id="tab-terms" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>শর্তাবলি</h2><p>শর্তাবলি, রিটার্ন ও রিফান্ড নীতি</p></div>
                        </header>
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-2 border-bottom flex-wrap gap-2">
                            <div>
                                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    নীতিমালা
                                </h5>
                                <p class="small text-muted mb-0">
                                     <a href="{{ route('terms') }}" target="_blank" rel="noopener" class="text-decoration-none fw-bold text-primary">/terms</a>, 
                                    <a href="{{ route('refund.policy') }}" target="_blank" rel="noopener" class="text-decoration-none fw-bold text-success">/refund-policy</a> ও 
                                    <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="text-decoration-none fw-bold text-info">/privacy</a> 
                                </p>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <a href="{{ route('terms') }}" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold">
                                    পাতাটি দেখুন
                                </a>
                            </div>
                        </div>

                        <!-- 1. Header & Version Banner -->
                        <div class="card border-0 rounded-4 bg-light p-3.5 mb-4 border">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                ওপরের অংশ
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="f_terms_badge" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-tag text-success me-1"></i> ব্যাজ
                                    </label>
                                    <input id="f_terms_badge" type="text" name="terms_badge" class="form-control rounded-3" 
                                           value="{{ $settings['terms_badge'] ?? 'আইডিয়া প্রকাশন অফিশিয়াল পলিসি ফ্রেমওয়ার্ক' }}" 
>
                                </div>
                                <div class="col-md-5">
                                    <label for="f_terms_title" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-file-contract text-primary me-1"></i> শিরোনাম
                                    </label>
                                    <input id="f_terms_title" type="text" name="terms_title" class="form-control rounded-3" 
                                           value="{{ $settings['terms_title'] ?? 'ব্যবহারের শর্তাবলী ও প্রাতিষ্ঠানিক নীতিমালা' }}" 
>
                                </div>
                                <div class="col-md-3">
                                    <label for="f_terms_version" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-regular fa-clock text-warning me-1"></i> সংস্করণ
                                    </label>
                                    <input id="f_terms_version" type="text" name="terms_version" class="form-control rounded-3" 
                                           value="{{ $settings['terms_version'] ?? 'সেপ্টেম্বর ২০২৬' }}" 
>
                                </div>
                                <div class="col-12">
                                    <label for="f_terms_subtitle" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-align-left text-info me-1"></i> সারসংক্ষেপ
                                    </label>
                                    <textarea id="f_terms_subtitle" name="terms_subtitle" class="form-control rounded-3" rows="2" 
                                              placeholder="সংক্ষিপ্ত সারসংক্ষেপ...">{{ $settings['terms_subtitle'] ?? 'আইডিয়া প্রকাশন (ideaabd.com) প্ল্যাটফর্মের মাধ্যমে বই ও ই-বুক ক্রয়, ডেলিভারি সেবা, পাণ্ডুলিপি জমা, রয়্যালটি বণ্টন ও ডিজিটাল কনটেন্ট ব্যবহারের সুনির্দিষ্ট নিয়মাবলি।' }}</textarea>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Section: রিটার্ন, রিফান্ড ও বই প্রতিস্থাপন নীতি (#sec-returns) -->
                        <div class="card border-0 rounded-4 bg-white p-3.5 mb-4 border shadow-2xs">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                    <i class="fa-solid fa-arrows-rotate text-danger"></i> ফেরত ও রিফান্ড
                                </h6>
                                <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-3 py-1 fw-bold small">
                                    <i class="fa-solid fa-shield-heart me-1"></i> গুরুত্বপূর্ণ
                                </span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_terms_return_days" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-calendar-day text-success me-1"></i> কত দিনের মধ্যে ফেরত
                                        </label>
                                        <div class="input-group">
                                            <input id="f_terms_return_days" type="number" name="terms_return_days" class="form-control rounded-start-3" 
                                                   value="{{ $settings['terms_return_days'] ?? 7 }}" min="1" max="90">
                                            <span class="input-group-text bg-white small text-muted">দিন</span>
                                        </div>
                                        <div class="form-text small text-muted"></div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_terms_refund_timeline" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-bolt text-warning me-1"></i> টাকা ফেরতের সময়
                                        </label>
                                        <input id="f_terms_refund_timeline" type="text" name="terms_refund_timeline" class="form-control rounded-3" 
                                               value="{{ $settings['terms_refund_timeline'] ?? '২৪ থেকে ৭২ ঘণ্টা' }}" 
>
                                        <div class="form-text small text-muted"></div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="f_terms_return_conditions" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-circle-check text-success me-1"></i> ফেরতের শর্ত
                                    </label>
                                    <textarea id="f_terms_return_conditions" name="terms_return_conditions" class="form-control rounded-3" rows="4" 
                                              placeholder="খালি রাখলে মূল নীতি দেখাবে…">{{ $settings['terms_return_conditions'] ?? '' }}</textarea>
                                    <div class="form-text small text-muted"></div>
                                </div>
                                <div class="col-md-6">
                                    <label for="f_terms_return_excluded" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-circle-xmark text-danger me-1"></i> যা ফেরত নেওয়া হয় না
                                    </label>
                                    <textarea id="f_terms_return_excluded" name="terms_return_excluded" class="form-control rounded-3" rows="4" 
                                              placeholder="খালি রাখলে মূল নিয়ম দেখাবে…">{{ $settings['terms_return_excluded'] ?? '' }}</textarea>
                                    <div class="form-text small text-muted"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Section: শিপিং, ই-বুক ও রয়্যালটি বিশেষ নীতিমালা -->
                        <div class="card border-0 rounded-4 bg-light p-3.5 mb-4 border">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                অন্যান্য
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="f_terms_shipping_note" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-truck-fast text-success me-1"></i> ডেলিভারি
                                    </label>
                                    <textarea id="f_terms_shipping_note" name="terms_shipping_note" class="form-control rounded-3" rows="3" 
                                              placeholder="ডেলিভারি নিয়ে বাড়তি কথা…">{{ $settings['terms_shipping_note'] ?? '' }}</textarea>
                                </div>
                                <div class="col-md-6">
                                    <label for="f_terms_ebook_drm_note" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-tablet-screen-button text-primary me-1"></i> ই-বুক
                                    </label>
                                    <textarea id="f_terms_ebook_drm_note" name="terms_ebook_drm_note" class="form-control rounded-3" rows="3" 
                                              placeholder="ই-বুক পড়া ও কপি করার নিয়ম…">{{ $settings['terms_ebook_drm_note'] ?? '' }}</textarea>
                                </div>
                                <div class="col-md-6">
                                    <label for="f_terms_author_royalty_note" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-pen-fancy text-warning me-1"></i> রয়্যালটি
                                    </label>
                                    <textarea id="f_terms_author_royalty_note" name="terms_author_royalty_note" class="form-control rounded-3" rows="3" 
                                              placeholder="কপিরাইট ও রয়্যালটি নিয়ে বাড়তি কথা…">{{ $settings['terms_author_royalty_note'] ?? '' }}</textarea>
                                </div>
                                <div class="col-md-6">
                                    <label for="f_terms_custom_notice" class="form-label fw-bold text-dark small mb-1">
                                        <i class="fa-solid fa-bullhorn text-danger me-1"></i> বিশেষ নোটিশ
                                    </label>
                                    <textarea id="f_terms_custom_notice" name="terms_custom_notice" class="form-control rounded-3" rows="3" 
                                              placeholder="বইমেলা বা ঈদের বিশেষ শর্ত…">{{ $settings['terms_custom_notice'] ?? '' }}</textarea>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Tab: আমাদের সম্পর্কে কাস্টমাইজার (#tab-about) -->
                    <div class="tab-pane fade" id="tab-about" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>আমাদের সম্পর্কে</h2><p>"আমাদের সম্পর্কে" পেজ</p></div>
                        </header>
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-2 border-bottom">
                            <div>
                                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    আমাদের সম্পর্কে
                                </h5>
                                <p class="text-muted small mb-0"></p>
                            </div>
                            <a href="{{ route('about') }}" target="_blank" rel="noopener" class="btn btn-outline-info btn-sm rounded-pill px-3 fw-semibold">
                                পাতাটি দেখুন
                            </a>
                        </div>

                        <!-- 1. Hero Header & Overview -->
                        <div class="card border-0 rounded-4 bg-light p-3.5 mb-4 border">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                ওপরের অংশ
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="f_about_hero_badge" class="form-label fw-bold text-dark small mb-1">ব্যাজ</label>
                                    <input id="f_about_hero_badge" type="text" name="about_hero_badge" class="form-control rounded-3" 
                                           value="{{ $aboutSettings['hero_badge'] ?? 'ঐতিহ্য, মনন ও সাংস্কৃতিক প্রত্যয়' }}">
                                </div>
                                <div class="col-md-8">
                                    <label for="f_about_page_title" class="form-label fw-bold text-dark small mb-1">শিরোনাম</label>
                                    <input id="f_about_page_title" type="text" name="about_page_title" required class="form-control rounded-3" 
                                           value="{{ $aboutSettings['page_title'] ?? 'আইডিয়া প্রকাশন: উত্তরবঙ্গের জ্ঞান, সাহিত্য ও সংস্কৃতি চর্চার নিরন্তর অভিযাত্রা' }}">
                                </div>
                                <div class="col-12">
                                    <label for="f_about_page_subtitle" class="form-label fw-bold text-dark small mb-1">উপশিরোনাম</label>
                                    <textarea id="f_about_page_subtitle" name="about_page_subtitle" class="form-control rounded-3" rows="2">{{ $aboutSettings['page_subtitle'] ?? 'উত্তরবঙ্গের জ্ঞানচর্চা, সৃজনশীল প্রকাশ ও সাংস্কৃতিক আত্মপরিচয় নির্মাণের দুই দশকের অভিযাত্রা। ৪৫০+ প্রকাশিত বই ও ২৭,০০০+ পাঠাগার বই অনুদান।' }}</textarea>
                                </div>
                                <div class="col-md-8">
                                    <label for="f_about_quote_text" class="form-label fw-bold text-dark small mb-1">উক্তি</label>
                                    <textarea id="f_about_quote_text" name="about_quote_text" class="form-control rounded-3" rows="2">{{ $aboutSettings['quote_text'] ?? 'একটি জনপদের ইতিহাস কেবল তার রাজা-রাজন্য বা রাজনৈতিক উত্থান-পতনের ইতিহাস নয়; তার প্রকৃত পরিচয় নিহিত থাকে মানুষের চিন্তা, মনন, সৃজনশীলতা, ভাষা ও সংস্কৃতির পরম্পরায়।' }}</textarea>
                                </div>
                                <div class="col-md-4">
                                    <label for="f_about_quote_author" class="form-label fw-bold text-dark small mb-1">উক্তি যাঁর</label>
                                    <input id="f_about_quote_author" type="text" name="about_quote_author" class="form-control rounded-3" 
                                           value="{{ $aboutSettings['quote_author'] ?? 'সাকিল মাসুদ, সিইও ও প্রকাশক' }}">
                                </div>
                            </div>
                        </div>

                        <!-- 2. KPI Stat Cards -->
                        <div class="card border-0 rounded-4 bg-white p-3.5 mb-4 border shadow-2xs">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                সংখ্যায় আমরা
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_about_stat_books_count" class="form-label fw-bold text-dark small mb-1">কার্ড ১: সংখ্যা ও নাম</label>
                                        <input id="f_about_stat_books_count" type="text" name="about_stat_books_count" class="form-control form-control-sm rounded-3 mb-2 fw-bold text-primary" 
                                               value="{{ $aboutSettings['stat_books_count'] ?? '৪৫০+' }}" placeholder="সংখ্যা">
                                        <input type="text" name="about_stat_books_label" aria-label="কার্ড ১-এর নাম" class="form-control form-control-sm rounded-3" 
                                               value="{{ $aboutSettings['stat_books_label'] ?? 'প্রকাশিত বই' }}" placeholder="নাম">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_about_stat_lib_count" class="form-label fw-bold text-dark small mb-1">কার্ড ২: সংখ্যা ও নাম</label>
                                        <input id="f_about_stat_lib_count" type="text" name="about_stat_lib_count" class="form-control form-control-sm rounded-3 mb-2 fw-bold text-success" 
                                               value="{{ $aboutSettings['stat_lib_count'] ?? '২৭,০০০+' }}" placeholder="সংখ্যা">
                                        <input type="text" name="about_stat_lib_label" aria-label="কার্ড ২-এর নাম" class="form-control form-control-sm rounded-3" 
                                               value="{{ $aboutSettings['stat_lib_label'] ?? 'বিনামূল্যে বই বিতরণ' }}" placeholder="নাম">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_about_stat_years_count" class="form-label fw-bold text-dark small mb-1">কার্ড ৩: সংখ্যা ও নাম</label>
                                        <input id="f_about_stat_years_count" type="text" name="about_stat_years_count" class="form-control form-control-sm rounded-3 mb-2 fw-bold text-warning" 
                                               value="{{ $aboutSettings['stat_years_count'] ?? '২ দশক' }}" placeholder="সংখ্যা">
                                        <input type="text" name="about_stat_years_label" aria-label="কার্ড ৩-এর নাম" class="form-control form-control-sm rounded-3" 
                                               value="{{ $aboutSettings['stat_years_label'] ?? 'নিরবচ্ছিন্ন প্রকাশনা' }}" placeholder="নাম">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_about_stat_fair_count" class="form-label fw-bold text-dark small mb-1">কার্ড ৪: সংখ্যা ও নাম</label>
                                        <input id="f_about_stat_fair_count" type="text" name="about_stat_fair_count" class="form-control form-control-sm rounded-3 mb-2 fw-bold text-info" 
                                               value="{{ $aboutSettings['stat_fair_count'] ?? '১ দশক' }}" placeholder="সংখ্যা">
                                        <input type="text" name="about_stat_fair_label" aria-label="কার্ড ৪-এর নাম" class="form-control form-control-sm rounded-3" 
                                               value="{{ $aboutSettings['stat_fair_label'] ?? 'অমর একুশে বইমেলা' }}" placeholder="নাম">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Publisher & Signature Info -->
                        <div class="card border-0 rounded-4 bg-light p-3.5 mb-4 border">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                প্রকাশক
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="f_about_publisher_name" class="form-label fw-bold text-dark small mb-1">নাম</label>
                                    <input id="f_about_publisher_name" type="text" name="about_publisher_name" class="form-control rounded-3" 
                                           value="{{ $aboutSettings['publisher_name'] ?? 'সাকিল মাসুদ' }}">
                                </div>
                                <div class="col-md-3">
                                    <label for="f_about_publisher_role" class="form-label fw-bold text-dark small mb-1">পদ</label>
                                    <input id="f_about_publisher_role" type="text" name="about_publisher_role" class="form-control rounded-3" 
                                           value="{{ $aboutSettings['publisher_role'] ?? 'সিইও ও প্রকাশক' }}">
                                </div>
                                <div class="col-md-3">
                                    <label for="f_about_publisher_note" class="form-label fw-bold text-dark small mb-1">প্রতিষ্ঠান</label>
                                    <input id="f_about_publisher_note" type="text" name="about_publisher_note" class="form-control rounded-3" 
                                           value="{{ $aboutSettings['publisher_note'] ?? 'আইডিয়া প্রকাশন • বুকস অব আইডিয়া' }}">
                                </div>
                                <div class="col-md-3">
                                    <label for="f_about_publisher_url" class="form-label fw-bold text-dark small mb-1">প্রোফাইলের লিংক</label>
                                    <input id="f_about_publisher_url" type="text" name="about_publisher_url" class="form-control rounded-3 font-monospace small" 
                                           value="{{ $aboutSettings['publisher_url'] ?? '/authors/shakil-masud' }}">
                                </div>
                            </div>
                        </div>

                        <!-- 4. Full Statement Paragraphs -->
                        <div class="card border-0 rounded-4 bg-white p-3.5 mb-4 border shadow-2xs">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                মূল লেখা
                            </h6>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="f_about_statement_p1" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ১</label>
                                    <textarea id="f_about_statement_p1" name="about_statement_p1" class="form-control rounded-3" rows="3">{{ $aboutSettings['statement_p1'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p2" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ২</label>
                                    <textarea id="f_about_statement_p2" name="about_statement_p2" class="form-control rounded-3" rows="3">{{ $aboutSettings['statement_p2'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p3" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ৩</label>
                                    <textarea id="f_about_statement_p3" name="about_statement_p3" class="form-control rounded-3" rows="3">{{ $aboutSettings['statement_p3'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p4" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ৪</label>
                                    <textarea id="f_about_statement_p4" name="about_statement_p4" class="form-control rounded-3" rows="3">{{ $aboutSettings['statement_p4'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p5" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ৫</label>
                                    <textarea id="f_about_statement_p5" name="about_statement_p5" class="form-control rounded-3" rows="3">{{ $aboutSettings['statement_p5'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p6" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ৬</label>
                                    <textarea id="f_about_statement_p6" name="about_statement_p6" class="form-control rounded-3" rows="3">{{ $aboutSettings['statement_p6'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p7" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ৭</label>
                                    <textarea id="f_about_statement_p7" name="about_statement_p7" class="form-control rounded-3" rows="3">{{ $aboutSettings['statement_p7'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p8" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ৮ ও ৯</label>
                                    <textarea id="f_about_statement_p8" name="about_statement_p8" class="form-control rounded-3 mb-2" rows="2">{{ $aboutSettings['statement_p8'] ?? '' }}</textarea>
                                    <textarea name="about_statement_p9" aria-label="অনুচ্ছেদ ৯" class="form-control rounded-3" rows="2">{{ $aboutSettings['statement_p9'] ?? '' }}</textarea>
                                </div>
                                <div class="col-12">
                                    <label for="f_about_statement_p10" class="form-label fw-bold text-dark small mb-1">অনুচ্ছেদ ১০ থেকে ১২</label>
                                    <textarea id="f_about_statement_p10" name="about_statement_p10" class="form-control rounded-3 mb-2" rows="2">{{ $aboutSettings['statement_p10'] ?? '' }}</textarea>
                                    <textarea name="about_statement_p11" aria-label="অনুচ্ছেদ ১১" class="form-control rounded-3 mb-2" rows="2">{{ $aboutSettings['statement_p11'] ?? '' }}</textarea>
                                    <textarea name="about_statement_p12" aria-label="অনুচ্ছেদ ১২" class="form-control rounded-3" rows="2">{{ $aboutSettings['statement_p12'] ?? '' }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: যোগাযোগ ও হেল্পডেস্ক কাস্টমাইজার (#tab-contact) -->
                    <div class="tab-pane fade" id="tab-contact" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>যোগাযোগ</h2><p>যোগাযোগ পেজ</p></div>
                        </header>
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-2 border-bottom">
                            <div>
                                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    যোগাযোগ
                                </h5>
                                <p class="text-muted small mb-0"></p>
                            </div>
                            <a href="{{ route('contact') }}" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold">
                                পাতাটি দেখুন
                            </a>
                        </div>

                        <!-- 1. Hero Header & Quick Channel Contacts -->
                        <div class="card border-0 rounded-4 bg-light p-3.5 mb-4 border">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                <i class="fa-solid fa-phone-volume text-primary"></i> হেল্পলাইন ও ঠিকানা
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="f_contact_hero_badge" class="form-label fw-bold text-dark small mb-1">ব্যাজ</label>
                                    <input id="f_contact_hero_badge" type="text" name="contact_hero_badge" class="form-control rounded-3" 
                                           value="{{ $contactSettings['hero_badge'] ?? '২৪/৭ কাস্টমার সাপোর্ট ও পাঠক সেবা' }}">
                                </div>
                                <div class="col-md-4">
                                    <label for="f_contact_hero_title" class="form-label fw-bold text-dark small mb-1">শিরোনাম</label>
                                    <input id="f_contact_hero_title" type="text" name="contact_hero_title" required class="form-control rounded-3" 
                                           value="{{ $contactSettings['hero_title'] ?? 'যোগাযোগ ও সহায়তা কেন্দ্র' }}">
                                </div>
                                <div class="col-md-4">
                                    <label for="f_contact_phone" class="form-label fw-bold text-dark small mb-1">হেল্পলাইন নম্বর</label>
                                    <input id="f_contact_phone" type="text" name="contact_phone" required data-sync="phone" class="form-control rounded-3 font-monospace" 
                                           value="{{ $contactSettings['helpline_phone'] ?? '01726976982' }}">
                                </div>
                                <div class="col-md-4">
                                    <label for="f_contact_whatsapp" class="form-label fw-bold text-dark small mb-1">হোয়াটসঅ্যাপ</label>
                                    <input id="f_contact_whatsapp" type="text" name="contact_whatsapp" required data-sync="whatsapp" class="form-control rounded-3 font-monospace" 
                                           value="{{ $contactSettings['whatsapp_number'] ?? '01726976982' }}">
                                </div>
                                <div class="col-md-4">
                                    <label for="f_contact_email" class="form-label fw-bold text-dark small mb-1">ইমেইল</label>
                                    <input id="f_contact_email" type="email" name="contact_email" required data-sync="email" class="form-control rounded-3 font-monospace" 
                                           value="{{ $contactSettings['helpline_email'] ?? 'ideapbd@gmail.com' }}">
                                </div>
                                <div class="col-md-4">
                                    <label for="f_contact_map_url" class="form-label fw-bold text-dark small mb-1">গুগল ম্যাপের লিংক</label>
                                    <input id="f_contact_map_url" type="text" name="contact_map_url" class="form-control rounded-3 font-monospace small" 
                                           value="{{ $contactSettings['map_url'] ?? '' }}" placeholder="https://maps.google.com/...">
                                </div>
                                <div class="col-12">
                                    <label for="f_contact_address" class="form-label fw-bold text-dark small mb-1">ঠিকানা</label>
                                    <input id="f_contact_address" type="text" name="contact_address" required class="form-control rounded-3" 
                                           value="{{ $contactSettings['contact_address'] ?? 'আইডিয়া প্রকাশন, প্রেসক্লাব গলি / সুপার মার্কেট, রংপুর ও ঢাকা, বাংলাদেশ' }}">
                                </div>
                                <div class="col-md-6">
                                    <label for="f_contact_working_hours" class="form-label fw-bold text-dark small mb-1">অফিসের সময়</label>
                                    <input id="f_contact_working_hours" type="text" name="contact_working_hours" class="form-control rounded-3" 
                                           value="{{ $contactSettings['working_hours'] ?? 'শনিবার – বৃহস্পতিবার: সকাল ৯:০০ টা – রাত ১১:০০ টা' }}">
                                </div>
                                <div class="col-md-6">
                                    <label for="f_contact_friday_note" class="form-label fw-bold text-dark small mb-1">শুক্রবারের নোট</label>
                                    <input id="f_contact_friday_note" type="text" name="contact_friday_note" class="form-control rounded-3" 
                                           value="{{ $contactSettings['friday_note'] ?? 'শুক্রবার অনলাইন ও হোয়াটসঅ্যাপ সাপোর্ট সার্বক্ষণিক সচল থাকে' }}">
                                </div>
                            </div>
                        </div>

                        <!-- 2. Department Direct Directory -->
                        <div class="card border-0 rounded-4 bg-white p-3.5 mb-4 border shadow-2xs">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                বিভাগ
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_contact_dept_editorial" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-feather-pointed text-success me-1"></i> সম্পাদকীয় (ইমেইল)
                                        </label>
                                        <input id="f_contact_dept_editorial" type="email" name="contact_dept_editorial" class="form-control form-control-sm rounded-3 font-monospace" 
                                               value="{{ $contactSettings['dept_editorial'] ?? 'ideapbd@gmail.com' }}" placeholder="ইমেইল">
                                        <div class="form-text small text-muted">পান্ডুলিপি</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_contact_dept_wholesale" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-store text-warning me-1"></i> পাইকারি বিক্রি (ফোন)
                                        </label>
                                        <input id="f_contact_dept_wholesale" type="text" name="contact_dept_wholesale" class="form-control form-control-sm rounded-3 font-monospace" 
                                               value="{{ $contactSettings['dept_wholesale'] ?? '01726976982' }}" placeholder="ফোন বা হোয়াটসঅ্যাপ">
                                        <div class="form-text small text-muted">বুকশপ ও এজেন্ট</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <label for="f_contact_dept_accounts" class="form-label fw-bold text-dark small mb-1">
                                            <i class="fa-solid fa-wallet text-primary me-1"></i> হিসাব ও রয়্যালটি (ইমেইল)
                                        </label>
                                        <input id="f_contact_dept_accounts" type="email" name="contact_dept_accounts" class="form-control form-control-sm rounded-3 font-monospace" 
                                               value="{{ $contactSettings['dept_accounts'] ?? 'ideapbd@gmail.com' }}" placeholder="ইমেইল">
                                        <div class="form-text small text-muted">লেখক সম্মানী</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab: ওয়েবজিন ও সাহিত্য সাময়িকী কাস্টমাইজার (#tab-webzine) -->
                    <div class="tab-pane fade" id="tab-webzine" role="tabpanel">
                        <header class="st-pane-head">
                            <div><h2>ওয়েবজিন</h2><p>ওয়েবজিন পেজ</p></div>
                        </header>
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-2 border-bottom">
                            <div>
                                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                    ওয়েবজিন
                                </h5>
                                <p class="text-muted small mb-0"></p>
                            </div>
                            <a href="{{ route('webzine.index') }}" target="_blank" rel="noopener" class="btn btn-outline-warning btn-sm rounded-pill px-3 fw-semibold text-dark">
                                পাতাটি দেখুন
                            </a>
                        </div>

                        <!-- 1. Header & Overview -->
                        <div class="card border-0 rounded-4 bg-light p-3.5 mb-4 border">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                ওপরের অংশ
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="f_webzine_hero_badge" class="form-label fw-bold text-dark small mb-1">ব্যাজ</label>
                                    <input id="f_webzine_hero_badge" type="text" name="webzine_hero_badge" class="form-control rounded-3" 
                                           value="{{ $webzineSettings['hero_badge'] ?? 'ম্যাগাজিন ও সাময়িকী কালেকশন' }}">
                                </div>
                                <div class="col-md-8">
                                    <label for="f_webzine_hero_title" class="form-label fw-bold text-dark small mb-1">শিরোনাম</label>
                                    <input id="f_webzine_hero_title" type="text" name="webzine_hero_title" required class="form-control rounded-3" 
                                           value="{{ $webzineSettings['hero_title'] ?? 'ওয়েবজিন ও সাহিত্য সাময়িকী' }}">
                                </div>
                                <div class="col-12">
                                    <label for="f_webzine_hero_subtitle" class="form-label fw-bold text-dark small mb-1">উপশিরোনাম</label>
                                    <textarea id="f_webzine_hero_subtitle" name="webzine_hero_subtitle" class="form-control rounded-3" rows="2">{{ $webzineSettings['hero_subtitle'] ?? 'সাহিত্য, শিল্প-সংস্কৃতি, প্রবন্ধ ও সমকালীন ভাবনার নিয়মিত ও বিশেষ সংখ্যাগুলোর ডিজিটাল সংকলন। অনলাইনে সরাসরি পড়ুন ও সংগ্রহ করুন।' }}</textarea>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Editorial Note & CTA -->
                        <div class="card border-0 rounded-4 bg-white p-3.5 mb-4 border shadow-2xs">
                            <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                                সম্পাদনা
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="f_webzine_editor_name" class="form-label fw-bold text-dark small mb-1">সম্পাদক</label>
                                    <input id="f_webzine_editor_name" type="text" name="webzine_editor_name" class="form-control rounded-3" 
                                           value="{{ $webzineSettings['editor_name'] ?? 'সাকিল মাসুদ' }}">
                                </div>
                                <div class="col-md-6">
                                    <label for="f_webzine_editor_title" class="form-label fw-bold text-dark small mb-1">পদ</label>
                                    <input id="f_webzine_editor_title" type="text" name="webzine_editor_title" class="form-control rounded-3" 
                                           value="{{ $webzineSettings['editor_title'] ?? 'প্রধান সম্পাদক' }}">
                                </div>
                                <div class="col-12">
                                    <label for="f_webzine_editorial_note" class="form-label fw-bold text-dark small mb-1">সম্পাদকীয় বার্তা</label>
                                    <textarea id="f_webzine_editorial_note" name="webzine_editorial_note" class="form-control rounded-3" rows="2">{{ $webzineSettings['editorial_note'] ?? 'শিল্প, সাহিত্য ও মননের উন্মুক্ত পরিসর বিনির্মাণে আমাদের নিয়মিত প্রকাশনা। নতুন চিন্তা ও গবেষণার দ্বার উন্মোচন আমাদের লক্ষ্য।' }}</textarea>
                                </div>
                                <div class="col-md-4">
                                    <label for="f_webzine_cta_title" class="form-label fw-bold text-dark small mb-1">আহ্বানের লেখা</label>
                                    <input id="f_webzine_cta_title" type="text" name="webzine_cta_title" class="form-control rounded-3" 
                                           value="{{ $webzineSettings['cta_title'] ?? 'আপনিও কি সাময়িকীতে লিখতে চান?' }}">
                                </div>
                                <div class="col-md-4">
                                    <label for="f_webzine_cta_button_text" class="form-label fw-bold text-dark small mb-1">বাটনের লেখা</label>
                                    <input id="f_webzine_cta_button_text" type="text" name="webzine_cta_button_text" class="form-control rounded-3" 
                                           value="{{ $webzineSettings['cta_button_text'] ?? 'পান্ডুলিপি বা লেখা পাঠান' }}">
                                </div>
                                <div class="col-md-4">
                                    <label for="f_webzine_cta_button_url" class="form-label fw-bold text-dark small mb-1">বাটনের লিংক</label>
                                    <input id="f_webzine_cta_button_url" type="text" name="webzine_cta_button_url" class="form-control rounded-3 font-monospace small" 
                                           value="{{ $webzineSettings['cta_button_url'] ?? '/contact' }}">
                                </div>
                            </div>
                        </div>
                    </div>

        </div>

            </div><!-- /.st-main -->
        </div><!-- /.st-shell -->
    </form>

    <div class="st-save" id="stSave" role="status" aria-live="polite">
        <b><i class="fa-solid fa-circle-exclamation me-1"></i> সেভ করা হয়নি</b>
        <button type="button" class="st-btn" id="stDiscard">বাতিল</button>
        <button type="button" class="st-btn primary" id="stSaveBtn">সেভ</button>
    </div>
</div>

<!-- Interactive Image Cropper Modal -->
<div class="modal fade" id="imageCropperModal" tabindex="-1" aria-labelledby="imageCropperModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold fs-6 d-flex align-items-center gap-2" id="imageCropperModalLabel">
                    ছবি কাটুন
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-3 bg-dark">
                <!-- Aspect Ratio Presets Bar -->
                <div class="d-flex align-items-center justify-content-center gap-1.5 mb-2.5 flex-wrap">
                    <span class="text-white-50 small me-1">অনুপাত:</span>
                    <button type="button" class="btn btn-xs btn-outline-light rounded-pill px-2.5 py-1 crop-ratio-btn" onclick="setCropRatio(2/1, this)">২:১ (হেডার)</button>
                    <button type="button" class="btn btn-xs btn-outline-light rounded-pill px-2.5 py-1 crop-ratio-btn" onclick="setCropRatio(NaN, this)">ইচ্ছেমতো</button>
                    <button type="button" class="btn btn-xs btn-outline-light rounded-pill px-2.5 py-1 crop-ratio-btn" onclick="setCropRatio(1/1, this)">১:১ (বর্গ)</button>
                    <button type="button" class="btn btn-xs btn-outline-light rounded-pill px-2.5 py-1 crop-ratio-btn" onclick="setCropRatio(3/1, this)">৩:১ (ব্যানার)</button>
                    <button type="button" class="btn btn-xs btn-outline-light rounded-pill px-2.5 py-1 crop-ratio-btn" onclick="setCropRatio(1200/630, this)">১.৯১:১ (শেয়ার)</button>
                </div>

                <!-- Cropper Canvas Container -->
                <div style="max-height: 460px; width: 100%; display: flex; align-items: center; justify-content: center; background: #0f172a; border-radius: 8px; overflow: hidden;">
                    <img id="cropperImageElement" src="" alt="Crop Target" style="max-width: 100%; max-height: 440px; display: block;">
                </div>
            </div>
            <div class="modal-footer bg-light border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <!-- Control Buttons -->
                <div class="btn-group shadow-xs">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cropper.zoom(0.1)" title="বড় করুন" aria-label="বড় করুন">
                        <i class="fa-solid fa-magnifying-glass-plus"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cropper.zoom(-0.1)" title="ছোট করুন" aria-label="ছোট করুন">
                        <i class="fa-solid fa-magnifying-glass-minus"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cropper.rotate(-90)" title="বাঁয়ে ঘোরান" aria-label="বাঁয়ে ঘোরান">
                        <i class="fa-solid fa-rotate-left"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cropper.rotate(90)" title="ডানে ঘোরান" aria-label="ডানে ঘোরান">
                        <i class="fa-solid fa-rotate-right"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cropper.reset()" title="আগের মতো" aria-label="আগের মতো">
                        <i class="fa-solid fa-arrows-rotate"></i>
                    </button>
                </div>

                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-3 fw-semibold" data-bs-dismiss="modal">বাতিল</button>
                    <button type="button" class="btn btn-primary rounded-pill px-4 fw-bold shadow-xs" onclick="applyCroppedImage()">
                        এই অংশ নিন
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js" integrity="sha384-jrOgQzBlDeUNdmQn3rUt/PZD+pdcRBdWd/HWRqRo+n2OR2QtGyjSaJC0GiCeH+ir" crossorigin="anonymous"></script>
<script>window.headerMenuItemsData=@json($headerMenuItems ?? \App\Support\SiteSetting::headerNav());window.heroSlidesData=@json(\App\Support\SiteSetting::allHeroSlides());</script>
<script src="{{ asset('js/extracted/admin-system-settings.js') }}?v={{ @filemtime(public_path('js/extracted/admin-system-settings.js')) }}"></script>
@endpush
@push('scripts')
<script src="{{ asset('js/admin-settings.js') }}?v={{ @filemtime(public_path('js/admin-settings.js')) }}" defer></script>
@endpush
@endsection