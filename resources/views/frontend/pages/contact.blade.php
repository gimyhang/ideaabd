@extends('layouts.app')

@php
    $contact = \App\Support\SiteSetting::contactCustomizer();
    $siteName = \App\Support\SiteSetting::name() ?: 'আইডিয়া প্রকাশন';
    $siteTagline = \App\Support\SiteSetting::tagline() ?: 'বই ও মুক্তচিন্তার ডিজিটাল প্রকাশনা';
    $helplinePhone = $contact['helpline_phone'] ?? \App\Support\SiteSetting::helplinePhone();
    $whatsappNum = $contact['whatsapp_number'] ?? \App\Support\SiteSetting::whatsappNumber();
    $helplineEmail = $contact['helpline_email'] ?? \App\Support\SiteSetting::helplineEmail();
    $officeAddress = $contact['contact_address'] ?? \App\Support\SiteSetting::contactAddress();
    $cleanPhone = preg_replace('/[^0-9]/', '', $helplinePhone);
    $cleanWhatsapp = preg_replace('/[^0-9]/', '', $whatsappNum);

    // A link the settings page made by itself (…/?q=address) follows the current address; a link the admin picked is used as it is.
    $mapUrl = (string) ($contact['map_url'] ?? '');
    if (! preg_match('~^https?://~i', $mapUrl) || str_starts_with($mapUrl, 'https://maps.google.com/?q=')) {
        $mapUrl = 'https://maps.google.com/?q=' . urlencode($officeAddress);
    }
    // "সকাল ১০:৩০ টা – রাত ৮:০০ টা" → [630, 1200]
    $openHours = null;
    $hoursText = strtr((string) ($contact['working_hours'] ?? ''), array_combine(mb_str_split('০১২৩৪৫৬৭৮৯'), range(0, 9)));
    if (preg_match_all('/(সকাল|দুপুর|বিকাল|বিকেল|সন্ধ্যা|রাত)\s*(\d{1,2})(?:[:.](\d{2}))?/u', $hoursText, $times, PREG_SET_ORDER) === 2) {
        $openHours = array_map(function ($t) {
            $h = (int) $t[2] % 12;
            $pm = $t[1] !== 'সকাল' && ! ($t[1] === 'দুপুর' && $h === 11) && ! ($t[1] === 'রাত' && $h < 5);

            return ($h + ($pm ? 12 : 0)) * 60 + (int) ($t[3] ?? 0);
        }, $times);
        if ($openHours[1] <= $openHours[0]) {       // closes after midnight
            $openHours[1] = 1440;
        }
    }
    $deptEditorial = $contact['dept_editorial'] ?: $helplineEmail;
    $deptWholesale = $contact['dept_wholesale'] ?: $helplinePhone;
    $deptAccounts = $contact['dept_accounts'] ?: $helplineEmail;
    $pageTitle = ($contact['hero_title'] ?? 'যোগাযোগ ও সহায়তা কেন্দ্র') . ' — ' . $siteName;
    $pageDesc = $contact['hero_subtitle'] ?? 'আইডিয়া প্রকাশন কাস্টমার কেয়ার, বই অর্ডার, লেখক প্রকাশনা সেবা, পান্ডুলিপি জমা, পাইকারি বুকশপ ডিস্ট্রিবিউশন ও হেল্পলাইন। সরাসরি কথা বলুন বা বার্তা পাঠান।';
    $ogBanner = \App\Support\SiteSetting::resolveImageUrl(\App\Support\SiteSetting::get('site_og_image')) ?: asset('images/og-banner.jpg');
@endphp

@section('title', $pageTitle)
@section('meta_description', $pageDesc)
@section('meta_keywords', 'যোগাযোগ, আইডিয়া প্রকাশন, হেল্পলাইন, কাস্টমার কেয়ার, বই অর্ডার, পান্ডুলিপি জমা, সাকিল মাসুদ, রংপুর প্রকাশনা, পাইকারি বই')
@section('og_type', 'website')
@section('og_title', $pageTitle)
@section('og_description', $pageDesc)
@section('og_image', $ogBanner)
@section('og_url', url('/contact'))

@section('schema_json')
@php
    $contactSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'ContactPage',
        'name' => $pageTitle,
        'description' => $pageDesc,
        'url' => url('/contact'),
        'mainEntity' => [
            '@type' => 'Organization',
            'name' => $siteName,
            'url' => 'https://www.ideaabd.com',
            'logo' => \App\Support\SiteSetting::logoUrl() ?: asset('images/logo.svg'),
            'telephone' => $helplinePhone,
            'email' => $helplineEmail,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $officeAddress,
                'addressLocality' => 'Rangpur / Dhaka',
                'addressCountry' => 'BD',
            ],
            'contactPoint' => [
                [
                    '@type' => 'ContactPoint',
                    'telephone' => $helplinePhone,
                    'contactType' => 'customer service',
                    'availableLanguage' => ['Bengali', 'English'],
                    'areaServed' => 'BD',
                ]
            ],
        ],
    ];
@endphp
<script type="application/ld+json">
{!! json_encode($contactSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP) !!}
</script>
@endsection

