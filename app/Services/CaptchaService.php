<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CaptchaService
{
    /** How long a solved picture counts: the codes can take a while to arrive. */
    private const PROOF_MINUTES = 120;
    private const SESSION_PROOF = 'signup_picture_solved';

    /**
     * Only characters a person can still tell apart when they are bent and blurred: none of the pairs
     * 0/O/Q, 1/I/L, 2/Z, 5/S, 8/B, 6/G, U/V, D/O, J/I.
     */
    private const CHARACTERS = '3479ACEFHKMNPRTWXY';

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
        ], now()->addMinutes(self::PROOF_MINUTES));
        session([self::SESSION_PROOF => ['token' => $proofToken, 'at' => now()->timestamp]]);

        return [
            'success'     => true,
            'message'     => 'CAPTCHA verified successfully.',
            'proof_token' => $proofToken,
        ];
    }

    /**
     * The solved picture this sign-up may use, or null. It is only looked at here: a sign-up that stops for another
     * reason (a code, a used e-mail) keeps it. In the browser session that solved it, it holds although the address
     * of a phone changes; from anywhere else the address must be the same.
     */
    public function solvedProof(?string $proofToken, ?string $clientIp = null): ?string
    {
        $mine = session(self::SESSION_PROOF);
        if (is_array($mine) && ($mine['at'] ?? 0) > now()->subMinutes(self::PROOF_MINUTES)->timestamp
            && ! Cache::has('captcha_used_' . $mine['token'])) {
            return $mine['token'];
        }

        $data = $proofToken ? Cache::get('captcha_proof_' . $proofToken) : null;
        if (! $data || Cache::has('captcha_used_' . $proofToken)) {
            return null;
        }

        return ($data['ip'] ?? null) === ($clientIp ?: request()->ip()) ? $proofToken : null;
    }

    /** Uses the proof up, once: of two requests with the same proof only one gets true. */
    public function useProof(string $proofToken): bool
    {
        return Cache::add('captcha_used_' . $proofToken, 1, now()->addMinutes(self::PROOF_MINUTES + 5));
    }

    /** The account could not be saved after all: the person need not solve another picture. */
    public function giveProofBack(string $proofToken): void
    {
        Cache::forget('captcha_used_' . $proofToken);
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
     * Each letter is turned and its size varies, neighbours touch, lines of the letters' own colour cross them, the whole
     * is bent in waves and softened: a text scanner finds no clean edges or gaps, a person still reads it.
     */
    private function picture(string $code): string
    {
        [$w, $h] = [414, 138];      // three times the size on the page
        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);
        $paper = imagecolorallocate($img, 241, 245, 249);
        imagefill($img, 0, 0, $paper);

        // one ink for letters and lines, so that they cannot be told apart by colour
        $inks = [[15, 23, 42], [30, 58, 138], [21, 94, 117], [22, 101, 52], [131, 24, 67], [91, 33, 182]];
        [$r, $g, $b] = $inks[random_int(0, count($inks) - 1)];
        $ink = imagecolorallocate($img, $r, $g, $b);

        // pale letters of no meaning behind the real ones
        $font = public_path('fonts/kalpurush/kalpurush.ttf');
        $pale = imagecolorallocatealpha($img, $r, $g, $b, 106);
        $ttf = function_exists('imagettfbbox');
        for ($i = 0; $i < 9; $i++) {
            $char = self::CHARACTERS[random_int(0, strlen(self::CHARACTERS) - 1)];
            $ttf ? imagettftext($img, random_int(24, 40), random_int(-50, 50), random_int(0, $w - 30), random_int(30, $h), $pale, $font, $char)
                : imagestring($img, 5, random_int(0, $w - 20), random_int(0, $h - 20), $char, $pale);
        }

        $step = ($w - 60) / strlen($code);
        foreach (str_split($code) as $i => $char) {
            if (! $ttf) {        // a server without FreeType: the built-in letters, enlarged
                $cell = imagecreate(9, 15);
                imagecolortransparent($cell, imagecolorallocate($cell, 255, 255, 255));
                imagestring($cell, 5, 0, 0, $char, imagecolorallocate($cell, $r, $g, $b));
                imagecopyresized($img, $cell, (int) (30 + $i * $step), random_int(14, 34), 0, 0, 54, 90, 9, 15);
                continue;
            }
            $size = random_int(60, 72);
            $turn = random_int(-22, 22);
            $box = imagettfbbox($size, $turn, $font, $char);
            [$left, $right] = [min($box[0], $box[6]), max($box[2], $box[4])];
            $x = (int) (30 + $i * $step + ($step - ($right - $left)) / 2 - $left);
            $y = (int) ($h / 2 - (min($box[5], $box[7]) + max($box[1], $box[3])) / 2 + random_int(-9, 9));
            foreach ([0, 1, 2, 3] as $bold) {
                imagettftext($img, $size, $turn, $x + $bold, $y, $ink, $font, $char);
            }
        }

        // lines across the letters: some of the ink, some of the paper that cut through them
        for ($i = 0; $i < 7; $i++) {
            $colour = $i < 5 ? $ink : $paper;
            [$y1, $y2, $bend] = [random_int(15, $h - 15), random_int(15, $h - 15), random_int(-45, 45)];
            for ($x = 0; $x < $w; $x += 3) {
                $at = fn (int $x) => (int) ($y1 + ($y2 - $y1) * $x / $w + $bend * sin(M_PI * $x / $w));
                imagesetthickness($img, $i < 5 ? 3 : 2);
                imageline($img, $x, $at($x), $x + 3, $at($x + 3), $colour);
            }
        }
        for ($i = 0; $i < 260; $i++) {
            imagefilledellipse($img, random_int(0, $w), random_int(0, $h), $d = random_int(2, 4), $d, random_int(0, 3) ? $ink : $paper);
        }

        // bent in two waves, never twice the same
        $bent = imagecreatetruecolor($w, $h);
        imagefill($bent, 0, 0, $paper);
        [$p1, $p2, $l1, $l2] = [random_int(0, 628) / 100, random_int(0, 628) / 100, random_int(95, 140), random_int(60, 90)];
        for ($x = 0; $x < $w; $x++) {
            $dy = 9 * sin(2 * M_PI * $x / $l1 + $p1);
            for ($y = 0; $y < $h; $y++) {
                $fromX = (int) round($x + 6 * sin(2 * M_PI * $y / $l2 + $p2));
                $fromY = (int) round($y + $dy);
                if ($fromX >= 0 && $fromX < $w && $fromY >= 0 && $fromY < $h) {
                    imagesetpixel($bent, $x, $y, imagecolorat($img, $fromX, $fromY));
                }
            }
        }
        for ($i = 0; $i < 5; $i++) {
            imagefilter($bent, IMG_FILTER_GAUSSIAN_BLUR);
        }

        ob_start();
        imagepng($bent, null, 6);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }
}
