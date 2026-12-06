<?php

namespace App\Support;

use App\Services\SmsGuard;

/**
 * Country codes and mobile number rules, shared by the sign-up forms (as JSON) and the server.
 * The pattern is the national mobile number without the trunk 0; null = any 7-12 digits.
 */
final class PhoneRules
{
    public const DEFAULT_CODE = '+880';

    /** code => [iso, name, flag, pattern] */
    public const COUNTRIES = [
        '+880' => ['BD', 'Bangladesh', '🇧🇩', '1[3-9]\d{8}'],
        '+91'  => ['IN', 'India', '🇮🇳', '[6-9]\d{9}'],
        '+966' => ['SA', 'Saudi Arabia', '🇸🇦', '5\d{8}'],
        '+971' => ['AE', 'UAE', '🇦🇪', '5\d{8}'],
        '+974' => ['QA', 'Qatar', '🇶🇦', '[3567]\d{7}'],
        '+965' => ['KW', 'Kuwait', '🇰🇼', '[4569]\d{7}'],
        '+968' => ['OM', 'Oman', '🇴🇲', '[79]\d{7}'],
        '+973' => ['BH', 'Bahrain', '🇧🇭', '[36]\d{7}'],
        '+60'  => ['MY', 'Malaysia', '🇲🇾', '1\d{8,9}'],
        '+65'  => ['SG', 'Singapore', '🇸🇬', '[89]\d{7}'],
        '+1'   => ['US', 'USA / Canada', '🇺🇸', '[2-9]\d{2}[2-9]\d{6}'],
        '+44'  => ['GB', 'UK', '🇬🇧', '7\d{9}'],
        '+61'  => ['AU', 'Australia', '🇦🇺', '4\d{8}'],
        '+39'  => ['IT', 'Italy', '🇮🇹', '3\d{8,9}'],
        '+49'  => ['DE', 'Germany', '🇩🇪', '1[5-7]\d{8,9}'],
        '+33'  => ['FR', 'France', '🇫🇷', '[67]\d{8}'],
        '+81'  => ['JP', 'Japan', '🇯🇵', '[789]0\d{8}'],
        '+82'  => ['KR', 'South Korea', '🇰🇷', '1\d{8,9}'],
        '+92'  => ['PK', 'Pakistan', '🇵🇰', '3\d{9}'],
        '+977' => ['NP', 'Nepal', '🇳🇵', '9[78]\d{8}'],
        '+94'  => ['LK', 'Sri Lanka', '🇱🇰', '7\d{8}'],
        '+960' => ['MV', 'Maldives', '🇲🇻', '[79]\d{6}'],
        '+975' => ['BT', 'Bhutan', '🇧🇹', '1[67]\d{6}'],
        '+66'  => ['TH', 'Thailand', '🇹🇭', '[689]\d{8}'],
        '+62'  => ['ID', 'Indonesia', '🇮🇩', '8\d{8,11}'],
        '+90'  => ['TR', 'Turkey', '🇹🇷', '5\d{9}'],
        '+20'  => ['EG', 'Egypt', '🇪🇬', '1[0125]\d{8}'],
        '+27'  => ['ZA', 'South Africa', '🇿🇦', '[6-8]\d{8}'],
        '+64'  => ['NZ', 'New Zealand', '🇳🇿', '2\d{7,9}'],
        '+34'  => ['ES', 'Spain', '🇪🇸', '[67]\d{8}'],
        '+31'  => ['NL', 'Netherlands', '🇳🇱', '6\d{8}'],
        '+46'  => ['SE', 'Sweden', '🇸🇪', '7\d{8}'],
        '+41'  => ['CH', 'Switzerland', '🇨🇭', '7[5-9]\d{7}'],
        '+47'  => ['NO', 'Norway', '🇳🇴', '[49]\d{7}'],
        '+45'  => ['DK', 'Denmark', '🇩🇰', '[2-9]\d{7}'],
        '+358' => ['FI', 'Finland', '🇫🇮', '4\d{7,9}|50\d{6,8}'],
        '+353' => ['IE', 'Ireland', '🇮🇪', '8\d{8}'],
        '+351' => ['PT', 'Portugal', '🇵🇹', '9\d{8}'],
        '+30'  => ['GR', 'Greece', '🇬🇷', '69\d{8}'],
        '+43'  => ['AT', 'Austria', '🇦🇹', '6\d{9,11}'],
        '+32'  => ['BE', 'Belgium', '🇧🇪', '4\d{8}'],
        '+55'  => ['BR', 'Brazil', '🇧🇷', '[1-9]{2}9\d{8}'],
        '+52'  => ['MX', 'Mexico', '🇲🇽', '\d{10}'],
        '+86'  => ['CN', 'China', '🇨🇳', '1[3-9]\d{9}'],
        '+852' => ['HK', 'Hong Kong', '🇭🇰', '[4-9]\d{7}'],
        '+886' => ['TW', 'Taiwan', '🇹🇼', '9\d{8}'],
        '+63'  => ['PH', 'Philippines', '🇵🇭', '9\d{9}'],
        '+84'  => ['VN', 'Vietnam', '🇻🇳', '[35789]\d{8}'],
        '+962' => ['JO', 'Jordan', '🇯🇴', '7[789]\d{7}'],
        '+961' => ['LB', 'Lebanon', '🇱🇧', '[378]\d{6,7}'],
        '+964' => ['IQ', 'Iraq', '🇮🇶', '7\d{9}'],
        '+212' => ['MA', 'Morocco', '🇲🇦', '[67]\d{8}'],
        '+234' => ['NG', 'Nigeria', '🇳🇬', '[789][01]\d{8}'],
        '+254' => ['KE', 'Kenya', '🇰🇪', '[17]\d{8}'],
        '+7'   => ['RU', 'Russia', '🇷🇺', '9\d{9}'],
    ];