@section('content')
<div class="contact-ultra-wrapper bg-slate-50 min-vh-100 position-relative pb-5">

    {{-- ========================================================================= --}}
    {{-- 1. HERO SECTION: Dynamic Gradient, Live Status & Breadcrumb              --}}
    {{-- ========================================================================= --}}
    <section class="contact-hero position-relative overflow-hidden text-white">
        <div class="hero-glow-1 position-absolute pe-none"></div>
        <div class="hero-glow-2 position-absolute pe-none"></div>
        <div class="hero-grid-pattern position-absolute pe-none"></div>

        <div class="container position-relative z-2 py-4 py-md-5">
            {{-- Breadcrumb --}}
            <nav aria-label="breadcrumb" class="mb-3">
                <ol class="breadcrumb mb-0 align-items-center">
                    <li class="breadcrumb-item">
                        <a href="{{ route('home') }}" class="hero-breadcrumb-link">
                            <i class="fa-solid fa-house me-1"></i>হোম
                        </a>
                    </li>
                    <li class="breadcrumb-item text-white-50 active" aria-current="page">যোগাযোগ ও হেল্পডেস্ক</li>
                </ol>
            </nav>

            <div class="row align-items-center g-3 g-lg-4">
                <div class="col-lg-8">
                    @if(filled($contact['hero_badge'] ?? null))
                    <div class="hero-pill-badge mb-2.5 d-inline-flex align-items-center gap-2">
                        <span class="pulse-dot">
                            <span class="pulse-ring"></span>
                            <span class="pulse-core"></span>
                        </span>
                        <span>{{ $contact['hero_badge'] }}</span>
                    </div>
                    @endif

                    <h1 class="hero-title fw-black mb-2.5">{{ $contact['hero_title'] }}</h1>

                    <p class="hero-subtitle mb-0">{{ $contact['hero_subtitle'] ?? '' }}</p>
                </div>

                <div class="col-lg-4 text-start text-lg-end">
                    <div class="hero-status-card d-inline-block text-start">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="status-live-dot"></span>
                            <span class="fw-bold text-white small" id="heroLiveStatusText">সাপোর্ট টিম এখন সক্রিয়</span>
                        </div>
                        <div class="small text-white-50">
                            গড় রেসপন্স সময়: <strong class="text-emerald-300">১৫–৩০ মিনিট</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ========================================================================= --}}
    {{-- 2. FOUR QUICK CONTACT CHANNELS (Device-Adaptive Floating Cards)          --}}
    {{-- ========================================================================= --}}
    <section class="container position-relative z-3 quick-channels-container mb-4 mb-lg-5">
        <div class="row g-3 g-md-3.5">

            {{-- Channel 1: Phone Hotline --}}
            <div class="col-6 col-lg-3">
                <div class="quick-channel-card h-100 d-flex flex-column justify-content-between p-3 p-md-4">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2 mb-md-3">
                            <div class="channel-icon-capsule bg-amber-gradient text-white">
                                <i class="fa-solid fa-phone-volume"></i>
                            </div>
                            <span class="channel-badge badge-amber d-none d-sm-inline-flex">সরাসরি কল</span>
                        </div>
                        <h3 class="channel-heading mb-1">হটলাইন হেল্পলাইন</h3>
                        <p class="channel-text mb-2 d-none d-sm-block">শনি–বৃহস্পতি (সকাল ৯টা – রাত ১১টা)</p>
                        <div class="channel-value font-monospace text-slate-800 fw-bold mb-2 mb-md-3">{{ $helplinePhone }}</div>
                    </div>
                    <div class="d-flex align-items-center gap-1.5 pt-2.5 border-top border-slate-100">
                        <a href="tel:{{ $cleanPhone }}" class="btn btn-action-primary flex-grow-1">
                            <i class="fa-solid fa-phone me-1"></i><span class="d-none d-sm-inline">কল করুন</span><span class="d-sm-none">কল</span>
                        </a>
                        <button type="button" class="btn btn-action-icon" onclick="copyContactText('{{ $helplinePhone }}', 'ফোন নম্বর')" title="নম্বর কপি করুন">
                            <i class="fa-solid fa-copy"></i>
                        </button>
                    </div>
                </div>
            </div>

            {{-- Channel 2: WhatsApp Chat --}}
            <div class="col-6 col-lg-3">
                <div class="quick-channel-card h-100 d-flex flex-column justify-content-between p-3 p-md-4">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2 mb-md-3">
                            <div class="channel-icon-capsule bg-emerald-gradient text-white">
                                <i class="fa-brands fa-whatsapp fs-5"></i>
                            </div>
                            <span class="channel-badge badge-emerald d-none d-sm-inline-flex">তাৎক্ষণিক চ্যাট</span>
                        </div>
                        <h3 class="channel-heading mb-1">হোয়াটসঅ্যাপ চ্যাট</h3>
                        <p class="channel-text mb-2 d-none d-sm-block">মেসেজ ড্রপ করুন যেকোনো সময়</p>
                        <div class="channel-value font-monospace text-slate-800 fw-bold mb-2 mb-md-3">{{ $whatsappNum }}</div>
                    </div>
                    <div class="d-flex align-items-center gap-1.5 pt-2.5 border-top border-slate-100">
                        <a href="https://wa.me/{{ $cleanWhatsapp }}" target="_blank" rel="noopener" class="btn btn-action-emerald flex-grow-1">
                            <i class="fa-brands fa-whatsapp me-1"></i><span class="d-none d-sm-inline">চ্যাট করুন</span><span class="d-sm-none">চ্যাট</span>
                        </a>
                        <button type="button" class="btn btn-action-icon" onclick="copyContactText('{{ $whatsappNum }}', 'হোয়াটসঅ্যাপ নম্বর')" title="কপি করুন">
                            <i class="fa-solid fa-copy"></i>
                        </button>
                    </div>
                </div>
            </div>

            {{-- Channel 3: Email Support --}}
            <div class="col-6 col-lg-3">
                <div class="quick-channel-card h-100 d-flex flex-column justify-content-between p-3 p-md-4">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2 mb-md-3">
                            <div class="channel-icon-capsule bg-indigo-gradient text-white">
                                <i class="fa-solid fa-paper-plane"></i>
                            </div>
                            <span class="channel-badge badge-indigo d-none d-sm-inline-flex">ইমেইল ডেস্ক</span>
                        </div>
                        <h3 class="channel-heading mb-1">অফিসিয়াল ইমেইল</h3>
                        <p class="channel-text mb-2 d-none d-sm-block">২৪ ঘণ্টার মধ্যে জবাব নিশ্চিত</p>
                        <div class="channel-value font-monospace text-slate-800 fw-bold mb-2 mb-md-3 text-truncate" title="{{ $helplineEmail }}">{{ $helplineEmail }}</div>
                    </div>
                    <div class="d-flex align-items-center gap-1.5 pt-2.5 border-top border-slate-100">
                        <a href="mailto:{{ $helplineEmail }}" class="btn btn-action-indigo flex-grow-1">
                            <i class="fa-solid fa-envelope me-1"></i><span class="d-none d-sm-inline">মেইল লিখুন</span><span class="d-sm-none">মেইল</span>
                        </a>
                        <button type="button" class="btn btn-action-icon" onclick="copyContactText('{{ $helplineEmail }}', 'ইমেইল')" title="কপি করুন">
                            <i class="fa-solid fa-copy"></i>
                        </button>
                    </div>
                </div>
            </div>

            {{-- Channel 4: Corporate Office --}}
            <div class="col-6 col-lg-3">
                <div class="quick-channel-card h-100 d-flex flex-column justify-content-between p-3 p-md-4">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2 mb-md-3">
                            <div class="channel-icon-capsule bg-rose-gradient text-white">
                                <i class="fa-solid fa-location-dot"></i>
                            </div>
                            <span class="channel-badge badge-rose d-none d-sm-inline-flex">হেড অফিস</span>
                        </div>
                        <h3 class="channel-heading mb-1">প্রধান কার্যালয়</h3>
                        <p class="channel-text mb-2 d-none d-sm-block">সরাসরি দেখা ও বই সংগ্রহ</p>
                        <div class="channel-value text-slate-800 fw-bold mb-2 mb-md-3 text-truncate" title="{{ $officeAddress }}">{{ $officeAddress }}</div>
                    </div>
                    <div class="d-flex align-items-center gap-1.5 pt-2.5 border-top border-slate-100">
                        <a href="#officeLocationMap" class="btn btn-action-outline flex-grow-1">
                            <i class="fa-solid fa-map-pin me-1"></i><span class="d-none d-sm-inline">ম্যাপ ও ঠিকানা</span><span class="d-sm-none">ম্যাপ</span>
                        </a>
                        <button type="button" class="btn btn-action-icon" onclick="copyContactText('{{ $officeAddress }}', 'অফিসের ঠিকানা')" title="ঠিকানা কপি করুন">
                            <i class="fa-solid fa-copy"></i>
                        </button>
                    </div>
                </div>
            </div>

        </div>
    </section>

    {{-- ========================================================================= --}}
    {{-- 3. MAIN SECTION: Interactive Form & Department Helpdesks                 --}}
    {{-- ========================================================================= --}}
    <section class="container py-2 py-md-3">
        <div class="row g-4 g-lg-5 align-items-stretch">

            {{-- Left Column: Interactive Contact Form --}}
            <div class="col-12 col-lg-7">
                <div class="modern-card p-4 p-md-5 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between pb-3 mb-4 border-bottom border-slate-100">
                            <div>
                                <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-pill px-3 py-1 fw-bold small mb-2 d-inline-flex align-items-center gap-1.5">
                                    <i class="fa-solid fa-pen-nib text-emerald-600"></i> সরাসরি বার্তা
                                </span>
                                <h2 class="h4 fw-bold text-slate-900 mb-1">আমাদের সরাসরি বার্তা পাঠান</h2>
                                <p class="text-slate-500 small mb-0">আপনার জিজ্ঞাসা বা প্রয়োজনের বিবরণ লিখুন, আমরা দ্রুত যোগাযোগ করব।</p>
                            </div>
                            <div class="form-header-badge d-none d-sm-flex align-items-center justify-content-center">
                                <i class="fa-solid fa-paper-plane text-emerald-600"></i>
                            </div>
                        </div>

                        {{-- Quick Subject Topic Pills for Mobile & Desktop --}}
                        <div class="mb-4">
                            <label class="form-label-modern mb-2">
                                <i class="fa-solid fa-bolt text-amber-500 me-1"></i>দ্রুত বিষয় নির্বাচন করুন:
                            </label>
                            <div class="d-flex flex-wrap gap-1.5 quick-topic-chips">
                                <button type="button" class="topic-chip" onclick="selectTopic('বই অর্ডার ও ডেলিভারি জিজ্ঞাসা')">বই অর্ডার</button>
                                <button type="button" class="topic-chip" onclick="selectTopic('লেখক প্রকাশনা ও পান্ডুলিপি জমা')">পান্ডুলিপি জমা</button>
                                <button type="button" class="topic-chip" onclick="selectTopic('সেলার ও পাইকারি বুকশপ পার্টনারশিপ')">পাইকারি বুকশপ</button>
                                <button type="button" class="topic-chip" onclick="selectTopic('পেমেন্ট, ইনভয়েস ও রয়্যালটি')">রয়্যালটি ও পেমেন্ট</button>
                                <button type="button" class="topic-chip" onclick="selectTopic('ই-বুক ও ডিজিটাল লাইব্রেরি')">ই-বুক</button>
                                <button type="button" class="topic-chip" onclick="selectTopic('অন্যান্য পরামর্শ ও সাধারণ অনুসন্ধান')">অন্যান্য</button>
                            </div>
                        </div>

                        {{-- Alert Boxes --}}
                        <div id="contactFormAlert" class="alert d-none py-3 px-3.5 rounded-4 small mb-4 border-0"></div>

                        @if(session('success'))
                            <div class="alert alert-success py-3 px-3.5 rounded-4 small mb-4 border-0 bg-emerald-50 text-emerald-800 d-flex align-items-center gap-2">
                                <i class="fa-solid fa-circle-check text-emerald-600 fs-5 flex-shrink-0"></i>
                                <div>{{ session('success') }}</div>
                            </div>
                        @endif

                        <form action="{{ route('contact.submit') }}" method="POST" id="mainContactForm" class="modern-contact-form">
                            @csrf <x-bot-trap />

                            <div class="row g-3 g-md-3.5">
                                {{-- Full Name --}}
                                <div class="col-12 col-sm-6">
                                    <label for="contactName" class="form-label-modern">
                                        আপনার পূর্ণ নাম <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="modern-input-group">
                                        <span class="input-icon"><i class="fa-solid fa-user"></i></span>
                                        <input type="text" name="name" id="contactName" class="form-control modern-input" 
                                               placeholder="আপনার নাম..." required value="{{ old('name', auth()->user()->name ?? '') }}">
                                    </div>
                                </div>

                                {{-- Mobile / WhatsApp --}}
                                <div class="col-12 col-sm-6">
                                    <label for="contactPhone" class="form-label-modern">
                                        মোবাইল / হোয়াটসঅ্যাপ নম্বর <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="modern-input-group">
                                        <span class="input-icon"><i class="fa-solid fa-phone"></i></span>
                                        <input type="tel" name="phone" id="contactPhone" class="form-control modern-input font-monospace" 
                                               placeholder="017XXXXXXXX" required value="{{ old('phone', auth()->user()->phone ?? '') }}">
                                    </div>
                                </div>

                                {{-- Email Address --}}
                                <div class="col-12 col-sm-6">
                                    <label for="contactEmail" class="form-label-modern">
                                        ইমেইল ঠিকানা <span class="text-slate-400 fw-normal">(ঐচ্ছিক)</span>
                                    </label>
                                    <div class="modern-input-group">
                                        <span class="input-icon"><i class="fa-solid fa-envelope"></i></span>
                                        <input type="email" name="email" id="contactEmail" class="form-control modern-input" 
                                               placeholder="name@example.com" value="{{ old('email', auth()->user()->email ?? '') }}">
                                    </div>
                                </div>

                                {{-- Subject Category --}}
                                <div class="col-12 col-sm-6">
                                    <label for="contactSubject" class="form-label-modern">
                                        বার্তার বিষয়শ্রেণী <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="modern-input-group">
                                        <span class="input-icon"><i class="fa-solid fa-list-check"></i></span>
                                        <select name="subject" id="contactSubject" class="form-select modern-input" required>
                                            <option value="" disabled selected>বিষয় নির্বাচন করুন...</option>
                                            <option value="বই অর্ডার ও ডেলিভারি জিজ্ঞাসা">বই অর্ডার ও ডেলিভারি জিজ্ঞাসা</option>
                                            <option value="লেখক প্রকাশনা ও পান্ডুলিপি জমা">লেখক প্রকাশনা ও পান্ডুলিপি জমা</option>
                                            <option value="সেলার ও পাইকারি বুকশপ পার্টনারশিপ">সেলার ও পাইকারি বুকশপ</option>
                                            <option value="পেমেন্ট, ইনভয়েস ও রয়্যালটি">পেমেন্ট, ইনভয়েস ও রয়্যালটি</option>
                                            <option value="ই-বুক ও ডিজিটাল লাইব্রেরি">ই-বুক ও ডিজিটাল রিডার</option>
                                            <option value="অন্যান্য পরামর্শ ও সাধারণ অনুসন্ধান">অন্যান্য সাধারণ অনুসন্ধান</option>
                                        </select>
                                    </div>
                                </div>

                                {{-- Message Textarea --}}
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center mb-1.5">
                                        <label for="contactMessage" class="form-label-modern mb-0">
                                            আপনার বার্তা বা বিস্তারিত বিবরণ <span class="text-rose-500">*</span>
                                        </label>
                                        <span class="text-slate-400 small" id="charCount">০ / ৩০০০</span>
                                    </div>
                                    <div class="modern-input-group">
                                        <textarea name="message" id="contactMessage" rows="5" class="form-control modern-input textarea-input" 
                                                  placeholder="আপনার প্রয়োজনীয় তথ্য, বইয়ের নাম বা প্রশ্ন বিস্তারিতভাবে লিখুন..." required maxlength="3000" oninput="updateCharCount(this)"></textarea>
                                    </div>
                                </div>

                                {{-- Action Buttons --}}
                                <div class="col-12 pt-2">
                                    <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center gap-2.5">
                                        <button type="submit" class="btn btn-submit-modern" id="contactSubmitBtn">
                                            <i class="fa-solid fa-paper-plane"></i>
                                            <span>বার্তা পাঠান</span>
                                        </button>
                                        <button type="button" class="btn btn-whatsapp-direct" onclick="sendViaWhatsApp()">
                                            <i class="fa-brands fa-whatsapp fs-5"></i>
                                            <span>হোয়াটসঅ্যাপে পাঠান</span>
                                        </button>
                                    </div>
                                    <p class="text-slate-400 small mt-2.5 mb-0">
                                        <i class="fa-solid fa-shield-halved text-emerald-600 me-1"></i>আপনার তথ্য সম্পূর্ণ নিরাপদ ও সুরক্ষিত রাখা হয়।
                                    </p>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Right Column: Department Directory & Live Schedule --}}
            <div class="col-12 col-lg-5">
                <div class="d-flex flex-column gap-3.5 h-100">

                    {{-- 1. Department Direct Directory Card --}}
                    <div class="modern-card p-4 flex-grow-1">
                        <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom border-slate-100">
                            <div class="d-flex align-items-center gap-2.5">
                                <div>
                                    <h3 class="h6 fw-bold text-slate-900 mb-0">বিভাগভিত্তিক সরাসরি হেল্পডেস্ক</h3>
                                    <span class="text-slate-500 small">সুনির্দিষ্ট বিষয়ে দ্রুত পরামর্শ</span>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-column gap-2.5">
                            {{-- Editorial Desk --}}
                            <div class="dept-item-box p-3 rounded-4">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="dept-badge-icon bg-emerald-50 text-emerald-600"><i class="fa-solid fa-feather-pointed"></i></span>
                                        <strong class="text-slate-800 small">প্রকাশনা ও সম্পাদকীয় বিভাগ</strong>
                                    </div>
                                    <span class="badge bg-emerald-100 text-emerald-800 small rounded-pill px-2">পান্ডুলিপি</span>
                                </div>
                                <p class="text-slate-500 small mb-2">নতুন বই প্রকাশনা ও পান্ডুলিপি মূল্যায়নের জন্য যোগাযোগ করুন।</p>
                                <div class="d-flex align-items-center justify-content-between">
                                    <a href="mailto:{{ $deptEditorial }}" class="dept-contact-link">{{ $deptEditorial }}</a>
                                    <span class="text-slate-400 small"><i class="fa-solid fa-clock me-1"></i>২৪ ঘণ্টার মধ্যে রেসপন্স</span>
                                </div>
                            </div>

                            {{-- Wholesale Desk --}}
                            <div class="dept-item-box p-3 rounded-4">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="dept-badge-icon bg-amber-50 text-amber-600"><i class="fa-solid fa-store"></i></span>
                                        <strong class="text-slate-800 small">বিক্রয় ও পরিবেশনা বিভাগ</strong>
                                    </div>
                                    <span class="badge bg-amber-100 text-amber-800 small rounded-pill px-2">বুকশপ ও এজেন্ট</span>
                                </div>
                                <p class="text-slate-500 small mb-2">লাইব্রেরি ও বুকশপের পাইকারি বই সরবরাহ ও কমিশন সংক্রান্ত।</p>
                                <div class="d-flex align-items-center justify-content-between">
                                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', strtr($deptWholesale, array_combine(mb_str_split('০১২৩৪৫৬৭৮৯'), range(0, 9)))) }}" class="dept-contact-link font-monospace">{{ $deptWholesale }}</a>
                                    <span class="text-slate-400 small"><i class="fa-solid fa-truck-fast me-1"></i>সারাদেশে ডেলিভারি</span>
                                </div>
                            </div>

                            {{-- Accounts & Royalty --}}
                            <div class="dept-item-box p-3 rounded-4">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="dept-badge-icon bg-indigo-50 text-indigo-600"><i class="fa-solid fa-wallet"></i></span>
                                        <strong class="text-slate-800 small">হিসাব ও লেখক রয়্যালটি বিভাগ</strong>
                                    </div>
                                    <span class="badge bg-indigo-100 text-indigo-800 small rounded-pill px-2">রয়্যালটি ও পেমেন্ট</span>
                                </div>
                                <p class="text-slate-500 small mb-2">লেখক সম্মানী, ব্যাংক সেটেলমেন্ট ও ইনভয়েস স্টেটমেন্ট।</p>
                                <div class="d-flex align-items-center justify-content-between">
                                    <a href="mailto:{{ $deptAccounts }}" class="dept-contact-link">{{ $deptAccounts }}</a>
                                    <span class="text-slate-400 small"><i class="fa-solid fa-shield-halved me-1"></i>নিরাপদ লেনদেন</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 2. FAQ Callout Box --}}
                    <div class="faq-callout-card p-4 rounded-4 position-relative overflow-hidden text-white">
                        <div class="d-flex align-items-start gap-3 position-relative z-2">
                            <div>
                                <h4 class="h6 fw-bold text-white mb-1.5">কোনো সাধারণ জিজ্ঞাসা রয়েছে?</h4>
                                <p class="text-white-50 small mb-3 leading-relaxed">
                                    বই অর্ডার, পেমেন্ট, ডেলিভারি ট্র্যাকিং ও রিটার্ন পলিসির সর্বাধিক জিজ্ঞাসিত প্রশ্নের উত্তর পেতে আমাদের FAQ পেজ দেখুন।
                                </p>
                                <a href="{{ route('faq') }}" class="btn btn-faq-link">
                                    <span>FAQ প্রশ্নোত্তর দেখুন</span>
                                    <i class="fa-solid fa-arrow-right small"></i>
                                </a>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </section>

    {{-- ========================================================================= --}}
    {{-- 4. LOCATION, WORKING SCHEDULE & INTERACTIVE MAP SHOWCASE                 --}}
    {{-- ========================================================================= --}}
    <section class="container py-3 py-md-4" id="officeLocationMap">
        <div class="modern-card p-4 p-md-5">
            <div class="row g-4 g-lg-5 align-items-center">

                {{-- Left: Office Details & Operating Schedule --}}
                <div class="col-lg-6">
                    <span class="badge bg-rose-50 text-rose-700 border border-rose-200 rounded-pill px-3 py-1 fw-bold small mb-2.5 d-inline-flex align-items-center gap-1.5">
                        <i class="fa-solid fa-building-flag text-rose-600"></i> হেড অফিস ও পাঠাগার কেন্দ্র
                    </span>
                    <h2 class="h3 fw-bold text-slate-900 mb-2.5">আমাদের কার্যালয়ে আপনাকে স্বাগতম</h2>
                    <p class="text-slate-600 mb-4 leading-relaxed" style="font-size: 14.5px;">
                        {{ $siteName }} উত্তরবঙ্গ ও সমগ্র বাংলাদেশের অগ্রণী সাহিত্য ও গবেষণা প্রকাশনা প্রতিষ্ঠান। লেখক ও পাঠকদের সুবিধার্থে আমাদের হেড অফিসে রয়েছে বই প্রদর্শনী, পান্ডুলিপি পরামর্শ ডেস্ক এবং সরাসরি বই সংগ্রহের সুবিধা।
                    </p>

                    <div class="d-flex flex-column gap-3 mb-4">
                        {{-- Address --}}
                        <div class="d-flex align-items-start gap-3">
                            <div class="location-item-icon bg-emerald-50 text-emerald-600 flex-shrink-0">
                                <i class="fa-solid fa-location-dot"></i>
                            </div>
                            <div>
                                <strong class="text-slate-800 small d-block mb-0.5">অফিসের পূর্ণ ঠিকানা:</strong>
                                <span class="text-slate-600 small">{{ $officeAddress }}</span>
                            </div>
                        </div>

                        {{-- Working Hours & Live Status --}}
                        <div class="d-flex align-items-start gap-3">
                            <div class="location-item-icon bg-amber-50 text-amber-600 flex-shrink-0">
                                <i class="fa-solid fa-clock"></i>
                            </div>
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-0.5">
                                    <strong class="text-slate-800 small">কার্যকাল ও সময়সূচী:</strong>
                                    <span id="liveOfficeStatusBadge" class="badge bg-emerald-100 text-emerald-800 rounded-pill px-2.5 py-0.5 small fw-bold">খোলা রয়েছে</span>
                                </div>
                                @if(filled($contact['working_hours'] ?? null))
                                    <span class="text-slate-600 small d-block">{{ $contact['working_hours'] }}</span>
                                @endif
                                @if(filled($contact['friday_note'] ?? null))
                                    <span class="text-slate-400 small">({{ $contact['friday_note'] }})</span>
                                @endif
                            </div>
                        </div>

                        {{-- Email & Hotline --}}
                        <div class="d-flex align-items-start gap-3">
                            <div>
                                <strong class="text-slate-800 small d-block mb-0.5">জরুরি হেল্পলাইন ও সাপোর্ট:</strong>
                                <span class="text-slate-600 small font-monospace">{{ $helplinePhone }}</span>
                                <span class="text-slate-400 mx-1">•</span>
                                <span class="text-slate-600 small">{{ $helplineEmail }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="btn btn-action-primary">
                            <i class="fa-solid fa-diamond-turn-right me-1.5"></i>গুগল ম্যাপে দিকনির্দেশনা
                        </a>
                        <button type="button" class="btn btn-action-outline" onclick="copyContactText('{{ $officeAddress }}', 'অফিসের ঠিকানা')">
                            <i class="fa-solid fa-copy me-1.5"></i>ঠিকানা কপি করুন
                        </button>
                    </div>
                </div>

                {{-- Right: Visual Map Container --}}
                <div class="col-lg-6">
                    <div class="map-visual-box rounded-4 overflow-hidden position-relative p-4 p-md-5 text-center d-flex flex-column align-items-center justify-content-center">
                        <h4 class="h5 fw-bold text-slate-900 mb-1.5">{{ $siteName }} হেড অফিস</h4>
                        <p class="text-slate-500 small mb-4 max-w-sm">{{ $officeAddress }}</p>

                        <div class="map-action-card p-3 rounded-4 bg-white border border-slate-200 shadow-sm w-100 max-w-md">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="small fw-bold text-slate-700"><i class="fa-solid fa-route text-emerald-600 me-1"></i>নেভিগেশন ও অবস্থান</span>
                                <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-pill px-2.5 py-0.5 small">অফিস হাব</span>
                            </div>
                            <p class="text-slate-500 small mb-3 text-start">গুগল ম্যাপে সরাসরি লোকেশন দেখে সহজেই আমাদের কার্যালয়ে পৌঁছান।</p>
                            <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="btn btn-emerald-solid w-100 fw-bold rounded-pill">
                                <i class="fa-solid fa-arrow-up-right-from-square me-1.5"></i>গুগল ম্যাপ চালু করুন
                            </a>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </section>

    {{-- ========================================================================= --}}
    {{-- 5. QUICK RESOLUTION ACCORDION (Self-Service FAQ)                         --}}
    {{-- ========================================================================= --}}
    <section class="container py-3 py-md-4">
        <div class="text-center max-w-2xl mx-auto mb-4">
            <span class="badge bg-slate-200 text-slate-700 rounded-pill px-3 py-1 fw-bold small mb-2">দ্রুত সমাধান</span>
            <h2 class="h4 fw-bold text-slate-900 mb-2">সর্বাধিক জিজ্ঞাসিত কিছু সাধারণ প্রশ্ন</h2>
            <p class="text-slate-500 small mb-0">মেসেজ পাঠানোর আগেই প্রয়োজনীয় উত্তরটি এখানে পেয়ে যেতে পারেন</p>
        </div>

        <div class="row justify-content-center">
            <div class="col-12 col-lg-10">
                <div class="accordion modern-accordion" id="contactFaqAccordion">
                    
                    {{-- FAQ 1 --}}
                    <div class="accordion-item modern-accordion-item">
                        <h2 class="accordion-header" id="faqHeading1">
                            <button class="accordion-button modern-accordion-btn collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse1" aria-expanded="false" aria-controls="faqCollapse1">
                                <i class="fa-solid fa-truck-ramp-box text-emerald-600 me-2.5"></i>
                                বই অর্ডার করার পর কত দিনের মধ্যে ডেলিভারি পাওয়া যায়?
                            </button>
                        </h2>
                        <div id="faqCollapse1" class="accordion-collapse collapse" aria-labelledby="faqHeading1" data-bs-parent="#contactFaqAccordion">
                            <div class="accordion-body modern-accordion-body">
                                ঢাকা ও রংপুর শহরের ভেতর সাধারণ ডেলিভারি <strong>২৪ থেকে ৪৮ ঘণ্টার</strong> মধ্যে সম্পন্ন হয়। অন্যান্য জেলা-উপজেলায় কুরিয়ারের মাধ্যমে <strong>২ থেকে ৪ কার্যদিবসের</strong> মধ্যে বই নিরাপদে পৌঁছে দেওয়া হয়।
                            </div>
                        </div>
                    </div>

                    {{-- FAQ 2 --}}
                    <div class="accordion-item modern-accordion-item">
                        <h2 class="accordion-header" id="faqHeading2">
                            <button class="accordion-button modern-accordion-btn collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse2" aria-expanded="false" aria-controls="faqCollapse2">
                                <i class="fa-solid fa-pen-fancy text-emerald-600 me-2.5"></i>
                                নতুন লেখক হিসেবে পান্ডুলিপি কীভাবে জমা দেব?
                            </button>
                        </h2>
                        <div id="faqCollapse2" class="accordion-collapse collapse" aria-labelledby="faqHeading2" data-bs-parent="#contactFaqAccordion">
                            <div class="accordion-body modern-accordion-body">
                                আপনার পান্ডুলিপির সারসংক্ষেপ, লেখক পরিচিতি ও নমুনা অধ্যায় ওয়ার্ড (DOCX) বা পিডিএফ ফরম্যাটে আমাদের ইমেইল (<span class="font-monospace text-emerald-700 fw-bold">{{ $helplineEmail }}</span>) ঠিকানায় পাঠাতে পারেন অথবা সরাসরি সম্পাদকীয় হেল্পডেস্কে যোগাযোগ করতে পারেন। আমাদের সম্পাদনা পর্ষদ দ্রুত যোগাযোগ করবে।
                            </div>
                        </div>
                    </div>

                    {{-- FAQ 3 --}}
                    <div class="accordion-item modern-accordion-item">
                        <h2 class="accordion-header" id="faqHeading3">
                            <button class="accordion-button modern-accordion-btn collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse3" aria-expanded="false" aria-controls="faqCollapse3">
                                <i class="fa-solid fa-money-bill-transfer text-emerald-600 me-2.5"></i>
                                টাকা কীভাবে দেওয়া যায়?
                            </button>
                        </h2>
                        <div id="faqCollapse3" class="accordion-collapse collapse" aria-labelledby="faqHeading3" data-bs-parent="#contactFaqAccordion">
                            <div class="accordion-body modern-accordion-body">
                                এখন টাকা দেওয়া যায়: {{ \App\Support\CartPricing::payLine() }}।{{ \App\Support\CartPricing::codOn() ? ' ক্যাশ অন ডেলিভারিতে পণ্য হাতে পেয়ে টাকা দেবেন।' : '' }}
                            </div>
                        </div>
                    </div>

                    {{-- FAQ 4 --}}
                    <div class="accordion-item modern-accordion-item">
                        <h2 class="accordion-header" id="faqHeading4">
                            <button class="accordion-button modern-accordion-btn collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse4" aria-expanded="false" aria-controls="faqCollapse4">
                                <i class="fa-solid fa-store text-emerald-600 me-2.5"></i>
                                পাইকারি বা লাইব্রেরির জন্য কীভাবে বই সংগ্রহ করব?
                            </button>
                        </h2>
                        <div id="faqCollapse4" class="accordion-collapse collapse" aria-labelledby="faqHeading4" data-bs-parent="#contactFaqAccordion">
                            <div class="accordion-body modern-accordion-body">
                                যেকোনো পাঠাগার, শিক্ষা প্রতিষ্ঠান বা পাইকারি বুকশপ পার্টনারশিপের জন্য সরাসরি আমাদের বিক্রয় ও পরিবেশনা বিভাগের নম্বরে (<span class="font-monospace text-emerald-700 fw-bold">{{ $helplinePhone }}</span>) কল করতে পারেন।
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </section>

</div>

{{-- ========================================================================= --}}
{{-- 6. MOBILE FLOATING QUICK-ACTION DOCK (Only visible on small screens)      --}}
{{-- ========================================================================= --}}
<div class="mobile-contact-dock d-md-none position-fixed bottom-0 start-0 end-0 p-2.5 bg-white border-top border-slate-200 shadow-lg d-flex align-items-center justify-content-around gap-2" style="z-index: 1040;">
    <a href="tel:{{ $cleanPhone }}" class="btn btn-dock btn-dock-call flex-fill text-center py-2 text-decoration-none">
        <i class="fa-solid fa-phone me-1 text-amber-500"></i>কল করুন
    </a>
    <a href="https://wa.me/{{ $cleanWhatsapp }}" target="_blank" rel="noopener" class="btn btn-dock btn-dock-wa flex-fill text-center py-2 text-decoration-none">
        <i class="fa-brands fa-whatsapp me-1 text-emerald-500"></i>হোয়াটসঅ্যাপ
    </a>
    <a href="#officeLocationMap" class="btn btn-dock btn-dock-map flex-fill text-center py-2 text-decoration-none">
        <i class="fa-solid fa-location-dot me-1 text-rose-500"></i>লোকেশন
    </a>
</div>

{{-- ========================================================================= --}}
{{-- STYLES: Scoped World-Class CSS for Ultra-Modern Contact Page               --}}
{{-- ========================================================================= --}}
<style>
/* CSS Variables & Tokens */
:root {
    --contact-primary: #006a4e;
    --contact-primary-dark: #004d40;
    --contact-accent-emerald: #10b981;
    --contact-accent-teal: #0d9488;
    --contact-border-radius: 20px;
    --contact-card-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.05), 0 2px 6px -1px rgba(15, 23, 42, 0.03);
    --contact-hover-shadow: 0 20px 30px -8px rgba(0, 106, 78, 0.12), 0 8px 16px -4px rgba(15, 23, 42, 0.06);
}

