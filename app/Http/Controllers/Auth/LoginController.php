<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginSecurityLog;
use App\Services\CaptchaService;
use App\Services\RecaptchaService;
use App\Services\SecurityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    /**
     * Visual Sign & Image Challenge Categories for Human Verification
     */
    private static array $challengeCategories = [
        'traffic_signs' => [
            'key'   => 'traffic_signs',
            'title' => 'Traffic Signs',
            'desc'  => 'Traffic lights and road signs',
            'icon'  => 'fa-traffic-light',
            'color' => '#dc2626',
            'items' => [
                ['name' => 'Traffic Light', 'bn' => 'ট্রাফিক লাইট', 'icon' => 'fa-traffic-light'],
                ['name' => 'Road Sign', 'bn' => 'রোড সাইন', 'icon' => 'fa-signs-post'],
                ['name' => 'Parking Sign', 'bn' => 'পার্কিং সাইন', 'icon' => 'fa-square-parking'],
                ['name' => 'Road Barrier', 'bn' => 'রোড ব্যারিয়ার', 'icon' => 'fa-road-barrier'],
                ['name' => 'Turn Sign', 'bn' => 'টার্ন সংকেত', 'icon' => 'fa-arrow-turn-down'],
                ['name' => 'No Entry', 'bn' => 'নো এন্ট্রি', 'icon' => 'fa-ban'],
            ],
        ],
        'vehicles' => [
            'key'   => 'vehicles',
            'title' => 'Vehicles & Cars',
            'desc'  => 'Cars, buses and trucks',
            'icon'  => 'fa-car-side',
            'color' => '#0284c7',
            'items' => [
                ['name' => 'Sedan Car', 'bn' => 'প্রাইভেট কার', 'icon' => 'fa-car-side'],
                ['name' => 'Public Bus', 'bn' => 'পাবলিক বাস', 'icon' => 'fa-bus'],
                ['name' => 'Delivery Truck', 'bn' => 'মালবাহী ট্রাক', 'icon' => 'fa-truck'],
                ['name' => 'Bicycle', 'bn' => 'বাইসাইকেল', 'icon' => 'fa-bicycle'],
                ['name' => 'Motorcycle', 'bn' => 'মোটরসাইকেল', 'icon' => 'fa-motorcycle'],
                ['name' => 'Airplane', 'bn' => 'বিমান', 'icon' => 'fa-plane'],
            ],
        ],
        'books' => [
            'key'   => 'books',
            'title' => 'Books & Study',
            'desc'  => 'Books and study items',
            'icon'  => 'fa-book-open',
            'color' => '#16a34a',
            'items' => [
                ['name' => 'Open Book', 'bn' => 'খোলা বই', 'icon' => 'fa-book-open'],
                ['name' => 'Book Stack', 'bn' => 'বইয়ের স্তূপ', 'icon' => 'fa-book-bookmark'],
                ['name' => 'Graduation Cap', 'bn' => 'গ্রাজুয়েশন ক্যাপ', 'icon' => 'fa-graduation-cap'],
                ['name' => 'Fountain Pen', 'bn' => 'কলম', 'icon' => 'fa-pen-fancy'],
                ['name' => 'Bookmark', 'bn' => 'বুকমার্ক', 'icon' => 'fa-bookmark'],
                ['name' => 'Journal', 'bn' => 'পত্রিকা', 'icon' => 'fa-newspaper'],
            ],
        ],
        'nature' => [
            'key'   => 'nature',
            'title' => 'Trees & Nature',
            'desc'  => 'Trees and leaves',
            'icon'  => 'fa-tree',
            'color' => '#059669',
            'items' => [
                ['name' => 'Green Tree', 'bn' => 'বড় গাছ', 'icon' => 'fa-tree'],
                ['name' => 'Seedling', 'bn' => 'চারাগাছ', 'icon' => 'fa-seedling'],
                ['name' => 'Plant Leaf', 'bn' => 'গাছের পাতা', 'icon' => 'fa-leaf'],
                ['name' => 'Flower', 'bn' => 'পাপড়ি/ফুল', 'icon' => 'fa-spa'],
                ['name' => 'Mountain', 'bn' => 'পাহাড় ও সূর্য', 'icon' => 'fa-mountain-sun'],
                ['name' => 'Sun & Cloud', 'bn' => 'মেঘ ও রোদ', 'icon' => 'fa-cloud-sun'],
            ],
        ],
        'animals' => [
            'key'   => 'animals',
            'title' => 'Animals & Birds',
            'desc'  => 'Animals and birds',
            'icon'  => 'fa-paw',
            'color' => '#d97706',
            'items' => [
                ['name' => 'Cat', 'bn' => 'বিড়াল', 'icon' => 'fa-cat'],
                ['name' => 'Dog', 'bn' => 'কুকুর', 'icon' => 'fa-dog'],
                ['name' => 'Bird', 'bn' => 'পাখি', 'icon' => 'fa-crow'],
                ['name' => 'Fish', 'bn' => 'মাছ', 'icon' => 'fa-fish'],
                ['name' => 'Horse', 'bn' => 'ঘোড়া', 'icon' => 'fa-horse'],
                ['name' => 'Dove Bird', 'bn' => 'ঘুঘু পাখি', 'icon' => 'fa-dove'],
            ],
        ],
        'food' => [
            'key'   => 'food',
            'title' => 'Food & Beverages',
            'desc'  => 'Food and drinks',
            'icon'  => 'fa-mug-hot',
            'color' => '#ea580c',
            'items' => [
                ['name' => 'Hot Tea / Coffee', 'bn' => 'গরম চা/কফি', 'icon' => 'fa-mug-hot'],
                ['name' => 'Fresh Apple', 'bn' => 'তাজা আপেল', 'icon' => 'fa-apple-whole'],
                ['name' => 'Burger', 'bn' => 'বার্গার', 'icon' => 'fa-burger'],
                ['name' => 'Pizza', 'bn' => 'পিজ্জা', 'icon' => 'fa-pizza-slice'],
                ['name' => 'Ice Cream', 'bn' => 'আইসক্রিম', 'icon' => 'fa-ice-cream'],
                ['name' => 'Food Bowl', 'bn' => 'খাবারের বাটি', 'icon' => 'fa-bowl-food'],
            ],
        ],
        'tech' => [
            'key'   => 'tech',
            'title' => 'Tech Devices',
            'desc'  => 'Gadgets and devices',
            'icon'  => 'fa-laptop',
            'color' => '#4f46e5',
            'items' => [
                ['name' => 'Laptop Computer', 'bn' => 'ল্যাপটপ', 'icon' => 'fa-laptop'],
                ['name' => 'Desktop PC', 'bn' => 'ডেস্কটপ', 'icon' => 'fa-desktop'],
                ['name' => 'Smartphone', 'bn' => 'স্মার্টফোন', 'icon' => 'fa-mobile-screen-button'],
                ['name' => 'Headphones', 'bn' => 'হেডফোন', 'icon' => 'fa-headphones'],
                ['name' => 'Camera', 'bn' => 'ডিজিটাল ক্যামেরা', 'icon' => 'fa-camera'],
                ['name' => 'Keyboard', 'bn' => 'কীবোর্ড', 'icon' => 'fa-keyboard'],
            ],
        ],
    ];

    /**
     * Generate visual 3x3 challenge payload.
     */
    public static function createVisualChallenge(): array
    {
        $categoryKeys = array_keys(self::$challengeCategories);
        $targetKey = $categoryKeys[array_rand($categoryKeys)];
        $targetCategory = self::$challengeCategories[$targetKey];

        // 1. Pick 3 target items
        $targetItems = $targetCategory['items'];
        shuffle($targetItems);
        $selectedTargets = array_slice($targetItems, 0, 3);

        // 2. Pick 6 decoy items from other categories
        $decoyPool = [];
        foreach (self::$challengeCategories as $key => $cat) {
            if ($key !== $targetKey) {
                foreach ($cat['items'] as $item) {
                    $decoyPool[] = $item;
                }
            }
        }
        shuffle($decoyPool);
        $selectedDecoys = array_slice($decoyPool, 0, 6);

        // 3. Merge & Shuffle tiles
        $allTiles = [];
        foreach ($selectedTargets as $item) {
            $allTiles[] = [
                'icon'     => $item['icon'],
                'label'    => $item['name'],
                'is_match' => true,
            ];
        }
        foreach ($selectedDecoys as $item) {
            $allTiles[] = [
                'icon'     => $item['icon'],
                'label'    => $item['name'],
                'is_match' => false,
            ];
        }
        shuffle($allTiles);

        $solutionIndices = [];
        $publicTiles = [];
        foreach ($allTiles as $index => $tile) {
            if ($tile['is_match']) {
                $solutionIndices[] = $index;
            }
            $publicTiles[] = [
                'index' => $index,
                'icon'  => $tile['icon'],
                'label' => $tile['label'],
            ];
        }

        sort($solutionIndices);
        $token = Str::random(32);

        Session::put('login_visual_challenge', [
            'token'        => $token,
            'target_key'   => $targetKey,
            'target_title' => $targetCategory['title'],
            'target_desc'  => $targetCategory['desc'],
            'target_icon'  => $targetCategory['icon'],
            'target_color' => $targetCategory['color'],
            'solution'     => $solutionIndices,
            'verified'     => false,
            'time'         => microtime(true),
        ]);

        return [
            'token'        => $token,
            'target_title' => $targetCategory['title'],
            'target_desc'  => $targetCategory['desc'],
            'target_icon'  => $targetCategory['icon'],
            'target_color' => $targetCategory['color'],
            'tiles'        => $publicTiles,
        ];
    }

    /**
     * Show the login form with anti-caching headers and dynamic bot security challenge.
     */
    public function showLoginForm(Request $request)
    {
        // a page that needs an account (buying an e-book) can say where to come back to; only addresses of this site
        if (is_string($back = $request->query('redirect_to')) && ($back = \App\Support\SafeRedirect::sanitize($back, '')) !== '') {
            Session::put('url.intended', $back);
        }

        // 1. Math bot challenge for standard lightweight check
        $num1 = random_int(2, 9);
        $num2 = random_int(1, 8);
        Session::put('login_bot_challenge', [
            'num1'   => $num1,
            'num2'   => $num2,
            'answer' => $num1 + $num2,
            'time'   => microtime(true),
        ]);

        // 2. Check IP status and whether captcha challenge is required
        $ipStatus = LoginSecurityLog::checkIpStatus($request->ip());
        $requiresCaptcha = (bool)($ipStatus['requires_captcha'] ?? $ipStatus['requires_visual_challenge'] ?? false) || Session::get('show_captcha', false);
        $requiresVisualChallenge = (bool)($ipStatus['requires_visual_challenge'] ?? false);
        $visualChallenge = null;

        if ($requiresVisualChallenge) {
            $visualChallenge = self::createVisualChallenge();
        }

        return response()
            ->view('auth.login', [
                'botNum1'                 => $num1,
                'botNum2'                 => $num2,
                'requiresVisualChallenge' => $requiresVisualChallenge,
                'visualChallenge'         => $visualChallenge,
                'ipStatus'                => $ipStatus,
                'requiresCaptcha'         => $requiresCaptcha,
                'showCaptcha'             => $requiresCaptcha,
                'recaptchaSiteKey'        => RecaptchaService::getSiteKey(),
                'recaptchaEnabled'        => RecaptchaService::isEnabled(),
                'isEmailVerificationEnabled' => \App\Support\SiteSetting::isEmailVerificationEnabled(),
                'isPhoneVerificationEnabled' => \App\Support\SiteSetting::isPhoneVerificationEnabled(),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    /**
     * AJAX endpoint to regenerate human bot security challenge numbers
     */
    public function refreshBotChallenge(Request $request): JsonResponse
    {
        $num1 = random_int(2, 9);
        $num2 = random_int(1, 8);
        Session::put('login_bot_challenge', [
            'num1'   => $num1,
            'num2'   => $num2,
            'answer' => $num1 + $num2,
            'time'   => microtime(true),
        ]);

        return response()->json([
            'success'  => true,
            'num1'     => $num1,
            'num2'     => $num2,
            'equation' => "{$num1} + {$num2} = ?",
        ]);
    }

    /**
     * AJAX endpoint to fetch a fresh Visual Sign Challenge
     */
    public function getVisualChallenge(Request $request): JsonResponse
    {
        $challenge = self::createVisualChallenge();

        return response()->json([
            'success'   => true,
            'challenge' => $challenge,
        ]);
    }

    /**
     * AJAX endpoint to verify selected tiles for the Visual Sign Challenge
     */
    public function verifyVisualChallenge(Request $request): JsonResponse
    {
        $request->validate([
            'selected' => 'required|array',
            'token'    => 'nullable|string',
        ]);

        $storedChallenge = Session::get('login_visual_challenge');
        if (!$storedChallenge) {
            return response()->json([
                'success' => false,
                'message' => 'Challenge expired. Try a new one.',
                'new_challenge' => self::createVisualChallenge(),
            ], 422);
        }

        $userSelected = array_map('intval', (array)$request->input('selected', []));
        sort($userSelected);
        $solution = (array)($storedChallenge['solution'] ?? []);
        sort($solution);

        if ($userSelected === $solution && count($solution) > 0) {
            // Passed human verification!
            $storedChallenge['verified'] = true;
            $storedChallenge['verified_at'] = microtime(true);
            Session::put('login_visual_challenge', $storedChallenge);

            LoginSecurityLog::recordChallengePassed($request->ip());

            return response()->json([
                'success' => true,
                'message' => 'Verified. Now sign in.',
            ]);
        }

        // Failed verification -> Generate new challenge
        $newChallenge = self::createVisualChallenge();

        return response()->json([
            'success'       => false,
            'message'       => 'Wrong selection. Try a new challenge.',
            'new_challenge' => $newChallenge,
        ], 422);
    }

    public function login(Request $request)
    {
        $isAjax = $request->ajax() || $request->wantsJson();

        // 1. Invisible Honeypot Bot Check
        if ($request->filled('website_url_hp') || $request->filled('b_check_field')) {
            $msg = 'লগইন হয়নি। পাতাটি নতুন করে খুলে চেষ্টা করুন।';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            throw ValidationException::withMessages(['email' => $msg]);
        }

        $loginInput = trim((string) ($request->input('email') ?? $request->input('username') ?? $request->input('login') ?? ''));
        $password   = (string) $request->input('password', '');

        if ($loginInput === '' || $password === '') {
            $msg = 'মোবাইল নম্বর বা ই-মেইল আর পাসওয়ার্ড লিখুন।';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            throw ValidationException::withMessages(['email' => $msg]);
        }

        // 2. Intelligent IP Security & Progressive Delay Check
        $ipStatus = LoginSecurityLog::checkIpStatus($request->ip(), $loginInput);
        if ($ipStatus['status'] === 'blocked') {
            $msg = 'অনেকবার ভুল হওয়ায় এই ইন্টারনেট সংযোগ থেকে লগইন আপাতত বন্ধ। সাহায্যের জন্য যোগাযোগ করুন।';
            if ($isAjax) {
                return response()->json(['success' => false, 'is_blocked' => true, 'message' => $msg], 422);
            }
            throw ValidationException::withMessages(['email' => $msg]);
        }

        if ($ipStatus['status'] === 'locked') {
            $remainingSec = $ipStatus['remaining_seconds'] ?? 30;
            $msg = ($remainingSec >= 60)
                ? "Too many attempts. Try again in " . ceil($remainingSec / 60) . " min."
                : "Too many attempts. Try again in {$remainingSec} sec.";
            if ($isAjax) {
                return response()->json([
                    'success'           => false,
                    'is_locked'         => true,
                    'remaining_seconds' => $remainingSec,
                    'show_captcha'      => true,
                    'message'           => $msg,
                ], 429);
            }
            throw ValidationException::withMessages(['email' => $msg]);
        }

        // 3. CAPTCHA Verification Check (Triggered after 3+ failed attempts)
        $isLocalhost = in_array($request->ip(), ['127.0.0.1', '::1', 'localhost'], true) || app()->environment('local');
        $mustVerifyCaptcha = !$isLocalhost && LoginSecurityLog::requiresCaptcha($request->ip(), $loginInput);
        if ($mustVerifyCaptcha) {
            $captchaToken = (string) ($request->input('captcha_token') ?? $request->input('g-recaptcha-response') ?? $request->input('recaptcha_token') ?? '');
            $captchaCode = (string) $request->input('captcha_code', '');

            $isVerified = false;
            if (!empty($captchaToken) && !empty($captchaCode)) {
                $verifyRes = app(CaptchaService::class)->verify($captchaToken, $captchaCode, $request->ip());
                $isVerified = (bool) ($verifyRes['success'] ?? false);
            } elseif (!empty($captchaToken)) {
                $isVerified = RecaptchaService::verify($captchaToken, $request->ip());
            }

            if (!$isVerified) {
                Session::flash('show_captcha', true);
                $msg = 'আপনি মানুষ কি না, আগে যাচাই করুন।';
                if ($isAjax) {
                    return response()->json([
                        'success'          => false,
                        'show_captcha'     => true,
                        'captcha_required' => true,
                        'message'          => $msg,
                    ], 422);
                }
                throw ValidationException::withMessages(['email' => $msg]);
            }

            LoginSecurityLog::recordChallengePassed($request->ip());
        }

        // 4. Brute-Force Rate Limiting Throttling (Max 10 attempts per minute)
        $throttleKey = 'login_attempt:' . sha1($request->ip() . '|' . strtolower($loginInput));
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $msg = 'অনেকবার চেষ্টা হয়েছে। ' . \App\Support\Bn::num($seconds) . ' সেকেন্ড পরে আবার চেষ্টা করুন।';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $msg], 429);
            }
            throw ValidationException::withMessages(['email' => $msg]);
        }

        try {
            // Multi-format normalization (Bangla to English digits, lowercase, trimmed)
            $bnDigits = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
            $enDigits = ['0','1','2','3','4','5','6','7','8','9'];
            $normalizedInput = str_replace($bnDigits, $enDigits, $loginInput);
            $cleanLower = strtolower($normalizedInput);
            $rawDigitsOnly = preg_replace('/[^\d]/', '', $normalizedInput);

            $matchedUser = null;

            // Password hashing is deliberately slow, so each account's password is verified at most once per request.
            $checkedIds = [];
            $passwordMatches = function ($candidate) use ($password, &$checkedIds): bool {
                if (!$candidate || isset($checkedIds[$candidate->id]) || empty($candidate->password)) {
                    return false;
                }
                $checkedIds[$candidate->id] = true;

                return Hash::check($password, $candidate->password);
            };

            // Fast Path 1: Direct indexed lookup by email
            if (filter_var($cleanLower, FILTER_VALIDATE_EMAIL)) {
                $directUser = \App\Models\User::where('email', $cleanLower)->first();
                if ($passwordMatches($directUser)) {
                    $matchedUser = $directUser;
                }
            }

            // Fast Path 2: Direct indexed lookup by phone
            if (!$matchedUser && !empty($rawDigitsOnly) && strlen($rawDigitsOnly) >= 10) {
                $last10 = substr($rawDigitsOnly, -10);
                $directUser = \App\Models\User::whereIn('phone', [$normalizedInput, '0' . $last10, '+880' . $last10, '880' . $last10])->first();
                if ($passwordMatches($directUser)) {
                    $matchedUser = $directUser;
                }
            }

            // Fast Path 3: Direct Admin credentials check
            $adminUsername = strtolower((string) config('services.admin_auth.username', 'admin'));
            $adminEmails = ['ideapbd@gmail.com', 'adideabd@gmail.com', 'admin@ideaabd.com', strtolower((string) config('services.admin_auth.email', ''))];
            $adminPhones = ['01726976982', '01728976982', '1726976982', '1728976982', preg_replace('/[^\d]/', '', (string) config('services.admin_auth.phone', ''))];

            if (!$matchedUser && ($cleanLower === 'admin' || $cleanLower === $adminUsername || in_array($cleanLower, array_filter($adminEmails), true) || in_array($rawDigitsOnly, array_filter($adminPhones), true))) {
                $adminCandidates = \App\Models\User::where('role', \App\Models\User::ROLE_ADMIN)->orWhere('id', 1)->get();
                foreach ($adminCandidates as $cand) {
                    if ($passwordMatches($cand)) {
                        $matchedUser = $cand;
                        break;
                    }
                }
            }

            // Fallback Path: Flexible multi-format candidate query if fast paths did not match
            if (!$matchedUser) {
                $candidates = \App\Models\User::where(function ($query) use ($loginInput, $normalizedInput, $cleanLower, $rawDigitsOnly, $adminUsername, $adminEmails, $adminPhones) {
                    // 1. Exact Email matching (indexed)
                    $query->where('email', $cleanLower)
                        ->orWhere('email', $normalizedInput)
                        ->orWhere('email', $loginInput);

                    // 2. Mobile Phone matching (indexed)
                    $query->orWhere('phone', $normalizedInput)
                        ->orWhere('phone', $loginInput);

                    if (!empty($rawDigitsOnly) && strlen($rawDigitsOnly) >= 8) {
                        $last10 = substr($rawDigitsOnly, -10);
                        $query->orWhere('phone', '0' . $last10)
                            ->orWhere('phone', '+880' . $last10)
                            ->orWhere('phone', '880' . $last10);
                    }

                    // (Full-name login was removed: names are not unique, so a name could point at somebody else's account.)

                    // 4. Admin identifier fallback
                    if ($cleanLower === 'admin' || $cleanLower === $adminUsername || in_array($cleanLower, array_filter($adminEmails), true) || in_array($rawDigitsOnly, array_filter($adminPhones), true)) {
                        $query->orWhere('role', \App\Models\User::ROLE_ADMIN)
                              ->orWhere('id', 1);
                    }
                })
                ->orderByRaw("CASE 
                    WHEN LOWER(email) = ? THEN 1 
                    WHEN phone = ? THEN 2 
                    WHEN role = 'admin' THEN 3 
                    ELSE 4 
                END", [$cleanLower, $normalizedInput])
                ->orderByDesc('is_active')
                ->limit(3)
                ->get();

                foreach ($candidates as $candidate) {
                    if ($passwordMatches($candidate)) {
                        $matchedUser = $candidate;
                        break;
                    }
                }
            }

            if ($matchedUser) {
                // Transparently rehash password to Argon2id if needed
                if (Hash::needsRehash($matchedUser->password)) {
                    $matchedUser->password = Hash::make($password);
                    $matchedUser->save();
                }

                // Clear Rate Limiter & IP security attempts on successful login
                RateLimiter::clear($throttleKey);
                LoginSecurityLog::recordSuccessfulLogin($request->ip(), $loginInput);
                SecurityAuditService::loginSuccess($matchedUser->id, $loginInput);

                Session::forget('login_bot_challenge');
                Session::forget('login_visual_challenge');
                Session::forget('show_captcha');

                // Check active status & pending approval for non-customer roles
                $roleName = $matchedUser->getRoleDisplayName();
                $isPendingAccount = ($matchedUser->reg_status === 'pending') || in_array($matchedUser->role, ['author', 'publisher', 'seller', 'vendor'], true);

                if (isset($matchedUser->is_active) && ! $matchedUser->is_active) {
                    if ($isPendingAccount) {
                        $msg = 'আপনার অ্যাকাউন্ট অ্যাডমিনের অনুমোদনের অপেক্ষায় আছে।';
                    } else {
                        $msg = 'আপনার অ্যাকাউন্ট বন্ধ আছে। আমাদের সঙ্গে যোগাযোগ করুন।';
                    }
                    if ($isAjax) {
                        return response()->json(['success' => false, 'message' => $msg, 'pending_approval' => true], 422);
                    }
                    throw ValidationException::withMessages(['email' => $msg]);
                }

                if ($matchedUser->reg_status === 'pending' && in_array($matchedUser->role, ['author', 'publisher', 'seller', 'vendor'], true)) {
                    $msg = 'আপনার অ্যাকাউন্ট অ্যাডমিনের অনুমোদনের অপেক্ষায় আছে।';
                    if ($isAjax) {
                        return response()->json(['success' => false, 'message' => $msg, 'pending_approval' => true], 422);
                    }
                    throw ValidationException::withMessages(['email' => $msg]);
                }

                // Signing in as someone else in a browser that is still signed in (another tab, a shared computer):
                // end the old account's session first, so nothing of it (cart, admin state) carries over.
                if (Auth::check() && (int) Auth::id() !== (int) $matchedUser->id) {
                    Auth::logout();
                    $request->session()->invalidate();
                }

                Auth::login($matchedUser, $request->boolean('remember'));
                $request->session()->regenerate();

                $default = self::startPage($matchedUser);
                $targetUrl = \App\Support\SafeRedirect::sanitize($request->input('redirect_to') ?: ($request->input('redirect') ?: session()->pull('url.intended')), $default);
                $redirectUrl = $targetUrl;

                if ($isAjax) {
                    return response()->json([
                        'success'  => true,
                        'message'  => 'Signed in.',
                        'redirect' => $redirectUrl,
                    ]);
                }

                if (!empty($matchedUser->must_change_password)) {
                    return redirect()->route('my-account')->with('warning', 'Signed in. Your account is pending approval.');
                }

                return redirect()->to($redirectUrl);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Login process error: ' . $e->getMessage(), [
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
            ]);

            $msg = 'লগইন হয়নি। আবার চেষ্টা করুন।';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            throw ValidationException::withMessages(['email' => $msg]);
        }

        RateLimiter::hit($throttleKey, 60);
        $failResult = LoginSecurityLog::recordFailedAttempt($request->ip(), $loginInput);
        SecurityAuditService::loginFailed($loginInput, $failResult['count'] ?? 1);

        $showCaptcha = (bool) ($failResult['show_captcha'] ?? false);
        if ($showCaptcha) {
            Session::flash('show_captcha', true);
        }

        $firstCandidate = isset($candidates) ? $candidates->first() : null;
        // Only an account that really has no password of its own is told to set one; an account with a password
        // (verified phone or not) simply got the password wrong, and saying otherwise sends people the wrong way.
        $isUnverifiedAccount = $firstCandidate && (empty($firstCandidate->password) || (isset($firstCandidate->reg_data['has_custom_password']) && !$firstCandidate->reg_data['has_custom_password']));

        if ($isAjax) {
            if ($firstCandidate) {
                return response()->json([
                    'success'          => false,
                    // never the account's name or number: whoever typed a stranger's e-mail used to get both
                    'requires_otp'     => (bool) $isUnverifiedAccount,
                    'is_unverified'    => (bool) $isUnverifiedAccount,
                    'show_captcha'     => $showCaptcha,
                    'captcha_required' => (bool) ($failResult['requires_captcha'] ?? false),
                    'message'          => $isUnverifiedAccount
                        ? 'এই অ্যাকাউন্টে পাসওয়ার্ড নেই। মোবাইলে কোড নিয়ে পাসওয়ার্ড বানান।'
                        : ($failResult['message'] ?? 'মোবাইল/ই-মেইল বা পাসওয়ার্ড মেলেনি।'),
                ], 422);
            }

            return response()->json([
                'success'          => false,
                'requires_otp'     => false,
                'is_unverified'    => false,
                'show_captcha'     => $showCaptcha,
                'captcha_required' => (bool) ($failResult['requires_captcha'] ?? false),
                'attempts'         => $failResult['count'] ?? 1,
                'cooldown_seconds' => $failResult['cooldown_seconds'] ?? 0,
                'is_blocked'       => ($failResult['action'] ?? '') === 'auto_blocked',
                'message'          => $failResult['message'] ?? 'মোবাইল/ই-মেইল বা পাসওয়ার্ড মেলেনি।',
            ], 422);
        }

        if ($isUnverifiedAccount) {
            throw ValidationException::withMessages([
                'email' => 'এই অ্যাকাউন্টে পাসওয়ার্ড নেই। মোবাইলে কোড নিয়ে পাসওয়ার্ড বানান।',
            ]);
        }

        throw ValidationException::withMessages([
            'email' => $failResult['message'] ?? 'মোবাইল/ই-মেইল বা পাসওয়ার্ড মেলেনি।',
        ]);
    }

    /**
     * Send 6-digit OTP code to user's mobile for Password Setup / OTP Login.
     */
    public function sendLoginOtp(Request $request)
    {
        $request->validate([
            'phone' => ['required', 'string', 'max:50'],
        ], [
            'phone.required' => 'Enter your phone number.',
        ]);

        $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
        $en = ['0','1','2','3','4','5','6','7','8','9'];
        $rawPhone = trim(str_replace($bn, $en, (string) $request->input('phone')));
        $cleanDigits = preg_replace('/[^\d]/', '', $rawPhone);

        $isEmail = filter_var(strtolower($rawPhone), FILTER_VALIDATE_EMAIL) !== false;
        if (!$isEmail && strlen($cleanDigits) < 10) {
            $msg = 'সঠিক মোবাইল নম্বর লিখুন।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withInput()->with('error', $msg);
        }

        // 1. Find the account: exact phone formats or exact email (a partial "ends with" match could pick a stranger's account)
        $user = self::findOtpAccount($rawPhone);
        if ($user && $user->phone) {
            $cleanDigits = preg_replace('/[^\d]/', '', (string) $user->phone);
        }
        if (!$user && $isEmail) {
            $msg = 'এই ই-মেইলে কোনো অ্যাকাউন্ট নেই। মোবাইল নম্বর দিন।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withInput()->with('error', $msg);
        }
        if (strlen($cleanDigits) < 10) {
            $msg = 'এই অ্যাকাউন্টে মোবাইল নম্বর নেই। পাসওয়ার্ড দিয়ে লগইন করুন বা “ভুলে গেছেন?” চাপুন।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withInput()->with('error', $msg);
        }
        $last10 = substr($cleanDigits, -10);

        // 2. If user not found, check event registrations or create new user
        if (!$user) {
            $eventReg = null;
            if (class_exists(\App\Models\EventRegistration::class)) {
                $eventReg = \App\Models\EventRegistration::where('phone', 'LIKE', '%' . $last10)->first();
            }

            $userName = $eventReg?->name ?: ('User ' . $last10);
            // The e-mail must be free: an e-mail already used by another account made this create fail with an error.
            $userEmail = $eventReg?->email ? strtolower(trim($eventReg->email)) : '';
            if ($userEmail === '' || \App\Models\User::where('email', $userEmail)->exists()) {
                $userEmail = '0' . $last10 . '@ideaabd.com';
                if (\App\Models\User::where('email', $userEmail)->exists()) {
                    $userEmail = '0' . $last10 . '.' . strtolower(\Illuminate\Support\Str::random(5)) . '@ideaabd.com';
                }
            }

            // Auto-create or link user account for OTP authentication
            $user = \App\Models\User::create([
                'name'              => $userName,
                'email'             => $userEmail,
                'phone'             => '0' . $last10,
                'password'          => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(24)),
                'role'              => \App\Models\User::ROLE_CUSTOMER,
                'reg_type'          => 'buyer',
                'is_active'         => true,
                'phone_verified_at' => null,
            ]);

            if ($eventReg) {
                $eventReg->update(['user_id' => $user->id]);
            }
        }

        $targetPhone = $user->phone ?: ('0' . $last10);
        $otpCode = (string) random_int(100000, 999999);
        $expireAt = now()->addMinutes(2);

        // Store OTP in Cache for 2 minutes
        $cachePayload = [
            'user_id'    => $user->id,
            'phone'      => $targetPhone,
            'otp'        => $otpCode,
            'expires_at' => $expireAt->timestamp,
        ];

        \Illuminate\Support\Facades\Cache::put('login_otp_' . $user->id, $cachePayload, $expireAt);
        \Illuminate\Support\Facades\Cache::put('login_otp_' . $last10, $cachePayload, $expireAt);
        \Illuminate\Support\Facades\Cache::put('login_otp_' . preg_replace('/[^\d]/', '', $targetPhone), $cachePayload, $expireAt);
        // (No longer also written to the password-reset key: a login code used to overwrite a reset code sent a
        //  moment earlier, so whichever arrived first was "wrong".)

        // Send SMS via SmsService
        $smsResult = null;
        try {
            $smsText = "Idea Prokashon: Your login & password setup OTP code is {$otpCode} (Valid 2 mins). www.ideaabd.com";
            $smsResult = \App\Services\SmsService::send($targetPhone, $smsText);
            \Illuminate\Support\Facades\Log::info("Login OTP SMS Result for {$targetPhone}: " . json_encode($smsResult));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Login OTP SMS Send Exception: " . $e->getMessage());
        }

        // SmsGuard refused the number (fake, daily limit reached, or blocked): say so instead of promising a code that never comes
        if (is_array($smsResult) && empty($smsResult['success']) && !empty($smsResult['code'])) {
            \Illuminate\Support\Facades\Cache::forget('login_otp_' . $user->id);
            \Illuminate\Support\Facades\Cache::forget('login_otp_' . $last10);
            \Illuminate\Support\Facades\Cache::forget('login_otp_' . preg_replace('/[^\d]/', '', $targetPhone));

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $smsResult['message'], 'retry_after' => $smsResult['retry_after'] ?? null], 429);
            }

            return back()->withErrors(['phone' => $smsResult['message']]);
        }

        $maskedPhone = substr($targetPhone, 0, 3) . '****' . substr($targetPhone, -4);
        $msg = "{$maskedPhone} নম্বরে ৬ সংখ্যার কোড পাঠানো হয়েছে। মেয়াদ ২ মিনিট।";

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success'      => true,
                'phone'        => $isEmail ? $maskedPhone : $targetPhone,
                'message'      => $msg,
                'countdown'    => 120,
                'sms_status'   => $smsResult['response_code'] ?? null,
            ]);
        }

        return back()->with('status', $msg);
    }

    /**
     * Verify OTP and Set Permanent Password with Immediate Auto-Login.
     */
    public function verifyOtpAndSetPassword(Request $request)
    {
        $request->validate([
            'phone'                 => ['required', 'string'],
            'otp'                   => ['required', 'string', 'digits:6'],
            'password'              => ['required', 'string', 'min:8', 'max:64', 'confirmed', new \App\Rules\StrongPassword()],
            'password_confirmation' => ['required', 'string'],
            'redirect_to'           => ['nullable', 'string', 'max:500'],
        ], [
            'phone.required'                 => 'মোবাইল নম্বর লিখুন।',
            'otp.required'                   => '৬ সংখ্যার কোডটি লিখুন।',
            'otp.digits'                     => 'OTP code must be exactly 6 digits.',
            'password.required'              => 'নতুন পাসওয়ার্ড লিখুন।',
            'password.min'                   => 'পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।',
            'password.confirmed'            => 'দুটি পাসওয়ার্ড এক নয়।',
            'password_confirmation.required' => 'পাসওয়ার্ড আবার লিখুন।',
        ]);

        $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
        $en = ['0','1','2','3','4','5','6','7','8','9'];
        $rawPhone = trim(str_replace($bn, $en, (string) $request->input('phone')));
        $cleanDigits = preg_replace('/[^\d]/', '', $rawPhone);
        $last10 = substr($cleanDigits, -10);
        $otp = trim(str_replace($bn, $en, (string) $request->input('otp')));

        // Find candidate user (exact formats only: with fewer than 10 digits the old "ends with" match was LIKE '%',
        // i.e. the first account in the table)
        $user = self::findOtpAccount($rawPhone);
        if ($user && strlen($cleanDigits) < 10 && $user->phone) {
            $cleanDigits = preg_replace('/[^\d]/', '', (string) $user->phone);
            $last10 = substr($cleanDigits, -10);
        }

        if (!$user || strlen($last10) < 10) {
            $msg = 'এই নম্বরে অ্যাকাউন্ট পাওয়া যায়নি। নম্বরটি দেখুন।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withInput()->with('error', $msg);
        }

        // A switched-off account stays off; and after OtpGuard::MAX wrong codes this account takes no more guesses.
        if (! $user->is_active || \App\Support\OtpGuard::locked('login', (string) $user->id)) {
            $msg = $user->is_active ? 'অনেকবার ভুল কোড দেওয়া হয়েছে। ১৫ মিনিট পরে নতুন কোড নিন।' : 'এই অ্যাকাউন্টটি বন্ধ আছে।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 429);
            }
            return back()->withInput()->with('error', $msg);
        }

        // Verify OTP against cache
        $cached1 = \Illuminate\Support\Facades\Cache::get('login_otp_' . $user->id);
        $cached2 = \Illuminate\Support\Facades\Cache::get('login_otp_' . $last10);
        $cached3 = \Illuminate\Support\Facades\Cache::get('login_otp_' . preg_replace('/[^\d]/', '', (string)$user->phone));
        $cached4 = \Illuminate\Support\Facades\Cache::get('pwd_reset_otp_' . $last10);

        $matchedPayload = null;
        foreach ([$cached1, $cached2, $cached3, $cached4] as $cand) {
            // The code belongs to the account it was sent for: never set the password of a different account
            // (two accounts with one phone number used to share codes).
            if ($cand && is_array($cand) && isset($cand['otp']) && hash_equals((string) $cand['otp'], $otp)
                && (int) ($cand['user_id'] ?? 0) === (int) $user->id) {
                if (!isset($cand['expires_at']) || now()->timestamp <= $cand['expires_at']) {
                    $matchedPayload = $cand;
                    break;
                }
            }
        }

        if (!$matchedPayload) {
            \App\Support\OtpGuard::fail('login', (string) $user->id);
            $msg = 'কোড ভুল, নয়তো মেয়াদ শেষ।';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withInput()->with('error', $msg);
        }

        // Update password and mark verified
        $regData = is_array($user->reg_data) ? $user->reg_data : [];
        $regData['has_custom_password'] = true;
        $regData['password_set_at'] = now()->toDateTimeString();

        $user->update([
            'password'          => \Illuminate\Support\Facades\Hash::make($request->input('password')),
            'phone_verified_at' => $user->phone_verified_at ?: now(),
            'reg_data'          => $regData,
        ]);

        \App\Support\OtpGuard::clear('login', (string) $user->id);
        // Clear OTP caches
        \Illuminate\Support\Facades\Cache::forget('login_otp_' . $user->id);
        \Illuminate\Support\Facades\Cache::forget('login_otp_' . $last10);
        \Illuminate\Support\Facades\Cache::forget('login_otp_' . preg_replace('/[^\d]/', '', (string)$user->phone));
        \Illuminate\Support\Facades\Cache::forget('pwd_reset_otp_' . $last10);

        // Auto Log In (ending another account's session in this browser first)
        if (Auth::check() && (int) Auth::id() !== (int) $user->id) {
            Auth::logout();
            $request->session()->invalidate();
        }
        \Illuminate\Support\Facades\Auth::login($user, true);
        $request->session()->regenerate();

        $targetUrl = \App\Support\SafeRedirect::sanitize($request->input('redirect_to'), self::startPage($user));
        $msg = 'পাসওয়ার্ড রাখা হলো, লগইন হয়েছে।';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => $targetUrl,
                'user'     => [
                    'id'    => $user->id,
                    'name'  => $user->name,
                    'phone' => $user->phone,
                ],
            ]);
        }

        return redirect()->to($targetUrl)->with('success', $msg);
    }

    /**
     * The account an OTP is for: exact e-mail, or the phone in any of its stored formats (017…, 88017…, +88017…).
     * When two accounts share a phone the same one is always chosen (active, verified, oldest), so the account the
     * code was sent for is also the one it unlocks.
     */
    public static function findOtpAccount(string $input): ?\App\Models\User
    {
        $input = trim($input);
        $email = strtolower($input);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return \App\Models\User::where('email', $email)->first();
        }

        $digits = preg_replace('/[^\d]/', '', $input);
        if (strlen($digits) < 10) {
            return null;
        }
        $last10 = substr($digits, -10);
        $formats = array_values(array_unique([$input, $digits, $last10, '0' . $last10, '880' . $last10, '+880' . $last10, '+88 0' . $last10, '88 0' . $last10]));

        // Ending in the same 10 digits is the same BD number (safe only with all 10 digits).
        return \App\Models\User::where(fn ($q) => $q->whereIn('phone', $formats)->orWhere('phone', 'LIKE', '%' . $last10))
            ->orderByDesc('is_active')
            ->orderByRaw('CASE WHEN phone_verified_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('id')
            ->first();
    }

    public function logout(Request $request)
    {
        // a picture or link on another site must not be able to sign people out
        if ($request->isMethod('GET') && $request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return redirect()->to(url('/'));
        }

        try {
            if (Auth::check()) {
                Auth::logout();
            }
        } catch (\Throwable $e) {
            // Ignore auth driver exceptions
        }

        try {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } catch (\Throwable $e) {
            // Ignore session invalidation exceptions
        }

        // books kept for offline reading leave the browser with their reader (layouts/app.blade.php sees this cookie)
        \Illuminate\Support\Facades\Cookie::queue(cookie('ebook_offline_clear', '1', 60 * 24 * 30, null, null, null, false));

        $redirectTo = \App\Support\SafeRedirect::sanitize($request->input('redirect_to'), url('/'));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'  => true,
                'message'  => 'Logged out successfully.',
                'redirect' => $redirectTo,
            ]);
        }

        return redirect($redirectTo)->with('success', 'Signed out.');
    }

    /** Where a person starts after signing in when no page was asked for: an appointed seller goes straight to the selling pages. */
    private static function startPage(\App\Models\User $user): string
    {
        return match (true) {
            $user->isAdmin() => route('admin.dashboard'),
            \App\Support\SellerMoney::maySell($user) => route('subadmin.dashboard'),
            default => route('home'),
        };
    }
}