    public const MESSAGES = [
        'required' => 'Mobile required',
        'length'   => 'Wrong digit count',
        'invalid'  => 'Invalid number',
        'mismatch' => 'Country code mismatch',
        'country'  => 'Unsupported country',
    ];

    public static function pattern(string $code): string
    {
        return self::COUNTRIES[$code][3] ?? '\d{7,12}';
    }

    /** Country list and rules for the browser. */
    public static function forJs(): array
    {
        $out = [];
        foreach (self::COUNTRIES as $code => [$iso, $name, $flag, $pattern]) {
            $out[] = ['code' => $code, 'iso' => $iso, 'name' => $name, 'flag' => $flag, 'pattern' => $pattern];
        }

        return ['countries' => $out, 'messages' => self::MESSAGES, 'default' => self::DEFAULT_CODE];
    }

    /** The known code a "+..." number starts with (longest match), or null. */
    public static function codeOf(string $digits): ?string
    {
        for ($len = 4; $len >= 1; $len--) {
            $code = '+' . substr($digits, 0, $len);
            if (strlen($digits) > $len && isset(self::COUNTRIES[$code])) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Read a typed number against the chosen country code.
     * ok: code, national (without trunk 0), e164 (+...); otherwise error (a MESSAGES key) and message.
     */
    public static function check(?string $raw, ?string $code = null): array
    {
        $code = trim((string) $code) ?: self::DEFAULT_CODE;
        $code = '+' . ltrim(preg_replace('/[^\d]/', '', $code), '0');
        $str  = str_replace(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9), trim((string) $raw));
        $digits = preg_replace('/\D/', '', $str);

        if ($digits === '') {
            return self::fail('required', $code);
        }
        if (preg_match('/^881\d{9}$/', $digits)) {
            $digits = '880' . substr($digits, 2); // +88 17…: the 0 of 880 left out
        }

        // A number written with its own country code (+44…, 0044…) decides the country.
        $international = str_starts_with($str, '+') || str_starts_with($digits, '00');
        if ($international) {
            $digits = ltrim($digits, '0');
            $own = self::codeOf($digits);
            if ($own === null) {
                return self::fail('country', $code);
            }
            // the number decides: +44… is UK even if BD was left selected
            $code = $own;
            $national = substr($digits, strlen($own) - 1);
        } else {
            $national = $digits;
            $cc = substr($code, 1);
            // the code typed again in front of the number: 8801712…, 919876…
            if (str_starts_with($national, $cc) && self::fits($code, substr($national, strlen($cc)))) {
                $national = substr($national, strlen($cc));
            }
        }

        $national = self::stripTrunk($code, $national);

        if (!self::fits($code, $national)) {
            // a Bangladeshi mobile with another country picked
            if ($code !== self::DEFAULT_CODE && self::fits(self::DEFAULT_CODE, self::stripTrunk(self::DEFAULT_CODE, $digits))) {
                return self::fail('mismatch', $code);
            }

            return self::fail(self::lengthOk($code, $national) ? 'invalid' : 'length', $code);
        }

        // placeholder digits (11111111, 12345678 …) are not a phone
        if (SmsGuard::looksFake(substr($national, -8))) {
            return self::fail('invalid', $code);
        }

        return [
            'ok'       => true,
            'code'     => $code,
            'national' => $national,
            'e164'     => $code . $national,
            'local'    => $code === self::DEFAULT_CODE ? '0' . $national : $code . $national,
        ];
    }

    private static function fits(string $code, string $national): bool
    {
        return $national !== '' && preg_match('/^(?:' . self::pattern($code) . ')$/', $national) === 1;
    }

    private static function stripTrunk(string $code, string $national): string
    {
        // 017…, 07911…: one leading 0 is the trunk prefix
        if (str_starts_with($national, '0') && !self::fits($code, $national) && self::fits($code, substr($national, 1))) {
            return substr($national, 1);
        }

        return $national;
    }

    /** Right number of digits, wrong ones: the pattern with every fixed digit / [class] loosened to \d. */
    private static function lengthOk(string $code, string $national): bool
    {
        $national = str_starts_with($national, '0') ? substr($national, 1) : $national;
        $loose = preg_replace_callback('/\\\\d\{\d+(?:,\d+)?\}|\[[^\]]*\]|\d/', fn ($t) => str_starts_with($t[0], '\d') ? $t[0] : '\d', self::pattern($code));

        return preg_match('/^(?:' . $loose . ')$/', $national) === 1;
    }

    private static function fail(string $error, string $code): array
    {
        return ['ok' => false, 'code' => $code, 'error' => $error, 'message' => self::MESSAGES[$error]];
    }
}