.contact-ultra-wrapper {
    font-family: 'Kalpurush', 'Nikosh', 'SolaimanLipi', 'Hind Siliguri', 'Segoe UI', system-ui, -apple-system, sans-serif;
    color: #1e293b;
}

/* 1. Hero Section */
.contact-hero {
    background: linear-gradient(135deg, #07192f 0%, #0d2847 50%, #004d40 100%);
    padding: 35px 0 65px 0;
}

.hero-glow-1 {
    top: -100px;
    left: -100px;
    width: 450px;
    height: 450px;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.18) 0%, rgba(0, 0, 0, 0) 70%);
}

.hero-glow-2 {
    bottom: -120px;
    right: -80px;
    width: 500px;
    height: 500px;
    background: radial-gradient(circle, rgba(14, 165, 233, 0.15) 0%, rgba(0, 0, 0, 0) 70%);
}

.hero-grid-pattern {
    inset: 0;
    background-image: radial-gradient(rgba(255, 255, 255, 0.08) 1px, transparent 1px);
    background-size: 24px 24px;
    opacity: 0.6;
}

.hero-breadcrumb-link {
    color: rgba(255, 255, 255, 0.7);
    text-decoration: none;
    font-size: 13.5px;
    transition: color 0.2s ease;
}
.hero-breadcrumb-link:hover {
    color: #ffffff;
}

