<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\AccountVerificationMail;
use App\Models\RegistrationAuditLog;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\CaptchaService;
use App\Services\SecurityAuditService;
use App\Services\SmsService;
use App\Support\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class RegistrationController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    /**
     * Convert Bengali digits to English digits
     */
    protected function normalizeBnToEn(string $str): string
    {
        $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
        $en = ['0','1','2','3','4','5','6','7','8','9'];
        return str_replace($bn, $en, $str);
    }

    // Show registration type selection page — Redirects to single unified registration
    public function choose()
    {
        return redirect()->route('login', ['mode' => 'register']);
    }

    // Show a specific registration form
    public function showForm(string $type)
    {
        $allowed = ['seller', 'publisher', 'author', 'buyer'];
        abort_unless(in_array($type, $allowed), 404);
        if ($type === 'author') {
            return app(\Modules\Author\Http\Controllers\Frontend\AuthorController::class)->register();
        }
        if ($type === 'publisher') {
            return app(\Modules\Publisher\Http\Controllers\Frontend\PublisherController::class)->register();
        }
        return view("auth.register-{$type}");
    }

    // Send Email verification OTP for registration
    public function sendEmailOtp(Request $request)
    {
        if (!SiteSetting::isEmailVerificationEnabled()) {
            return response()->json([
                'success'  => true,
                'bypassed' => true,
                'message'  => 'Email verification is currently disabled in site settings.',
            ]);
        }

        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($request->input('email')));

        // Check if email already registered
        $existing = User::where('email', $email)->first();
        if ($existing) {
            RegistrationAuditLog::recordEvent('email_otp_sent', false, [
                'email'         => $email,
                'error_message' => 'Email already registered',
            ]);

            return response()->json([
                'success'        => false,
                'already_exists' => true,
                'message'        => 'এই ই-মেইলে আগেই অ্যাকাউন্ট আছে। লগইন করুন।',
                'login_url'      => route('login'),
            ], 422);
        }

        // Rate limiting cooldown per email
        $cooldownKey = 'reg_email_cooldown_' . md5($email);
        if (Cache::has($cooldownKey)) {
            $remaining = Cache::get($cooldownKey) - time();
            return response()->json([
                'success'  => false,
                'message'  => \App\Support\Bn::num(max(1, $remaining)) . ' সেকেন্ড পরে আবার কোড চাইতে পারবেন।',
                'cooldown' => max(1, $remaining),
            ], 429);
        }

        // Generate 6-digit OTP using cryptographically secure random_int
        $cacheKey = 'reg_email_otp_' . md5($email);
        $otpCode = $this->signupCode($cacheKey, 'reg_email_fails_' . md5($email));
        Cache::put($cacheKey, $otpCode, now()->addMinutes(self::CODE_MINUTES));
        Cache::put($cooldownKey, time() + 120, now()->addSeconds(120));

        // Dispatch email
        try {
            Mail::to($email)->send(new AccountVerificationMail($email, $otpCode, self::CODE_MINUTES));
        } catch (\Throwable $e) {
            Log::error('Registration Email OTP dispatch failed: ' . $e->getMessage());
            Cache::forget($cooldownKey);

            return response()->json(['success' => false, 'message' => 'ই-মেইলে কোড পাঠানো যায়নি। ঠিকানাটা দেখে আবার চেষ্টা করুন।'], 422);
        }

        RegistrationAuditLog::recordEvent('email_otp_sent', true, [
            'email' => $email,
        ]);

        $responseData = [
            'success'  => true,
            'message'  => 'ই-মেইলে ৬ সংখ্যার কোড পাঠানো হয়েছে। মেয়াদ ১০ মিনিট।',
            'cooldown' => 120,
        ];

        // the code never goes to the browser; on a developer machine it is written to the log instead
        if (app()->environment('local')) {
            Log::info("[local] sign-up email code for {$email}: {$otpCode}");
        }

        return response()->json($responseData);
    }

    /** How long a sign-up code counts: an SMS can take a few minutes to arrive. */
    private const CODE_MINUTES = 10;

    /**
     * The code to send: the one still waiting, so that a late first message is not made useless by asking again;
     * otherwise a new one, with its own five tries.
     */
    private function signupCode(string $codeKey, string $failKey): string
    {
        $waiting = Cache::get($codeKey);
        if ($waiting && (int) Cache::get($failKey, 0) < 5) {
            return (string) $waiting;
        }
        Cache::forget($failKey);

        return (string) random_int(100000, 999999);
    }

    // Verify Email OTP for registration
    public function verifyEmailOtp(Request $request)
    {
        if (!SiteSetting::isEmailVerificationEnabled()) {
            return response()->json([
                'success'  => true,
                'bypassed' => true,
                'message'  => 'Email verification is currently disabled.',
            ]);
        }

        $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'otp'   => ['required', 'string', 'min:4', 'max:10'],
        ]);

        $email = strtolower(trim($request->input('email')));
        $rawOtp = $this->normalizeBnToEn(trim($request->input('otp')));
        $cleanOtp = preg_replace('/[^\d]/', '', $rawOtp);

        $failCountKey = 'reg_email_fails_' . md5($email);
        $fails = (int) Cache::get($failCountKey, 0);
        if ($fails >= 5) {
            Cache::forget('reg_email_otp_' . md5($email));
            return response()->json([
                'success' => false,
                'message' => 'অনেকবার ভুল হয়েছে। নতুন কোড নিন।',
            ], 422);
        }

        $cacheKey = 'reg_email_otp_' . md5($email);
        $cachedOtp = Cache::get($cacheKey);

        if (!$cachedOtp || $cleanOtp !== (string) $cachedOtp) {
            Cache::put($failCountKey, $fails + 1, now()->addMinutes(10));
            return response()->json([
                'success' => false,
                'message' => 'কোড ভুল, নয়তো মেয়াদ শেষ।',
            ], 422);
        }

        // Mark as verified in session
        Cache::forget($cacheKey);
        Cache::forget($failCountKey);
        session([
            'email_verified_' . md5($email) => true,
            'otp_verified_email' => $email,
        ]);

        RegistrationAuditLog::recordEvent('email_otp_verified', true, [
            'email' => $email,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Email address verified successfully!',
        ]);
    }

    /**
     * Check if a phone number already exists (Conflict Detection for real-time validation).
     */
    /**
     * Check the number against its country code (digits, operator, code typed twice, BD number with another
     * country picked, placeholder digits) and rewrite it in one canonical form, so every step stores the same number.
     */
    private function canonicalPhone(Request $request): void
    {
        $r = \App\Support\PhoneRules::check((string) $request->input('phone'), (string) $request->input('country_code'));
        if (!$r['ok']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phone' => $r['message']]);
        }
        $request->merge(['phone' => $r['local'], 'country_code' => $r['code']]);
    }

    /**
     * Sign-up step 1: the full password rule (common, breached, contains name/email/phone) is checked
     * before any code is sent, so nobody verifies a number only to be told the password will not do.
     */
    public function checkPassword(Request $request)
    {
        $request->validate([
            'password' => ['required', 'string', 'max:128'],
            'name'     => ['nullable', 'string', 'max:255'],
            'email'    => ['nullable', 'string', 'max:255'],
            'phone'    => ['nullable', 'string', 'max:25'],
        ]);

        $v = \Illuminate\Support\Facades\Validator::make($request->only('password'), [
            'password' => ['min:8', new StrongPassword([
                'name'  => (string) $request->input('name'),
                'email' => (string) $request->input('email'),
                'phone' => (string) $request->input('phone'),
            ])],
        ]);

        return response()->json($v->fails()
            ? ['ok' => false, 'message' => $v->errors()->first('password')]
            : ['ok' => true]);
    }

    public function checkPhoneConflict(Request $request)
    {
        $request->validate([
            'phone'        => ['required', 'string', 'max:25'],
            'country_code' => ['nullable', 'string', 'max:10'],
            'category'     => ['nullable', 'string', 'max:50'],
            'role'         => ['nullable', 'string', 'max:50'],
            'email'        => ['nullable', 'string', 'max:255'],
        ]);

        $this->canonicalPhone($request);
        $pInfo = \App\Support\PhoneNormalizer::normalize($request->input('phone'), $request->input('country_code'));
        $localPhone = $pInfo['local_phone'];
        $formattedPhone = $pInfo['formatted_phone'];
        $queryPhones = $pInfo['query_phones'];
        $category = $request->input('category') ?: $request->input('role');

        $existing = User::where(function ($q) use ($queryPhones, $pInfo) {
            $q->whereIn('phone', $queryPhones);
            if ($pInfo['is_bd'] && strlen($pInfo['core']) === 10) {
                $q->orWhere('phone', 'LIKE', '%' . $pInfo['core']);
            }
        })->first();

        // An e-mail of someone else's account would be refused at the very end: say so before a code is sent
        $email = strtolower(trim((string) $request->input('email')));
        if ($email !== '' && User::where('email', $email)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
            return response()->json([
                'exists'      => (bool) $existing,
                'can_upgrade' => false,
                'email_taken' => true,
                'message'     => 'এই ই-মেইলে আগেই অ্যাকাউন্ট আছে। লগইন করুন, বা অন্য ই-মেইল দিন।',
            ]);
        }

        if ($existing) {
            $hasPassword = !empty($existing->password);
            $isVerified = !empty($existing->phone_verified_at);
            $isCustomer = in_array($existing->role, [User::ROLE_BUYER, User::ROLE_CUSTOMER, null, ''], true);
            $isApplyingRole = in_array($category, ['author', 'publisher', 'seller'], true);

            // If user is a customer/buyer applying to be an author or publisher
            if ($isCustomer && $isApplyingRole) {
                $roleLabel = ($category === 'author' ? 'Author' : ($category === 'publisher' ? 'Publisher' : 'Seller'));
                return response()->json([
                    'exists'        => true,
                    'can_upgrade'   => true,
                    'has_password'  => $hasPassword,
                    'is_verified'   => $isVerified,
                    'phone'         => $localPhone,
                    'message'       => 'এই নম্বরে ক্রেতা অ্যাকাউন্ট আছে। কোড দিয়ে যাচাই করলে একই অ্যাকাউন্ট ' . ($category === 'author' ? 'লেখক' : ($category === 'publisher' ? 'প্রকাশক' : 'সেলার')) . ' হিসেবে চলবে।',
                    'login_url'     => route('login'),
                    'forgot_url'    => route('password.request'),
                ]);
            }
            
            $msg = ($hasPassword && $isVerified)
                ? 'এই নম্বরে আগেই অ্যাকাউন্ট আছে। লগইন করুন।'
                : 'এই নম্বরে আগেই অ্যাকাউন্ট আছে। ওটিপি দিয়ে লগইন করুন।';

            return response()->json([
                'exists'        => true,
                'can_upgrade'   => false,
                'has_password'  => $hasPassword,
                'is_verified'   => $isVerified,
                'phone'         => $localPhone,
                'message'       => $msg,
                'login_url'     => route('login'),
                'forgot_url'    => route('password.request'),
            ]);
        }

        return response()->json([
            'exists'       => false,
            'can_upgrade'  => false,
            'has_password' => false,
            'is_verified'  => false,
            'phone'        => $localPhone,
            'message'      => 'Number is available.',
        ]);
    }

    // Send SMS verification OTP for registration
    public function sendOtp(Request $request)
    {
        $request->validate([
            'phone'          => ['required', 'string', 'max:25'],
            'country_code'   => ['nullable', 'string', 'max:10'],
            'allow_existing' => ['nullable', 'boolean'],
            'purpose'        => ['nullable', 'string', 'max:50'],
            'category'       => ['nullable', 'string', 'max:50'],
        ]);

        $this->canonicalPhone($request);
        $pInfo = \App\Support\PhoneNormalizer::normalize($request->input('phone'), $request->input('country_code'));
        $localPhone = $pInfo['local_phone'];
        $formattedPhone = $pInfo['formatted_phone'];
        $fullPhone = $formattedPhone;
        $cleanDigits = $pInfo['core'];
        $queryPhones = $pInfo['query_phones'];
        $category = $request->input('category');
        $purpose = $request->input('purpose');

        // Check if user already exists across all potential formats
        $existing = User::where(function ($q) use ($queryPhones, $pInfo) {
            $q->whereIn('phone', $queryPhones);
            if ($pInfo['is_bd'] && strlen($pInfo['core']) === 10) {
                $q->orWhere('phone', 'LIKE', '%' . $pInfo['core']);
            }
        })->first();

        $isRoleRegistration = in_array($category, ['author', 'publisher', 'seller'], true) 
            || in_array($purpose, ['author', 'publisher', 'seller', 'library', 'upgrade', 'event_registration', 'auth_gate'], true);

        $allowExisting = $request->boolean('allow_existing') 
            || $isRoleRegistration 
            || ($existing && in_array($existing->role, [User::ROLE_BUYER, User::ROLE_CUSTOMER, null, ''], true));

        if ($existing) {
            // Block admin/staff accounts from public re-registration
            if ($existing->role === User::ROLE_ADMIN || $existing->role === User::ROLE_SUB_ADMIN) {
                return response()->json([
                    'success'        => false,
                    'already_exists' => true,
                    'is_admin'       => true,
                    'message'        => 'এই নম্বরটি কর্মীর অ্যাকাউন্টের।',
                    'login_url'      => route('login'),
                ], 422);
            }

            // If user already has the exact approved role requested
            if ($category && $existing->role === $category && $existing->reg_status === User::STATUS_APPROVED) {
                $roleLabel = ($category === 'author' ? 'Author' : ($category === 'publisher' ? 'Publisher' : ucfirst($category)));
                return response()->json([
                    'success'        => false,
                    'already_exists' => true,
                    'message'        => 'এই নম্বরে আগেই অনুমোদিত অ্যাকাউন্ট আছে। লগইন করুন।',
                    'login_url'      => route('login'),
                    'forgot_url'     => route('password.request'),
                ], 200);
            }

            // Only block if strictly general duplicate buyer registration without allow_existing
            if (!$allowExisting) {
                RegistrationAuditLog::recordEvent('phone_otp_sent', false, [
                    'phone'         => $fullPhone,
                    'error_message' => 'Phone already registered',
                ]);

                return response()->json([
                    'success'        => false,
                    'already_exists' => true,
                    'message'        => 'এই নম্বরে আগেই অ্যাকাউন্ট আছে। লগইন করুন।',
                    'phone'          => $localPhone,
                    'login_url'      => route('login'),
                    'forgot_url'     => route('password.request'),
                ], 200);
            }
        }

        // The sign-up page went back and forward, or was opened again: no second message for what is done or on its way
        $cooldownKey = 'reg_phone_cooldown_' . md5($fullPhone);
        if ($request->boolean('signup')) {
            if (session('phone_verified_' . md5($fullPhone))) {
                return response()->json(['success' => true, 'verified' => true, 'phone' => $localPhone, 'message' => 'নম্বরটি যাচাই হয়েছে।']);
            }
            $left = (int) Cache::get($cooldownKey, 0) - time();
            if ($left > 0 && Cache::has('reg_otp_' . md5($fullPhone))) {
                return response()->json(['success' => true, 'cooldown' => $left, 'phone' => $localPhone, 'message' => 'কোড আগেই পাঠানো হয়েছে।']);
            }
        }

        // Rate limiting cooldown per phone
        if (Cache::has($cooldownKey)) {
            $remaining = Cache::get($cooldownKey) - time();
            if ($remaining > 0) {
                return response()->json([
                    'success'  => false,
                    'message'  => \App\Support\Bn::num($remaining) . ' সেকেন্ড পরে আবার কোড চাইতে পারবেন।',
                    'cooldown' => max(1, $remaining),
                ], 429);
            }
        }

        $otpCode = $this->signupCode('reg_otp_' . md5($fullPhone), 'reg_otp_fails_' . md5($fullPhone));

        // kept under all key formats
        $ttl = now()->addMinutes(self::CODE_MINUTES);
        Cache::put('reg_otp_' . md5($fullPhone), $otpCode, $ttl);
        Cache::put('reg_otp_' . md5($localPhone), $otpCode, $ttl);
        Cache::put('reg_otp_' . $cleanDigits, $otpCode, $ttl);
        Cache::put($cooldownKey, time() + 120, now()->addSeconds(120));

        // Dispatch SMS via static method with exception safety
        $smsSent = false;
        $smsErrorMsg = null;
        try {
            $smsResult = SmsService::sendVerificationOtp($fullPhone, $otpCode);
            // no clear answer from the gateway: the message may well be on its way
            $smsSent = !empty($smsResult['success']) || !empty($smsResult['uncertain']);
            if (!$smsSent) {
                $smsErrorMsg = $smsResult['message'] ?? ($smsResult['error'] ?? null);
            }
        } catch (\Throwable $e) {
            $smsErrorMsg = $e->getMessage();
            Log::warning("OTP SMS send error: " . $e->getMessage());
        }

        // If SMS dispatch failed in production, report friendly error
        if (!$smsSent && !app()->environment('local', 'testing')) {
            Cache::forget($cooldownKey);      // nothing was sent: they may try again at once

            return response()->json([
                'success' => false,
                'message' => $smsErrorMsg ?: 'কোড পাঠানো যায়নি। আবার চেষ্টা করুন।',
                'phone'   => $localPhone,
            ], 422);
        }

        // Official WhatsApp Helpline Link
        $officialWhatsApp = '+8801558712810';
        $cleanOfficialWhatsApp = '8801558712810';
        $supportWhatsappUrl = 'https://api.whatsapp.com/send?phone=' . $cleanOfficialWhatsApp . '&text=' . urlencode("Hello IDEA Publication, I need help with registration verification for mobile: {$fullPhone}");

        RegistrationAuditLog::recordEvent('phone_otp_sent', true, [
            'phone' => $fullPhone,
        ]);

        $responseData = [
            'success'              => true,
            'is_existing'          => (bool) $existing,
            'message'              => '৬ সংখ্যার কোড পাঠানো হয়েছে। মেয়াদ ১০ মিনিট।',
            'cooldown'             => 120,
            'phone'                => $localPhone,
            'support_whatsapp_url' => $supportWhatsappUrl,
            'official_whatsapp'    => $officialWhatsApp,
        ];

        // the code never goes to the browser; on a developer machine it is written to the log instead
        if (app()->environment('local')) {
            Log::info("[local] sign-up SMS code for {$fullPhone}: {$otpCode}");
        }

        return response()->json($responseData);
    }

    // Verify SMS OTP for registration & Quick OTP Login
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'phone'        => ['required', 'string'],
            'country_code' => ['nullable', 'string'],
            'otp'          => ['required', 'string', 'min:4', 'max:10'],
            'auto_login'   => ['nullable', 'boolean'],
        ]);

        $this->canonicalPhone($request);
        $pInfo = \App\Support\PhoneNormalizer::normalize($request->input('phone'), $request->input('country_code'));
        $localPhone = $pInfo['local_phone'];
        $formattedPhone = $pInfo['formatted_phone'];
        $fullPhone = $formattedPhone;
        $cleanDigits = $pInfo['core'];
        $queryPhones = $pInfo['query_phones'];
        $rawOtp = $this->normalizeBnToEn(trim($request->input('otp')));
        $cleanOtp = preg_replace('/[^\d]/', '', $rawOtp);

        $failCountKey = 'reg_otp_fails_' . md5($fullPhone);
        $fails = (int) Cache::get($failCountKey, 0);
        if ($fails >= 5) {
            Cache::forget('reg_otp_' . md5($fullPhone));
            Cache::forget('reg_otp_' . md5($localPhone));
            Cache::forget('reg_otp_' . $cleanDigits);
            return response()->json([
                'success' => false,
                'message' => 'অনেকবার ভুল হয়েছে। নতুন কোড নিন।',
            ], 422);
        }

        $cachedOtp = Cache::get('reg_otp_' . md5($fullPhone))
            ?? Cache::get('reg_otp_' . md5($localPhone))
            ?? Cache::get('reg_otp_' . $cleanDigits);

        if (!$cachedOtp || $cleanOtp !== (string) $cachedOtp) {
            Cache::put($failCountKey, $fails + 1, now()->addMinutes(10));
            return response()->json([
                'success' => false,
                'message' => 'কোড ভুল, নয়তো মেয়াদ শেষ।',
            ], 422);
        }

        // Mark as verified in session
        Cache::forget('reg_otp_' . md5($fullPhone));
        Cache::forget('reg_otp_' . md5($localPhone));
        Cache::forget('reg_otp_' . $cleanDigits);
        Cache::forget($failCountKey);

        session([
            'phone_verified_' . md5($fullPhone) => true,
            'phone_verified_' . md5($localPhone) => true,
            'phone_verified_' . $cleanDigits => true,
            'otp_verified_phone' => $localPhone,
            'otp_verified_full_phone' => $fullPhone,
        ]);

        RegistrationAuditLog::recordEvent('phone_otp_verified', true, [
            'phone' => $fullPhone,
        ]);

        // Check if existing user and auto-login if requested or available
        $existing = User::where(function ($q) use ($queryPhones, $pInfo) {
            $q->whereIn('phone', $queryPhones);
            if ($pInfo['is_bd'] && strlen($pInfo['core']) === 10) {
                $q->orWhere('phone', 'LIKE', '%' . $pInfo['core']);
            }
        })->first();

        $isLoggedIn = false;
        $userData = null;

        if ($existing) {
            $existing->update(['phone_verified_at' => now()]);
            // a code sent to a phone does not open a staff account or one that was switched off
            $mayEnter = $existing->is_active && ! $existing->isAdmin() && $existing->role !== User::ROLE_SUB_ADMIN && $existing->custom_role_id === null;
            if (!auth()->check() && $mayEnter) {
                \Illuminate\Support\Facades\Auth::login($existing, true);
                $isLoggedIn = true;
            }
            $userData = ! $mayEnter ? null : [
                'id'    => $existing->id,
                'name'  => $existing->name,
                'phone' => $existing->phone,
                'email' => $existing->email,
            ];
        }

        return response()->json([
            'success'        => true,
            'message'        => $existing ? 'Verified. Signed in.' : 'Number verified.',
            'verified_phone' => $localPhone,
            'is_existing'    => (bool) $existing,
            'is_logged_in'   => $isLoggedIn || auth()->check(),
            'user'           => $userData,
        ]);
    }

    /**
     * Complete Unified Onboarding Registration (ideaabd-style Multi-step Onboarding)
     * Handles Category selection (Buyer, Author, Publisher, Seller) + Primary Address
     * and auto-logs the buyer directly to /my-account.
     */
    /**
     * Is the person filling the form the owner of the account that was found? Proof must match the way it was
     * found: a verified OTP for *that account's* phone, a verified code for *its* e-mail, or being signed in as it.
     * A code for some other number never opens an account that only shares the typed e-mail.
     */
    private function provesOwnership(User $existing, array $queryPhones, array $pInfo, bool $phoneVerified, ?string $email, bool $emailVerified): bool
    {
        if (auth()->check() && (int) auth()->id() === (int) $existing->id) {
            return true;
        }
        $samePhone = in_array((string) $existing->phone, array_map('strval', $queryPhones), true)
            || (($pInfo['is_bd'] ?? false) && strlen((string) ($pInfo['core'] ?? '')) === 10 && str_ends_with((string) $existing->phone, (string) $pInfo['core']));
        if ($samePhone && $phoneVerified) {
            return true;
        }

        return $email && $emailVerified && strcasecmp((string) $existing->email, $email) === 0;
    }

    public function completeUnifiedRegistration(Request $request)
    {
        \Illuminate\Support\Facades\Validator::make($request->all(), [
            'name'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'email', 'max:255'],
            'phone'                 => ['required', 'string', 'max:25'],
            'country_code'          => ['nullable', 'string', 'max:10'],
            'password'              => ['required', 'string', 'min:8', 'max:128', new StrongPassword([
                'name'  => (string) $request->input('name'),
                'email' => (string) $request->input('email'),
                'phone' => (string) $request->input('phone'),
            ])],
            'category'              => ['nullable', 'string', 'in:buyer,author,publisher,seller'],
            'author_name'           => ['nullable', 'string', 'max:255'],
            'author_name_en'        => ['nullable', 'string', 'max:255'],
            'pen_name'              => ['nullable', 'string', 'max:255'],
            'publisher_name'        => ['nullable', 'string', 'max:255'],
            'publishing_house_name' => ['nullable', 'string', 'max:255'],
            'publisher_owner_name'  => ['nullable', 'string', 'max:255'],
            'shop_name'             => ['nullable', 'string', 'max:255'],
            'trade_license'         => ['nullable', 'string', 'max:100'],
            'established'           => ['nullable', 'string', 'max:10'],
            'nid'                   => ['nullable', 'string', 'max:50'],
            'bio'                   => ['nullable', 'string', 'max:5000'],
            'country'               => ['nullable', 'string', 'max:100'],
            'district'              => ['nullable', 'string', 'max:100'],
            'thana'                 => ['nullable', 'string', 'max:100'],
            'post_code'             => ['nullable', 'string', 'max:20'],
            'address'               => ['nullable', 'string', 'max:500'],
            'captcha_proof_token'   => ['nullable', 'string'],
        ])->validate();

        $this->canonicalPhone($request);
        $pInfo = \App\Support\PhoneNormalizer::normalize($request->input('phone'), $request->input('country_code'));
        $localPhone = $pInfo['local_phone'];
        $formattedPhone = $pInfo['formatted_phone'];
        $fullPhone = $formattedPhone;
        $cleanDigits = $pInfo['core'];
        $queryPhones = $pInfo['query_phones'];
        $countryCode = $pInfo['country_code'];

        $email = trim(strtolower($request->input('email')));
        $category = $request->input('category', 'buyer');

        // 1. CAPTCHA Proof Token Verification
        // The sign-up form always solves the CAPTCHA first: a request without its proof is not from the form.
        // It is used up only when the account is saved (below), not by a try that stops for another reason.
        $captcha = app(CaptchaService::class);
        $proof = null;
        $askPicture = fn () => response()->json([
            'success' => false,
            'require_captcha' => true,
            'message' => 'নতুন ছবির অক্ষরগুলো লিখুন।',
        ], 422);
        if (!app()->environment('local', 'testing')) {
            $proof = $captcha->solvedProof($request->input('captcha_proof_token'), $request->ip());
            if (!$proof) {
                RegistrationAuditLog::recordEvent('completed', false, [
                    'phone' => $fullPhone ?? $localPhone, 'email' => $email, 'category' => $category,
                    'error_message' => 'CAPTCHA token expired or invalid',
                ]);
                return $askPicture();
            }
        }

        // 2. Uniqueness & Existing Account Check — Allow Verified Upgrades
        $existing = User::where(function ($q) use ($queryPhones, $pInfo, $email) {
            $q->whereIn('phone', $queryPhones);
            if ($pInfo['is_bd'] && strlen($pInfo['core']) === 10) {
                $q->orWhere('phone', 'LIKE', '%' . $pInfo['core']);
            }
            if ($email) {
                $q->orWhere('email', $email);
            }
        })->first();

        // 3. Strict Phone OTP Enforcement
        $phoneVerifiedSession = session('phone_verified_' . md5($fullPhone))
            || session('phone_verified_' . md5($localPhone))
            || session('phone_verified_' . $cleanDigits)
            || session('otp_verified_phone') === $fullPhone
            || session('otp_verified_phone') === $localPhone
            || session('otp_verified_full_phone') === $fullPhone;

        // 4. Strict Email OTP Enforcement
        $emailVerifiedSession = session('email_verified_' . md5($email))
            || session('otp_verified_email') === $email;

        // Determine if current submitter is the verified owner of $existing
        $isAuthorizedOwner = false;
        if ($existing) {
            $isAuthorizedOwner = $this->provesOwnership($existing, $queryPhones, $pInfo, (bool) $phoneVerifiedSession, $email, (bool) $emailVerifiedSession);
        }

        if ($existing && !$isAuthorizedOwner) {
            RegistrationAuditLog::recordEvent('completed', false, [
                'phone' => $fullPhone, 'email' => $email, 'category' => $category,
                'error_message' => 'User already exists with this phone or email and OTP not verified for owner',
            ]);

            return response()->json([
                'success'        => false,
                'already_exists' => true,
                'message'        => 'এই মোবাইল বা ই-মেইলে আগেই অ্যাকাউন্ট আছে। লগইন করুন।',
                'login_url'      => route('login'),
                'forgot_url'     => route('password.request'),
            ], 422);
        }

        // Safeguard Admin & Staff accounts from public re-registration or modification
        if ($existing && \App\Support\AccountRole::isStaff($existing)) {
            return response()->json([
                'success'        => false,
                'already_exists' => true,
                'message'        => 'এই মোবাইল বা ই-মেইল ব্যবহার করা যাবে না।',
                'login_url'      => route('login'),
            ], 422);
        }

        // Signing up again never undoes the office's decision: an account it closed stays closed.
        if ($existing && !$existing->is_active && $existing->reg_status !== User::STATUS_PENDING
            && ($existing->reg_status === User::STATUS_APPROVED || $category === 'buyer')) {
            return response()->json([
                'success'        => false,
                'already_exists' => true,
                'message'        => 'এই অ্যাকাউন্টটি অফিস থেকে বন্ধ করা আছে। চালু করতে আমাদের সঙ্গে যোগাযোগ করুন।',
            ], 422);
        }

        // Prevent cross-user email collision
        if ($existing) {
            $emailCollision = User::where('email', $email)->where('id', '!=', $existing->id)->first();
            if ($emailCollision) {
                return response()->json([
                    'success' => false,
                    'message' => 'এই ই-মেইল আগেই ব্যবহার হয়েছে।',
                ], 422);
            }
        }

        if (SiteSetting::isPhoneVerificationEnabled() && !$phoneVerifiedSession) {
            RegistrationAuditLog::recordEvent('completed', false, [
                'phone' => $fullPhone, 'email' => $email, 'category' => $category,
                'error_message' => 'Phone OTP not verified in session',
            ]);

            return response()->json([
                'success'           => false,
                'require_phone_otp' => true,
                'message'           => 'মোবাইল নম্বর যাচাই হয়নি। কোডটি দিন।',
            ], 422);
        }

        if (SiteSetting::isEmailVerificationEnabled() && !$emailVerifiedSession) {
            RegistrationAuditLog::recordEvent('completed', false, [
                'phone' => $fullPhone, 'email' => $email, 'category' => $category,
                'error_message' => 'Email OTP not verified in session',
            ]);

            return response()->json([
                'success'           => false,
                'require_email_otp' => true,
                'message'           => 'ই-মেইল যাচাই হয়নি। কোডটি দিন।',
            ], 422);
        }

        $authorName = trim((string) $request->input('author_name', ''));
        $authorNameEn = trim((string) $request->input('author_name_en', ''));
        $penName = trim((string) $request->input('pen_name', ''));
        $publisherName = trim((string) $request->input('publisher_name', ''));
        $publishingHouseName = trim((string) ($request->input('publishing_house_name') ?: $publisherName));
        $publisherOwnerName = trim((string) $request->input('publisher_owner_name', ''));
        $shopName = trim((string) $request->input('shop_name', ''));
        $tradeLicense = trim((string) $request->input('trade_license', ''));
        $established = trim((string) $request->input('established', ''));
        $nid = trim((string) $request->input('nid', ''));
        $bio = trim((string) $request->input('bio', ''));
        $genres = $request->input('genres', []);

        if ($category === 'author' && empty($authorName)) {
            $authorName = trim((string) $request->input('name'));
        }

        $displayName = $request->input('name');
        if ($category === 'author' && !empty($authorName)) {
            $displayName = $authorName;
        } elseif ($category === 'publisher' && !empty($publishingHouseName)) {
            $displayName = $publishingHouseName;
        } elseif ($category === 'seller' && !empty($shopName)) {
            $displayName = $shopName;
        }

        // Create new User
        $regData = [
            'category'              => $category,
            'country'               => $request->input('country', 'Bangladesh'),
            'district'              => $request->input('district', ''),
            'thana'                 => $request->input('thana', ''),
            'post_code'             => $request->input('post_code', ''),
            'address'               => $request->input('address', ''),
            'country_code'          => $countryCode,
            'author_name'           => $authorName,
            'author_name_en'        => $authorNameEn,
            'author_name_bn'        => $authorName,
            'pen_name'              => $penName,
            'name_bn'               => $authorName,
            'name_en'               => $authorNameEn,
            'publisher_name'        => $publishingHouseName,
            'publishing_house_name' => $publishingHouseName,
            'publisher_owner_name'  => $publisherOwnerName,
            'shop_name'             => $shopName,
            'trade_license'         => $tradeLicense,
            'established'           => $established,
            'nid'                   => $nid,
            'bio'                   => $bio,
            'genres'                => is_array($genres) ? $genres : array_filter(explode(',', (string) $genres)),
            'registered_ip'         => $request->ip(),
            'registered_at'         => now()->toIso8601String(),
        ];

        $isCustomer = in_array($category, ['buyer', 'customer']);
        $isActive = true; // Every user gets an active user account immediately
        $regStatus = $isCustomer ? User::STATUS_APPROVED : User::STATUS_PENDING;

        $phoneVerifiedAt = $phoneVerifiedSession ? now() : ($isCustomer && !SiteSetting::isPhoneVerificationEnabled() ? now() : null);
        $emailVerifiedAt = $emailVerifiedSession ? now() : ($isCustomer && !SiteSetting::isEmailVerificationEnabled() ? now() : null);

        if ($proof && !$captcha->useProof($proof)) {
            return $askPicture();
        }

        try {
            if ($existing) {
                $user = $existing;
                $existingRegData = is_array($user->reg_data) ? $user->reg_data : [];
                $mergedRegData = array_merge($existingRegData, $regData);

                // An approved seller, publisher or author keeps what the office gave; a new portal waits for approval; giving an
                // application up leaves a plain customer. Whether the account is on is the office's choice, not this form's.
                $granted = \App\Support\AccountRole::granted($user);
                if (!$isCustomer && !($user->reg_status === User::STATUS_APPROVED && in_array($category, $granted, true))) {
                    \App\Support\AccountRole::apply($user, $category);
                } elseif ($isCustomer && $user->reg_status !== User::STATUS_APPROVED) {
                    if ($granted) {
                        return response()->json([
                            'success'        => false,
                            'already_exists' => true,
                            'message'        => 'আপনার ভূমিকা বদলের আবেদন অপেক্ষায় আছে। লগইন করে প্রোফাইল পাতা দেখুন, বা আমাদের সঙ্গে যোগাযোগ করুন।',
                            'login_url'      => route('login'),
                        ], 422);
                    }
                    $user->role = User::ROLE_CUSTOMER;
                    $user->reg_type = 'buyer';
                    $user->reg_status = User::STATUS_APPROVED;
                }
                $updateData = ['reg_data' => $mergedRegData];
                if (empty($user->phone) || $user->phone !== $localPhone) {
                    $updateData['phone'] = $localPhone;
                }
                if (!empty($displayName)) {
                    $updateData['name'] = $displayName;
                }
                if ($phoneVerifiedAt && empty($user->phone_verified_at)) {
                    $updateData['phone_verified_at'] = $phoneVerifiedAt;
                }
                if ($emailVerifiedAt && empty($user->email_verified_at)) {
                    $updateData['email_verified_at'] = $emailVerifiedAt;
                }
                if ($request->filled('password')) {
                    $updateData['password'] = Hash::make($request->input('password'));
                }
                if (!empty($email) && ($user->email === $email || empty($user->email) || str_contains((string) $user->email, '@customer.ideaabd.com'))) {
                    $updateData['email'] = $email;
                }
                $user->update($updateData);
            } else {
                $user = User::create([
                    'name'              => $displayName,
                    'email'             => $email,
                    'phone'             => $localPhone,
                    'password'          => Hash::make($request->input('password')),
                    'role'              => User::ROLE_CUSTOMER, // everyone signs in as a customer until an administrator approves
                    'reg_type'          => $category, // Desired role to be approved by admin
                    'reg_status'        => $regStatus,
                    'reg_data'          => $regData,
                    'is_active'         => $isActive,
                    'phone_verified_at' => $phoneVerifiedAt,
                    'email_verified_at' => $emailVerifiedAt,
                ]);
            }
        } catch (\Throwable $e) {
            if ($proof) {
                $captcha->giveProofBack($proof);
            }
            throw $e;
        }

        // If author category, sync unified author record so that all books, ebooks, ideapatra, and author directory link directly here
        if ($category === 'author' && class_exists(\Modules\Author\Models\Author::class)) {
            try {
                $authorRecord = \Modules\Author\Models\Author::findOrCreateUnified([
                    'name'        => $authorName,
                    'name_bn'     => $authorName,
                    'name_en'     => $authorNameEn ?: null,
                    'pen_name'    => $penName ?: null,
                    'email'       => $user->email,
                    'phone'       => $user->phone,
                    'bio'         => $bio ?: null,
                    'user_id'     => $user->id,
                    'is_active'   => false, // Pending admin approval
                    'is_verified' => false,
                ], false);

                if ($authorRecord && $authorRecord->id) {
                    $regData['author_id'] = $authorRecord->id;
                    $user->reg_data = $regData;
                    $user->save();
                }
            } catch (\Throwable $e) {
                Log::warning('Author unified sync error: ' . $e->getMessage());
            }
        }

        // If publisher category, sync unified publisher record
        if ($category === 'publisher' && class_exists(\Modules\Publisher\Models\Publisher::class)) {
            try {
                $pubHouse = $publishingHouseName ?: $user->name;
                $fullAddress = trim(implode(', ', array_filter([
                    $request->input('address'),
                    $request->input('thana'),
                    $request->input('district'),
                    $request->input('post_code'),
                ])));

                // its own hidden entry; a house of the same name with other contact details is left alone
                $publisherRecord = app(\App\Services\AccountApproval::class)->publisherEntry($user, $pubHouse);
                if (!$publisherRecord->is_verified && $fullAddress !== '') {
                    $publisherRecord->update(['address' => \Illuminate\Support\Str::limit($fullAddress, 250, '')]);
                }

                if ($publisherRecord && $publisherRecord->id) {
                    $regData['publisher_id'] = $publisherRecord->id;
                    $regData['publishing_house_name'] = $pubHouse;
                    $regData['publisher_owner_name'] = $publisherOwnerName ?: $user->name;
                    $user->reg_data = $regData;
                    $user->save();
                }
            } catch (\Throwable $e) {
                Log::warning('Publisher unified sync error: ' . $e->getMessage());
            }
        }

        // Send registration SMS notification asynchronously so HTTP response is instant
        try {
            if ($isCustomer) {
                $welcomeMsg = "Welcome to Idea Prokashon! Your account is ready.";
                SmsService::sendAsync($user->phone, $welcomeMsg);
            }
        } catch (\Throwable $smsEx) {
            Log::warning("Customer welcome SMS note: " . $smsEx->getMessage());
        }

        // Record successful registration in audit log
        RegistrationAuditLog::recordEvent('completed', true, [
            'user_id'  => $user->id,
            'phone'    => $user->phone,
            'email'    => $user->email,
            'category' => $category,
            'metadata' => [
                'role'       => $user->role,
                'is_active'  => $user->is_active,
                'reg_status' => $user->reg_status,
            ],
        ]);

        SecurityAuditService::log('USER_REGISTERED', [
            'user_id'    => $user->id,
            'identifier' => $user->phone ?: $user->email,
            'role'       => $user->role,
        ], 'info');

        // Refused or switched off before: the new application is on the administrator's list, the sign-in waits for them
        if (!$user->is_active) {
            return response()->json([
                'success'      => true,
                'redirect_url' => route('login'),
                'message'      => 'আপনার আবেদন জমা হয়েছে। অ্যাডমিন অনুমোদন দিলে লগইন করতে পারবেন।',
                'is_approved'  => false,
                'pending'      => true,
            ]);
        }

        // Automatically authenticate user so they have base user access right away
        \Illuminate\Support\Facades\Auth::login($user, true);

        if ($isCustomer) {
            return response()->json([
                'success'      => true,
                'redirect_url' => route('my-account', ['tab' => 'kyc']),
                'message'      => 'Account created.',
                'is_approved'  => true,
            ]);
        }

        // Format role label for partner pending notice
        $typeLabels = [
            'author'    => 'Author',
            'publisher' => 'Publisher',
            'seller'    => 'Seller',
        ];
        $typeLabel = $typeLabels[$category] ?? ucfirst($category);

        try {
            $pendingMsg = "Idea Prokashon: your {$typeLabel} registration is received and pending admin approval.";
            SmsService::send($user->phone, $pendingMsg);
        } catch (\Throwable $smsEx) {
            Log::warning("Partner pending SMS note: " . $smsEx->getMessage());
        }

        session(['registration_summary' => [
            'user_id'        => $user->id,
            'name'           => $user->name,
            'email'          => $user->email,
            'phone'          => $user->phone,
            'type'           => $category,
            'type_label'     => $typeLabel,
            'is_active'      => true,
            'reg_status'     => 'pending',
            'created_at'     => now()->format('d M, Y - h:i A'),
            'shop_name'      => $regData['shop_name'] ?? null,
            'publisher_name' => $regData['publishing_house_name'] ?? null,
            'pen_name'       => $regData['author_name'] ?? null,
        ]]);

        return response()->json([
            'success'      => true,
            'redirect_url' => route('my-account', ['tab' => 'kyc']),
            'message'      => "Account created. Your {$typeLabel} request is pending admin approval.",
            'is_approved'  => false,
            'pending'      => true,
        ]);
    }

    // Handle all registration types
    public function register(Request $request, string $type)
    {
        $allowed = ['seller', 'publisher', 'author', 'buyer'];
        abort_unless(in_array($type, $allowed), 404);

        if ($type === 'author') {
            return app(\Modules\Author\Http\Controllers\Frontend\AuthorController::class)->storeRegistration($request);
        }
        if ($type === 'publisher') {
            return app(\Modules\Publisher\Http\Controllers\Frontend\PublisherController::class)->storeRegistration($request);
        }

        $customMessages = [
            'name.required'      => 'Name is required.',
            'phone.required'     => 'মোবাইল নম্বর লিখুন।',
            'phone.unique'       => 'এই নম্বরে আগেই অ্যাকাউন্ট আছে।',
            'email.required'     => 'Email is required.',
            'email.email'        => 'Enter a valid email.',
            'email.unique'       => 'Email already in use.',
            'password.required'  => 'পাসওয়ার্ড লিখুন।',
            'password.min'       => 'Minimum 8 characters.',
            'password.max'       => 'Maximum 25 characters.',
            'password.regex'     => 'Add a special character.',
            'password.confirmed' => 'দুটি পাসওয়ার্ড এক নয়।',
        ];

        $passwordRules = [
            'required',
            'confirmed',
            'string',
            'min:8',
            'max:128',
            new StrongPassword([
                'name'  => (string) ($request->input('name') ?? $request->input('name_bn') ?? $request->input('name_en')),
                'email' => (string) $request->input('email'),
                'phone' => (string) $request->input('phone'),
            ]),
        ];

        if ($type === 'buyer') {
            $countryCode = $request->input('country_code', '+880');
            $rawPhone = trim($request->input('phone', ''));
            $cleanDigits = preg_replace('/[^0-9]/', '', $rawPhone);
            if (str_starts_with($countryCode, '+880') || $countryCode === '880') {
                if (str_starts_with($cleanDigits, '880')) {
                    $cleanDigits = substr($cleanDigits, 3);
                }
                if (str_starts_with($cleanDigits, '0')) {
                    $cleanDigits = substr($cleanDigits, 1);
                }
                $formattedPhone = '0' . $cleanDigits;
            } else {
                $prefix = str_starts_with($countryCode, '+') ? $countryCode : '+' . $countryCode;
                $formattedPhone = $prefix . ltrim($cleanDigits, '0');
            }

            $request->merge(['phone' => $formattedPhone]);

            $base = $request->validate([
                'name'     => ['required', 'string', 'max:255'],
                'phone'    => ['required', 'string', 'max:20', 'unique:users,phone'],
                'email'    => ['nullable', 'email', 'max:255', 'unique:users,email'],
                'password' => $passwordRules,
            ], $customMessages);

            // If buyer didn't specify an email, auto-create a unique placeholder for DB uniqueness
            if (empty($base['email'])) {
                $cleanP = preg_replace('/[^0-9]/', '', $formattedPhone);
                $generatedEmail = $cleanP . '@buyer.ideaabd.com';
                $existing = User::where('email', $generatedEmail)->first();
                if ($existing) {
                    $generatedEmail = $cleanP . '_' . rand(100, 999) . '@buyer.ideaabd.com';
                }
                $base['email'] = $generatedEmail;
            }
        } elseif ($type === 'author') {
            // Author MUST provide their own real email and mobile number (acts as username)
            $base = $request->validate([
                'name_bn'  => ['required', 'string', 'max:255'],
                'name_en'  => ['required', 'string', 'max:255'],
                'phone'    => ['required', 'string', 'max:20', 'unique:users,phone'],
                'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => $passwordRules,
            ], $customMessages);
            $base['name'] = $base['name_bn'] ?: $base['name_en'];
        } else {
            // Seller / Publisher
            $base = $request->validate([
                'name'     => ['required', 'string', 'max:255'],
                'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
                'phone'    => ['required', 'string', 'max:20', 'unique:users,phone'],
                'password' => $passwordRules,
            ], $customMessages);
        }

        // Type-specific validation
        $extra = match ($type) {
            'seller' => $request->validate([
                'shop_name'    => ['required', 'string', 'max:255'],
                'trade_license'=> ['nullable', 'string'],
                'address'      => ['required', 'string'],
                'nid'          => ['nullable', 'string'],
            ]),
            'publisher' => $request->validate([
                'publisher_name' => ['required', 'string', 'max:255'],
                'established'    => ['nullable', 'digits:4'],
                'address'        => ['required', 'string'],
                'trade_license'  => ['nullable', 'string'],
            ]),
            'author' => $request->validate([
                'full_name'      => ['nullable', 'string', 'max:255'],
                'name_bn'        => ['nullable', 'string', 'max:255'],
                'name_en'        => ['nullable', 'string', 'max:255'],
                'pen_name'       => ['nullable', 'string', 'max:255'],
                'bio'            => ['nullable', 'string'],
                'genre'          => ['nullable'],
                'genres'         => ['nullable', 'array'],
                'genres.*'       => ['nullable', 'string'],
                'nid'            => ['nullable', 'string'],
                'nid_file'       => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:10240'],
                'avatar'         => ['nullable', 'max:25600'],
                'avatar_cropped' => ['nullable', 'string'],
            ]),
            'buyer' => $request->validate([
                'address'      => ['nullable', 'string'],
                'date_of_birth'=> ['nullable', 'date'],
            ]),
        };

        // Format genre list if provided as array or string
        if ($type === 'author') {
            $selectedGenres = (array) $request->input('genres', []);
            if ($request->filled('genre') && !in_array($request->input('genre'), $selectedGenres)) {
                $selectedGenres[] = $request->input('genre');
            }
            $genreString = implode(', ', array_unique(array_filter(array_map('trim', $selectedGenres))));
            $extra['genre'] = $genreString;
            $extra['genres'] = array_values(array_unique(array_filter(array_map('trim', $selectedGenres))));

            // Handle NID document upload
            if ($request->hasFile('nid_file')) {
                $extra['nid_file'] = \App\Support\PrivateDocs::store($request->file('nid_file'));
            }
            if (!empty($base['name_bn'])) {
                $extra['name_bn'] = $base['name_bn'];
            }
            if (!empty($base['name_en'])) {
                $extra['name_en'] = $base['name_en'];
            }
        }

        // Handle avatar photo upload (Convert to .avif automatically)
        $avatarPath = null;
        if ($request->filled('avatar_cropped') && str_starts_with($request->input('avatar_cropped'), 'data:image')) {
            $avatarPath = \App\Services\ImageOptimizerService::convertBase64AndStore($request->input('avatar_cropped'), 'avatars', 'public', 85, 600, 600);
        }
        
        if (!$avatarPath && $request->hasFile('avatar')) {
            $avatarPath = \App\Services\ImageOptimizerService::convertAndStore($request->file('avatar'), 'avatars', 'public', 85, 600, 600);
        }

        // Generate 6 digit verification OTP
        $otpCode = random_int(100000, 999999);
        $smsMessage = "Idea Prokashon: your code is {$otpCode}.";

        // Dispatch & Log SMS asynchronously to eliminate registration delay
        try {
            \App\Services\SmsService::sendAsync($base['phone'], $smsMessage);
        } catch (\Throwable $smsEx) {
            Log::warning("Could not dispatch registration SMS: " . $smsEx->getMessage());
        }
        Log::info("SMS Verification dispatched to {$base['phone']}: {$smsMessage}");

        // Only buyer is auto-approved immediately. Author, Seller, Publisher must await admin approval!
        $isActive = ($type === 'buyer');
        $regStatus = $isActive ? User::STATUS_APPROVED : User::STATUS_PENDING;

        $phoneVerifiedAt = $isActive ? now() : null;
        $emailVerifiedAt = $isActive ? now() : null;

        // An applicant may sign in straight away to finish their profile: until approval they are a customer,
        // and the portal stays closed (portal.approved).
        $role = User::ROLE_CUSTOMER;

        $user = User::create([
            'name'              => $base['name'],
            'email'             => $base['email'],
            'phone'             => $base['phone'],
            'avatar'            => $avatarPath,
            'password'          => Hash::make($base['password']),
            'role'              => $role,
            'reg_type'          => $type,
            'reg_status'        => $regStatus,
            'reg_data'          => array_merge($extra, ['otp_code' => $otpCode, 'avatar' => $avatarPath]),
            'is_active'         => $isActive || $type === 'seller',
            'phone_verified_at' => $phoneVerifiedAt,
            'email_verified_at' => $emailVerifiedAt,
        ]);

        // Auto create/sync entry in authors table if type is author using Unified registration
        if ($type === 'author') {
            try {
                $authorName = $base['name_bn'] ?? (!empty($extra['pen_name']) ? $extra['pen_name'] : $base['name']);
                \Modules\Author\Models\Author::findOrCreateUnified([
                    'name'        => $authorName,
                    'name_bn'     => $base['name_bn'] ?? $authorName,
                    'name_en'     => $base['name_en'] ?? ($extra['name_en'] ?? null),
                    'phone'       => $base['phone'],
                    'email'       => $base['email'],
                    'bio'         => $extra['bio'] ?? null,
                    'avatar'      => $avatarPath,
                    'user_id'     => $user->id,
                    'is_active'   => false, // Pending admin approval
                    'is_verified' => false,
                ], false);
            } catch (\Throwable $e) {
                Log::warning("Could not sync unified author entry on registration: " . $e->getMessage());
            }
        }

        // Format type label
        $typeLabels = [
            'buyer'     => 'Reader',
            'author'    => 'Author',
            'seller'    => 'Seller',
            'publisher' => 'Publisher',
        ];
        $typeLabel = $typeLabels[$type] ?? ucfirst($type);

        $registrationSummary = [
            'user_id'        => $user->id,
            'name'           => $user->name,
            'email'          => $user->email,
            'phone'          => $user->phone,
            'type'           => $type,
            'type_label'     => $typeLabel,
            'is_active'      => $isActive,
            'reg_status'     => $regStatus,
            'created_at'     => now()->format('d M, Y - h:i A'),
            'shop_name'      => $extra['shop_name'] ?? null,
            'publisher_name' => $extra['publisher_name'] ?? null,
            'pen_name'       => $extra['pen_name'] ?? null,
        ];

        session(['registration_summary' => $registrationSummary]);

        return redirect()->route('register.success')
            ->with('success', 'Registration complete.');
    }

    /**
     * Display dedicated Registration Success & Submitted confirmation page.
     */
    public function registrationSuccess(Request $request)
    {
        $summary = session('registration_summary');
        $user = auth()->user();

        if (!$summary && $user) {
            $typeLabels = [
                'buyer'     => 'Reader',
                'author'    => 'Author',
                'seller'    => 'Seller',
                'publisher' => 'Publisher',
            ];
            $summary = [
                'user_id'    => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'phone'      => $user->phone,
                'type'       => $user->reg_type ?: ($user->role ?: 'buyer'),
                'type_label' => $typeLabels[$user->reg_type ?: $user->role] ?? 'Account',
                'is_active'  => (bool) $user->is_active,
                'reg_status' => $user->reg_status,
                'created_at' => $user->created_at ? $user->created_at->format('d M, Y - h:i A') : now()->format('d M, Y - h:i A'),
            ];
        }

        return view('auth.registration-success', compact('summary'));
    }

    public function pendingApproval(Request $request)
    {
        if (!auth()->check() && !session('registration_summary')) {
            return redirect()->route('login');
        }

        return $this->registrationSuccess($request);
    }

    /**
     * Quick Customer Registration & Auto-login (ideal for event / library registration)
     */
    public function quickCustomerRegister(Request $request)
    {
        $request->validate([
            'name'     => ['required', 'string', 'max:150'],
            'phone'    => ['required', 'string', 'max:25'],
            'email'    => ['nullable', 'email', 'max:150'],
            'password' => ['required', 'string', 'min:8', 'max:100', new \App\Rules\StrongPassword()],
        ]);

        $this->canonicalPhone($request);
        $pInfo = \App\Support\PhoneNormalizer::normalize($request->input('phone'), $request->input('country_code'));
        $localPhone = $pInfo['local_phone'];
        $formattedPhone = $pInfo['formatted_phone'];
        $fullPhone = $formattedPhone;
        $cleanDigits = $pInfo['core'];
        $queryPhones = $pInfo['query_phones'];
        $email = $request->filled('email') ? strtolower(trim($request->input('email'))) : null;

        $phoneVerifiedSession = session('phone_verified_' . md5($fullPhone))
            || session('phone_verified_' . md5($localPhone))
            || session('phone_verified_' . $cleanDigits)
            || session('otp_verified_phone') === $localPhone
            || session('otp_verified_phone') === $fullPhone;

        // Check for existing phone or email
        $existing = User::where(function ($q) use ($queryPhones, $pInfo, $email) {
            $q->whereIn('phone', $queryPhones);
            if ($pInfo['is_bd'] && strlen($pInfo['core']) === 10) {
                $q->orWhere('phone', 'LIKE', '%' . $pInfo['core']);
            }
            if ($email) {
                $q->orWhere('email', $email);
            }
        })->first();

        $targetUrl = \App\Support\SafeRedirect::sanitize($request->input('redirect_to') ?: $request->input('redirect'), route('my-account'));

        // Staff and administrator accounts sign in only through the login page (its own checks), never here.
        if ($existing && ($existing->isAdmin() || $existing->custom_role_id !== null || in_array($existing->role, [User::ROLE_SUB_ADMIN, User::ROLE_SELLER], true))) {
            $errMsg = 'এই নম্বর বা ইমেইলের অ্যাকাউন্টে লগইন পেজ থেকে প্রবেশ করুন।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg, 'exists' => true, 'login_url' => route('login')], 422);
            }

            return back()->withInput()->with('error', $errMsg);
        }

        if ($existing && ! $existing->is_active) {
            $errMsg = 'এই অ্যাকাউন্টটি বন্ধ আছে।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }

            return back()->withInput()->with('error', $errMsg);
        }

        if ($existing) {
            // The OTP must be for this account's own number: a code for another number only proves that number.
            $ownsPhone = $this->provesOwnership($existing, $queryPhones, $pInfo, (bool) $phoneVerifiedSession, null, false);
            if (Hash::check($request->input('password'), $existing->password) || $ownsPhone) {
                $updateData = [];
                if ($ownsPhone && ! $existing->phone_verified_at) {
                    $updateData['phone_verified_at'] = now();
                }

                // A new password is kept only after the account's own number was verified in this session
                if ($ownsPhone && $request->filled('password')) {
                    $updateData['password'] = Hash::make($request->input('password'));
                }

                if ($request->filled('name') && (!$existing->name || in_array($existing->name, ['Guest User', 'Anonymous', 'কাস্টমার', 'ক্রেতা'], true))) {
                    $updateData['name'] = trim($request->input('name'));
                }

                $existing->update($updateData);

                \Illuminate\Support\Facades\Auth::login($existing, true);

                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success'  => true,
                        'message'  => 'Welcome. You are signed in.',
                        'redirect' => $targetUrl,
                        'user'     => [
                            'id'    => $existing->id,
                            'name'  => $existing->name,
                            'phone' => $existing->phone,
                            'email' => $existing->email,
                        ],
                    ]);
                }
                return redirect()->to($targetUrl)->with('success', 'Welcome back.');
            }

            $errMsg = 'An account with this number exists. Verify with OTP.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success'      => false,
                    'message'      => $errMsg,
                    'exists'       => true,
                    'requires_otp' => true,
                    'phone'        => $localPhone,
                ], 422);
            }
            return back()->withInput()->with('error', $errMsg);
        }

        $fallbackEmail = $email ?: ('user_' . $cleanDigits . '@user.ideaabd.com');
        if (User::where('email', $fallbackEmail)->exists()) {
            $fallbackEmail = 'user_' . $cleanDigits . '_' . time() . '@user.ideaabd.com';
        }

        $user = User::create([
            'name'              => trim($request->input('name')),
            'phone'             => $localPhone,
            'email'             => $fallbackEmail,
            'password'          => Hash::make($request->input('password')),
            'role'              => User::ROLE_CUSTOMER,
            'reg_type'          => 'buyer',
            'reg_status'        => 'approved',
            'is_active'         => true,
            'phone_verified_at' => now(),
            'email_verified_at' => $email ? now() : null,
        ]);

        \Illuminate\Support\Facades\Auth::login($user, true);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => 'Account created and signed in.',
                'redirect' => $targetUrl,
                'user'     => [
                    'id'    => $user->id,
                    'name'  => $user->name,
                    'phone' => $user->phone,
                    'email' => $user->email,
                ],
            ]);
        }

        return redirect()->to($targetUrl)->with('success', 'Account created.');
    }
}
