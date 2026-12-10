<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Bangla text for matching. The same letter can be stored two ways (য় as one code point or as য + ়,
 * ো as one or as ে + া), keyboards slip in invisible joiners, and digits come in Bangla or English.
 * fold() writes all of that one way; spellings() lists the ways a word may sit in the database.
 */
final class BanglaText
{
    private const COMPOSE = [
        "\u{09AF}\u{09BC}" => "\u{09DF}", "\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}",
        "\u{09C7}\u{09BE}" => "\u{09CB}", "\u{09C7}\u{09D7}" => "\u{09CC}",
    ];

    private const DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /** One way of writing: composed letters, no joiners, English digits, lower case, single spaces. */
    public static function fold(?string $text): string
    {
        $text = strtr((string) $text, self::COMPOSE + self::DIGITS + [
            "\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '', "\u{FEFF}" => '', "\u{00A0}" => ' ',
        ]);

        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }

    /** The words of a search, folded, at most $max. */
    public static function words(?string $text, int $max = 8): array
    {
        return array_slice(preg_split('/\s+/u', self::fold($text), -1, PREG_SPLIT_NO_EMPTY), 0, $max);
    }

    /**
     * Every way a folded word may be stored: composed or split letters, and Bangla or English digits.
     */
    public static function spellings(string $word): array
    {
        $split = strtr($word, array_flip(self::COMPOSE));
        $bnDigits = strtr($word, array_flip(self::DIGITS));

        return array_values(array_unique([$word, $split, $bnDigits, strtr($split, array_flip(self::DIGITS))]));
    }
}