.hero-pill-badge {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15);
    color: #a7f3d0;
    padding: 5px 14px;
    border-radius: 9999px;
    font-size: 12.5px;
    font-weight: 600;
}

.pulse-dot {
    position: relative;
    display: inline-flex;
    width: 8px;
    height: 8px;
}
.pulse-ring {
    position: absolute;
    inset: -2px;
    border-radius: 50%;
    background-color: #34d399;
    animation: ping 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
    opacity: 0.75;
}
.pulse-core {
    position: relative;
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: #10b981;
}

@keyframes ping {
    75%, 100% {
        transform: scale(2);
        opacity: 0;
    }
}

.hero-title {
    font-size: 2.2rem;
    letter-spacing: -0.02em;
    font-family: 'Kalpurush', 'Noto Serif Bengali', 'Hind Siliguri', serif;
}

.hero-subtitle {
    font-size: 14.5px;
    line-height: 1.7;
    color: rgba(255, 255, 255, 0.82);
    max-width: 680px;
}

.hero-status-card {
    background: rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: 16px;
    padding: 12px 18px;
}

.status-live-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #10b981;
    box-shadow: 0 0 10px #10b981;
}

/* 2. Quick Channel Cards */
.quick-channels-container {
    margin-top: -35px;
}

.quick-channel-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    box-shadow: var(--contact-card-shadow);
    transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
