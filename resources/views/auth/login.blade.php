@php
    use App\Support\SiteSetting;
    $register = request('mode') === 'register';
    $needPhone = !empty($isPhoneVerificationEnabled) || SiteSetting::isPhoneVerificationEnabled();
    $needEmail = !empty($isEmailVerificationEnabled) || SiteSetting::isEmailVerificationEnabled();
    $siteName = SiteSetting::siteName() ?: 'আইডিয়া প্রকাশন';
    $modeUrl = fn (?string $mode) => request()->fullUrlWithQuery(['mode' => $mode]);

    $icon = fn (string $paths, string $class = '', int $size = 20) => new \Illuminate\Support\HtmlString('<svg class="' . $class . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>');
    $eye = $icon('<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>', 'on')
        . $icon('<path d="M9.9 5.2A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3 3.8M6.2 6.7A17 17 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 5-1.4M3 3l18 18"/>', 'off');
    $check = $icon('<path d="M5 13l4 4L19 7"/>');

    $roleCards = [
        'buyer'     => ['ক্রেতা', '<path d="M6 8h12l1 12H5L6 8zM9 8V6a3 3 0 0 1 6 0v2"/>', '#475569'],
        'author'    => ['লেখক', '<path d="M4 20l4-1L20 7l-3-3L5 16l-1 4zM14 7l3 3"/>', '#15803d'],
        'publisher' => ['প্রকাশক', '<path d="M5 21V4h14v17M3 21h18M9 8h2M13 8h2M9 12h2M13 12h2M10 21v-4h4v4"/>', '#0e7490'],
        'seller'    => ['সেলার', '<path d="M4 10v10h16V10M3 10l2-6h14l2 6a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0zM10 20v-5h4v5"/>', '#1d4ed8'],
    ];
    $chosen = isset($roleCards[$r = (string) (is_string($c = request('category', request('role'))) ? $c : '')]) ? $r : 'buyer';
@endphp
<!DOCTYPE html>
<html lang="bn" class="notranslate" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#eef3f8">
    <title>{{ $register ? 'নতুন অ্যাকাউন্ট' : 'লগইন' }} — {{ $siteName }}</title>
    <meta name="description" content="{{ $siteName }} অ্যাকাউন্টে লগইন করুন বা নতুন অ্যাকাউন্ট খুলুন।">
    <meta name="robots" content="noindex, follow">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="icon" href="{{ SiteSetting::faviconUrl() ?: asset('favicon.ico') }}">
    <link rel="preload" href="{{ asset('fonts/kalpurush/kalpurush.woff2') }}" as="font" type="font/woff2" crossorigin>
    <style>@font-face { font-family: "Kalpurush"; src: url("{{ asset('fonts/kalpurush/kalpurush.woff2') }}") format("woff2"), url("{{ asset('fonts/kalpurush/kalpurush.ttf') }}") format("truetype"); font-display: swap; }</style>
    <link rel="stylesheet" href="{{ asset('css/auth-page.css') }}?v={{ @filemtime(public_path('css/auth-page.css')) ?: 1 }}">
</head>
<body>
<main class="auth-page {{ $register ? 'is-register' : '' }}" id="authContainer">
    <a href="{{ url('/') }}" class="auth-brand">
        <img src="{{ SiteSetting::logoUrl() ?: (SiteSetting::loginLogoUrl() ?: asset('images/logo.png')) }}" alt="" data-spare="{{ asset('images/logo.png') }}" onerror="if (this.src !== this.dataset.spare) this.src = this.dataset.spare; else this.remove();">
        <span>{{ $siteName }}</span>
    </a>

    <div class="auth-card">
        <nav class="auth-tabs" aria-label="লগইন বা নতুন অ্যাকাউন্ট">
            <a href="{{ $modeUrl(null) }}" id="tabSignIn" @if (!$register) aria-current="page" @endif onclick="switchAuthMode('signin'); return false;">লগইন</a>
            <a href="{{ $modeUrl('register') }}" id="btnOpenCreateAccount" @if ($register) aria-current="page" @endif onclick="switchAuthMode('register'); return false;">নতুন অ্যাকাউন্ট</a>
        </nav>

        @php $problem = isset($errors) && $errors->any() ? $errors->first() : session('error'); @endphp
        <div id="authAlertBox" class="auth-alert {{ $problem ? '' : 'd-none' }}" role="alert"><span id="alertMessage">{{ $problem }}</span></div>
        @if (session('status'))<div class="auth-alert is-ok" role="status">{{ session('status') }}</div>@endif
        <noscript><div class="auth-alert">নতুন অ্যাকাউন্ট খুলতে ব্রাউজারের JavaScript চালু থাকতে হবে।</div></noscript>

        <div class="auth-panels">
        {{-- Sign in --}}
        <section class="auth-flow-panel {{ $register ? '' : 'active' }}" id="panelSignIn">
            <h1 class="sr">লগইন</h1>
            <div id="subPanelPasswordLogin">
                <form method="POST" action="{{ route('login') }}" id="loginForm" class="fields" novalidate>
                    @csrf
                    <div hidden aria-hidden="true">
                        <input type="text" name="website_url_hp" tabindex="-1" autocomplete="off">
                        <input type="checkbox" name="b_check_field" tabindex="-1" autocomplete="off">
                    </div>
                    <input type="hidden" name="g-recaptcha-response" id="gRecaptchaResponseInput" value="">

                    <div class="field">
                        <label for="loginEmailInput">মোবাইল নম্বর বা ই-মেইল</label>
                        <input type="text" name="email" id="loginEmailInput" class="in" value="{{ old('email') }}" maxlength="150" required autocomplete="username" autocorrect="off" autocapitalize="none" spellcheck="false">
                    </div>
                    <div class="field">
                        <div class="field-top"><label for="loginPasswordInput">পাসওয়ার্ড</label><a href="{{ route('password.request') }}">ভুলে গেছেন?</a></div>
                        <div class="pwd">
                            <input type="password" name="password" id="loginPasswordInput" class="in" required autocomplete="current-password">
                            <button type="button" class="pwd-eye-btn" aria-pressed="false" aria-label="পাসওয়ার্ড দেখুন" onclick="togglePasswordVisibility('loginPasswordInput', this)">{!! $eye !!}</button>
                        </div>
                    </div>
                    <label class="tick" for="remember"><input type="checkbox" name="remember" id="remember" value="1" @checked(old('remember'))> এই ডিভাইসে লগইন রাখুন</label>

                    {{-- Google reCAPTCHA, only after repeated wrong passwords --}}
                    <div id="captchaWrapper" class="{{ ($requiresCaptcha ?? false) ? '' : 'd-none' }}"><p class="small">আপনি মানুষ কি না, একবার যাচাই করুন</p><div id="googleRecaptchaInlineWidget"></div></div>

                    <button type="submit" class="go" id="loginSubmitBtn">লগইন করুন</button>
                    <div class="or">পাসওয়ার্ড নেই?</div>
                    <button type="button" class="plain" id="tabOtpLogin" onclick="switchLoginMethod('otp')">মোবাইলে কোড নিয়ে লগইন</button>
                </form>
            </div>

            <div id="subPanelOtpLogin" class="d-none">
                <form id="otpStepSend" class="fields" novalidate onsubmit="event.preventDefault(); sendLoginOtpAction();">
                    <p class="small">মোবাইলে ৬ সংখ্যার কোড যাবে। কোড দিয়ে নতুন পাসওয়ার্ড বানালেই লগইন হবে।</p>
                    <div class="field">
                        <label for="otpPhoneInput">মোবাইল নম্বর</label>
                        <div class="phone-field" data-phone-field>
                            <select id="otpCountryCodeSelect" aria-label="দেশের কোড">@include('partials.country-code-options')</select>
                            <input type="tel" id="otpPhoneInput" inputmode="tel" autocomplete="tel-national" maxlength="20" aria-describedby="otpPhoneHint" required>
                            <span class="phone-state">{{ $check }}</span>
                        </div>
                        <small id="otpPhoneHint" class="phone-hint" aria-live="polite"></small>
                    </div>
                    <button type="submit" class="go" id="btnSendLoginOtp">কোড পাঠান</button>
                    <button type="button" class="link-btn" onclick="switchLoginMethod('password')">পাসওয়ার্ড দিয়ে লগইন করব</button>
                </form>

                <form id="otpStepVerifySet" class="fields d-none" novalidate onsubmit="event.preventDefault(); verifyOtpAndSetPasswordAction();">
                    <p class="sent">কোড গেছে <strong id="otpTargetPhoneDisplay"></strong> নম্বরে। <button type="button" class="link-btn" onclick="resetOtpLoginStep()">নম্বর বদলান</button></p>
                    <div class="field">
                        <label for="otpVerificationCodeInput">৬ সংখ্যার কোড</label>
                        <input type="text" id="otpVerificationCodeInput" class="in otp-input" maxlength="6" inputmode="numeric" autocomplete="one-time-code" required>
                        <div class="otp-meta"><span id="otpCountdownText">আবার পাঠাতে পারবেন <span id="otpCountdownTimer"></span></span>
                            <button type="button" id="btnResendLoginOtp" class="link-btn d-none" onclick="sendLoginOtpAction(true)">কোড আসেনি, আবার পাঠান</button></div>
                    </div>
                    <div class="field">
                        <label for="otpNewPasswordInput">নতুন পাসওয়ার্ড</label>
                        <div class="pwd">
                            <input type="password" id="otpNewPasswordInput" class="in" placeholder="কমপক্ষে ৮টি অক্ষর" minlength="8" maxlength="64" autocomplete="new-password" required>
                            <button type="button" class="pwd-eye-btn" aria-pressed="false" aria-label="পাসওয়ার্ড দেখুন" onclick="togglePasswordVisibility('otpNewPasswordInput', this)">{!! $eye !!}</button>
                        </div>
                    </div>
                    <button type="submit" class="go" id="btnVerifySetPassword">পাসওয়ার্ড রেখে লগইন করুন</button>
                </form>
            </div>
        </section>

        {{-- Sign up: details, then the codes when verification is switched on. The rest is filled in on My Account → KYC. --}}
        <section class="auth-flow-panel {{ $register ? 'active' : '' }}" id="panelCreateAccount">
            <h1 class="sr">নতুন অ্যাকাউন্ট</h1>
            <form id="createAccountForm" class="fields" novalidate onsubmit="event.preventDefault(); submitAccountStep();">
                <fieldset class="role-cards wide" id="regRoleCards">
                    <legend class="sr">অ্যাকাউন্টের ধরন</legend>
                    <div class="role-cards__grid">
                        @foreach ($roleCards as $value => [$name, $paths, $colour])
                            <label class="role-card" style="--k: {{ $colour }};"><input type="radio" name="category" value="{{ $value }}" @checked($value === $chosen) onchange="onRegistrationTypeDropdownChange(this.value)"><span>{{ $icon($paths) }}{{ $name }}</span></label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="field">
                    <label for="regNameInput">নাম</label>
                    <input type="text" id="regNameInput" class="in" autocomplete="name" autocapitalize="words" maxlength="100" required>
                </div>
                <div class="field">
                    <label for="regPhoneInput">মোবাইল নম্বর</label>
                    <div class="phone-field" data-phone-field>
                        <select id="regCountryCodeSelect" aria-label="দেশের কোড">@include('partials.country-code-options')</select>
                        <input type="tel" id="regPhoneInput" inputmode="tel" autocomplete="tel-national" maxlength="20" aria-describedby="regPhoneHint" required>
                        <span class="phone-state">{{ $check }}</span>
                    </div>
                    <small id="regPhoneHint" class="phone-hint" aria-live="polite"></small>
                    <div id="phoneConflictNoticeBox" class="conflict d-none" role="status"><span id="phoneConflictMsg"></span>
                        <button type="button" class="link-btn" onclick="switchAuthModeWithPhone(document.getElementById('regPhoneInput').value)">এই নম্বরে লগইন করুন</button></div>
                </div>
                <div class="field">
                    <label for="regEmailInput">ই-মেইল</label>
                    <input type="email" id="regEmailInput" class="in" autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" maxlength="150" required>
                </div>
                <div class="field">
                    <label for="regPasswordInput">পাসওয়ার্ড</label>
                    <div class="pwd">
                        <input type="password" id="regPasswordInput" class="in" placeholder="কমপক্ষে ৮টি অক্ষর" minlength="8" maxlength="64" autocomplete="new-password" required oninput="evaluatePasswordStrength(this.value)" aria-describedby="pwdHintMsg">
                        <button type="button" class="pwd-eye-btn" aria-pressed="false" aria-label="পাসওয়ার্ড দেখুন" onclick="togglePasswordVisibility('regPasswordInput', this)">{!! $eye !!}</button>
                    </div>
                    <div class="pwd-strength-wrap is-empty" id="pwdStrengthWrapper">
                        <div class="pwd-strength-bar-bg"><div class="pwd-strength-bar-fill" id="pwdStrengthBar"></div></div>
                        <div class="pwd-strength-row"><span id="pwdHintMsg" aria-live="polite"></span><span id="pwdStrengthLabel" class="pwd-strength-label"></span></div>
                    </div>
                </div>

                <div class="field" id="captchaInlineBox">
                    <label for="captchaCodeInput">ছবির অক্ষরগুলো দেখে লিখুন</label>
                    <div class="captcha">
                        <div class="captcha-pic"><span class="spinner-border" id="captchaLoadingSpinner"></span><span class="d-none" id="captchaFailed">ছবি আসেনি</span>
                            <img alt="ছবিতে লেখা পাঁচটি অক্ষর" id="captchaImageElement" class="d-none" draggable="false" width="138" height="46"></div>
                        <button type="button" class="captcha-new" id="btnRefreshCaptcha" onclick="refreshCaptchaChallenge()" aria-label="অন্য ছবি দিন" title="অন্য ছবি দিন">{{ $icon('<path d="M20 11a8 8 0 1 0-2.3 6.2M20 4v7h-7"/>') }}</button>
                        <input type="text" id="captchaCodeInput" class="in" maxlength="8" autocomplete="off" autocorrect="off" autocapitalize="characters" spellcheck="false" required oninput="onCaptchaInput(this)">
                    </div>
                    <input type="hidden" id="captchaTokenInput" value="">
                </div>
                <div class="send"><button type="submit" class="go" id="btnContinueReg">{{ $needPhone || $needEmail ? 'এগিয়ে যান' : 'অ্যাকাউন্ট খুলুন' }}</button></div>
                <p class="small wide">অ্যাকাউন্ট খুললে <a href="{{ route('terms') }}" target="_blank" rel="noopener">শর্ত</a> ও <a href="{{ route('privacy') }}" target="_blank" rel="noopener">গোপনীয়তা নীতি</a> মেনে নিচ্ছেন।</p>
            </form>
        </section>

        <section class="auth-flow-panel" id="panelVerify">
            <h1 class="sr">কোড দিয়ে যাচাই</h1>
            <div class="otp-pair {{ $needPhone && $needEmail ? 'is-two' : '' }}">
                @foreach (['phone' => ['মোবাইলে পাঠানো কোড', 'displayMobileTarget', 'sendPhoneCode'], 'email' => ['ই-মেইলে পাঠানো কোড', 'displayEmailTarget', 'sendEmailCode']] as $kind => [$label, $target, $send])
                    <div class="otp-block field" id="{{ $kind }}OtpBlock">
                        <div class="otp-block-head"><label for="{{ $kind }}OtpInput"><small>{{ $label }}</small><strong id="{{ $target }}"></strong></label>
                            <button type="button" class="link-btn" onclick="goToStep(1)">বদলান</button></div>
                        <input type="text" id="{{ $kind }}OtpInput" class="in otp-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6">
                        <div class="otp-meta"><span class="otp-done d-none" id="{{ $kind }}OtpDone">যাচাই হয়েছে</span><span id="{{ $kind }}OtpTimer"></span>
                            <button type="button" id="{{ $kind }}OtpResend" class="link-btn d-none" onclick="{{ $send }}()">আবার পাঠান</button></div>
                    </div>
                @endforeach
            </div>
            <button type="button" class="go" id="btnFinishRegistration" onclick="finishRegistration()">যাচাই করে অ্যাকাউন্ট খুলুন</button>
            <p class="small" style="margin-top: 10px; text-align: center;">কোড আসছে না? <a href="https://wa.me/88{{ preg_replace('/^88/', '', preg_replace('/\D/', '', SiteSetting::whatsappNumber())) }}?text={{ rawurlencode('অ্যাকাউন্ট খোলার কোড আসছে না') }}" target="_blank" rel="noopener noreferrer" id="whatsappSupportBtn">হোয়াটসঅ্যাপে জানান</a></p>
        </section>
        </div>
    </div>

    <footer class="auth-foot"><a href="{{ route('contact') }}">সাহায্য</a></footer>
</main>

<script>
if (window.caches) caches.delete('idea-pos-1');   // the counter's page kept for working without internet belongs to who was signed in
window.isEmailVerificationEnabled = {{ $needEmail ? 'true' : 'false' }};
window.isPhoneVerificationEnabled = {{ $needPhone ? 'true' : 'false' }};
const SITE_NAME = @json($siteName);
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
    captcha_at: 0,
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
            captcha_at: regData.captcha_at,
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
                regData.captcha_at = parsed.captcha_at || 0;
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

function goToStep(step) {
    hideAlert();
    const box = document.querySelector('.auth-card');
    document.querySelectorAll('.auth-flow-panel').forEach(p => p.classList.remove('active'));
    if (step === 2) {
        document.getElementById('panelVerify').classList.add('active');
        const first = [document.getElementById('phoneOtpInput'), document.getElementById('emailOtpInput')]
            .find(el => el && !el.closest('.otp-block').classList.contains('d-none') && !el.disabled);
        setTimeout(() => first && first.focus(), 80);
    } else {
        document.getElementById('panelCreateAccount').classList.add('active');
        syncCaptchaBox();
    }
    if (box && box.getBoundingClientRect().top < 0) box.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function getRole() {
    const v = document.querySelector('#regRoleCards input:checked')?.value;
    return REG_ROLES.includes(v) ? v : 'buyer';
}

function setRole(role) {
    if (!REG_ROLES.includes(role)) role = 'buyer';
    const el = document.querySelector(`#regRoleCards input[value="${role}"]`);
    if (el) el.checked = true;
    regData.category = role;
}

function onRegistrationTypeDropdownChange(role) {
    setRole(role);
    saveRegState();
}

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
    const register = mode === 'register';
    document.querySelectorAll('.auth-flow-panel').forEach(p => p.classList.remove('active'));
    document.getElementById('authContainer').classList.toggle('is-register', register);
    document.getElementById(register ? 'panelCreateAccount' : 'panelSignIn').classList.add('active');
    [['tabSignIn', !register], ['btnOpenCreateAccount', register]].forEach(([id, on]) => {
        const tab = document.getElementById(id);
        if (on) tab.setAttribute('aria-current', 'page'); else tab.removeAttribute('aria-current');
    });
    document.title = (register ? 'নতুন অ্যাকাউন্ট' : 'লগইন') + ' — ' + SITE_NAME;
    const url = new URL(location.href);
    if (register) url.searchParams.set('mode', 'register'); else url.searchParams.delete('mode');
    history.replaceState(null, '', url);

    if (register) {
        restoreRegState();
        updateCategoryBanner();
        syncCaptchaBox();
    }
}

function togglePasswordVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show);
    btn.setAttribute('aria-label', show ? 'পাসওয়ার্ড লুকান' : 'পাসওয়ার্ড দেখুন');
}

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
        if (hint) hint.textContent = '';
        return;
    }

    const hasLength = pwd.length >= 8;
    const hasUpper = /[A-Z]/.test(pwd);
    const hasLower = /[a-z]/.test(pwd);
    const hasNumber = /[0-9]/.test(pwd);
    const hasSpecial = /[^A-Za-z0-9]/.test(pwd);

    const missing = passwordMisses(pwd);
    hint.textContent = missing.length ? 'আরও লাগবে: ' + missing.join(', ') : '';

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
        label.textContent = 'খুব দুর্বল';
        label.style.color = '#dc2626';
    } else if (score < 50) {
        bar.style.width = score + '%';
        bar.style.backgroundColor = '#ea580c';
        label.textContent = 'দুর্বল';
        label.style.color = '#ea580c';
    } else if (score < 75) {
        bar.style.width = score + '%';
        bar.style.backgroundColor = '#d97706';
        label.textContent = 'মোটামুটি';
        label.style.color = '#d97706';
    } else if (score < 90 || missing.length > 0) {
        bar.style.width = score + '%';
        bar.style.backgroundColor = '#2563eb';
        label.textContent = 'ভালো';
        label.style.color = '#2563eb';
    } else {
        bar.style.width = '100%';
        bar.style.backgroundColor = '#059669';
        label.textContent = 'শক্ত';
        label.style.color = '#059669';
    }
}

