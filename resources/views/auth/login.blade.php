<!DOCTYPE html>
<html lang="en" class="notranslate" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ request()->routeIs('register*') ? 'Create Account' : 'Sign In' }} — {{ \App\Support\SiteSetting::siteName() ?? 'Idea' }}</title>
    <meta name="description" content="আইডিয়া প্রকাশন অ্যাকাউন্টে লগইন করুন বা নতুন অ্যাকাউন্ট খুলুন — অর্ডার, ই-বুক লাইব্রেরি ও লয়্যালটি পয়েন্ট এক জায়গায়।">
    <meta name="robots" content="noindex, follow">
    <link rel="canonical" href="{{ url()->current() }}">

    {{-- Favicon --}}
    @php $siteFaviconUrl = \App\Support\SiteSetting::faviconUrl(); @endphp
    @if ($siteFaviconUrl)
        <link rel="icon" href="{{ $siteFaviconUrl }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome 6 Pro / Free -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    {{-- Google reCAPTCHA is loaded only when the form asks for it (after repeated wrong passwords): renderGoogleRecaptcha() --}}
    <link rel="preconnect" href="https://www.google.com">



    <style>
        /* ══════════════════════════════════════════════════════════════════
           PREMIUM SKY-BLUE INTERNATIONAL AUTHENTICATION ARCHITECTURE
           ══════════════════════════════════════════════════════════════════ */
        @font-face {
            font-family: 'Kalpurush';
            src: url('{{ asset("fonts/kalpurush/kalpurush.woff2") }}') format('woff2'),
                 url('{{ asset("fonts/kalpurush/kalpurush.ttf") }}') format('truetype');
            font-weight: normal;
            font-style: normal;
            font-display: swap;
        }

        .font-kalpurush {
            font-family: 'Kalpurush', 'SolaimanLipi', 'Hind Siliguri', sans-serif !important;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Kalpurush', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        html, body {
            min-height: 100%;
            background-color: #ffffff;
            color: #0f1111;
            display: flex;
            flex-direction: column;
            align-items: center;
            -webkit-font-smoothing: antialiased;
        }

        .auth-container {
            width: 100%;
            max-width: 380px;
            margin: 0 auto;
            padding: 16px 16px 36px 16px;
            display: flex;
            flex-direction: column;
            align-items: center;
            transition: max-width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .auth-container.register-mode {
            max-width: 460px;
        }

        @media (max-width: 576px) {
            .auth-container.register-mode {
                max-width: 100%;
                padding-left: 12px;
                padding-right: 12px;
            }
        }

        /* 1. Header Logo */
        .auth-header {
            margin-top: 12px;
            margin-bottom: 18px;
            text-align: center;
        }

        .brand-link {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            text-decoration: none;
            color: #0f1111;
        }

        .brand-logo-img {
            max-height: 48px;
            width: auto;
            object-fit: contain;
            display: block;
        }

        .brand-title-text {
            font-size: 15px;
            font-weight: 700;
            letter-spacing: 0.5px;
            color: #0f172a;
            text-transform: uppercase;
            line-height: 1.2;
            display: block;
            text-align: center;
        }

        /* 2. Main Box Card */
        .auth-box {
            width: 100%;
            background: #ffffff;
            border: 1px solid #d5d9d9;
            border-radius: 12px;
            padding: 26px 28px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
            margin-bottom: 18px;
            position: relative;
        }

        .auth-heading {
            font-size: 28px;
            font-weight: 600;
            line-height: 1.2;
            color: #0f1111;
            margin-bottom: 18px;
            letter-spacing: -0.3px;
        }

        /* Form Controls */
        .form-group-item {
            margin-bottom: 16px;
        }

        .form-label-custom {
            display: block;
            font-size: 14.5px;
            font-weight: 600;
            color: #0f1111;
            margin-bottom: 6px;
            line-height: 1.35;
        }

        .input-text-custom {
            width: 100%;
            height: 44px;
            background-color: #ffffff;
            border: 1.5px solid #94a3b8;
            border-radius: 8px;
            box-shadow: 0 1px 2px rgba(15, 17, 17, 0.08) inset;
            font-size: 15px;
            padding: 8px 14px;
            color: #0f1111;
            outline: 0;
            transition: all 0.15s ease;
        }

        .input-text-custom:focus {
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.25), 0 1px 2px rgba(15, 17, 17, 0.08) inset;
        }

        .pwd-field-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }

        .pwd-field-wrap .input-text-custom {
            padding-right: 42px;
        }

        .pwd-eye-btn {
            position: absolute;
            right: 2px;
            top: 2px;
            bottom: 2px;
            width: 38px;
            background: transparent;
            border: none;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 15px;
        }

        .pwd-eye-btn:hover {
            color: #0f1111;
        }

        .custom-link {
            color: #0284c7;
            text-decoration: none;
            font-size: 13.5px;
            transition: color 0.15s;
        }

        .custom-link:hover {
            color: #0369a1;
            text-decoration: underline;
        }

        /* 3. Primary Button (Sky-Blue Action) */
        .btn-action-primary {
            width: 100%;
            height: 44px;
            background: linear-gradient(180deg, #0ea5e9 0%, #0284c7 100%);
            border: 1px solid #0369a1;
            border-radius: 8px;
            box-shadow: 0 2px 6px 0 rgba(2, 132, 199, 0.35);
            color: #ffffff;
            font-size: 15.5px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.15s ease;
            margin-top: 18px;
            text-decoration: none;
        }

        .btn-action-primary:hover:not(:disabled) {
            background: linear-gradient(180deg, #38bdf8 0%, #0284c7 100%);
            border-color: #0284c7;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px 0 rgba(2, 132, 199, 0.4);
        }

        .btn-action-primary:active:not(:disabled) {
            background: #0369a1;
            box-shadow: none;
            transform: translateY(0);
        }

        .btn-action-primary:disabled {
            opacity: 0.75;
            cursor: not-allowed;
        }

        /* Legal Notice */
        .legal-notice-text {
            font-size: 13px;
            color: #334155;
            line-height: 1.6;
            margin-top: 16px;
            margin-bottom: 14px;
        }

        /* Keep me signed in */
        .checkbox-row-custom {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            color: #0f1111;
            cursor: pointer;
            user-select: none;
            margin-top: 10px;
        }

        .checkbox-row-custom input {
            accent-color: #0284c7;
            width: 16px;
            height: 16px;
            cursor: pointer;
        }

        /* Need Help Expander */
        .help-expander-toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13.5px;
            color: #0284c7;
            cursor: pointer;
            text-decoration: none;
            margin-top: 16px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            width: 100%;
        }

        .help-expander-toggle:hover {
            color: #0369a1;
            text-decoration: underline;
        }

        .help-expander-panel {
            display: none;
            padding-top: 8px;
            font-size: 13.5px;
        }

        .help-expander-panel.show {
            display: block;
        }

        /* 4. Section Divider */
        .divider-wrapper {
            width: 100%;
            text-align: center;
            position: relative;
            margin: 16px 0 14px 0;
        }

        .divider-wrapper::before {
            content: "";
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background-color: #e7e7e7;
            z-index: 1;
        }

        .divider-label {
            position: relative;
            z-index: 2;
            background-color: #ffffff;
            padding: 0 10px;
            color: #767676;
            font-size: 12px;
            display: inline-block;
        }

        /* Secondary White Button */
        .btn-action-secondary {
            width: 100%;
            height: 33px;
            background: #ffffff;
            border: 1px solid #d5d9d9;
            border-radius: 8px;
            box-shadow: 0 2px 5px 0 rgba(213,217,217,.5);
            color: #0f1111;
            font-size: 13px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            margin-bottom: 8px;
            transition: all 0.15s ease;
            cursor: pointer;
        }

        .btn-action-secondary:hover {
            background: #f7fafa;
            border-color: #d5d9d9;
            color: #0f1111;
        }

        /* Highly Attractive & Prominent Featured Create Account Button */
        .btn-create-account-featured {
            width: 100%;
            min-height: 44px;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04), 0 1px 2px rgba(0, 0, 0, 0.02);
            color: #0f172a;
            font-size: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            position: relative;
            overflow: hidden;
            padding: 8px 16px;
        }

        .btn-create-account-featured::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(2, 132, 199, 0.09), transparent);
            transition: left 0.55s ease;
        }

        .btn-create-account-featured:hover {
            background: #ffffff;
            border-color: #0284c7;
            color: #0284c7;
            box-shadow: 0 6px 18px rgba(2, 132, 199, 0.18);
            transform: translateY(-1.5px);
        }

        .btn-create-account-featured:hover::before {
            left: 100%;
        }

        .btn-create-account-featured:active {
            transform: translateY(0);
            box-shadow: 0 2px 5px rgba(2, 132, 199, 0.12);
        }

        .btn-create-account-featured .btn-icon-wrap {
            width: 28px;
            height: 28px;
            border-radius: 7px;
            background: rgba(2, 132, 199, 0.1);
            color: #0284c7;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            transition: all 0.2s ease;
            flex-shrink: 0;
        }

        .btn-create-account-featured:hover .btn-icon-wrap {
            background: #0284c7;
            color: #ffffff;
            transform: scale(1.05);
        }

        .btn-create-account-featured .btn-arrow-icon {
            font-size: 12px;
            color: #94a3b8;
            margin-left: auto;
            transition: transform 0.2s ease, color 0.2s ease;
        }

        .btn-create-account-featured:hover .btn-arrow-icon {
            color: #0284c7;
            transform: translateX(3px);
        }

        .create-account-roles-hint {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            font-size: 11.5px;
            color: #64748b;
            font-weight: 500;
            margin-top: 8px;
            text-align: center;
        }

        /* Alert Box */
        .alert-custom-box {
            border: 1px solid #c40000;
            background: #ffffff;
            border-radius: 8px;
            padding: 12px 14px;
            margin-bottom: 14px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            box-shadow: 0 0 0 4px rgba(221, 0, 0, 0.05);
            font-size: 12.5px;
            color: #0f1111;
            line-height: 1.4;
        }

        .alert-custom-box.d-none {
            display: none !important;
        }

        .alert-custom-box.alert-success-theme {
            border-color: #007600;
            box-shadow: 0 0 0 4px rgba(0, 118, 0, 0.05);
        }

        /* Dynamic Step Panels (Hidden/Shown via JS) */
        .auth-flow-panel {
            display: none;
            animation: fadeInAuth 0.25s ease;
        }

        .auth-flow-panel.active {
            display: block;
        }

        @keyframes fadeInAuth {
            from { opacity: 0; transform: translateY(4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Modern Server-Side Image CAPTCHA Widget */
        .captcha-card-box {
            background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.03);
            transition: all 0.25s ease;
        }
        .captcha-card-box:hover {
            border-color: #cbd5e1;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .captcha-img-wrapper {
            position: relative;
            background: #ffffff;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            padding: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 88px;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.04);
            user-select: none;
            -webkit-user-select: none;
            overflow: hidden;
            transition: all 0.2s ease;
        }
        .captcha-img-wrapper:hover {
            border-color: #0284c7;
            background: #fafafa;
        }
        .captcha-img-element {
            max-width: 100%;
            height: auto;
            display: block;
            border-radius: 6px;
            pointer-events: none;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }
        .captcha-refresh-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 600;
            color: #0284c7;
            background: #ffffff;
            border: 1px solid #bae6fd;
            border-radius: 6px;
            padding: 5px 11px;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px rgba(2,132,199,0.08);
            text-decoration: none;
        }
        .captcha-refresh-btn:hover {
            color: #0369a1;
            background: #f0f9ff;
            border-color: #38bdf8;
            transform: translateY(-1px);
        }
        .captcha-refresh-btn.spinning i {
            animation: spinCaptchaRefresh 0.6s linear infinite;
        }
        @keyframes spinCaptchaRefresh {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .captcha-case-hint {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 6px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* 6-Digit OTP Box */
        .otp-inputs-wrapper {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin: 14px 0;
        }

        .otp-digit-field {
            width: 44px;
            height: 48px;
            text-align: center;
            font-size: 20px;
            font-weight: 700;
            border: 1.5px solid #888c8c;
            border-radius: 6px;
            outline: none;
            transition: all 0.15s ease;
        }

        .otp-digit-field:focus {
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.35);
        }

        /* Phone field: country code + number in one control */
        .phone-field {
            display: flex;
            align-items: stretch;
            height: 46px;
            background: #fff;
            border: 1.5px solid #94a3b8;
            border-radius: 10px;
            overflow: hidden;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .phone-field:focus-within { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(14, 165, 233, .22); }
        .phone-field.is-valid { border-color: #16a34a; }
        .phone-field.is-invalid { border-color: #dc2626; box-shadow: 0 0 0 3px rgba(220, 38, 38, .12); }
        .phone-field select {
            appearance: none;
            -webkit-appearance: none;
            min-width: 98px;
            border: 0;
            border-right: 1px solid #e2e8f0;
            padding: 0 26px 0 12px;
            font-size: 14px;
            font-weight: 600;
            color: #0f1111;
            cursor: pointer;
            outline: 0;
            background: #f8fafc url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 10 6'%3E%3Cpath d='M1 1l4 4 4-4' fill='none' stroke='%2364748b' stroke-width='1.5'/%3E%3C/svg%3E") no-repeat right 10px center / 10px;
        }
        .phone-field select:focus-visible { background-color: #e0f2fe; }
        .phone-field input {
            flex: 1;
            min-width: 0;
            border: 0;
            outline: 0;
            padding: 0 12px;
            font-size: 15.5px;
            letter-spacing: .4px;
            font-variant-numeric: tabular-nums;
            color: #0f1111;
            background: transparent;
        }
        .phone-field .phone-state {
            display: flex;
            align-items: center;
            padding: 0 12px;
            color: #16a34a;
            opacity: 0;
            transform: scale(.6);
            transition: opacity .15s ease, transform .15s ease;
        }
        .phone-field.is-valid .phone-state { opacity: 1; transform: none; }
        .phone-hint { display: block; min-height: 17px; margin-top: 4px; font-size: 12px; color: #64748b; }
        .phone-hint.is-error { color: #dc2626; font-weight: 600; }
        @media (prefers-reduced-motion: reduce) { .phone-field, .phone-field .phone-state { transition: none; } }

        /* Role Selection Cards */
        .role-select-box {
            border: 1.5px solid #cbd5e1 !important;
            background: #ffffff;
            cursor: pointer;
            transition: all 0.18s ease-in-out;
            user-select: none;
        }
        .role-select-box:hover {
            border-color: #0284c7 !important;
            background: #f8fafc;
            transform: translateY(-1px);
        }
        .role-select-box.active-role-buyer {
            border-color: #f59e0b !important;
            background: rgba(245, 158, 11, 0.08) !important;
            box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.25);
        }
        .role-select-box.active-role-author {
            border-color: #10b981 !important;
            background: rgba(16, 185, 129, 0.08) !important;
            box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.25);
        }
        .role-select-box.active-role-publisher {
            border-color: #ef4444 !important;
            background: rgba(239, 68, 68, 0.08) !important;
            box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.25);
        }
        .role-select-box.active-role-seller {
            border-color: #0284c7 !important;
            background: rgba(2, 132, 199, 0.08) !important;
            box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.25);
        }

        /* 5. Footer */
        .auth-footer-wrap {
            width: 100%;
            margin-top: 28px;
            padding-top: 20px;
            background: linear-gradient(to bottom, rgba(0,0,0,.14), rgba(0,0,0,.03) 1px, transparent 1px);
            text-align: center;
        }

        .auth-footer-links {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 24px;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }

        .auth-footer-link {
            font-size: 11px;
            color: #0066c0;
            text-decoration: none;
        }

        .auth-footer-link:hover {
            color: #c45500;
            text-decoration: underline;
        }

        /* Interactive Password Strength Meter */
        .pwd-strength-wrap {
            margin-top: 6px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 10px;
        }
        .pwd-strength-bar-bg {
            height: 5px;
            background: #e2e8f0;
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 6px;
        }
        .pwd-strength-bar-fill {
            height: 100%;
            width: 0%;
            border-radius: 3px;
            transition: width 0.3s ease, background-color 0.3s ease;
        }
        .pwd-hint-text {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 5px;
            line-height: 1.4;
            transition: color 0.2s ease;
        }
        .pwd-hint-text.has-missing {
            color: #dc2626;
            font-weight: 500;
        }
        .pwd-hint-text.is-valid {
            color: #16a34a;
            font-weight: 600;
        }

        /* ── Multi-Step Registration Stepper ── */
        .reg-stepper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            margin-bottom: 20px;
            padding: 2px 6px;
        }
        .step-node {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            position: relative;
            z-index: 2;
        }
        .step-circle {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #f1f5f9;
            color: #64748b;
            font-size: 11.5px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s ease;
            border: 2px solid #ffffff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .step-text {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            white-space: nowrap;
        }
        .step-line {
            flex: 1;
            height: 3px;
            background: #e2e8f0;
            margin: 0 4px -14px 4px;
            transition: background-color 0.3s ease;
            z-index: 1;
        }
        @keyframes activeStepPulse {
            0% { box-shadow: 0 0 0 0 rgba(2, 132, 199, 0.5); }
            70% { box-shadow: 0 0 0 7px rgba(2, 132, 199, 0); }
            100% { box-shadow: 0 0 0 0 rgba(2, 132, 199, 0); }
        }
        .step-node.active .step-circle {
            background: #0284c7;
            color: #ffffff;
            animation: activeStepPulse 2.2s infinite;
        }
        .step-node.active .step-text {
            color: #0284c7;
            font-weight: 700;
        }
        .step-node.completed {
            cursor: pointer;
        }
        .step-node.completed .step-circle {
            background: #10b981;
            color: #ffffff;
            border-color: #10b981;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .step-node.completed:hover .step-circle {
            transform: scale(1.12);
            box-shadow: 0 2px 6px rgba(16, 185, 129, 0.35);
        }
        .step-node.completed .step-text {
            color: #10b981;
        }
        .step-line.completed {
            background: #10b981;
        }

        /* ── Role Banner & Partner KYC Components ── */
        .category-indicator-banner {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border: 1px solid #bae6fd;
            border-radius: 8px;
            padding: 10px 12px;
        }
        .badge-role-icon {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #0284c7;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
        }
        .partner-kyc-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px;
        }
        .genre-chips-container {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .genre-chip {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 16px;
            font-size: 11.5px;
            background: #ffffff;
            color: #334155;
            border: 1px solid #cbd5e1;
            cursor: pointer;
            user-select: none;
            transition: all 0.15s ease;
        }
        .genre-chip:hover {
            border-color: #0284c7;
            background: #f0f9ff;
            color: #0284c7;
        }
        .genre-chip.selected {
            background: #0284c7;
            color: #ffffff;
            border-color: #0369a1;
            box-shadow: 0 1px 2px rgba(2, 132, 199, 0.3);
        }

        /* ── Sign-up: two steps, mobile first ── */
        .reg-steps { display: flex; gap: 8px; list-style: none; padding: 0; margin: 0 0 18px; counter-reset: none; }
        .reg-step { flex: 1; display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 12px; background: #f1f5f9; color: #64748b; font-size: 13px; font-weight: 600; position: relative; overflow: hidden; }
        .reg-step::after { content: ''; position: absolute; left: 0; bottom: 0; height: 3px; width: 0; background: #0284c7; transition: width .3s ease; }
        .reg-step.active { background: #e0f2fe; color: #0369a1; }
        .reg-step.active::after { width: 100%; }
        .reg-step.completed { background: #dcfce7; color: #15803d; }
        .reg-step.completed::after { width: 100%; background: #16a34a; }
        .reg-step-dot { width: 24px; height: 24px; flex: none; border-radius: 50%; display: grid; place-items: center; background: #fff; font-size: 12px; font-weight: 700; box-shadow: 0 1px 2px rgba(15, 23, 42, .12); }
        .reg-step.active .reg-step-dot { background: #0284c7; color: #fff; }
        .reg-step.completed .reg-step-dot { background: #16a34a; color: #fff; }

        .reg-grid { display: grid; grid-template-columns: 1fr; column-gap: 14px; align-items: start; }
        .reg-grid .form-group-item { min-width: 0; }

        .pwd-strength-wrap { margin-top: 6px; background: none; border: 0; padding: 0; }
        .pwd-strength-wrap.is-empty { display: none; }
        .phone-hint:empty { min-height: 0; margin-top: 0; }
        .legal-notice-text .custom-link { min-height: 0; display: inline; }
        .pwd-strength-bar-bg { height: 4px; border-radius: 4px; background: #e2e8f0; overflow: hidden; }
        .pwd-strength-bar-fill { height: 100%; width: 0; transition: width .2s ease, background-color .2s ease; }
        .pwd-strength-row { display: flex; justify-content: space-between; gap: 8px; margin-top: 4px; font-size: 11.5px; line-height: 1.35; }
        .pwd-strength-label { font-weight: 700; white-space: nowrap; }
        .pwd-hint-text { color: #b45309; }
        .pwd-hint-text.is-valid { color: #15803d; }

        .captcha-inline { display: flex; gap: 8px; align-items: stretch; }
        .captcha-inline .captcha-img-wrapper { position: relative; flex: 0 0 160px; min-height: 50px; padding: 0; border: 1.5px solid #e2e8f0; border-radius: 12px; background: #f8fafc; display: grid; place-items: center; overflow: hidden; cursor: pointer; }
        .captcha-inline .captcha-img-element { width: 100%; height: 100%; object-fit: contain; }
        .captcha-inline .captcha-reload { position: absolute; inset: auto 6px 6px auto; font-size: 10.5px; font-weight: 700; color: #0369a1; background: rgba(255, 255, 255, .92); border-radius: 6px; padding: 1px 6px; opacity: .85; transition: opacity .2s ease; }
        .captcha-inline .captcha-img-wrapper:hover .captcha-reload { opacity: 1; }
        .captcha-inline .captcha-img-wrapper.spinning img { opacity: .4; transition: opacity .2s ease; }
        .captcha-inline .captcha-code { flex: 1; min-width: 0; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; letter-spacing: 4px; text-transform: uppercase; text-align: center; }


        /* clean dropdown */
        .select-modern { appearance: none; -webkit-appearance: none; cursor: pointer; font-weight: 600; padding-right: 40px;
            background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 8'%3E%3Cpath d='M1 1.5l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") no-repeat right 14px center / 12px; }
        .select-modern:hover { border-color: #64748b; }

        /* flat, smooth buttons */
        .btn-action-primary { background: #0284c7; border: 0; border-radius: 12px; box-shadow: 0 1px 2px rgba(2, 132, 199, .25); letter-spacing: .1px;
            transition: background-color .2s ease, box-shadow .2s ease, transform .12s ease; }
        .btn-action-primary:hover:not(:disabled) { background: #0369a1; transform: none; box-shadow: 0 6px 18px -6px rgba(2, 132, 199, .55); }
        .btn-action-primary:active:not(:disabled) { background: #075985; transform: scale(.985); box-shadow: none; }
        .btn-action-primary:focus-visible { outline: 0; box-shadow: 0 0 0 4px rgba(14, 165, 233, .3); }
        .btn-action-primary:disabled { opacity: .7; }
        .btn-action-primary .swap { animation: btnTextSwap .25s ease; display: inline-block; }
        @keyframes btnTextSwap { from { opacity: 0; transform: translateY(3px); } to { opacity: 1; transform: none; } }
        .btn-create-account-featured { justify-content: center; }

        /* inputs ease into focus */
        .input-text-custom, .phone-field, .otp-input { transition: border-color .2s ease, box-shadow .2s ease, background-color .2s ease; }

        /* steps slide: forward from the right, back from the left */
        .auth-box[data-dir="next"] .auth-flow-panel.active { animation: panelNext .32s cubic-bezier(.2, .8, .2, 1); }
        .auth-box[data-dir="back"] .auth-flow-panel.active { animation: panelBack .32s cubic-bezier(.2, .8, .2, 1); }
        @keyframes panelNext { from { opacity: 0; transform: translateX(18px); } to { opacity: 1; transform: none; } }
        @keyframes panelBack { from { opacity: 0; transform: translateX(-18px); } to { opacity: 1; transform: none; } }
        .reg-step, .reg-step-dot { transition: background-color .3s ease, color .3s ease; }
        .reg-switch { margin-top: 14px; padding-top: 12px; border-top: 1px solid #eef2f7; font-size: 13.5px; text-align: center; color: #475569; }
        .link-btn { border: 0; background: none; padding: 4px 2px; color: #0284c7; font-size: 13px; font-weight: 600; cursor: pointer; min-height: 32px; }
        .link-btn:hover { text-decoration: underline; }

        .otp-block { border: 1.5px solid #e2e8f0; border-radius: 14px; padding: 12px; margin-bottom: 12px; background: #fff; transition: border-color .15s, background .15s; }
        .otp-block:focus-within { border-color: #0284c7; }
        .otp-block.is-done { border-color: #86efac; background: #f0fdf4; }
        .otp-block-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; font-size: 13.5px; color: #334155; }
        .otp-block-head strong { word-break: break-all; }
        .otp-block-head small { display: block; font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .4px; }
        .otp-input { width: 100%; height: 56px; border: 1.5px solid #cbd5e1; border-radius: 12px; text-align: center; font-size: 26px; font-weight: 700; letter-spacing: .5em; padding-left: .5em; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #0f172a; background: #fff; outline: 0; }
        .otp-input:focus { border-color: #0284c7; box-shadow: 0 0 0 4px rgba(14, 165, 233, .15); }
        .otp-input.is-invalid { border-color: #dc2626; box-shadow: 0 0 0 4px rgba(220, 38, 38, .12); }
        .otp-input:disabled { background: #f0fdf4; border-color: #86efac; color: #15803d; }
        .otp-meta { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 32px; margin-top: 6px; font-size: 12.5px; }
        .otp-done { color: #15803d; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .otp-done::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: #16a34a; box-shadow: 0 0 0 3px rgba(22, 163, 74, .18); }

        @media (max-width: 380px) {
            .captcha-inline .captcha-img-wrapper { flex-basis: 120px; }
            .otp-input { font-size: 22px; letter-spacing: .35em; }
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/auth-login-polish.css') }}?v={{ @filemtime(public_path('css/auth-login-polish.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('css/ui-3d.css') }}?v={{ @filemtime(public_path('css/ui-3d.css')) ?: 1 }}">
</head>
<body>

<div class="auth-container {{ request('mode') === 'register' ? 'register-mode' : '' }}" id="authContainer">
    {{-- 1. Centered Header Logo --}}
    <div class="auth-header">
        <a href="{{ url('/') }}" class="brand-link" title="IDEA PROKASHON">
            <img src="{{ \App\Support\SiteSetting::logoUrl() ?: (\App\Support\SiteSetting::loginLogoUrl() ?: asset('images/logo.png')) }}" 
                 alt="IDEA PROKASHON" 
                 class="brand-logo-img" 
                 onerror="this.src='{{ asset('images/logo.png') }}';">
            <span class="brand-title-text">IDEA PROKASHON</span>
        </a>
    </div>

    {{-- 2. Main Box Card --}}
    <div class="auth-box">

        @php
            $isEmailVerActive = !empty($isEmailVerificationEnabled) || \App\Support\SiteSetting::isEmailVerificationEnabled();
            $isPhoneVerActive = !empty($isPhoneVerificationEnabled) || \App\Support\SiteSetting::isPhoneVerificationEnabled();
        @endphp
        {{-- Sign-up is two steps: account → verify. Everything else is filled later on My Account → KYC. --}}
        <ol class="reg-steps {{ request('mode') === 'register' ? '' : 'd-none' }}" id="regProgressStepper" aria-label="Sign-up steps">
            <li class="reg-step active" id="stepNode1"><span class="reg-step-dot">1</span><span class="reg-step-text">Account</span></li>
            <li class="reg-step" id="stepNode2"><span class="reg-step-dot">2</span><span class="reg-step-text">Verify</span></li>
        </ol>

        {{-- Flash / Error Alert --}}
        <div id="authAlertBox" class="alert-custom-box {{ (isset($errors) && $errors->any()) || session('error') ? '' : 'd-none' }}">
            <i class="fa-solid fa-triangle-exclamation" style="color: #c40000; font-size: 16px; margin-top: 1px;" id="alertIcon"></i>
            <div>
                <div class="fw-bold" style="color: #c40000; margin-bottom: 2px;" id="alertHeader">There was a problem</div>
                <div id="alertMessage">
                    @if(isset($errors) && $errors->any())
                        {{ $errors->first() }}
                    @elseif(session('error'))
                        {{ session('error') }}
                    @endif
                </div>
            </div>
        </div>

        @if(session('status'))
            <div class="alert-custom-box alert-success-theme">
                <i class="fa-solid fa-circle-check" style="color: #007600; font-size: 16px;"></i>
                <div>
                    <div>{{ session('status') }}</div>
                </div>
            </div>
        @endif

        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        {{-- PANEL 1: SIGN IN MODE (Standard Password & Mobile OTP / Set Password)  --}}
        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        <div class="auth-flow-panel {{ request('mode') === 'register' ? '' : 'active' }}" id="panelSignIn">
            <h1 class="auth-heading mb-2">Sign in</h1>

            {{-- Method Switcher Tabs --}}
            <div class="d-flex align-items-center mb-3 border-bottom" style="gap: 6px;">
                <button type="button" class="btn btn-sm login-method-tab active fw-bold flex-fill text-center" id="tabPasswordLogin" onclick="switchLoginMethod('password')" style="border:none; background:none; color:#0284c7; border-bottom: 2.5px solid #0284c7; border-radius:0; padding:9px 10px; font-size:14px; white-space:nowrap;">
                    <i class="fa-solid fa-key me-1"></i> Password
                </button>
                <button type="button" class="btn btn-sm login-method-tab text-muted fw-bold flex-fill text-center" id="tabOtpLogin" onclick="switchLoginMethod('otp')" style="border:none; background:none; border-bottom: 2.5px solid transparent; border-radius:0; padding:9px 10px; font-size:14px; white-space:nowrap;">
                    <i class="fa-solid fa-mobile-screen-button me-1"></i> OTP Login
                </button>
            </div>

            {{-- 1. Standard Password Sign In Form --}}
            <div id="subPanelPasswordLogin">
                <form method="POST" action="{{ route('login') }}" id="loginForm" autocomplete="on">
                    @csrf
                    <div style="display:none !important;" aria-hidden="true">
                        <input type="text" name="website_url_hp" tabindex="-1" autocomplete="off">
                        <input type="checkbox" name="b_check_field" tabindex="-1" autocomplete="off">
                    </div>
                    <input type="hidden" name="g-recaptcha-response" id="gRecaptchaResponseInput" value="">

                    <div class="form-group-item">
                        <label class="form-label-custom" for="loginEmailInput">Email or mobile phone number</label>
                        <input type="text" 
                               name="email" 
                               id="loginEmailInput" 
                               class="input-text-custom" 
                               value="{{ old('email') }}" 
                               required 
                               autofocus 
                               autocomplete="username"
                               autocorrect="off" 
                               autocapitalize="none"
                               placeholder="e.g. 01712345678 or name@example.com">
                    </div>

                    <div class="form-group-item">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
                            <label class="form-label-custom" for="loginPasswordInput" style="margin-bottom: 0;">Password</label>
                            <a href="{{ route('password.request') }}" class="custom-link" style="font-size: 13.5px;">Forgot your password?</a>
                        </div>
                        <div class="pwd-field-wrap">
                            <input type="password" 
                                   name="password" 
                                   id="loginPasswordInput" 
                                   class="input-text-custom" 
                                   required 
                                   autocomplete="current-password">
                            <button type="button" class="pwd-eye-btn" onclick="togglePasswordVisibility('loginPasswordInput', this)" title="Show password" aria-label="Toggle password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    {{-- Google reCAPTCHA v2 (Inline when required) --}}
                    <div id="captchaWrapper" class="{{ ($requiresCaptcha ?? false) ? '' : 'd-none' }}" style="margin-bottom: 14px;">
                        <div style="padding: 8px; border: 1px solid #d5d9d9; border-radius: 4px; text-align: center; background: #fcfcfc;">
                            <div id="googleRecaptchaInlineWidget" style="display: inline-block;"></div>
                            <div style="font-size: 11px; color: #555; margin-top: 4px;">Verification required</div>
                        </div>
                    </div>

                    <button type="submit" class="btn-action-primary" id="loginSubmitBtn">
                        <span>Sign in</span>
                    </button>

                    <div class="legal-notice-text">
                        By continuing, you agree to Idea's <a href="{{ route('terms') }}" class="custom-link">Conditions of Use</a> and <a href="{{ route('privacy') }}" class="custom-link">Privacy Notice</a>.
                    </div>

                    <label class="checkbox-row-custom" for="remember">
                        <input type="checkbox" name="remember" id="remember" value="1" @checked(old('remember'))>
                        <span>Keep me signed in</span>
                    </label>

                    <a href="javascript:void(0)" class="help-expander-toggle" onclick="toggleHelpExpander()">
                        <i class="fa-solid fa-caret-right" id="helpExpanderIcon"></i>
                        <span>Need help?</span>
                    </a>
                    <div class="help-expander-panel" id="helpExpanderPanel">
                        <div style="margin-top: 4px;"><a href="javascript:void(0)" onclick="switchLoginMethod('otp')" class="custom-link fw-semibold">No password? Set via OTP</a></div>
                        <div style="margin-top: 4px;"><a href="{{ route('password.request') }}" class="custom-link">Forgot your password?</a></div>
                        <div style="margin-top: 4px;"><a href="{{ route('contact') }}" class="custom-link">Other issues with Sign-In</a></div>
                    </div>
                </form>
            </div>

            {{-- 2. OTP Login & Set Password Sub-Panel --}}
            <div id="subPanelOtpLogin" class="d-none">
                <div class="alert alert-info border-0 rounded-3 py-2.5 px-3 mb-3" style="background: #f0f9ff; font-size: 12.5px; line-height: 1.55; color: #0369a1; border-left: 3.5px solid #0284c7 !important;">
                    <i class="fa-solid fa-shield-halved me-1 text-primary"></i>
                    <strong>Event / Library?</strong> Set password via OTP.
                </div>

                {{-- Step A: Send OTP --}}
                <div id="otpStepSend">
                    <div class="form-group-item">
                        <label class="form-label-custom" for="otpPhoneInput">Mobile <span style="color: #c40000;">*</span></label>
                        <div class="phone-field" data-phone-field>
                            <select id="otpCountryCodeSelect" aria-label="Country code">@include('partials.country-code-options')</select>
                            <input type="tel" id="otpPhoneInput" inputmode="tel" autocomplete="tel" maxlength="20" spellcheck="false" aria-describedby="otpPhoneHint" required>
                            <span class="phone-state" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></span>
                        </div>
                        <small id="otpPhoneHint" class="phone-hint" aria-live="polite"></small>
                    </div>

                    <button type="button" class="btn-action-primary mt-3" id="btnSendLoginOtp" onclick="sendLoginOtpAction()">
                        <i class="fa-solid fa-paper-plane me-1"></i>
                        <span>Send OTP Code</span>
                    </button>
                </div>

                {{-- Step B: Verify OTP & Set Password --}}
                <div id="otpStepVerifySet" class="d-none">
                    <div class="p-2.5 mb-3 bg-light rounded border text-center" style="font-size: 13px;">
                        <span class="text-muted">OTP code sent to:</span>
                        <strong class="font-monospace text-dark d-block fs-6" id="otpTargetPhoneDisplay"></strong>
                        <a href="javascript:void(0)" onclick="resetOtpLoginStep()" class="small text-primary text-decoration-underline" style="font-size: 12px;">Change mobile number</a>
                    </div>

                    <div class="form-group-item">
                        <label class="form-label-custom" for="otpVerificationCodeInput">OTP <span style="color: #c40000;">*</span></label>
                        <input type="text" id="otpVerificationCodeInput" class="input-text-custom font-monospace text-center fs-5 fw-bold letter-spacing-2" placeholder="• • • • • •" maxlength="6" inputmode="numeric" autocomplete="one-time-code" required>
                    </div>

                    <div class="form-group-item">
                        <label class="form-label-custom" for="otpNewPasswordInput">New Password <span style="color: #c40000;">*</span></label>
                        <div class="pwd-field-wrap">
                            <input type="password" id="otpNewPasswordInput" class="input-text-custom" placeholder="Min 8" minlength="8" maxlength="64" autocomplete="new-password" required>
                            <button type="button" class="pwd-eye-btn" onclick="togglePasswordVisibility('otpNewPasswordInput', this)" title="Show password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-group-item">
                        <label class="form-label-custom" for="otpConfirmPasswordInput">Confirm Password <span style="color: #c40000;">*</span></label>
                        <div class="pwd-field-wrap">
                            <input type="password" id="otpConfirmPasswordInput" class="input-text-custom" minlength="8" maxlength="64" autocomplete="new-password" required>
                            <button type="button" class="pwd-eye-btn" onclick="togglePasswordVisibility('otpConfirmPasswordInput', this)" title="Show password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="button" class="btn-action-primary mt-3" id="btnVerifySetPassword" onclick="verifyOtpAndSetPasswordAction()">
                        <i class="fa-solid fa-circle-check me-1"></i>
                        <span>Verify & Sign In</span>
                    </button>

                    <div class="text-center mt-3" style="font-size: 13px;">
                        <span class="text-muted" id="otpCountdownText">Resend code in: <span id="otpCountdownTimer" class="fw-bold font-monospace">120</span>s</span>
                        <button type="button" id="btnResendLoginOtp" class="btn btn-link btn-sm text-primary p-0 d-none text-decoration-underline fw-semibold" onclick="sendLoginOtpAction(true)">
                            Didn't get code? Resend OTP
                        </button>
                    </div>
                </div>

            </div>
        </div>

        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        {{-- PANEL 2: CREATE ACCOUNT (Step 1 of Multi-Step Registration)           --}}
        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        <div class="auth-flow-panel {{ request('mode') === 'register' ? 'active' : '' }}" id="panelCreateAccount">
            <h1 class="auth-heading">Create account</h1>

            <form id="createAccountForm" novalidate onsubmit="event.preventDefault(); submitAccountStep();">
                <div class="reg-grid">
                    <div class="form-group-item">
                        <label class="form-label-custom" for="regRoleSelect">Role</label>
                        <select id="regRoleSelect" name="category" class="input-text-custom select-modern" onchange="onRegistrationTypeDropdownChange(this.value)">
                            <option value="buyer" selected>Customer</option>
                            <option value="author">Author</option>
                            <option value="publisher">Publisher</option>
                            <option value="seller">Seller</option>
                        </select>
                    </div>

                    <div class="form-group-item">
                        <label class="form-label-custom" for="regNameInput">Name</label>
                        <input type="text" id="regNameInput" class="input-text-custom" autocomplete="name" autocapitalize="words" maxlength="100" required>
                    </div>

                    <div class="form-group-item">
                        <label class="form-label-custom" for="regPhoneInput">Mobile</label>
                        <div class="phone-field" data-phone-field>
                            <select id="regCountryCodeSelect" aria-label="Country code">@include('partials.country-code-options')</select>
                            <input type="tel" id="regPhoneInput" inputmode="tel" autocomplete="tel" maxlength="20" spellcheck="false" aria-describedby="regPhoneHint" required>
                            <span class="phone-state" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></span>
                        </div>
                        <small id="regPhoneHint" class="phone-hint" aria-live="polite"></small>
                        <div id="phoneConflictNoticeBox" class="d-none mt-2 alert alert-warning py-2 px-3 rounded-3 small">
                            <div id="phoneConflictMsg" class="mb-1.5 fw-semibold text-dark"></div>
                            <button type="button" class="btn btn-sm btn-dark fw-bold rounded-pill px-3 py-1" onclick="switchAuthModeWithPhone(regData.phone || document.getElementById('regPhoneInput')?.value)">
                                Sign in
                            </button>
                        </div>
                    </div>

                    <div class="form-group-item">
                        <label class="form-label-custom" for="regEmailInput">Email</label>
                        <input type="email" id="regEmailInput" class="input-text-custom" autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" maxlength="150" required>
                    </div>

                    <div class="form-group-item">
                        <label class="form-label-custom" for="regPasswordInput">Password</label>
                        <div class="pwd-field-wrap">
                            <input type="password" id="regPasswordInput" class="input-text-custom" placeholder="Min 8" minlength="8" maxlength="64" autocomplete="new-password" required oninput="evaluatePasswordStrength(this.value)" aria-describedby="pwdHintMsg">
                            <button type="button" class="pwd-eye-btn" onclick="togglePasswordVisibility('regPasswordInput', this)" title="Show password" aria-label="Toggle password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                        <div class="pwd-strength-wrap is-empty" id="pwdStrengthWrapper">
                            <div class="pwd-strength-bar-bg"><div class="pwd-strength-bar-fill" id="pwdStrengthBar"></div></div>
                            <div class="pwd-strength-row">
                                <span id="pwdHintMsg" class="pwd-hint-text d-none" aria-live="polite"></span>
                                <span id="pwdStrengthLabel" class="pwd-strength-label"></span>
                            </div>
                        </div>
                    </div>

                    {{-- CAPTCHA: image + code in one row --}}
                    <div class="form-group-item" id="captchaInlineBox">
                        <label class="form-label-custom" for="captchaCodeInput">CAPTCHA</label>
                        <div class="captcha-inline">
                            <button type="button" class="captcha-img-wrapper" id="btnRefreshCaptcha" onclick="refreshCaptchaChallenge()" title="New image" aria-label="New CAPTCHA image">
                                <span class="spinner-border spinner-border-sm text-primary" role="status" id="captchaLoadingSpinner"><span class="visually-hidden">Loading</span></span>
                                <img src="" alt="CAPTCHA" id="captchaImageElement" class="captcha-img-element d-none" draggable="false">
                                <span class="captcha-reload" aria-hidden="true">New</span>
                            </button>
                            <input type="text" id="captchaCodeInput" class="input-text-custom captcha-code" maxlength="8" autocomplete="off" autocorrect="off" autocapitalize="characters" spellcheck="false" required oninput="onCaptchaInput(this)" aria-label="CAPTCHA code">
                        </div>
                        <input type="hidden" id="captchaTokenInput" value="">
                    </div>
                </div>

                <button type="submit" class="btn-action-primary" id="btnContinueReg">
                    <span id="btnContinueText">Continue</span>
                </button>

                <div class="legal-notice-text">
                    By continuing, you agree to Idea's <a href="{{ route('terms') }}" class="custom-link">Conditions of Use</a> and <a href="{{ route('privacy') }}" class="custom-link">Privacy Notice</a>.
                </div>

                <div class="reg-switch">
                    Have an account?
                    <a href="javascript:void(0)" class="custom-link fw-bold" onclick="switchAuthMode('signin')">Sign in</a>
                </div>
            </form>
        </div>

        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        {{-- STEP 2: VERIFY — mobile code (and email code when that is switched on) --}}
        {{-- ═════════════════════════════════════════════════════════════════════ --}}
        <div class="auth-flow-panel" id="panelVerify">
            <h1 class="auth-heading">Verify</h1>

            <div class="otp-block" id="phoneOtpBlock">
                <div class="otp-block-head">
                    <span><small>Mobile</small><strong id="displayMobileTarget"></strong></span>
                    <button type="button" class="link-btn" onclick="goToStep(1)">Change</button>
                </div>
                <input type="text" id="phoneOtpInput" class="otp-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••" aria-label="Mobile OTP">
                <div class="otp-meta">
                    <span class="otp-done d-none" id="phoneOtpDone">Verified</span>
                    <span id="phoneOtpTimer" class="text-muted"></span>
                    <button type="button" id="phoneOtpResend" class="link-btn d-none" onclick="sendPhoneCode()">Resend</button>
                </div>
            </div>

            <div class="otp-block" id="emailOtpBlock">
                <div class="otp-block-head">
                    <span><small>Email</small><strong id="displayEmailTarget"></strong></span>
                    <button type="button" class="link-btn" onclick="goToStep(1)">Change</button>
                </div>
                <input type="text" id="emailOtpInput" class="otp-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••" aria-label="Email OTP">
                <div class="otp-meta">
                    <span class="otp-done d-none" id="emailOtpDone">Verified</span>
                    <span id="emailOtpTimer" class="text-muted"></span>
                    <button type="button" id="emailOtpResend" class="link-btn d-none" onclick="sendEmailCode()">Resend</button>
                </div>
            </div>

            <button type="button" class="btn-action-primary" id="btnFinishRegistration" onclick="finishRegistration()">
                <span>Create account</span>
            </button>

            <div class="reg-switch">
                <a href="https://api.whatsapp.com/send?phone=8801558712810&text=Need+help+with+sign-up+OTP" target="_blank" rel="noopener" id="whatsappSupportBtn" class="custom-link text-success fw-semibold">
                    Help
                </a>
            </div>
        </div>

    </div>

    {{-- 3. "New to Idea?" Section (When on Sign-In mode) --}}
    <div id="newToIdeaSection" class="{{ request('mode') === 'register' ? 'd-none' : '' }}" style="width: 100%;">
        <div class="divider-wrapper">
            <span class="divider-label">New to Idea?</span>
        </div>

        <button type="button" class="btn-create-account-featured" onclick="switchAuthMode('register')" id="btnOpenCreateAccount">
            <span class="fw-semibold">Create your Idea account</span>
        </button>
        <div class="create-account-roles-hint">
            Customer · Author · Publisher · Seller
        </div>
    </div>

    {{-- 4. Footer --}}
    <footer class="auth-footer-wrap">
        <div class="auth-footer-links">
            <a href="{{ route('terms') }}" class="auth-footer-link">Conditions of Use</a>
            <a href="{{ route('privacy') }}" class="auth-footer-link">Privacy Notice</a>
            <a href="{{ route('contact') }}" class="auth-footer-link">Help</a>
        </div>
        <p class="auth-footer-copy">
            &copy; 2020-26, Shakil Masud, idea prokashon
        </p>
    </footer>
</div>

<script>
window.isEmailVerificationEnabled = {{ (!empty($isEmailVerificationEnabled) || \App\Support\SiteSetting::isEmailVerificationEnabled()) ? 'true' : 'false' }};
window.isPhoneVerificationEnabled = {{ (!empty($isPhoneVerificationEnabled) || \App\Support\SiteSetting::isPhoneVerificationEnabled()) ? 'true' : 'false' }};
let recaptchaWidgetId = null;
let isRecaptchaReady = false;
let recaptchaSiteKey = '{{ $recaptchaSiteKey ?? "6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI" }}';

// reCAPTCHA v2 widget for the sign-in form, loaded on demand (the script is ~500 KB and most visitors never need it)
let recaptchaLoading = null;
function loadRecaptchaScript() {
    if (window.grecaptcha && window.grecaptcha.render) return Promise.resolve();
    if (recaptchaLoading) return recaptchaLoading;
    recaptchaLoading = new Promise(function (resolve, reject) {
        window.onRecaptchaLoaded = function () { isRecaptchaReady = true; resolve(); };
        const s = document.createElement('script');
        s.src = 'https://www.google.com/recaptcha/api.js?onload=onRecaptchaLoaded&render=explicit';
        s.async = true;
        s.onerror = function () { recaptchaLoading = null; reject(new Error('reCAPTCHA could not load')); };
        document.head.appendChild(s);
    });
    return recaptchaLoading;
}
function renderGoogleRecaptcha() {
    const box = document.getElementById('googleRecaptchaInlineWidget');
    const out = document.getElementById('gRecaptchaResponseInput');
    if (!box) return;
    loadRecaptchaScript().then(function () {
        if (recaptchaWidgetId !== null) { try { window.grecaptcha.reset(recaptchaWidgetId); } catch (e) {} return; }
        recaptchaWidgetId = window.grecaptcha.render(box, {
            sitekey: recaptchaSiteKey,
            callback: function (token) { if (out) out.value = token; },
            'expired-callback': function () { if (out) out.value = ''; }
        });
    }).catch(function () {});
}

// Temporary registration store in client flow
let regData = {
    name: '',
    identifier: '',
    password: '',
    phone: '',
    countryCode: '+880',
    captcha_proof_token: '',
    category: ''
};

function saveRegState() {
    try {
        sessionStorage.setItem('idea_reg_state', JSON.stringify({
            name: regData.name,
            phone: regData.phone,
            countryCode: regData.countryCode,
            email: regData.email,
            captcha_proof_token: regData.captcha_proof_token,
            category: regData.category
        }));
    } catch(e) {}
}

function restoreRegState() {
    try {
        const saved = sessionStorage.getItem('idea_reg_state');
        if (saved) {
            const parsed = JSON.parse(saved);
            if (parsed.name) {
                regData.name = parsed.name;
                const el = document.getElementById('regNameInput');
                if (el) el.value = parsed.name;
            }
            if (parsed.phone) {
                regData.phone = parsed.phone;
                const el = document.getElementById('regPhoneInput');
                if (el) el.value = parsed.phone;
            }
            if (parsed.countryCode) {
                regData.countryCode = parsed.countryCode;
                const el = document.getElementById('regCountryCodeSelect');
                if (el) el.value = parsed.countryCode;
            }
            if (parsed.email) {
                regData.email = parsed.email;
                const el = document.getElementById('regEmailInput');
                if (el) el.value = parsed.email;
            }
            if (parsed.captcha_proof_token) {
                regData.captcha_proof_token = parsed.captcha_proof_token;
            }
            if (parsed.category) {
                regData.category = parsed.category;
                setRole(parsed.category);
            }
        }
    } catch(e) {}
}

/** Sign-up has two steps: 1 = account details (+ CAPTCHA), 2 = verify the codes. */
const REG_ROLES = ['buyer', 'author', 'publisher', 'seller'];

function updateRegStepper(step) {
    [1, 2].forEach(i => {
        const node = document.getElementById('stepNode' + i);
        if (!node) return;
        node.classList.toggle('active', i === step);
        node.classList.toggle('completed', i < step);
        const dot = node.querySelector('.reg-step-dot');
        if (dot) dot.innerHTML = i < step ? '<i class="fa-solid fa-check"></i>' : String(i);
    });
}

function goToStep(step) {
    hideAlert();
    const box = document.querySelector('.auth-box');
    if (box) box.dataset.dir = step === 2 ? 'next' : 'back';
    document.querySelectorAll('.auth-flow-panel').forEach(p => p.classList.remove('active'));
    if (step === 2) {
        document.getElementById('panelVerify').classList.add('active');
        updateRegStepper(2);
        const first = [document.getElementById('phoneOtpInput'), document.getElementById('emailOtpInput')]
            .find(el => el && !el.closest('.otp-block').classList.contains('d-none') && !el.disabled);
        setTimeout(() => first && first.focus(), 80);
    } else {
        document.getElementById('panelCreateAccount').classList.add('active');
        updateRegStepper(1);
        syncCaptchaBox();
    }
    if (box && box.getBoundingClientRect().top < 0) box.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function onStepNodeClick(step) {
    if (step === 1) goToStep(1);
}

function getRole() {
    const v = document.getElementById('regRoleSelect')?.value;
    return REG_ROLES.includes(v) ? v : 'buyer';
}

function setRole(role) {
    if (!REG_ROLES.includes(role)) role = 'buyer';
    const el = document.getElementById('regRoleSelect');
    if (el) el.value = role;
    regData.category = role;
    const label = { buyer: 'Continue', author: 'Continue as Author', publisher: 'Continue as Publisher', seller: 'Continue as Seller' }[role];
    const text = document.getElementById('btnContinueText');
    if (text && text.textContent !== label) {
        text.classList.remove('swap');
        void text.offsetWidth;            // restart the fade
        text.textContent = label;
        text.classList.add('swap');
    }
}

function onRegistrationTypeDropdownChange(role) {
    setRole(role);
    saveRegState();
}
const selectUnifiedRole = onRegistrationTypeDropdownChange;
const onRegistrationCategoryChange = setRole;

function updateCategoryBanner() {
    const p = new URLSearchParams(window.location.search);
    const cat = p.get('category') || p.get('role') || regData.category;
    if (REG_ROLES.includes(cat)) setRole(cat);
}

/**
 * Switch Auth Mode between Sign-In & Create Account
 */
function switchAuthMode(mode) {
    hideAlert();
    document.querySelectorAll('.auth-flow-panel').forEach(p => p.classList.remove('active'));
    const newSection = document.getElementById('newToIdeaSection');
    const authContainer = document.getElementById('authContainer');
    const stepper = document.getElementById('regProgressStepper');

    if (mode === 'register') {
        if (authContainer) authContainer.classList.add('register-mode');
        if (stepper) stepper.classList.remove('d-none');
        document.getElementById('panelCreateAccount').classList.add('active');
        if (newSection) newSection.classList.add('d-none');
        updateRegStepper(1);
        updateCategoryBanner();
        restoreRegState();
        syncCaptchaBox();
    } else {
        if (authContainer) authContainer.classList.remove('register-mode');
        if (stepper) stepper.classList.add('d-none');
        document.getElementById('panelSignIn').classList.add('active');
        if (newSection) newSection.classList.remove('d-none');
    }
}

/**
 * Password Visibility Toggle
 */
function togglePasswordVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const button = btn || input.closest('.pwd-field-wrap')?.querySelector('.pwd-eye-btn');
    const icon = button ? button.querySelector('i') : null;

    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.className = 'fa-solid fa-eye-slash';
        }
        if (button) button.setAttribute('title', 'Hide password');
    } else {
        input.type = 'password';
        if (icon) {
            icon.className = 'fa-regular fa-eye';
        }
        if (button) button.setAttribute('title', 'Show password');
    }
}
window.togglePasswordVisibility = togglePasswordVisibility;

/**
 * Real-Time Password Strength Evaluator
 */
function evaluatePasswordStrength(pwd) {
    const bar = document.getElementById('pwdStrengthBar');
    const label = document.getElementById('pwdStrengthLabel');
    const hint = document.getElementById('pwdHintMsg');
    document.getElementById('pwdStrengthWrapper')?.classList.toggle('is-empty', !pwd);

    if (!bar || !label) return;

    if (!pwd || pwd.length === 0) {
        bar.style.width = '0%';
        bar.style.backgroundColor = '#dc2626';
        label.textContent = '';
        label.style.color = '#dc2626';
        if (hint) {
            hint.className = 'pwd-hint-text d-none';
            hint.textContent = '';
        }
        return;
    }

    const hasLength = pwd.length >= 8;
    const hasUpper = /[A-Z]/.test(pwd);
    const hasLower = /[a-z]/.test(pwd);
    const hasNumber = /[0-9]/.test(pwd);
    const hasSpecial = /[^A-Za-z0-9]/.test(pwd);

    const missing = [];
    if (!hasLength) missing.push('8+');
    if (!hasUpper) missing.push('A-Z');
    if (!hasLower) missing.push('a-z');
    if (!hasNumber) missing.push('0-9');
    if (!hasSpecial) missing.push('!@#');

    if (hint) {
        hint.classList.remove('d-none');
        if (missing.length > 0) {
            hint.className = 'pwd-hint-text has-missing';
            hint.textContent = 'Add: ' + missing.join(' · ');
        } else {
            hint.className = 'pwd-hint-text is-valid';
            hint.textContent = 'OK';
        }
    }

    let score = 0;
    if (hasLength) score += 25;
    if (pwd.length >= 12) score += 15;
    if (hasUpper) score += 15;
    if (hasLower) score += 15;
    if (hasNumber) score += 15;
    if (hasSpecial) score += 15;

    // Check for obvious sequential / repetitive patterns
    const isSequential = /(?:012|123|234|345|456|567|678|789|890|abc|bcd|cde|def|efg|fgh|ghi|ijk|jkl|klm|lmn|mno|nop|opq|pqr|qrs|rst|stu|tuv|uvw|xyz|qwerty)/i.test(pwd);
    const isRepeated = /(.)\1{2,}/.test(pwd);
    if (isSequential || isRepeated) {
        score = Math.max(10, score - 25);
    }

    score = Math.min(100, score);

    if (score < 30 || pwd.length < 6) {
        bar.style.width = Math.max(12, score) + '%';
        bar.style.backgroundColor = '#dc2626';
        label.textContent = 'Too Weak';
        label.style.color = '#dc2626';
    } else if (score < 50) {
        bar.style.width = score + '%';
        bar.style.backgroundColor = '#ea580c';
        label.textContent = 'Weak';
        label.style.color = '#ea580c';
    } else if (score < 75) {
        bar.style.width = score + '%';
        bar.style.backgroundColor = '#d97706';
        label.textContent = 'Fair';
        label.style.color = '#d97706';
    } else if (score < 90 || missing.length > 0) {
        bar.style.width = score + '%';
        bar.style.backgroundColor = '#2563eb';
        label.textContent = 'Good';
        label.style.color = '#2563eb';
    } else {
        bar.style.width = '100%';
        bar.style.backgroundColor = '#059669';
        label.textContent = 'Strong';
        label.style.color = '#059669';
    }
}

/**
 * Need Help Expander
 */
function toggleHelpExpander() {
    const panel = document.getElementById('helpExpanderPanel');
    const icon = document.getElementById('helpExpanderIcon');
    if (panel.classList.contains('show')) {
        panel.classList.remove('show');
        icon.className = 'fa-solid fa-caret-right';
    } else {
        panel.classList.add('show');
        icon.className = 'fa-solid fa-caret-down';
    }
}

/**
 * Show / Hide Alerts
 */
function showAlert(msg, isSuccess = false) {
    const box = document.getElementById('authAlertBox');
    const msgEl = document.getElementById('alertMessage');
    const header = document.getElementById('alertHeader');
    const icon = document.getElementById('alertIcon');

    if (box && msgEl) {
        msgEl.textContent = msg;
        if (isSuccess) {
            box.className = 'alert-custom-box alert-success-theme';
            header.style.color = '#007600';
            header.textContent = 'Success';
            icon.className = 'fa-solid fa-circle-check';
            icon.style.color = '#007600';
        } else {
            box.className = 'alert-custom-box';
            header.style.color = '#c40000';
            header.textContent = 'There was a problem';
            icon.className = 'fa-solid fa-triangle-exclamation';
            icon.style.color = '#c40000';
        }
        box.classList.remove('d-none');
    }
}

function hideAlert() {
    const box = document.getElementById('authAlertBox');
    if (box) box.classList.add('d-none');
}

/**
 * Dynamic CSRF-resilient Fetch Wrapper
 * Automatically detects 419 token mismatches, fetches a fresh token, and retries seamlessly.
 */
async function fetchWithCsrfRetry(url, options = {}) {
    if (!options.headers) options.headers = {};

    const getMetaToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const token = getMetaToken();
    if (token && !options.headers['X-CSRF-TOKEN']) {
        options.headers['X-CSRF-TOKEN'] = token;
    }
    if (!options.headers['X-Requested-With']) {
        options.headers['X-Requested-With'] = 'XMLHttpRequest';
    }
    if (!options.headers['Accept']) {
        options.headers['Accept'] = 'application/json';
    }
    if (options.body && typeof options.body === 'string' && !options.headers['Content-Type']) {
        try {
            JSON.parse(options.body);
            options.headers['Content-Type'] = 'application/json';
        } catch(e) {}
    }

    let response = await fetch(url, options);

    if (response.status === 419) {
        try {
            const tokenRes = await fetch('{{ route("auth.csrf-token") }}');
            if (tokenRes.ok) {
                const tokenData = await tokenRes.json();
                if (tokenData && tokenData.csrf_token) {
                    const meta = document.querySelector('meta[name="csrf-token"]');
                    if (meta) meta.setAttribute('content', tokenData.csrf_token);
                    options.headers['X-CSRF-TOKEN'] = tokenData.csrf_token;
                    if (options.body instanceof FormData && options.body.has('_token')) {
                        options.body.set('_token', tokenData.csrf_token);
                    }
                    response = await fetch(url, options);
                }
            }
        } catch (e) {
            console.warn('Auto CSRF token renewal failed:', e);
        }
    }

    return response;
}

/**
 * ═════════════════════════════════════════════════════════════════════════
 * STEP 2: MODERN SERVER-SIDE IMAGE CAPTCHA ENGINE
 * ═════════════════════════════════════════════════════════════════════════
 */
let isCaptchaLoading = false;
let currentCaptchaLength = 4;

function updateCaptchaCharCounter(currentLen, maxLen) {
    const counter = document.getElementById('captchaCharCount');
    if (!counter) return;
    const target = maxLen || currentCaptchaLength || 4;
    if (currentLen === target && target > 0) {
        counter.className = 'badge bg-success text-white border border-success font-monospace';
        counter.innerHTML = '<i class="fa-solid fa-check me-1"></i>' + currentLen + ' / ' + target;
    } else {
        counter.className = 'badge bg-light text-secondary border font-monospace';
        counter.textContent = currentLen + ' / ' + target;
    }
}

function onCaptchaInput(el) {
    el.value = el.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    updateCaptchaCharCounter(el.value.length, currentCaptchaLength);
}

async function loadCaptchaChallenge(forceRefresh = false) {
    const tokenInput = document.getElementById('captchaTokenInput');
    const imgEl = document.getElementById('captchaImageElement');
    const spinner = document.getElementById('captchaLoadingSpinner');
    const refreshBtn = document.getElementById('btnRefreshCaptcha');
    const codeInput = document.getElementById('captchaCodeInput');

    if (!forceRefresh && tokenInput && tokenInput.value && imgEl && imgEl.src && !imgEl.classList.contains('d-none')) {
        return;
    }

    if (isCaptchaLoading) return;
    isCaptchaLoading = true;

    if (spinner) spinner.classList.remove('d-none');
    if (imgEl) imgEl.classList.add('d-none');
    if (refreshBtn) refreshBtn.classList.add('spinning');

    try {
        const response = await fetchWithCsrfRetry('{{ route("auth.captcha.generate") }}', {
            method: 'GET'
        });

        const data = await response.json();
        if (data && data.success && data.token && data.image) {
            if (tokenInput) tokenInput.value = data.token;
            if (imgEl) {
                imgEl.src = data.image;
                imgEl.classList.remove('d-none');
            }
            if (data.length) {
                currentCaptchaLength = data.length;
            }
            if (codeInput) {
                updateCaptchaCharCounter(codeInput.value.length, currentCaptchaLength);
            }
            if (data.csrf_token) {
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', data.csrf_token);
            }
        }
    } catch (err) {
        console.error('Failed to load CAPTCHA:', err);
    } finally {
        if (spinner) spinner.classList.add('d-none');
        if (refreshBtn) refreshBtn.classList.remove('spinning');
        isCaptchaLoading = false;
    }
}

function refreshCaptchaChallenge() {
    hideAlert();
    const codeInput = document.getElementById('captchaCodeInput');
    if (codeInput) {
        codeInput.value = '';
        codeInput.focus();
        updateCaptchaCharCounter(0, currentCaptchaLength);
    }
    loadCaptchaChallenge(true);
}

/**
 * ═════════════════════════════════════════════════════════════════════════
 * SIGN-UP — step 1 (details + CAPTCHA) and step 2 (codes), then the account is created
 * and the person lands on My Account → KYC to fill in the rest.
 * ═════════════════════════════════════════════════════════════════════════
 */
const NEED_PHONE_CODE = !!window.isPhoneVerificationEnabled;
const NEED_EMAIL_CODE = !!window.isEmailVerificationEnabled;

function normalizeDigits(str) {
    return String(str || '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[^\d]/g, '');
}

function formatTimerDisplay(totalSec) {
    const s = Math.max(0, parseInt(totalSec, 10) || 0);
    return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
}

async function postJson(url, body) {
    const res = await fetchWithCsrfRetry(url, { method: 'POST', body: JSON.stringify(body) });
    let data = {};
    try { data = await res.json(); } catch (e) {}
    return { ok: res.ok && data.success !== false, status: res.status, data };
}

function fieldError(id, msg) {
    showAlert(msg);
    const el = document.getElementById(id);
    if (el) { el.setAttribute('aria-invalid', 'true'); el.focus(); }
    return false;
}

function setBusy(btn, busy, html) {
    if (!btn) return;
    if (busy) {
        btn.dataset.html = btn.dataset.html || btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span><span>' + html + '</span>';
    } else {
        btn.disabled = false;
        if (btn.dataset.html) btn.innerHTML = btn.dataset.html;
    }
}

function passwordProblem(pwd) {
    const miss = [];
    if (pwd.length < 8) miss.push('8+');
    if (!/[A-Z]/.test(pwd)) miss.push('A-Z');
    if (!/[a-z]/.test(pwd)) miss.push('a-z');
    if (!/[0-9]/.test(pwd)) miss.push('0-9');
    if (!/[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(pwd)) miss.push('!@#');
    if (pwd.length > 64) return 'Max 64 characters.';
    return miss.length ? 'Password needs: ' + miss.join(', ') : '';
}

/** The CAPTCHA is asked once: hidden after it is solved, back when the server wants a new one. */
function syncCaptchaBox() {
    const box = document.getElementById('captchaInlineBox');
    if (box) box.classList.toggle('d-none', !!regData.captcha_proof_token);
    if (!regData.captcha_proof_token) loadCaptchaChallenge();
}

function resetCaptcha() {
    regData.captcha_proof_token = '';
    saveRegState();
    const code = document.getElementById('captchaCodeInput');
    if (code) code.value = '';
    syncCaptchaBox();
    loadCaptchaChallenge(true);
}

function showPhoneConflictAction(phone, msg) {
    const box = document.getElementById('phoneConflictNoticeBox');
    const msgEl = document.getElementById('phoneConflictMsg');
    if (box && msgEl) {
        msgEl.textContent = msg || 'This number already has an account.';
        box.classList.remove('d-none');
    }
}

function switchAuthModeWithPhone(phone) {
    switchAuthMode('signin');
    const loginEmailInput = document.getElementById('loginEmailInput');
    if (loginEmailInput && phone) {
        loginEmailInput.value = phone;
        setTimeout(() => document.getElementById('loginPasswordInput')?.focus(), 150);
    }
}

/** Step 1 → checks everything that can fail before any code is sent. */
async function submitAccountStep() {
    hideAlert();
    document.getElementById('phoneConflictNoticeBox')?.classList.add('d-none');
    document.querySelectorAll('#createAccountForm [aria-invalid="true"]').forEach(el => el.removeAttribute('aria-invalid'));

    const name = (document.getElementById('regNameInput')?.value || '').trim();
    const email = (document.getElementById('regEmailInput')?.value || '').trim().toLowerCase();
    const pwd = document.getElementById('regPasswordInput')?.value || '';
    const role = getRole();

    if (!name) return fieldError('regNameInput', 'Enter your name.');
    const phoneCheck = Phone.validateField(document.getElementById('regPhoneInput'), document.getElementById('regCountryCodeSelect'), document.getElementById('regPhoneHint'));
    if (!phoneCheck.ok) { showAlert(phoneCheck.message); return; }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) return fieldError('regEmailInput', 'Enter a valid email.');
    const pwdMsg = passwordProblem(pwd);
    if (pwdMsg) return fieldError('regPasswordInput', pwdMsg);

    const captchaCode = (document.getElementById('captchaCodeInput')?.value || '').trim();
    if (!regData.captcha_proof_token && !captchaCode) return fieldError('captchaCodeInput', 'Type the characters in the image.');

    // a changed number or email needs its own code again
    if (regData.phone !== phoneCheck.value || regData.countryCode !== phoneCheck.code) regData.phoneVerified = false;
    if (regData.email !== email) regData.emailVerified = false;

    const btn = document.getElementById('btnContinueReg');
    let leaving = false;
    setBusy(btn, true, 'Checking…');
    try {
        const [conflict, pass] = await Promise.all([
            postJson('{{ route("register.check-phone") }}', { phone: phoneCheck.value, country_code: phoneCheck.code, role }),
            postJson('{{ route("register.check-password") }}', { password: pwd, name, email, phone: phoneCheck.value }),
        ]);
        if (conflict.data.exists && !conflict.data.can_upgrade) {
            showAlert(conflict.data.message || 'This number already has an account.');
            showPhoneConflictAction(phoneCheck.value, conflict.data.message);
            return;
        }
        if (pass.data.ok === false) return fieldError('regPasswordInput', pass.data.message || 'Choose a stronger password.');

        if (!regData.captcha_proof_token) {
            const cap = await postJson('{{ route("auth.captcha.verify") }}', {
                captcha_token: document.getElementById('captchaTokenInput')?.value || '',
                captcha_code: captchaCode,
            });
            if (!cap.ok || !cap.data.proof_token) {
                showAlert(cap.data.message || 'Wrong CAPTCHA. Try again.');
                const tokenInput = document.getElementById('captchaTokenInput');
                const img = document.getElementById('captchaImageElement');
                const codeInput = document.getElementById('captchaCodeInput');
                if (codeInput) { codeInput.value = ''; codeInput.focus(); }
                if (cap.data.fresh_token && cap.data.fresh_image && tokenInput && img) {
                    tokenInput.value = cap.data.fresh_token;
                    img.src = cap.data.fresh_image;
                    img.classList.remove('d-none');
                } else {
                    loadCaptchaChallenge(true);
                }
                return;
            }
            regData.captcha_proof_token = cap.data.proof_token;
        }

        Object.assign(regData, { name, email, identifier: email, phone: phoneCheck.value, countryCode: phoneCheck.code, password: pwd, category: role });
        saveRegState();

        const phoneLeft = NEED_PHONE_CODE && !regData.phoneVerified;
        const emailLeft = NEED_EMAIL_CODE && !regData.emailVerified;
        if (!phoneLeft && !emailLeft) {
            leaving = await createAccount();
            return;
        }

        prepareVerifyStep();
        goToStep(2);
        const sends = [];
        if (phoneLeft) sends.push(sendPhoneCode());
        if (emailLeft) sends.push(sendEmailCode());
        await Promise.all(sends);
    } catch (e) {
        console.error('Sign-up step 1:', e);
        showAlert('Network error. Try again.');
    } finally {
        if (!leaving) setBusy(btn, false);
    }
}

function prepareVerifyStep() {
    const blocks = [
        ['phone', NEED_PHONE_CODE, regData.phoneVerified, Phone.format(regData.countryCode, regData.phone)],
        ['email', NEED_EMAIL_CODE, regData.emailVerified, regData.email],
    ];
    blocks.forEach(([kind, needed, done, target]) => {
        const block = document.getElementById(kind + 'OtpBlock');
        const input = document.getElementById(kind + 'OtpInput');
        const shown = document.getElementById(kind === 'phone' ? 'displayMobileTarget' : 'displayEmailTarget');
        if (!block) return;
        block.classList.toggle('d-none', !needed);
        if (shown) shown.textContent = target || '';
        markOtpDone(kind, !!done);
        if (input && !done) { input.value = ''; input.classList.remove('is-invalid'); }
    });
}

function markOtpDone(kind, done) {
    const input = document.getElementById(kind + 'OtpInput');
    const block = document.getElementById(kind + 'OtpBlock');
    if (input) input.disabled = done;
    if (block) block.classList.toggle('is-done', done);
    document.getElementById(kind + 'OtpDone')?.classList.toggle('d-none', !done);
    if (done) {
        clearInterval(otpTimers[kind]);
        document.getElementById(kind + 'OtpTimer')?.classList.add('d-none');
        document.getElementById(kind + 'OtpResend')?.classList.add('d-none');
    }
}

const otpTimers = {};
function startOtpTimer(kind, seconds) {
    const timer = document.getElementById(kind + 'OtpTimer');
    const resend = document.getElementById(kind + 'OtpResend');
    let sec = Math.max(1, parseInt(seconds, 10) || 120);
    clearInterval(otpTimers[kind]);
    resend?.classList.add('d-none');
    timer?.classList.remove('d-none');
    const tick = () => {
        if (timer) timer.textContent = 'Resend in ' + formatTimerDisplay(sec);
        if (sec-- <= 0) {
            clearInterval(otpTimers[kind]);
            timer?.classList.add('d-none');
            resend?.classList.remove('d-none');
        }
    };
    tick();
    otpTimers[kind] = setInterval(tick, 1000);
}

async function sendPhoneCode() {
    if (!regData.phone) return false;
    const r = await postJson('{{ route("register.send-otp") }}', {
        phone: regData.phone,
        country_code: regData.countryCode || '+880',
        category: regData.category || 'buyer',
        role: regData.category || 'buyer',
        purpose: regData.category || 'registration',
        allow_existing: true,
    });
    if (r.data.cooldown) startOtpTimer('phone', r.data.cooldown);
    if (!r.ok) { showAlert(r.data.message || 'Could not send the code.'); return false; }
    if (r.data.support_whatsapp_url) {
        const wa = document.getElementById('whatsappSupportBtn');
        if (wa) wa.href = r.data.support_whatsapp_url;
    }
    return true;
}

async function sendEmailCode() {
    if (!regData.email) return false;
    const r = await postJson('{{ route("register.send-email-otp") }}', { email: regData.email });
    if (r.data.cooldown) startOtpTimer('email', r.data.cooldown);
    if (!r.ok) { showAlert(r.data.message || 'Could not send the email code.'); return false; }
    if (r.data.bypassed) { regData.emailVerified = true; markOtpDone('email', true); }
    return true;
}

/** Step 2 → checks the codes, then creates the account. */
let finishing = false;
async function finishRegistration() {
    if (finishing) return;
    hideAlert();
    const need = [];
    if (NEED_PHONE_CODE && !regData.phoneVerified) need.push('phone');
    if (NEED_EMAIL_CODE && !regData.emailVerified) need.push('email');

    for (const kind of need) {
        const input = document.getElementById(kind + 'OtpInput');
        if (input) input.value = normalizeDigits(input.value);
        if (!input || input.value.length !== 6) {
            input?.classList.add('is-invalid');
            return fieldError(kind + 'OtpInput', kind === 'phone' ? 'Enter the 6-digit mobile code.' : 'Enter the 6-digit email code.');
        }
    }

    const btn = document.getElementById('btnFinishRegistration');
    let leaving = false;
    finishing = true;
    setBusy(btn, true, 'Verifying…');
    try {
        for (const kind of need) {
            const input = document.getElementById(kind + 'OtpInput');
            const r = kind === 'phone'
                ? await postJson('{{ route("register.verify-otp") }}', { phone: regData.phone, country_code: regData.countryCode || '+880', otp: input.value })
                : await postJson('{{ route("register.verify-email-otp") }}', { email: regData.email, otp: input.value });
            if (!r.ok) {
                input.classList.add('is-invalid');
                input.select();
                showAlert(r.data.message || 'Wrong or expired code.');
                return;
            }
            regData[kind + 'Verified'] = true;
            markOtpDone(kind, true);
        }
        setBusy(btn, false);
        setBusy(btn, true, 'Creating…');
        leaving = await createAccount();
    } catch (e) {
        console.error('Sign-up step 2:', e);
        showAlert('Network error. Try again.');
    } finally {
        finishing = false;
        if (!leaving) setBusy(btn, false);
    }
}

/** Creates the account with what sign-up asks; role details are added later on My Account → KYC. */
async function createAccount() {
    const r = await postJson('{{ route("register.complete") }}', {
        name: regData.name,
        email: regData.email,
        phone: regData.phone,
        country_code: regData.countryCode || '+880',
        password: regData.password,
        category: regData.category || 'buyer',
        captcha_proof_token: regData.captcha_proof_token || '',
    });

    if (r.ok && r.data.success) {
        try { sessionStorage.removeItem('idea_reg_state'); } catch (e) {}
        window.location.href = r.data.redirect_url || '{{ route("my-account", ["tab" => "kyc"]) }}';
        return true;
    }

    const d = r.data || {};
    if (d.require_captcha) {
        goToStep(1);
        resetCaptcha();
    } else if (d.require_phone_otp || d.require_email_otp) {
        if (d.require_phone_otp) regData.phoneVerified = false;
        if (d.require_email_otp) regData.emailVerified = false;
        prepareVerifyStep();
        goToStep(2);
    } else if (r.status === 422 && d.errors) {
        goToStep(1);
        const first = Object.keys(d.errors)[0];
        const map = { name: 'regNameInput', email: 'regEmailInput', phone: 'regPhoneInput', password: 'regPasswordInput' };
        if (map[first]) return fieldError(map[first], d.errors[first][0]);
    } else if (d.already_exists) {
        goToStep(1);
        showPhoneConflictAction(regData.phone, d.message);
    }
    showAlert(d.message || 'Could not create the account. Try again.');
    return false;
}

/** Code fields: Bengali digits work, a full code (typed, pasted or filled by the phone) finishes on its own. */
function setupRegOtpInputs() {
    ['phoneOtpInput', 'emailOtpInput'].forEach(id => {
        const input = document.getElementById(id);
        if (!input) return;
        input.addEventListener('input', () => {
            const clean = normalizeDigits(input.value).slice(0, 6);
            if (clean !== input.value) input.value = clean;
            input.classList.remove('is-invalid');
            const ready = ['phone', 'email'].every(kind => {
                const needed = kind === 'phone' ? NEED_PHONE_CODE : NEED_EMAIL_CODE;
                if (!needed || regData[kind + 'Verified']) return true;
                return (document.getElementById(kind + 'OtpInput')?.value || '').length === 6;
            });
            if (ready && clean.length === 6) finishRegistration();
        });
        input.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); finishRegistration(); }
        });
    });
}

/**
 * Switch Login Method between Password and OTP/Set Password
 */
let otpCountdownInterval = null;
let currentOtpPhone = '';

function switchLoginMethod(method) {
    hideAlert();
    const tabPassword = document.getElementById('tabPasswordLogin');
    const tabOtp = document.getElementById('tabOtpLogin');
    const panelPassword = document.getElementById('subPanelPasswordLogin');
    const panelOtp = document.getElementById('subPanelOtpLogin');

    if (method === 'otp') {
        if (tabPassword) {
            tabPassword.classList.remove('active');
            tabPassword.style.color = '#565959';
            tabPassword.style.borderBottomColor = 'transparent';
        }
        if (tabOtp) {
            tabOtp.classList.add('active');
            tabOtp.style.color = '#0284c7';
            tabOtp.style.borderBottomColor = '#0284c7';
        }
        if (panelPassword) panelPassword.classList.add('d-none');
        if (panelOtp) panelOtp.classList.remove('d-none');

        // Pre-fill phone if entered in standard login
        const loginEmailVal = document.getElementById('loginEmailInput')?.value?.trim();
        const otpPhoneInput = document.getElementById('otpPhoneInput');
        if (loginEmailVal && otpPhoneInput && /^01[0-9]{9}$/.test(loginEmailVal) && !otpPhoneInput.value) {
            otpPhoneInput.value = loginEmailVal;
        }
    } else {
        if (tabOtp) {
            tabOtp.classList.remove('active');
            tabOtp.style.color = '#565959';
            tabOtp.style.borderBottomColor = 'transparent';
        }
        if (tabPassword) {
            tabPassword.classList.add('active');
            tabPassword.style.color = '#0284c7';
            tabPassword.style.borderBottomColor = '#0284c7';
        }
        if (panelOtp) panelOtp.classList.add('d-none');
        if (panelPassword) panelPassword.classList.remove('d-none');
    }
}

function resetOtpLoginStep() {
    hideAlert();
    document.getElementById('otpStepSend')?.classList.remove('d-none');
    document.getElementById('otpStepVerifySet')?.classList.add('d-none');
    clearInterval(otpCountdownInterval);
}

function startOtpCountdown(seconds = 120) {
    clearInterval(otpCountdownInterval);
    let remaining = seconds;
    const timerSpan = document.getElementById('otpCountdownTimer');
    const countdownText = document.getElementById('otpCountdownText');
    const resendBtn = document.getElementById('btnResendLoginOtp');

    if (countdownText) countdownText.classList.remove('d-none');
    if (resendBtn) resendBtn.classList.add('d-none');
    if (timerSpan) timerSpan.textContent = remaining;

    otpCountdownInterval = setInterval(() => {
        remaining--;
        if (timerSpan) timerSpan.textContent = remaining;
        if (remaining <= 0) {
            clearInterval(otpCountdownInterval);
            if (countdownText) countdownText.classList.add('d-none');
            if (resendBtn) resendBtn.classList.remove('d-none');
        }
    }, 1000);
}

async function sendLoginOtpAction(isResend = false) {
    hideAlert();
    const phoneInput = document.getElementById('otpPhoneInput');
    let countryCode = document.getElementById('otpCountryCodeSelect')?.value || '+880';
    let rawPhone = (isResend && currentOtpPhone) ? currentOtpPhone : '';
    if (!rawPhone) {
        const checked = Phone.validateField(phoneInput, document.getElementById('otpCountryCodeSelect'), document.getElementById('otpPhoneHint'));
        if (!checked.ok) {
            showAlert(checked.message);
            return;
        }
        rawPhone = checked.value;
        countryCode = checked.code;
    }

    const btn = isResend ? document.getElementById('btnResendLoginOtp') : document.getElementById('btnSendLoginOtp');
    const originalText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Sending code...';
    }

    try {
        const formData = new FormData();
        formData.append('phone', rawPhone);
        formData.append('country_code', countryCode);

        const res = await fetchWithCsrfRetry('{{ route("login.otp.send") }}', {
            method: 'POST',
            body: formData
        });

        const data = await res.json();

        if (res.ok && data.success) {
            currentOtpPhone = data.phone || rawPhone;
            document.getElementById('otpStepSend')?.classList.add('d-none');
            document.getElementById('otpStepVerifySet')?.classList.remove('d-none');
            const targetDisplay = document.getElementById('otpTargetPhoneDisplay');
            if (targetDisplay) targetDisplay.textContent = currentOtpPhone;
            startOtpCountdown(data.countdown || 120);
            setTimeout(() => document.getElementById('otpVerificationCodeInput')?.focus(), 200);
            return;
        }

        showAlert(data.message || 'Failed to send OTP code. Please try again.');
    } catch (err) {
        console.error('Send OTP error:', err);
        showAlert('Unable to connect to server. Please try again.');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }
}

async function verifyOtpAndSetPasswordAction() {
    hideAlert();
    const codeInput = document.getElementById('otpVerificationCodeInput');
    const pwdInput = document.getElementById('otpNewPasswordInput');
    const confirmPwdInput = document.getElementById('otpConfirmPasswordInput');

    const otpCode = codeInput?.value?.trim();
    const password = pwdInput?.value;
    const confirmPassword = confirmPwdInput?.value;

    if (!otpCode || otpCode.length < 4) {
        showAlert('Please enter the 6-digit OTP code sent to your phone.');
        codeInput?.focus();
        return;
    }

    if (!password || password.length < 8) {
        showAlert('Min 8 characters.');
        pwdInput?.focus();
        return;
    }

    if (password !== confirmPassword) {
        showAlert('Passwords do not match! Please check again.');
        confirmPwdInput?.focus();
        return;
    }

    const btn = document.getElementById('btnVerifySetPassword');
    const originalText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Verifying & Signing in...';
    }

    try {
        const formData = new FormData();
        formData.append('phone', currentOtpPhone);
        formData.append('otp', otpCode);
        formData.append('password', password);
        formData.append('password_confirmation', confirmPassword);

        const res = await fetchWithCsrfRetry('{{ route("login.otp.verify-set-password") }}', {
            method: 'POST',
            body: formData
        });

        const data = await res.json();

        if (res.ok && data.success) {
            if (btn) btn.innerHTML = '<i class="fa-solid fa-check me-1"></i> Success!';
            window.location.href = data.redirect_url || '{{ route("my-account") }}';
            return;
        }

        showAlert(data.message || 'OTP verification failed. Please check the code.');
    } catch (err) {
        console.error('Verify OTP error:', err);
        showAlert('Server error occurred. Please try again.');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }
}

/**
 * Mobile number rules, the same as App\Support\PhoneRules on the server.
 * check() reads a number against the chosen code; bind() wires one phone field.
 */
const PHONE_RULES = @json(\App\Support\PhoneRules::forJs());
const Phone = (() => {
    const byCode = Object.fromEntries(PHONE_RULES.countries.map(c => [c.code, c]));
    const DEF = PHONE_RULES.default;
    const pattern = code => (byCode[code] && byCode[code].pattern) || '\\d{7,12}';
    const fits = (code, n) => n !== '' && new RegExp('^(?:' + pattern(code) + ')$').test(n);
    const loose = code => pattern(code).replace(/\\d\{\d+(?:,\d+)?\}|\[[^\]]*\]|\d/g, t => t.startsWith('\\d') ? t : '\\d');
    const lengthOk = (code, n) => new RegExp('^(?:' + loose(code) + ')$').test(n.startsWith('0') ? n.slice(1) : n);
    const stripTrunk = (code, n) => (n.startsWith('0') && !fits(code, n) && fits(code, n.slice(1))) ? n.slice(1) : n;
    const toEn = s => String(s || '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d));
    const codeOf = d => {
        for (let l = 4; l >= 1; l--) {
            const c = '+' + d.slice(0, l);
            if (d.length > l && byCode[c]) return c;
        }
        return null;
    };
    const looksFake = s => {
        if (!/^\d+$/.test(s)) return true;
        if (/(\d)\1{4,}/.test(s) || (s.match(/0/g) || []).length >= 6) return true;
        if (new Set(s).size <= 2) return true;
        let best = 1, run = 1, prev = null;
        for (let i = 1; i < s.length; i++) {
            const step = +s[i] - +s[i - 1];
            if (Math.abs(step) === 1) { run = prev === step ? run + 1 : 2; prev = step; } else { run = 1; prev = null; }
            best = Math.max(best, run);
        }
        return best >= 6;
    };
    const fail = (error, code) => ({ ok: false, code, error, message: PHONE_RULES.messages[error] });

    function check(raw, code) {
        code = byCode[code] ? code : DEF;
        const str = toEn(raw).trim();
        let digits = str.replace(/\D/g, '');
        if (!digits) return fail('required', code);
        if (/^881\d{9}$/.test(digits)) digits = '880' + digits.slice(2);

        let national;
        if (str.startsWith('+') || digits.startsWith('00')) {
            digits = digits.replace(/^0+/, '');
            const own = codeOf(digits);
            if (!own) return fail('country', code);
            code = own;
            national = digits.slice(own.length - 1);
        } else {
            national = digits;
            const cc = code.slice(1);
            if (national.startsWith(cc) && fits(code, national.slice(cc.length))) national = national.slice(cc.length);
        }
        national = stripTrunk(code, national);

        if (!fits(code, national)) {
            if (code !== DEF && fits(DEF, stripTrunk(DEF, digits))) return fail('mismatch', code);
            return fail(lengthOk(code, national) ? 'invalid' : 'length', code);
        }
        if (looksFake(national.slice(-8))) return fail('invalid', code);

        // what the form keeps: 01XXXXXXXXX for Bangladesh, the national digits elsewhere (the code is kept apart)
        return { ok: true, code, national, value: code === DEF ? '0' + national : national, e164: code + national };
    }

    const format = (code, phone) => (code || DEF) + ' ' + String(phone || '').replace(/^0/, '');

    /** Live state for one field: green when valid, the reason when not (after the user stops or leaves the field). */
    function bind(input, select, hint, onValid) {
        if (!input || !select) return;
        const box = input.closest('[data-phone-field]');
        let timer = null;
        const paint = (r, loud) => {
            const bad = !r.ok && loud && r.error !== 'required';
            box && box.classList.toggle('is-valid', r.ok);
            box && box.classList.toggle('is-invalid', bad);
            input.setAttribute('aria-invalid', bad ? 'true' : 'false');
            if (hint) { hint.textContent = bad ? r.message : ''; hint.classList.toggle('is-error', bad); }
        };
        const run = loud => {
            const cleaned = toEn(input.value).replace(/[^\d+\-\s()]/g, '');
            if (cleaned !== input.value) input.value = cleaned;
            const r = check(input.value, select.value);
            if (r.code !== select.value && byCode[r.code]) select.value = r.code; // +44… switches the country
            paint(r, loud);
            if (r.ok && onValid) onValid(r);
            return r;
        };
        input.addEventListener('input', () => {
            paint({ ok: false, error: 'required' }, false);
            clearTimeout(timer);
            const r = run(false);
            if (!r.ok) timer = setTimeout(() => run(true), 900);
        });
        input.addEventListener('blur', () => { clearTimeout(timer); if (input.value.trim()) run(true); });
        select.addEventListener('change', () => { if (input.value.trim()) run(true); input.focus(); });
        if (input.value.trim()) run(false);
        input._phoneCheck = () => run(true);
    }

    /** Validate a field before submit: shows the reason and focuses it when wrong. */
    function validateField(input, select, hint) {
        const r = input && input._phoneCheck ? input._phoneCheck() : check(input ? input.value : '', select ? select.value : DEF);
        if (!r.ok) {
            if (hint) { hint.textContent = r.message; hint.classList.add('is-error'); }
            input && input.closest('[data-phone-field]')?.classList.add('is-invalid');
            input && input.focus();
        }
        return r;
    }

    return { check, bind, validateField, format };
})();

function initPhoneInputMasks() {
    const $ = id => document.getElementById(id);
    let conflictTimer = null;

    Phone.bind($('regPhoneInput'), $('regCountryCodeSelect'), $('regPhoneHint'), r => {
        // is this number already an account? (asked once the number is complete)
        clearTimeout(conflictTimer);
        conflictTimer = setTimeout(async () => {
            const box = $('phoneConflictNoticeBox');
            try {
                const res = await fetchWithCsrfRetry('{{ route("register.check-phone") }}', {
                    method: 'POST',
                    body: JSON.stringify({ phone: r.value, country_code: r.code, role: getRole() })
                });
                const data = await res.json();
                if (data.exists && !data.can_upgrade) {
                    showPhoneConflictAction(r.value, data.message);
                } else if (box) {
                    box.classList.add('d-none');
                }
            } catch (e) {}
        }, 400);
    });
    Phone.bind($('otpPhoneInput'), $('otpCountryCodeSelect'), $('otpPhoneHint'));
}

/**
 * Standard Sign-in AJAX Form Handling
 */
document.addEventListener('DOMContentLoaded', function() {
    setupRegOtpInputs();
    initPhoneInputMasks();

    // Check URL parameters for mode and category/role
    const urlParams = new URLSearchParams(window.location.search);
    const initialMode = urlParams.get('mode');
    const initialCategory = urlParams.get('category') || urlParams.get('role');
    const initialTab = urlParams.get('tab');

    if (initialTab === 'otp') {
        switchLoginMethod('otp');
    }
    if (initialCategory) {
        regData.category = initialCategory;
    }
    if (initialMode === 'register') {
        switchAuthMode('register');
    }
    if (initialCategory) {
        setRole(initialCategory);
    }

    const captchaBox = document.getElementById('captchaWrapper');
    if (captchaBox && !captchaBox.classList.contains('d-none')) renderGoogleRecaptcha();

    const form = document.getElementById('loginForm');
    const submitBtn = document.getElementById('loginSubmitBtn');
    const tokenInput = document.getElementById('gRecaptchaResponseInput');

    if (form) {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();

            const emailInput = document.getElementById('loginEmailInput');
            const passwordInput = document.getElementById('loginPasswordInput');

            if (!emailInput.value.trim() || !passwordInput.value) {
                showAlert('Enter your email or mobile phone number and password.');
                return;
            }

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Signing in...';
            }

            const formData = new FormData(form);

            try {
                const response = await fetchWithCsrfRetry(form.action, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    if (submitBtn) submitBtn.innerHTML = 'Success';
                    window.location.href = data.redirect || '{{ route("my-account") }}';
                    return;
                }

                // Error response
                const msg = data.message || 'We cannot find an account with that email/phone or password was incorrect.';
                showAlert(msg);

                // If user doesn't have custom password or requested OTP flow
                if (data.requires_otp_password_setup) {
                    setTimeout(() => {
                        switchLoginMethod('otp');
                    }, 1200);
                }

                if (data.show_captcha) {
                    const captchaWrapper = document.getElementById('captchaWrapper');
                    if (captchaWrapper) {
                        captchaWrapper.classList.remove('d-none');
                        renderGoogleRecaptcha();
                    }
                }

                if (window.grecaptcha && recaptchaWidgetId !== null) {
                    try {
                        window.grecaptcha.reset(recaptchaWidgetId);
                        if (tokenInput) tokenInput.value = '';
                    } catch(err){}
                }

            } catch (err) {
                console.error('Login error:', err);
                form.submit();
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<span>Sign in</span>';
                }
            }
        });
    }
});
</script>
</body>
</html>