.quick-channel-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--contact-hover-shadow);
    border-color: #cbd5e1;
}

.channel-icon-capsule {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.bg-amber-gradient { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
.bg-emerald-gradient { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
.bg-indigo-gradient { background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); }
.bg-rose-gradient { background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%); }

.channel-badge {
    font-size: 11px;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 9999px;
}
.badge-amber { background: #fef3c7; color: #92400e; }
.badge-emerald { background: #d1fae5; color: #065f46; }
.badge-indigo { background: #e0e7ff; color: #3730a3; }
.badge-rose { background: #ffe4e6; color: #9f1239; }

.channel-heading {
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
}

.channel-text {
    font-size: 12px;
    color: #64748b;
    line-height: 1.4;
}

.channel-value {
    font-size: 13.5px;
}

.btn-action-primary {
    background: #006a4e;
    color: #ffffff;
    font-weight: 700;
    font-size: 12.5px;
    border-radius: 9999px;
    padding: 7px 12px;
    border: none;
    transition: all 0.2s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-action-primary:hover {
    background: #004d40;
    color: #ffffff;
    transform: translateY(-1px);
}

.btn-action-emerald {
    background: #10b981;
    color: #ffffff;
    font-weight: 700;
    font-size: 12.5px;
    border-radius: 9999px;
    padding: 7px 12px;
    border: none;
    transition: all 0.2s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-action-emerald:hover {
    background: #059669;
    color: #ffffff;
    transform: translateY(-1px);
}

.btn-action-indigo {
    background: #4f46e5;
    color: #ffffff;
    font-weight: 700;
    font-size: 12.5px;
    border-radius: 9999px;
    padding: 7px 12px;
    border: none;
    transition: all 0.2s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-action-indigo:hover {
    background: #4338ca;
    color: #ffffff;
    transform: translateY(-1px);
}

.btn-action-outline {
    background: #f8fafc;
    color: #334155;
    font-weight: 700;
    font-size: 12.5px;
    border-radius: 9999px;
    padding: 7px 12px;
    border: 1px solid #cbd5e1;
    transition: all 0.2s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-action-outline:hover {
    background: #e2e8f0;
    color: #0f172a;
    transform: translateY(-1px);
}

.btn-action-icon {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #f1f5f9;
    color: #64748b;
    border: 1px solid #e2e8f0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    transition: all 0.2s ease;
    flex-shrink: 0;
}
.btn-action-icon:hover {
    background: #e2e8f0;
    color: #0f172a;
}

/* 3. Modern Card & Forms */
.modern-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: var(--contact-border-radius);
    box-shadow: var(--contact-card-shadow);
}

.form-header-badge {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #ecfdf5;
    font-size: 17px;
}

.form-label-modern {
    font-size: 13px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 5px;
    display: block;
}

.topic-chip {
    background: #f1f5f9;
    color: #334155;
    border: 1px solid #e2e8f0;
    border-radius: 9999px;
    padding: 4px 12px;
    font-size: 12px;
    font-weight: 600;
    transition: all 0.2s ease;
    cursor: pointer;
}
.topic-chip:hover, .topic-chip.active {
    background: #006a4e;
    color: #ffffff;
    border-color: #006a4e;
    transform: translateY(-1px);
}

.modern-input-group {
    position: relative;
    display: flex;
    align-items: center;
}

.modern-input-group .input-icon {
    position: absolute;
    left: 14px;
    color: #94a3b8;
    font-size: 15px;
    pointer-events: none;
    z-index: 4;
}

.modern-input {
    background-color: #f8fafc;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px !important;
    padding: 9px 14px 9px 40px;
    font-size: 13.5px;
    color: #1e293b;
    transition: all 0.2s ease;
    height: 44px;
}
.modern-input:focus {
    background-color: #ffffff;
    border-color: #006a4e;
    box-shadow: 0 0 0 4px rgba(0, 106, 78, 0.12);
    outline: none;
}

.textarea-input {
    height: auto !important;
    padding-left: 14px;
}

.btn-submit-modern {
    background: linear-gradient(135deg, #006a4e 0%, #004d40 100%);
    color: #ffffff;
    font-weight: 800;
    font-size: 14px;
    border-radius: 9999px;
    padding: 11px 26px;
    border: none;
    box-shadow: 0 4px 14px rgba(0, 106, 78, 0.25);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s ease;
}
.btn-submit-modern:hover {
    background: linear-gradient(135deg, #005a43 0%, #00382e 100%);
    color: #ffffff;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 106, 78, 0.35);
}

.btn-whatsapp-direct {
    background: #10b981;
    color: #ffffff;
    font-weight: 800;
    font-size: 14px;
    border-radius: 9999px;
    padding: 11px 22px;
    border: none;
    box-shadow: 0 4px 14px rgba(16, 185, 129, 0.25);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s ease;
}
.btn-whatsapp-direct:hover {
    background: #059669;
    color: #ffffff;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(16, 185, 129, 0.35);
}

/* Department Directory */
.dept-main-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #ecfdf5;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
}

.dept-item-box {
    background: #f8fafc;
    border: 1px solid #edf2f7;
    transition: all 0.2s ease;
}
.dept-item-box:hover {
    background: #ffffff;
    border-color: #cbd5e1;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
}

.dept-badge-icon {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
}

.dept-contact-link {
    font-size: 12.5px;
    font-weight: 700;
    color: #006a4e;
    text-decoration: none;
}
.dept-contact-link:hover {
    text-decoration: underline;
    color: #004d40;
}

/* FAQ Callout */
.faq-callout-card {
    background: linear-gradient(135deg, #05192d 0%, #004d40 100%);
    box-shadow: 0 8px 24px rgba(0, 77, 64, 0.2);
}

.faq-callout-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.15);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fcd34d;
}

.btn-faq-link {
    background: #ffffff;
    color: #0f172a;
    font-weight: 700;
    font-size: 12.5px;
    border-radius: 9999px;
    padding: 7px 16px;
    border: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s ease;
    text-decoration: none;
}
.btn-faq-link:hover {
    background: #f1f5f9;
    color: #006a4e;
    transform: translateY(-1px);
}

/* 4. Location & Map Visual Box */
.location-item-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
}

.map-visual-box {
    background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    border: 1px solid #cbd5e1;
    min-height: 340px;
}

.map-icon-halo {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: #ecfdf5;
    color: #006a4e;
    font-size: 28px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 8px 24px rgba(0, 106, 78, 0.12);
}

.btn-emerald-solid {
    background: #006a4e;
    color: #ffffff;
    padding: 9px 18px;
    font-size: 13px;
    border: none;
    transition: all 0.2s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-emerald-solid:hover {
    background: #004d40;
    color: #ffffff;
    transform: translateY(-1px);
}

/* 5. Modern Accordion */
.modern-accordion-item {
    background: #ffffff;
    border: 1px solid #e2e8f0 !important;
    border-radius: 14px !important;
    margin-bottom: 10px;
    overflow: hidden;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.02);
}

.modern-accordion-btn {
    font-size: 14px;
    font-weight: 700;
    color: #1e293b;
    padding: 14px 18px;
    background: #ffffff;
    box-shadow: none !important;
}
.modern-accordion-btn:not(.collapsed) {
    background-color: #f8fafc;
    color: #006a4e;
}

.modern-accordion-body {
    font-size: 13.5px;
    line-height: 1.7;
    color: #475569;
    padding: 14px 18px 18px;
    background-color: #ffffff;
    border-top: 1px solid #f1f5f9;
}

/* Mobile Dock */
.btn-dock {
    border-radius: 12px;
    font-size: 13px;
    font-weight: 700;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    color: #1e293b;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-dock:active {
    background: #e2e8f0;
}

/* Responsive */
@media (max-width: 767.98px) {
    .quick-channels-container {
        margin-top: -24px;
    }
    .hero-title {
        font-size: 1.65rem;
    }
    .contact-ultra-wrapper {
        padding-bottom: 75px !important;
    }
}
</style>

{{-- ========================================================================= --}}
{{-- JAVASCRIPT: Dynamic Time, AJAX Submission, WhatsApp, and Clipboard Toast   --}}
{{-- ========================================================================= --}}
<script>
document.addEventListener('DOMContentLoaded', function() {
    updateOfficeStatus();
    setInterval(updateOfficeStatus, 60000);

    // Form Handling with Smooth AJAX & Live Feedback
    const form = document.getElementById('mainContactForm');
    const submitBtn = document.getElementById('contactSubmitBtn');
    const alertBox = document.getElementById('contactFormAlert');

    if (form) {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1.5" role="status"></span><span>বার্তা পাঠানো হচ্ছে...</span>';
            }

            const formData = new FormData(form);

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: formData
                });

                // a refusal (too many tries, server error) may not be JSON: say so, never post the form again
                let data = {};
                try { data = await response.json(); } catch (e) { data = {}; }
                if (response.status === 429) data.message = 'অনেকবার চেষ্টা হয়েছে — কয়েক মিনিট পরে আবার পাঠান।';
                const showAlert = (ok, text) => {
                    alertBox.className = ok
                        ? 'alert alert-success py-3 px-3.5 rounded-4 small mb-4 border-0 bg-emerald-50 text-emerald-800 d-flex align-items-center gap-2'
                        : 'alert alert-danger py-3 px-3.5 rounded-4 small mb-4 border-0 bg-rose-50 text-rose-800 d-flex align-items-center gap-2';
                    const icon = document.createElement('i');
                    icon.className = ok ? 'fa-solid fa-circle-check text-emerald-600 fs-5 flex-shrink-0' : 'fa-solid fa-circle-exclamation text-rose-600 fs-5 flex-shrink-0';
                    const msg = document.createElement('div');
                    msg.textContent = text; // server text goes in as text, never as HTML
                    alertBox.replaceChildren(icon, msg);
                    alertBox.classList.remove('d-none');
                };

                if (response.ok && data.success) {
                    showAlert(true, data.message || 'বার্তা পাঠানো হয়েছে।');
                    form.reset();
                    updateCharCount(document.getElementById('contactMessage'));
                    alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                } else {
                    showAlert(false, data.message || 'বার্তা পাঠাতে সমস্যা হয়েছে। অনুগ্রহ করে প্রয়োজনীয় তথ্য পূরণ করুন।');
                }
            } catch (err) {
                // network down: keep what the visitor typed and let them try again (no silent re-post)
                alertBox.className = 'alert alert-danger py-3 px-3.5 rounded-4 small mb-4 border-0';
                alertBox.textContent = 'ইন্টারনেট সংযোগে সমস্যা — আবার চেষ্টা করুন।';
                alertBox.classList.remove('d-none');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i><span>বার্তা পাঠান</span>';
                }
            }
        });
    }
});

