<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The second step at login: a 6-digit code from an authenticator app (RFC 6238: SHA-1, 30 seconds), or a spare code.
 * Off until the person switches it on in their profile, so nobody is locked out by an update.
 */
final class TwoStep
{
    public const SESSION_KEY = 'two_step_ok';
    private const COOKIE = 'two_step_device';
    private const TRUST_DAYS = 30;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function on(?User $user): bool
    {
        return $user !== null && $user->two_step_at !== null && ! empty($user->two_step_secret);
    }

    public static function newSecret(): string
    {
        $out = '';
        for ($i = 0; $i < 32; $i++) {
            $out .= self::ALPHABET[random_int(0, 31)];
        }

        return $out;
    }

    public static function uri(User $user, string $secret): string
    {
        $shop = 'Idea Prokashon';

        return 'otpauth://totp/' . rawurlencode($shop . ':' . $user->email) . '?' . http_build_query(['secret' => $secret, 'issuer' => $shop], '', '&', PHP_QUERY_RFC3986);
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr((int) bindec($byte));
            }
        }
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $at = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $at, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** The time step the code belongs to (one step early or late is allowed for a slow clock), or null. */
    public static function match(string $secret, string $code): ?int
    {
        $code = self::digits($code);
        $now = intdiv(now()->timestamp, 30);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (strlen($code) === 6 && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** A code works once: the same six digits are refused the second time, and a spare code is used up. */
    public static function accept(User $user, string $input): bool
    {
        if (OtpGuard::locked('two-step', (string) $user->id)) {
            return false;
        }
        $step = self::match((string) $user->two_step_secret, $input);
        $ok = $step !== null && Cache::add("two-step-used:{$user->id}:{$step}", 1, 120);
        if (! $ok && $step === null) {
            $typed = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input));
            $left = (array) $user->two_step_codes;
            foreach ($left as $i => $hash) {
                if (strlen($typed) === 10 && hash_equals((string) $hash, self::hash($typed))) {
                    unset($left[$i]);
                    $user->forceFill(['two_step_codes' => array_values($left)])->save();
                    $ok = true;
                    break;
                }
            }
        }
        $ok ? OtpGuard::clear('two-step', (string) $user->id) : OtpGuard::fail('two-step', (string) $user->id);

        return $ok;
    }

    /** @return string[] eight spare codes to show once; only their hashes are kept */
    public static function switchOn(User $user, string $secret): array
    {
        $plain = [];
        for ($i = 0; $i < 8; $i++) {
            $plain[] = strtoupper(bin2hex(random_bytes(5)));
        }
        $user->forceFill(['two_step_secret' => $secret, 'two_step_codes' => array_map(self::hash(...), $plain), 'two_step_at' => now()])->save();

        return array_map(fn ($c) => substr($c, 0, 5) . '-' . substr($c, 5), $plain);
    }

    public static function switchOff(User $user): void
    {
        $user->forceFill(['two_step_secret' => null, 'two_step_codes' => null, 'two_step_at' => null])->save();
    }

    public static function passed(Request $request, User $user): bool
    {
        return (int) $request->session()->get(self::SESSION_KEY) === (int) $user->id || self::trusted($request, $user);
    }

    public static function trustCookie(User $user): Cookie
    {
        $until = now()->addDays(self::TRUST_DAYS)->timestamp;

        return cookie(self::COOKIE, $user->id . '|' . $until . '|' . self::sign($user, $until), self::TRUST_DAYS * 1440, null, null, null, true, false, 'lax');
    }

    private static function trusted(Request $request, User $user): bool
    {
        $parts = explode('|', (string) $request->cookie(self::COOKIE));

        return count($parts) === 3 && (int) $parts[0] === (int) $user->id && (int) $parts[1] > now()->timestamp
            && hash_equals(self::sign($user, (int) $parts[1]), $parts[2]);
    }

    /** Tied to the key and the password: changing either makes every trusted device ask again. */
    private static function sign(User $user, int $until): string
    {
        return hash_hmac('sha256', $user->id . '|' . $until . '|' . $user->two_step_secret . '|' . $user->password, (string) config('app.key'));
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', str_replace(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9), $value));
    }
}
