<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Wrong-code counter for one account (by phone or e-mail, whatever IP the guesses come from).
 * A 6-digit code has a million values; after MAX wrong tries the account's codes stop working
 * until a new one is requested and the lock window passes.
 */
final class OtpGuard
{
    public const MAX = 5;
    private const MINUTES = 15;

    public static function key(string $scope, string $identifier): string
    {
        $id = trim(str_replace(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9), $identifier));
        $digits = preg_replace('/\D/', '', $id);
        $norm = (! str_contains($id, '@') && strlen($digits) >= 10) ? substr($digits, -10) : strtolower($id);

        return 'otp_fail:' . $scope . ':' . sha1($norm);
    }

    public static function locked(string $scope, string $identifier): bool
    {
        return (int) Cache::get(self::key($scope, $identifier), 0) >= self::MAX;
    }

    public static function fail(string $scope, string $identifier): void
    {
        $key = self::key($scope, $identifier);
        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->addMinutes(self::MINUTES));
    }

    public static function clear(string $scope, string $identifier): void
    {
        Cache::forget(self::key($scope, $identifier));
    }
}