function selectTopic(topicName) {
    const select = document.getElementById('contactSubject');
    if (select) {
        select.value = topicName;
        // Highlight active topic chip
        document.querySelectorAll('.topic-chip').forEach(btn => {
            if (btn.textContent.includes(topicName.substring(0, 6))) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
    }
}

function updateCharCount(textarea) {
    const counter = document.getElementById('charCount');
    if (counter && textarea) {
        const len = textarea.value.length;
        counter.textContent = `${toBengaliDigits(len)} / ৩০০০`;
    }
}

function toBengaliDigits(num) {
    const banglaNums = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    return String(num).replace(/[0-9]/g, function(d) {
        return banglaNums[d];
    });
}

function updateOfficeStatus() {
    const badge = document.getElementById('liveOfficeStatusBadge');
    const heroStatus = document.getElementById('heroLiveStatusText');

    const now = new Date();
    const utc = now.getTime() + (now.getTimezoneOffset() * 60000);
    const bdTime = new Date(utc + (3600000 * 6));
    
    const day = bdTime.getDay(); // 0: Sun, 5: Fri
    const hour = bdTime.getHours();

    const isFriday = (day === 5);
    // Opening hours as typed in Settings → Contact (minutes since midnight); no readable hours → no open/closed badge
    const hours = @json($openHours);
    if (!hours) {
        if (badge) badge.hidden = true;
        return;
    }
    const minutes = hour * 60 + bdTime.getMinutes();
    const isOpenHours = minutes >= hours[0] && minutes < hours[1];

    if (isFriday) {
        if (badge) {
            badge.className = 'badge bg-indigo-100 text-indigo-800 rounded-pill px-2.5 py-0.5 small fw-bold';
            badge.textContent = 'অনলাইন সাপোর্ট সচল (শুক্রবার)';
        }
        if (heroStatus) heroStatus.textContent = 'অনলাইন সাপোর্ট সচল (শুক্রবার)';
    } else if (isOpenHours) {
        if (badge) {
            badge.className = 'badge bg-emerald-100 text-emerald-800 rounded-pill px-2.5 py-0.5 small fw-bold';
            badge.textContent = 'এখন খোলা রয়েছে';
        }
        if (heroStatus) heroStatus.textContent = 'সাপোর্ট টিম এখন সক্রিয়';
    } else {
        if (badge) {
            badge.className = 'badge bg-slate-200 text-slate-700 rounded-pill px-2.5 py-0.5 small fw-bold';
            badge.textContent = 'অনলাইন হেল্পডেস্ক সচল';
        }
        if (heroStatus) heroStatus.textContent = 'অনলাইন হেল্পডেস্ক সচল';
    }
}

function sendViaWhatsApp() {
    const name = document.getElementById('contactName')?.value.trim() || 'গ্রাহক';
    const phone = document.getElementById('contactPhone')?.value.trim() || '';
    const subject = document.getElementById('contactSubject')?.value || 'সাধারণ জিজ্ঞাসা';
    const message = document.getElementById('contactMessage')?.value.trim() || '';

    const text = `আইডিয়া প্রকাশন কাস্টমার সাপোর্ট:\n\nনাম: ${name}\nফোন: ${phone}\nবিষয়শ্রেণী: ${subject}\nবার্তা: ${message}`;
    const rawNumber = '{{ $cleanWhatsapp }}';
    const url = `https://wa.me/${rawNumber}?text=${encodeURIComponent(text)}`;
    window.open(url, '_blank');
}

function copyContactText(text, label) {
    if (!navigator.clipboard) {
        const temp = document.createElement('input');
        temp.value = text;
        document.body.appendChild(temp);
        temp.select();
        document.execCommand('copy');
        document.body.removeChild(temp);
        showCopyToast(text, label);
        return;
    }

    navigator.clipboard.writeText(text).then(() => {
        showCopyToast(text, label);
    }).catch(() => {
        showCopyToast(text, label);
    });
}

function showCopyToast(text, label) {
    const existing = document.getElementById('copyContactToast');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.id = 'copyContactToast';
    toast.className = 'position-fixed bottom-0 end-0 m-3 m-md-4 p-3 rounded-4 shadow-2xl d-flex align-items-center gap-2.5 border border-slate-700';
    toast.style.background = '#0f172a';
    toast.style.color = '#ffffff';
    toast.style.zIndex = '999999';
    toast.style.fontSize = '13.5px';
    toast.style.animation = 'fadeInUp 0.3s ease';
    toast.innerHTML = `
        <div class="rounded-circle bg-emerald-500 bg-opacity-20 text-emerald-400 p-1.5 d-flex align-items-center justify-content-center">
            <i class="fa-solid fa-circle-check fs-5"></i>
        </div>
        <div>
            <strong class="d-block text-white" style="font-size: 13px;">${label} কপি করা হয়েছে!</strong>
            <span class="text-slate-400 font-monospace" style="font-size: 12px;">${text}</span>
        </div>
    `;
    document.body.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
        toast.style.transition = 'all 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}
</script>
@endsection
