@php
    $siteTheme = \App\Support\SiteSetting::themeSettings();
    $userPrefs = auth()->user()->reg_data['preferences'] ?? [];
    $adminThemeMode = $userPrefs['theme'] ?? $siteTheme['default_mode'] ?? 'light';
    $adminPrimary = \App\Support\SystemSettingsInput::color($userPrefs['primary_color'] ?? null, $siteTheme['primary_color']);
    $adminSecondary = \App\Support\SystemSettingsInput::color($userPrefs['secondary_color'] ?? null, $siteTheme['secondary_color']);
    $adminSidebar = $userPrefs['sidebar_theme'] ?? $siteTheme['sidebar_theme'] ?? 'theme-deep-navy';
    $adminFont = $userPrefs['font_family'] ?? $siteTheme['font_family'] ?? 'Kalpurush';
@endphp
<!DOCTYPE html>
<html lang="bn" class="@yield('admin_html_class')"
      data-theme-mode="{{ $adminThemeMode }}" 
      data-primary-color="{{ $adminPrimary }}" 
      data-secondary-color="{{ $adminSecondary }}" 
      data-sidebar-theme="{{ $adminSidebar }}" 
      data-font-family="{{ $adminFont }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta name="theme-color" content="{{ $adminPrimary }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') — ideaabd</title>

    {{-- Dynamic Site Favicon --}}
    @php $adminFaviconUrl = \App\Support\SiteSetting::faviconUrl(); @endphp
    @if ($adminFaviconUrl)
        <link rel="icon" href="{{ $adminFaviconUrl }}">
        <link rel="apple-touch-icon" href="{{ $adminFaviconUrl }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif

    {{-- the menu's letters: ready before the first paint, so the text does not change shape on every page --}}
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/kalpurush/kalpurush.woff2') }}" crossorigin>
    <link rel="preload" as="script" href="{{ asset('vendor/bootstrap-5.3.0/bootstrap.bundle.min.js') }}">
    <link rel="preload" as="style" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('vendor/fonts/fonts.css') }}">
    <link href="{{ asset('vendor/bootstrap-5.3.0/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/font-awesome-6.6.0/css/all.min.css') }}">

    {{-- Admin stylesheet lives in /public so deploys need no vite build step --}}
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) ?: 1 }}">

    <link rel="stylesheet" href="{{ asset('css/admin-ux.css') }}?v={{ @filemtime(public_path('css/admin-ux.css')) ?: 1 }}">

    {{-- Dynamic Server-Side Injected Theme CSS Variables & Universal Kalpurush Font-Face --}}
    <style id="admDynamicThemeStyles">
        {{-- the menu stays on screen while the next page comes in (see admin-side.css); written here so it is known at first paint --}}
        @@media screen and (prefers-reduced-motion: no-preference) { @@view-transition { navigation: auto; } }
        @font-face {
            font-family: 'Kalpurush';
            src: url('{{ asset("fonts/kalpurush/kalpurush.woff2") }}') format('woff2'),
                 url('{{ asset("fonts/kalpurush/kalpurush.ttf") }}') format('truetype');
            font-weight: 100 900;
            font-style: normal;
            font-display: swap;
        }
        :root {
            --brand: {{ $adminPrimary }};
            --brand-2: {{ $adminSecondary }};
        }
        html, body, button, input, select, textarea, optgroup, table, .table, h1, h2, h3, h4, h5, h6, .card, .btn, .dropdown-menu, .modal, .offcanvas, .badge, .alert, .breadcrumb, .nav, .navbar {
            font-family: 'Kalpurush', 'Nikosh', 'SolaimanLipi', 'Hind Siliguri', 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
    </style>

    {{-- Some phone browsers (in-app browsers, private tabs, blocked site data) throw on any localStorage access, which
         killed every script below it - including the menu button. Fall back to an in-memory store in that case. --}}
    <script>
        (function () {
            try {
                var k = '__adm_probe';
                window.localStorage.setItem(k, '1');
                window.localStorage.removeItem(k);
            } catch (e) {
                var mem = {};
                var fake = {
                    getItem: function (key) { return Object.prototype.hasOwnProperty.call(mem, key) ? mem[key] : null; },
                    setItem: function (key, v) { mem[key] = String(v); },
                    removeItem: function (key) { delete mem[key]; },
                    clear: function () { mem = {}; },
                    key: function (i) { return Object.keys(mem)[i] || null; }
                };
                try { Object.defineProperty(window, 'localStorage', { value: fake, configurable: true }); } catch (e2) {}
            }
        })();
    </script>

    {{-- Text put into innerHTML by page scripts passes through here, so data is never read as HTML --}}
    <script>
        window.admEsc = function (v) {
            return String(v === null || v === undefined ? '' : v).replace(/[&<>"'`]/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; });
        };
    </script>

    {{-- Immediate Pre-render Theme Application to prevent FOUC / Flicker --}}
    <script>
        (function() {
            var localMode = localStorage.getItem('adm-theme-mode') || '{{ $adminThemeMode }}';
            var isDark = localMode === 'dark' || (localMode === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (isDark) {
                document.documentElement.classList.add('dark-mode');
                document.documentElement.setAttribute('data-bs-theme', 'dark');
            }
            var customBrand = localStorage.getItem('adm-theme-primary') || '{{ $adminPrimary }}';
            var customBrand2 = localStorage.getItem('adm-theme-secondary') || '{{ $adminSecondary }}';
            if (customBrand) document.documentElement.style.setProperty('--brand', customBrand);
            if (customBrand2) document.documentElement.style.setProperty('--brand-2', customBrand2);

            var customFont = localStorage.getItem('adm-theme-font') || '{{ $adminFont }}';
            if (!localStorage.getItem('adm-theme-font') || localStorage.getItem('adm-theme-font') === 'Hind Siliguri') {
                customFont = 'Kalpurush';
                localStorage.setItem('adm-theme-font', 'Kalpurush');
            }
            document.documentElement.setAttribute('data-font-family', customFont);
        })();
    </script>

    {{-- shared device rules (phones/tablets) --}}
    <link rel="stylesheet" href="{{ asset('css/responsive.css') }}?v={{ @filemtime(public_path('css/responsive.css')) }}">
    @stack('styles')
    {{-- Shared admin controls and surfaces --}}
    <link rel="stylesheet" href="{{ asset('css/admin-modern.css') }}?v={{ @filemtime(public_path('css/admin-modern.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('css/admin-depth.css') }}?v={{ @filemtime(public_path('css/admin-depth.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('css/admin-keys.css') }}?v={{ @filemtime(public_path('css/admin-keys.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('css/admin-side.css') }}?v={{ @filemtime(public_path('css/admin-side.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('css/admin-phone.css') }}?v={{ @filemtime(public_path('css/admin-phone.css')) ?: 1 }}">
    {{-- Bangla digits and back; here because page scripts count while the page is still loading --}}
    <script>
        window.bnNum = function (v) { return (typeof v === 'number' ? v.toLocaleString('en-US') : String(v)).replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
        window.bnParse = function (s) { return parseFloat(String(s || '').replace(/[০-৯]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.indexOf(d); }).replace(/[^0-9.\-]/g, '')) || 0; };
    </script>
</head>
<body class="{{ $adminThemeMode === 'dark' ? 'dark-mode' : '' }} sidebar-{{ str_replace('theme-', '', $adminSidebar) }} font-{{ strtolower(str_replace(' ', '-', $adminFont)) }}">

{{-- The saved look goes on before anything is drawn. Applied at the end of the page it made the menu shrink and change colour on every click. --}}
<script>
    (function () {
        var b = document.body, get = function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } };
        if (get('adm-side-mini') === '1') b.classList.add('side-mini');
        var side = get('adm-theme-sidebar');
        if (side && /^theme-[a-z-]+$/.test(side)) {
            b.className = b.className.replace(/\bsidebar-[a-z-]+/g, '').trim();
            b.classList.add(side.replace('theme-', 'sidebar-'));
        }
        b.classList.toggle('dark-mode', document.documentElement.classList.contains('dark-mode'));
    })();
</script>

@include('admin.partials.sidebar')
<div class="adm-backdrop" data-side-close></div>

<div class="adm-main">
    @include('admin.partials.topbar')

    <div class="adm-content" data-ui-brief>
        @unless(View::hasSection('hide_header'))
        {{-- Page heading + breadcrumb --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 d-print-none">
            <div>
                <h1 class="h4 fw-bold mb-1 d-flex align-items-center gap-2">@yield('heading', 'ড্যাশবোর্ড')</h1>
                @unless(request()->routeIs('admin.dashboard'))<nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0 small">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}" class="text-decoration-none text-primary">ড্যাশবোর্ড</a></li>
                        @yield('breadcrumb')
                    </ol>
                </nav>@endunless
            </div>
            <div class="d-flex flex-wrap gap-2">@yield('actions')</div>
        </div>
        @endunless

        {{-- Flash messages --}}
        @foreach (['success' => 'circle-check', 'error' => 'circle-exclamation', 'warning' => 'triangle-exclamation', 'info' => 'circle-info'] as $key => $icon)
            @if (session($key))
                <div class="alert alert-{{ $key === 'error' ? 'danger' : $key }} alert-dismissible d-flex align-items-center d-print-none" role="alert">
                    <span class="me-2 flex-shrink-0" aria-hidden="true" style="width:8px;height:8px;border-radius:50%;background:currentColor;display:inline-block"></span>
                    <div>{{ session($key) }}</div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
        @endforeach

        @if (isset($errors) && $errors->any())
            <div class="alert alert-danger alert-dismissible adm-errors" role="alert">
                <strong>এগুলো ঠিক করে আবার সংরক্ষণ করুন:</strong>
                <ul class="mb-0 mt-2 ps-3">
                    @foreach ($errors->getMessages() as $errField => $errMessages)
                        @foreach ($errMessages as $error)
                            {{-- a click takes you to the field (it may sit far down the form) --}}
                            <li><button type="button" class="adm-err-link" data-err-field="{{ $errField }}">{{ $error }}</button></li>
                        @endforeach
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <style>
                .adm-err-link { padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: left; text-decoration: underline; text-decoration-style: dotted; text-underline-offset: 3px; cursor: pointer; }
                .adm-err-link:hover { text-decoration-style: solid; }
                .adm-err-flash { animation: adm-err-flash 1.6s ease-out; }
                @keyframes adm-err-flash { 0%, 40% { box-shadow: 0 0 0 4px rgba(220, 38, 38, .35); } 100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0); } }
            </style>
            <script>
                document.addEventListener('click', function (e) {
                    var btn = e.target.closest('.adm-err-link');
                    if (!btn) return;
                    var key = btn.getAttribute('data-err-field') || '';
                    var parts = key.split('.');
                    var bracket = parts[0] + parts.slice(1).map(function (p) { return '[' + p + ']'; }).join('');
                    var esc = window.CSS && CSS.escape ? CSS.escape : function (s) { return s; };
                    var el = document.querySelector('[name="' + esc(key) + '"]')
                        || document.querySelector('[name="' + esc(bracket) + '"]')
                        || document.querySelectorAll('[name="' + esc(parts[0]) + '[]"]')[parseInt(parts[1] || '0', 10)]
                        || document.querySelector('[name="' + esc(parts[0]) + '[]"]')
                        || document.getElementById('f-' + parts[0]);
                    if (!el) return;
                    var target = el.type === 'hidden' || el.offsetParent === null ? (el.closest('.a4-doc-sheet, .card, .mb-3') || el) : el;
                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    target.classList.remove('adm-err-flash');
                    void target.offsetWidth;
                    target.classList.add('adm-err-flash');
                    if (target === el && typeof el.focus === 'function') setTimeout(function () { el.focus({ preventScroll: true }); }, 350);
                });
            </script>
        @endif

        @yield('content')
    </div>
</div>

<script src="{{ asset('vendor/bootstrap-5.3.0/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/modal-guard.js') }}?v={{ @filemtime(public_path('js/modal-guard.js')) ?: 1 }}"></script>
<script src="{{ asset('vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('js/admin-shell.js') }}?v={{ @filemtime(public_path('js/admin-shell.js')) ?: 1 }}"></script>

{{-- Dynamic Admin Theme Customizer Drawer Partial --}}
@include('admin.partials.theme-customizer')

{{-- Modular Standalone Theme Controller JS --}}
<script src="{{ asset('js/admin-theme.js') }}?v={{ @filemtime(public_path('js/admin-theme.js')) ?: 1 }}"></script>

<script src="{{ asset('js/admin-ux.js') }}?v={{ @filemtime(public_path('js/admin-ux.js')) ?: 1 }}" defer></script>

{{-- Live new-order alert (sound + desktop notification + bell count) for staff who can see orders --}}
@php $orderAlertUser = auth()->user(); @endphp
@if ($orderAlertUser && \Illuminate\Support\Facades\Route::has('admin.ecommerce-orders.pulse')
    && $orderAlertUser->role !== \App\Models\User::ROLE_SELLER
    && ($orderAlertUser->isAdmin() || (method_exists($orderAlertUser, 'hasPermission') && $orderAlertUser->hasPermission('orders.view'))))
    <div id="orderAlertCfg" hidden
         data-pulse="{{ route('admin.ecommerce-orders.pulse') }}"
         data-list="{{ route('admin.ecommerce-orders', ['status' => 'pending']) }}"></div>
    <script src="{{ asset('js/admin-order-alerts.js') }}?v={{ @filemtime(public_path('js/admin-order-alerts.js')) ?: 1 }}" defer></script>
@endif

{{-- Weekly reminder to keep a backup copy off the server (admins only) --}}
@include('admin.partials.backup-reminder')

<script src="{{ asset('js/responsive.js') }}?v={{ @filemtime(public_path('js/responsive.js')) }}" defer></script>
@stack('scripts')
    <script src="{{ asset('js/ui-brief.js') }}?v={{ @filemtime(public_path('js/ui-brief.js')) ?: 1 }}" defer></script>
</body>
</html>
