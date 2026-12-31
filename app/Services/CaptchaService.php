<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CaptchaService
{
    /**
     * Clear, high-contrast, unambiguous character pool (A-Z, 2-9).
     * Excludes ambiguous characters (0, O, 1, I, l) to eliminate user confusion.
     */
    private const CHARACTERS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /**
     * CAPTCHA expiration time in seconds (5 minutes).
     */
    public const EXPIRATION_SECONDS = 300;

    /**
     * Maximum failed attempts per IP before temporary throttling.
     */
    public const MAX_ATTEMPTS = 10;   // a whole shop or a mobile network can share one address

    /**
     * Throttling duration in seconds (10 minutes).
     */
    public const THROTTLE_DURATION = 600;

    /**
     * Generate a new unique CAPTCHA challenge.
     *
     * @param string|null $clientIp
     * @param int|null $length
     * @return array{token: string, image: string, expires_in: int}
     */
    public function generate(?string $clientIp = null, ?int $length = null): array
    {
        if ($length === null || $length < 3 || $length > 8) {
            $length = 5;
        }

        $code = $this->generateRandomCode($length, $clientIp);
        $token = (string) Str::uuid();

        // Store token in Cache for 5 minutes (300 seconds)
        $cacheKey = $this->getCacheKey($token);
        Cache::put($cacheKey, [
            'code'       => $code,
            'ip'         => $clientIp,
            'created_at' => now()->timestamp,
        ], now()->addSeconds(self::EXPIRATION_SECONDS));

        // Track last generated code per IP/Session to avoid consecutive identical codes
        if ($clientIp) {
            Cache::put('last_captcha_code_' . md5($clientIp), $code, now()->addMinutes(10));
        }

        $base64Image = $this->picture($code);

        return [
            'token'      => $token,
            'image'      => $base64Image,
            'length'     => strlen($code),
            'expires_in' => self::EXPIRATION_SECONDS,
        ];
    }

    /**
     * Generate random code and ensure it is not identical to the immediately previous code.
     */
    private function generateRandomCode(int $length, ?string $clientIp = null): string
    {
        $lastCode = $clientIp ? Cache::get('last_captcha_code_' . md5($clientIp)) : null;
        $maxTries = 5;
        $code = '';

        while ($maxTries-- > 0) {
            $code = '';
            $poolLength = strlen(self::CHARACTERS);

            for ($i = 0; $i < $length; $i++) {
                $code .= self::CHARACTERS[random_int(0, $poolLength - 1)];
            }

            if ($code !== $lastCode) {
                break;
            }
        }

        return $code;
    }

    /**
     * Verify user submitted CAPTCHA code.
     *
     * @param string $token
     * @param string $userInputCode
     * @param string|null $clientIp
     * @return array{success: bool, message: string, proof_token?: string}
     */
    public function verify(string $token, string $userInputCode, ?string $clientIp = null): array
    {
        $ip = $clientIp ?: request()->ip();

        // 1. Check Rate Limiting on IP
        if ($this->isRateLimited($ip)) {
            return [
                'success' => false,
                'message' => 'অনেকবার ভুল হয়েছে। ১০ মিনিট পরে আবার চেষ্টা করুন।',
            ];
        }

        $cacheKey = $this->getCacheKey($token);
        $cachedData = Cache::get($cacheKey);

        // 2. Token must exist and not be expired
        if (!$cachedData || !isset($cachedData['code'])) {
            return [
                'success' => false,
                'message' => 'ছবির মেয়াদ শেষ। নতুন ছবি দেখে লিখুন।',
            ];
        }

        // one picture, one answer: right or wrong, it is used up
        Cache::forget($cacheKey);
        $actualCode = (string) $cachedData['code'];

        // 3. Clean and normalize inputs (Case-insensitive comparison for superior UX & accessibility)
        $cleanUserInput = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($userInputCode)));
        $cleanActualCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $actualCode));

        if ($cleanUserInput === '' || $cleanUserInput !== $cleanActualCode) {
            $this->recordFailedAttempt($ip);
            return [
                'success' => false,
                'message' => 'অক্ষর মেলেনি। নতুন ছবি দেখে আবার লিখুন।',
            ];
        }

        // 4. Verification successful: reset failed attempt counter and issue single-use proof token
        $this->resetFailedAttempts($ip);
        $proofToken = (string) Str::uuid();
        Cache::put('captcha_proof_' . $proofToken, [
            'ip'         => $ip,
            'verified_at'=> now()->timestamp,
        ], now()->addMinutes(15));

        return [
            'success'     => true,
            'message'     => 'CAPTCHA verified successfully.',
            'proof_token' => $proofToken,
        ];
    }

    /**
     * Validate a registration proof token.
     */
    public function validateProofToken(?string $proofToken, ?string $clientIp = null): bool
    {
        if (empty($proofToken)) {
            return false;
        }

        $key = 'captcha_proof_' . $proofToken;
        $data = Cache::get($key);

        if (!$data) {
            return false;
        }

        // Optional IP check
        $ip = $clientIp ?: request()->ip();
        if (isset($data['ip']) && $data['ip'] !== $ip && $data['ip'] !== '127.0.0.1' && $ip !== '127.0.0.1') {
            return false;
        }

        // Consume proof token after successful registration usage
        Cache::forget($key);
        return true;
    }

    /**
     * Check if client IP is currently rate-limited.
     */
    private function isRateLimited(string $ip): bool
    {
        $throttleKey = 'captcha_throttle_' . md5($ip);
        return Cache::has($throttleKey);
    }

    /**
     * Record a failed attempt and throttle if threshold reached.
     */
    private function recordFailedAttempt(string $ip): void
    {
        $attemptsKey = 'captcha_attempts_' . md5($ip);
        $attempts = (int) Cache::get($attemptsKey, 0) + 1;
        Cache::put($attemptsKey, $attempts, now()->addSeconds(self::THROTTLE_DURATION));

        if ($attempts >= self::MAX_ATTEMPTS) {
            Cache::put('captcha_throttle_' . md5($ip), true, now()->addSeconds(self::THROTTLE_DURATION));
            Log::warning("CAPTCHA Rate limit triggered for IP: {$ip} after {$attempts} failed attempts.");
        }
    }

    /**
     * Reset failed attempts upon successful verification.
     */
    private function resetFailedAttempts(string $ip): void
    {
        Cache::forget('captcha_attempts_' . md5($ip));
        Cache::forget('captcha_throttle_' . md5($ip));
    }

    /**
     * Generate cache key for a token.
     */
    private function getCacheKey(string $token): string
    {
        return 'captcha_challenge_' . $token;
    }

    /**
     * The letters as pixels. (They used to be an SVG, whose source spells the answer out for any program to read.)
     * Large, dark and turned a little, with thin lines behind them, so that a person reads them at a glance.
     */
    private function picture(string $code): string
    {
        [$w, $h] = [414, 138];      // three times the size on the page
        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);
        imagefill($img, 0, 0, imagecolorallocate($img, 248, 250, 252));

        $inks = [[15, 23, 42], [30, 58, 138], [21, 94, 117], [22, 101, 52], [131, 24, 67], [91, 33, 182]];
        for ($i = 0; $i < 7; $i++) {
            [$r, $g, $b] = $inks[array_rand($inks)];
            imagesetthickness($img, random_int(2, 3));
            imagearc($img, random_int(0, $w), random_int(-40, $h + 40), random_int(200, 520), random_int(80, 260), random_int(0, 360), random_int(400, 700), imagecolorallocatealpha($img, $r, $g, $b, 88));
        }

        $font = public_path('fonts/kalpurush/kalpurush.ttf');
        $step = ($w - 40) / strlen($code);
        foreach (str_split($code) as $i => $char) {
            [$r, $g, $b] = $inks[array_rand($inks)];
            $ink = imagecolorallocate($img, $r, $g, $b);
            if (! function_exists('imagettfbbox')) {        // a server without FreeType: the built-in letters, enlarged
                $cell = imagecreate(9, 15);
                imagecolortransparent($cell, imagecolorallocate($cell, 255, 255, 255));
                imagestring($cell, 5, 0, 0, $char, imagecolorallocate($cell, $r, $g, $b));
                imagecopyresized($img, $cell, (int) (26 + $i * $step), random_int(14, 34), 0, 0, 54, 90, 9, 15);
                continue;
            }
            $size = random_int(58, 66);
            $turn = random_int(-16, 16);
            $box = imagettfbbox($size, $turn, $font, $char);
            $x = (int) (20 + $i * $step + ($step - (max($box[2], $box[4]) - min($box[0], $box[6]))) / 2 - min($box[0], $box[6]));
            $y = (int) ($h / 2 - (min($box[5], $box[7]) + max($box[1], $box[3])) / 2 + random_int(-8, 8));
            imagettftext($img, $size, $turn, $x, $y, $ink, $font, $char);
            imagettftext($img, $size, $turn, $x + 2, $y, $ink, $font, $char);     // a little bolder
        }

        ob_start();
        imagepng($img, null, 6);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }
}