/** One line at the top of the card, for what belongs to no single field. */
function showAlert(msg) {
    const box = document.getElementById('authAlertBox');
    document.getElementById('alertMessage').textContent = msg;
    box.classList.remove('d-none');
    if (box.getBoundingClientRect().top < 0) box.scrollIntoView({ block: 'center' });
}

function hideAlert() {
    document.getElementById('authAlertBox').classList.add('d-none');
    document.querySelectorAll('.field-error').forEach(e => e.remove());
    document.querySelectorAll('.in[aria-invalid]').forEach(e => { e.removeAttribute('aria-invalid'); e.removeAttribute('aria-errormessage'); });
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
let captchaTimer = null;

function onCaptchaInput(el) {
    el.value = el.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
}

function showCaptcha(token, image, seconds) {
    const img = document.getElementById('captchaImageElement');
    document.getElementById('captchaTokenInput').value = token;
    document.getElementById('captchaCodeInput').value = '';
    img.src = image;
    img.classList.remove('d-none');
    document.getElementById('captchaFailed').classList.add('d-none');
    // a picture that has run out is changed before it is answered
    clearTimeout(captchaTimer);
    captchaTimer = setTimeout(() => { if (!regData.captcha_proof_token) loadCaptchaChallenge(true); }, Math.max(30, (seconds || 300) - 15) * 1000);
}

async function loadCaptchaChallenge(force = false) {
    if (isCaptchaLoading || (!force && document.getElementById('captchaTokenInput').value)) return;
    const img = document.getElementById('captchaImageElement');
    const spinner = document.getElementById('captchaLoadingSpinner');
    const button = document.getElementById('btnRefreshCaptcha');
    isCaptchaLoading = true;
    img.classList.add('d-none');
    document.getElementById('captchaFailed').classList.add('d-none');
    spinner.classList.remove('d-none');
    button.classList.add('spinning');
    try {
        const data = await (await fetchWithCsrfRetry('{{ route("auth.captcha.generate") }}', { method: 'GET', cache: 'no-store' })).json();
        if (!data.token || !data.image) throw new Error('no picture');
        showCaptcha(data.token, data.image, data.expires_in);
    } catch (e) {
        document.getElementById('captchaTokenInput').value = '';
        document.getElementById('captchaFailed').classList.remove('d-none');
    } finally {
        spinner.classList.add('d-none');
        button.classList.remove('spinning');
        isCaptchaLoading = false;
    }
}

function refreshCaptchaChallenge() {
    hideAlert();
    loadCaptchaChallenge(true);
    document.getElementById('captchaCodeInput').focus();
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
    if (res.status === 429 && !/[\u0980-\u09FF]/.test(data.message || '')) data.message = 'অল্প সময়ে অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার চেষ্টা করুন।';
    if (data.redirect && res.status === 423) window.location.href = data.redirect;
    return { ok: res.ok && data.success !== false, status: res.status, data };
}

/** Says what is wrong right under its field. */
function fieldError(id, msg) {
    const el = document.getElementById(id);
    const field = el.closest('.field');
    field.querySelectorAll('.field-error').forEach(e => e.remove());
    const note = document.createElement('small');
    note.className = 'field-error';
    note.id = id + 'Error';
    note.setAttribute('role', 'alert');
    note.textContent = msg;
    field.appendChild(note);
    el.setAttribute('aria-invalid', 'true');
    el.setAttribute('aria-errormessage', note.id);
    el.focus();
    return false;
}

function setBusy(btn, busy, html) {
    if (!btn) return;
    if (busy) {
        btn.dataset.html = btn.dataset.html || btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border " role="status"></span><span>' + html + '</span>';
    } else {
        btn.disabled = false;
        if (btn.dataset.html) btn.innerHTML = btn.dataset.html;
    }
}

function passwordMisses(pwd) {
    return [[pwd.length >= 8, '৮টি অক্ষর'], [/[A-Z]/.test(pwd), 'বড় হাতের অক্ষর (A-Z)'], [/[a-z]/.test(pwd), 'ছোট হাতের অক্ষর (a-z)'], [/[0-9]/.test(pwd), 'সংখ্যা (0-9)'],
        [/[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(pwd), 'চিহ্ন (@ # !)']].filter(([ok]) => !ok).map(([, word]) => word);
}

function passwordProblem(pwd) {
    if (pwd.length > 64) return 'পাসওয়ার্ড ৬৪ অক্ষরের বেশি হবে না।';
    const miss = passwordMisses(pwd);
    return miss.length ? 'পাসওয়ার্ডে লাগবে: ' + miss.join(', ') : '';
}

/** A picture solved over an hour ago is asked again here, in step 1, never after the codes. */
function dropOldCaptcha() {
    if (!regData.captcha_proof_token || Date.now() - regData.captcha_at < 3600000) return;
    regData.captcha_proof_token = '';
    ['captchaTokenInput', 'captchaCodeInput'].forEach(id => { document.getElementById(id).value = ''; });
}

/** The CAPTCHA is asked once: hidden after it is solved, back when the server wants a new one. */
function syncCaptchaBox() {
    dropOldCaptcha();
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
        msgEl.textContent = msg || 'এই নম্বরে আগেই অ্যাকাউন্ট আছে।';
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

    const name = (document.getElementById('regNameInput')?.value || '').trim();
    const email = (document.getElementById('regEmailInput')?.value || '').trim().toLowerCase();
    const pwd = document.getElementById('regPasswordInput')?.value || '';
    const role = getRole();

    if (!name) return fieldError('regNameInput', 'আপনার নাম লিখুন।');
    const phoneCheck = Phone.validateField(document.getElementById('regPhoneInput'), document.getElementById('regCountryCodeSelect'), document.getElementById('regPhoneHint'));
    if (!phoneCheck.ok) return;
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) return fieldError('regEmailInput', 'সঠিক ইমেইল লিখুন।');
    const pwdMsg = passwordProblem(pwd);
    evaluatePasswordStrength(pwd);      // lists what is missing
    if (pwdMsg) return fieldError('regPasswordInput', pwd && pwd.length <= 64 ? 'উপরের জিনিসগুলো পাসওয়ার্ডে যোগ করুন।' : (pwd ? pwdMsg : 'পাসওয়ার্ড লিখুন।'));

    syncCaptchaBox();
    const captchaCode = (document.getElementById('captchaCodeInput')?.value || '').trim();
    if (!regData.captcha_proof_token && !captchaCode) return fieldError('captchaCodeInput', 'ছবির অক্ষরগুলো দেখে লিখুন।');

    // a changed number or email needs its own code again
    if (regData.phone !== phoneCheck.value || regData.countryCode !== phoneCheck.code) regData.phoneVerified = false;
    if (regData.email !== email) regData.emailVerified = false;

    const btn = document.getElementById('btnContinueReg');
    let leaving = false;
    setBusy(btn, true, 'দেখা হচ্ছে…');
    try {
        const [conflict, pass] = await Promise.all([
            postJson('{{ route("register.check-phone") }}', { phone: phoneCheck.value, country_code: phoneCheck.code, role, email }),
            postJson('{{ route("register.check-password") }}', { password: pwd, name, email, phone: phoneCheck.value }),
        ]);
        if (conflict.data.email_taken) return fieldError('regEmailInput', conflict.data.message);
        if (conflict.data.exists && !conflict.data.can_upgrade) {
            showPhoneConflictAction(phoneCheck.value, conflict.data.message);
            return;
        }
        if (pass.data.ok === false) return fieldError('regPasswordInput', pass.data.message || 'আরও শক্ত পাসওয়ার্ড দিন।');

        if (!regData.captcha_proof_token) {
            const cap = await postJson('{{ route("auth.captcha.verify") }}', {
                captcha_token: document.getElementById('captchaTokenInput')?.value || '',
                captcha_code: captchaCode,
            });
            if (cap.status === 429 || cap.status >= 500) {      // not a wrong answer: the picture still counts
                showAlert(cap.data.message && cap.status === 429 ? cap.data.message : 'এখন যাচাই করা যাচ্ছে না। একটু পরে আবার চেষ্টা করুন।');
                return;
            }
            if (!cap.ok || !cap.data.proof_token) {
                if (cap.data.fresh_token) showCaptcha(cap.data.fresh_token, cap.data.fresh_image); else loadCaptchaChallenge(true);
                fieldError('captchaCodeInput', cap.data.message || 'অক্ষর মেলেনি। নতুন ছবি দেখে আবার লিখুন।');
                return;
            }
            regData.captcha_proof_token = cap.data.proof_token;
            regData.captcha_at = Date.now();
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
        // everything was verified before (the page had been reloaded): nothing left to type
        if ((!NEED_PHONE_CODE || regData.phoneVerified) && (!NEED_EMAIL_CODE || regData.emailVerified)) leaving = await createAccount();
    } catch (e) {
        console.error('Sign-up step 1:', e);
        showAlert('সংযোগ পাওয়া যাচ্ছে না। আবার চেষ্টা করুন।');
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
        if (input && !done) { input.value = ''; }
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
        if (timer) timer.textContent = 'আবার পাঠাতে পারবেন ' + formatTimerDisplay(sec);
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
        signup: true,
    });
    if (r.ok && r.data.verified) { regData.phoneVerified = true; markOtpDone('phone', true); return true; }
    if (r.data.cooldown) startOtpTimer('phone', r.data.cooldown);
    if (!r.ok) { showAlert(r.data.message || 'কোড পাঠানো যায়নি।'); return false; }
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
    if (!r.ok) { showAlert(r.data.message || 'ইমেইলের কোড পাঠানো যায়নি।'); return false; }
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
            return fieldError(kind + 'OtpInput', kind === 'phone' ? 'মোবাইলে আসা ৬ সংখ্যার কোড দিন।' : 'ইমেইলে আসা ৬ সংখ্যার কোড দিন।');
        }
    }

    const btn = document.getElementById('btnFinishRegistration');
    let leaving = false;
    finishing = true;
    setBusy(btn, true, 'যাচাই হচ্ছে…');
    try {
        for (const kind of need) {
            const input = document.getElementById(kind + 'OtpInput');
            const r = kind === 'phone'
                ? await postJson('{{ route("register.verify-otp") }}', { phone: regData.phone, country_code: regData.countryCode || '+880', otp: input.value })
                : await postJson('{{ route("register.verify-email-otp") }}', { email: regData.email, otp: input.value });
            if (!r.ok) {
                fieldError(kind + 'OtpInput', r.data.message || 'কোড ভুল বা মেয়াদ শেষ।');
                input.select();
                return;
            }
            regData[kind + 'Verified'] = true;
            markOtpDone(kind, true);
        }
        setBusy(btn, false);
        setBusy(btn, true, 'অ্যাকাউন্ট খোলা হচ্ছে…');
        leaving = await createAccount();
    } catch (e) {
        console.error('Sign-up step 2:', e);
        showAlert('সংযোগ পাওয়া যাচ্ছে না। আবার চেষ্টা করুন।');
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
    showAlert(d.message || 'অ্যাকাউন্ট খোলা যায়নি। আবার চেষ্টা করুন।');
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
    const otp = method === 'otp';
    document.getElementById('subPanelPasswordLogin').classList.toggle('d-none', otp);
    document.getElementById('subPanelOtpLogin').classList.toggle('d-none', !otp);
    if (!otp) return;
    // the number typed for the password is used here too
    const typed = document.getElementById('loginEmailInput').value.trim();
    const phone = document.getElementById('otpPhoneInput');
    if (typed && !typed.includes('@') && !phone.value) phone.value = typed;
    if (phone._phoneCheck && phone.value) phone._phoneCheck();
    phone.focus();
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
    const paint = () => { if (timerSpan) timerSpan.textContent = formatTimerDisplay(remaining); };
    paint();

    otpCountdownInterval = setInterval(() => {
        remaining--;
        paint();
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
        if (!checked.ok) return;
        rawPhone = checked.value;
        countryCode = checked.code;
    }

    const btn = isResend ? document.getElementById('btnResendLoginOtp') : document.getElementById('btnSendLoginOtp');
    const originalText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border " role="status"></span> কোড যাচ্ছে…';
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
            currentOtpPhone = rawPhone;
            document.getElementById('otpStepSend')?.classList.add('d-none');
            document.getElementById('otpStepVerifySet')?.classList.remove('d-none');
            const targetDisplay = document.getElementById('otpTargetPhoneDisplay');
            if (targetDisplay) targetDisplay.textContent = data.phone || rawPhone;
            startOtpCountdown(data.countdown || 120);
            setTimeout(() => document.getElementById('otpVerificationCodeInput')?.focus(), 200);
            return;
        }

        showAlert(data.message || 'কোড পাঠানো যায়নি। আবার চেষ্টা করুন।');
    } catch (err) {
        console.error('Send OTP error:', err);
        showAlert('সার্ভারে সংযোগ হয়নি। আবার চেষ্টা করুন।');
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
    const otpCode = codeInput.value = normalizeDigits(codeInput.value);
    const password = document.getElementById('otpNewPasswordInput').value;
    if (otpCode.length !== 6) return fieldError('otpVerificationCodeInput', 'মোবাইলে পাঠানো ৬ সংখ্যার কোডটি লিখুন।');
    const problem = passwordProblem(password);
    if (problem) return fieldError('otpNewPasswordInput', problem);

    let leaving = false;
    const btn = document.getElementById('btnVerifySetPassword');
    const originalText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border " role="status"></span> যাচাই হচ্ছে…';
    }

    try {
        const formData = new FormData();
        formData.append('phone', currentOtpPhone);
        formData.append('otp', otpCode);
        formData.append('password', password);
        formData.append('password_confirmation', password);

        const res = await fetchWithCsrfRetry('{{ route("login.otp.verify-set-password") }}', {
            method: 'POST',
            body: formData
        });

        const data = await res.json();

        if (res.ok && data.success) {
            leaving = true;
            window.location.href = data.redirect_url || '{{ route("my-account") }}';
            return;
        }

        showAlert(data.message || 'কোড মেলেনি। আবার দেখে লিখুন।');
    } catch (err) {
        console.error('Verify OTP error:', err);
        showAlert('সার্ভারে সমস্যা হয়েছে, আবার চেষ্টা করুন।');
    } finally {
        if (btn && !leaving) {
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

    // on a phone the keyboard would jump up and hide the page
    if (initialMode !== 'register' && initialTab !== 'otp' && matchMedia('(pointer: fine)').matches) document.getElementById('loginEmailInput').focus();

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

            hideAlert();
            if (!emailInput.value.trim()) return fieldError('loginEmailInput', 'মোবাইল নম্বর বা ই-মেইল লিখুন।');
            if (!passwordInput.value) return fieldError('loginPasswordInput', 'পাসওয়ার্ড লিখুন।');
            let leaving = false;

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border " role="status"></span> লগইন হচ্ছে…';
            }

            const formData = new FormData(form);

            try {
                const response = await fetchWithCsrfRetry(form.action, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    leaving = true;
                    window.location.href = data.redirect || '{{ route("my-account") }}';
                    return;
                }

                // Error response
                const msg = data.message || 'ইমেইল/মোবাইল বা পাসওয়ার্ড মেলেনি।';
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
                showAlert('সংযোগ পাওয়া যাচ্ছে না। একটু পরে আবার চেষ্টা করুন।');
            } finally {
                if (submitBtn && !leaving) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'লগইন করুন';
                }
            }
        });
    }
});
</script>
</body>
</html>
