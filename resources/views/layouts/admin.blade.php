@php
    $siteTheme = \App\Support\SiteSetting::themeSettings();
    $userPrefs = auth()->user()->reg_data['preferences'] ?? [];
    $adminThemeMode = $userPrefs['theme'] ?? $siteTheme['default_mode'] ?? 'light';
    $adminPrimary = $userPrefs['primary_color'] ?? $siteTheme['primary_color'] ?? '#0066cc';
    $adminSecondary = $userPrefs['secondary_color'] ?? $siteTheme['secondary_color'] ?? '#0099ff';
    $adminSidebar = $userPrefs['sidebar_theme'] ?? $siteTheme['sidebar_theme'] ?? 'theme-deep-navy';
    $adminFont = $userPrefs['font_family'] ?? $siteTheme['font_family'] ?? 'Kalpurush';
@endphp
<!DOCTYPE html>
<html lang="en" 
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

    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preload" as="script" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js" crossorigin>
    <link rel="preload" as="style" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) ?: 1 }}">
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&family=Inter:wght@400;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&family=Inter:wght@400;600;700&display=swap" rel="stylesheet"></noscript>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">

    {{-- Admin stylesheet lives in /public so deploys need no vite build step --}}
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) ?: 1 }}">

    <link rel="stylesheet" href="{{ asset('css/admin-ux.css') }}?v={{ @filemtime(public_path('css/admin-ux.css')) ?: 1 }}">

    {{-- Dynamic Server-Side Injected Theme CSS Variables & Universal Kalpurush Font-Face --}}
    <style id="admDynamicThemeStyles">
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

    {{-- Immediate Pre-render Theme Application to prevent FOUC / Flicker --}}
    <script>
        (function() {
            var localMode = localStorage.getItem('adm-theme-mode') || '{{ $adminThemeMode }}';
            var isDark = localMode === 'dark' || (localMode === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (isDark || localStorage.getItem('adm-dark-mode') === '1') {
                document.documentElement.classList.add('dark-mode');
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
    {{-- admin-wide finishing layer: gradient buttons, dark mode for inline white boxes --}}
    <link rel="stylesheet" href="{{ asset('css/admin-modern.css') }}?v={{ @filemtime(public_path('css/admin-modern.css')) ?: 1 }}">
    {{-- site-wide 3D finishing layer: raised buttons, cards, tables, forms; calm gradients --}}
    <link rel="stylesheet" href="{{ asset('css/ui-3d.css') }}?v={{ @filemtime(public_path('css/ui-3d.css')) ?: 1 }}">
    {{-- admin-3d-pro: 3D menus, submenus, keycap buttons & kinetic graphics across all admin pages --}}
    <link rel="stylesheet" href="{{ asset('css/admin-3d-pro.css') }}?v={{ @filemtime(public_path('css/admin-3d-pro.css')) ?: 1 }}">
</head>
<body class="adm-body-3d {{ $adminThemeMode === 'dark' ? 'dark-mode' : '' }} sidebar-{{ str_replace('theme-', '', $adminSidebar) }} font-{{ strtolower(str_replace(' ', '-', $adminFont)) }}">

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
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0 small">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}" class="text-decoration-none text-primary">ড্যাশবোর্ড</a></li>
                        @yield('breadcrumb')
                    </ol>
                </nav>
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
                <strong>Please fix the following errors:</strong>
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

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="{{ asset('js/modal-guard.js') }}?v={{ @filemtime(public_path('js/modal-guard.js')) ?: 1 }}"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
<script>
    // Global SweetAlert2 World-Class Confirmation Helper
    window.SwalConfirm = function(options) {
        if (typeof options === 'string') {
            options = { text: options };
        }
        var isDark = document.body.classList.contains('dark-mode');
        var isDanger = options.icon === 'error' || options.icon === 'danger' || options.isDanger || (options.confirmButtonColor && (options.confirmButtonColor.includes('#dc') || options.confirmButtonColor.includes('#ef'))) || false;
        
        return Swal.fire({
            title: options.title || 'আপনি কি নিশ্চিত?',
            text: options.text || '',
            html: options.html || undefined,
            icon: (options.icon === 'danger' ? 'error' : options.icon) || 'warning',
            showCancelButton: true,
            confirmButtonText: options.confirmButtonText || '<i class="fas fa-check-circle me-1.5"></i> হ্যাঁ, নিশ্চিত করুন',
            cancelButtonText: options.cancelButtonText || '<i class="fas fa-times me-1.5"></i> বাতিল',
            reverseButtons: true,
            focusCancel: options.focusCancel !== undefined ? options.focusCancel : true,
            background: isDark ? '#0f172a' : '#ffffff',
            color: isDark ? '#f8fafc' : '#0f172a',
            backdrop: 'rgba(15, 23, 42, 0.65)',
            customClass: {
                popup: 'swal2-modern-popup rounded-4 shadow-2xl border p-4',
                title: 'fw-bold fs-5 mb-2',
                htmlContainer: 'text-muted small mb-4 lh-base',
                confirmButton: 'btn ' + (isDanger ? 'btn-danger' : 'btn-primary') + ' rounded-pill px-4 py-2 fw-bold mx-1.5 shadow-sm d-inline-flex align-items-center gap-1',
                cancelButton: 'btn btn-outline-secondary rounded-pill px-4 py-2 fw-semibold mx-1.5 shadow-2xs d-inline-flex align-items-center gap-1'
            },
            buttonsStyling: false
        });
    };

    // Global SweetAlert2 Toast Helper
    window.SwalToast = function(type, message) {
        var isDark = document.body.classList.contains('dark-mode');
        var Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3500,
            timerProgressBar: true,
            background: isDark ? '#1e293b' : '#ffffff',
            color: isDark ? '#f8fafc' : '#1e293b',
            didOpen: function(toast) {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
        });
        Toast.fire({
            icon: type || 'success',
            title: message
        });
    };

    // Non-blocking replacement for alert(): a toast whose colour follows the message.
    // Pages call it as (window.adminNotice || alert)(msg) so print pages without this layout still work.
    window.adminNotice = function (message) {
        var text = String(message == null ? '' : message);
        if (!window.Swal || !window.SwalToast) { return window.alert(text); }
        var type = /সফল|হয়েছে|কপি|সেভ|success|saved|copied|done/i.test(text) ? 'success'
                 : /ত্রুটি|ব্যর্থ|ভুল|পারেনি|error|failed|invalid/i.test(text) ? 'error' : 'warning';
        window.SwalToast(type, text);
    };

    // Automatic SweetAlert2 Form & Button Confirmation Interceptor
    document.addEventListener('submit', function(e) {
        var form = e.target;
        if (!form) return;

        // 1. If form has data-confirm attribute
        if (form.dataset && form.dataset.confirm && !form.dataset.confirmed) {
            e.preventDefault();
            e.stopImmediatePropagation();
            SwalConfirm({
                title: form.dataset.confirmTitle || 'নিশ্চিতকরণ প্রয়োজন',
                text: form.dataset.confirm,
                icon: form.dataset.confirmIcon || 'warning',
                confirmButtonText: form.dataset.confirmBtn || '<i class="fas fa-check-circle me-1"></i> হ্যাঁ, নিশ্চিত করুন',
                cancelButtonText: form.dataset.cancelBtn || '<i class="fas fa-times me-1"></i> বাতিল'
            }).then(function(result) {
                if (result.isConfirmed) {
                    form.dataset.confirmed = 'true';
                    var submitter = e.submitter || null;
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit(submitter);
                    } else {
                        form.submit();
                    }
                    setTimeout(function() { delete form.dataset.confirmed; }, 500);
                }
            });
            return;
        }

        // 2. Intercept legacy inline onsubmit="return confirm(...)"
        var onsubmitAttr = form.getAttribute('onsubmit');
        if (onsubmitAttr && onsubmitAttr.includes('confirm(') && !form.dataset.confirmed) {
            e.preventDefault();
            e.stopImmediatePropagation();
            
            // Extract the confirm message from inside confirm('...') or confirm("...")
            var match = onsubmitAttr.match(/confirm\(\s*['"`](.*?)['"`]\s*\)/);
            var confirmMsg = match ? match[1].replace(/\\'/g, "'").replace(/\\"/g, '"') : 'আপনি কি নিশ্চিত?';
            
            SwalConfirm({
                title: form.dataset.confirmTitle || 'নিশ্চিতকরণ প্রয়োজন',
                text: confirmMsg,
                icon: form.dataset.confirmIcon || 'warning',
                confirmButtonText: form.dataset.confirmBtn || '<i class="fas fa-check-circle me-1"></i> হ্যাঁ, নিশ্চিত করুন',
                cancelButtonText: '<i class="fas fa-times me-1"></i> বাতিল'
            }).then(function(result) {
                if (result.isConfirmed) {
                    form.dataset.confirmed = 'true';
                    var submitter = e.submitter || null;
                    var origConfirm = window.confirm;
                    window.confirm = function() { return true; };
                    try {
                        if (typeof form.requestSubmit === 'function') {
                            form.requestSubmit(submitter);
                        } else {
                            form.submit();
                        }
                    } finally {
                        window.confirm = origConfirm;
                        setTimeout(function() { delete form.dataset.confirmed; }, 500);
                    }
                }
            });
        }
    }, true);

    // Intercept legacy inline onclick="return confirm(...)" on buttons/links
    document.addEventListener('click', function(e) {
        var trigger = e.target.closest('[onclick*="confirm("], [data-confirm]');
        if (!trigger || trigger.dataset.confirmed) return;

        var onclickAttr = trigger.getAttribute('onclick');
        var confirmMsg = trigger.dataset.confirm;

        if (!confirmMsg && onclickAttr && onclickAttr.includes('confirm(')) {
            var match = onclickAttr.match(/confirm\(\s*['"`](.*?)['"`]\s*\)/);
            confirmMsg = match ? match[1].replace(/\\'/g, "'").replace(/\\"/g, '"') : 'আপনি কি নিশ্চিত?';
        }

        if (confirmMsg) {
            e.preventDefault();
            e.stopImmediatePropagation();

            var form = trigger.closest('form');
            var isLink = trigger.tagName.toLowerCase() === 'a';

            SwalConfirm({
                title: trigger.dataset.confirmTitle || 'নিশ্চিতকরণ প্রয়োজন',
                text: confirmMsg,
                icon: trigger.dataset.confirmIcon || 'warning',
                confirmButtonText: trigger.dataset.confirmBtn || '<i class="fas fa-check-circle me-1"></i> হ্যাঁ, নিশ্চিত করুন',
                cancelButtonText: '<i class="fas fa-times me-1"></i> বাতিল'
            }).then(function(result) {
                if (result.isConfirmed) {
                    trigger.dataset.confirmed = 'true';
                    if (form && (trigger.type === 'submit' || (trigger.tagName.toLowerCase() === 'button' && !trigger.getAttribute('type')))) {
                        form.dataset.confirmed = 'true';
                        var origConfirm = window.confirm;
                        window.confirm = function() { return true; };
                        try {
                            if (typeof form.requestSubmit === 'function') {
                                form.requestSubmit(trigger);
                            } else {
                                if (trigger.name) {
                                    var hiddenInput = document.createElement('input');
                                    hiddenInput.type = 'hidden';
                                    hiddenInput.name = trigger.name;
                                    hiddenInput.value = trigger.value || '';
                                    form.appendChild(hiddenInput);
                                }
                                form.submit();
                            }
                        } finally {
                            window.confirm = origConfirm;
                            setTimeout(function() {
                                delete trigger.dataset.confirmed;
                                delete form.dataset.confirmed;
                            }, 500);
                        }
                    } else if (isLink && trigger.href && (!onclickAttr || !onclickAttr.replace(/return\s+confirm\([^)]*\)\s*;?/g, '').trim())) {
                        window.location.href = trigger.href;
                    } else {
                        var origConfirmBtn = window.confirm;
                        window.confirm = function() { return true; };
                        try {
                            trigger.click();
                        } finally {
                            window.confirm = origConfirmBtn;
                            setTimeout(function() { delete trigger.dataset.confirmed; }, 500);
                        }
                    }
                }
            });
        }
    }, true);

    // World-Class Sidebar, Touch Gestures & Dark Mode Controller
    (function () {
        var body = document.body;
        var MINI_KEY = 'adm-side-mini';
        var DARK_KEY = 'adm-dark-mode';

        if (localStorage.getItem(MINI_KEY) === '1') body.classList.add('side-mini');
        if (localStorage.getItem(DARK_KEY) === '1') body.classList.add('dark-mode');

        var dynBrand = localStorage.getItem('adm-dynamic-brand');
        var dynBrand2 = localStorage.getItem('adm-dynamic-brand2');
        if (dynBrand) document.documentElement.style.setProperty('--brand', dynBrand);
        if (dynBrand2) document.documentElement.style.setProperty('--brand-2', dynBrand2);

        function isMobile() {
            return window.matchMedia('(max-width: 991.98px)').matches;
        }

        function closeMobileSidebar() {
            if (body.classList.contains('side-open')) {
                body.classList.remove('side-open');
            }
        }

        function openMobileSidebar() {
            if (!body.classList.contains('side-open')) {
                body.classList.add('side-open');
                window.dispatchEvent(new Event('side-open'));
            }
        }

        function toggleSidebar() {
            if (isMobile()) {
                body.classList.toggle('side-open');
                if (body.classList.contains('side-open')) {
                    window.dispatchEvent(new Event('side-open'));
                }
            } else {
                body.classList.toggle('side-mini');
                localStorage.setItem(MINI_KEY, body.classList.contains('side-mini') ? '1' : '0');
            }
            setTimeout(function() {
                window.dispatchEvent(new Event('resize'));
            }, 300);
        }

        // Delegated Click & Tap Handlers for Sidebar (Mobile & Desktop)
        document.addEventListener('click', function (e) {
            var toggleBtn = e.target.closest('[data-side-toggle]');
            if (toggleBtn) {
                e.preventDefault();
                toggleSidebar();
                return;
            }

            var closeBtn = e.target.closest('[data-side-close]');
            if (closeBtn) {
                e.preventDefault();
                closeMobileSidebar();
                return;
            }

            // Auto-close mobile drawer when any link in sidebar is tapped
            if (isMobile() && body.classList.contains('side-open')) {
                var navLink = e.target.closest('.adm-nav__link, .adm-side__fav-chip');
                if (navLink && !navLink.getAttribute('target')) {
                    closeMobileSidebar();
                    return;
                }

                // If tapped outside sidebar while open
                var isInsideSidebar = e.target.closest('.adm-side');
                if (!isInsideSidebar) {
                    closeMobileSidebar();
                }
            }
        });

        // Escape key closes mobile sidebar
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeMobileSidebar();
            }
        });

        // ── Mobile Touch Gestures (Swipe to Open / Swipe to Close) ──
        var touchStartX = 0;
        var touchStartY = 0;
        var touchEndX = 0;
        var touchEndY = 0;
        var isEdgeSwipe = false;

        document.addEventListener('touchstart', function(e) {
            if (!isMobile()) return;
            var touch = e.touches[0];
            touchStartX = touch.clientX;
            touchStartY = touch.clientY;
            touchEndX = touch.clientX;
            touchEndY = touch.clientY;
            // Detect if swipe starts from the left edge (within 35px)
            isEdgeSwipe = (touchStartX <= 35 && !body.classList.contains('side-open'));
        }, { passive: true });

        document.addEventListener('touchmove', function(e) {
            if (!isMobile()) return;
            var touch = e.touches[0];
            touchEndX = touch.clientX;
            touchEndY = touch.clientY;
        }, { passive: true });

        document.addEventListener('touchend', function(e) {
            if (!isMobile()) return;
            var deltaX = touchEndX - touchStartX;
            var deltaY = touchEndY - touchStartY;

            // Ensure horizontal swipe is dominant (not vertical scrolling)
            if (Math.abs(deltaX) > Math.abs(deltaY) * 1.5) {
                // Swipe Right from edge -> Open Sidebar
                if (isEdgeSwipe && deltaX > 50) {
                    openMobileSidebar();
                }
                // Swipe Left anywhere when open -> Close Sidebar
                else if (body.classList.contains('side-open') && deltaX < -50) {
                    closeMobileSidebar();
                }
            }
            isEdgeSwipe = false;
        }, { passive: true });

        // Clean up classes on desktop/mobile viewport resizing
        window.addEventListener('resize', function() {
            if (!isMobile() && body.classList.contains('side-open')) {
                body.classList.remove('side-open');
            }
        });

        // Theme toggle
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                body.classList.toggle('dark-mode');
                var isDark = body.classList.contains('dark-mode');
                localStorage.setItem(DARK_KEY, isDark ? '1' : '0');
            });
        });

        // Smart Backspace / Alt+ArrowLeft Navigation for Admin Dashboards
        document.addEventListener('keydown', function(e) {
            var activeEl = document.activeElement;
            if (!activeEl) return;
            var tag = activeEl.tagName ? activeEl.tagName.toLowerCase() : '';
            var isInput = tag === 'input' || tag === 'textarea' || tag === 'select' || 
                          activeEl.isContentEditable || 
                          activeEl.classList.contains('ql-editor') || 
                          activeEl.classList.contains('ck-editor__editable') || 
                          activeEl.getAttribute('contenteditable') === 'true' ||
                          activeEl.closest('.ql-editor, .ck-editor, .note-editor, [contenteditable="true"]');
            
            // If user is not typing in a form field or editor
            if (!isInput) {
                // Only navigate back on explicit Alt + ArrowLeft (never hijack standalone Backspace)
                if (e.altKey && e.key === 'ArrowLeft') {
                    if (window.history.length > 1 && document.referrer && document.referrer.indexOf(window.location.host) !== -1) {
                        e.preventDefault();
                        window.history.back();
                    } else if (window.location.pathname !== '/admin' && window.location.pathname !== '/admin/dashboard') {
                        e.preventDefault();
                        window.location.href = "{{ route('admin.dashboard') }}";
                    }
                }
            }
        });
    })();
</script>

{{-- Dynamic Admin Theme Customizer Drawer Partial --}}
@include('admin.partials.theme-customizer')

{{-- Modular Standalone Theme Controller JS --}}
<script src="{{ asset('js/admin-theme.js') }}?v={{ @filemtime(public_path('js/admin-theme.js')) ?: 1 }}"></script>

<script src="{{ asset('js/admin-ux.js') }}?v={{ @filemtime(public_path('js/admin-ux.js')) ?: 1 }}" defer></script>

{{-- Live new-order alert (sound + desktop notification + bell count) for staff who can see orders --}}
@php $orderAlertUser = auth()->user(); @endphp
@if ($orderAlertUser && \Illuminate\Support\Facades\Route::has('admin.ecommerce-orders.pulse')
    && ($orderAlertUser->isAdmin() || (method_exists($orderAlertUser, 'hasPermission') && $orderAlertUser->hasPermission('orders.view'))))
    <div id="orderAlertCfg" hidden
         data-pulse="{{ route('admin.ecommerce-orders.pulse') }}"
         data-list="{{ route('admin.ecommerce-orders', ['status' => 'pending']) }}"></div>
    <script src="{{ asset('js/admin-order-alerts.js') }}?v={{ @filemtime(public_path('js/admin-order-alerts.js')) ?: 1 }}" defer></script>
@endif

<script src="{{ asset('js/responsive.js') }}?v={{ @filemtime(public_path('js/responsive.js')) }}" defer></script>
@stack('scripts')
    <script src="{{ asset('js/ui-brief.js') }}?v={{ @filemtime(public_path('js/ui-brief.js')) ?: 1 }}" defer></script>
<script src="{{ asset('js/admin-3d-pro.js') }}?v={{ @filemtime(public_path('js/admin-3d-pro.js')) ?: 1 }}" defer></script>
</body>
</html>
