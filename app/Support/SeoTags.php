<?php

namespace App\Support;

/**
 * Other ways people type the site's name, and the words it wants to be found by.
 * The site's own name is not changed by any of these.
 */
final class SeoTags
{
    /** Told to search engines as other names of this same business (structured data). */
    public const BRAND_NAMES = [
        'ideaabd', 'ideaabd.com', 'www.ideaabd.com', 'idea bd', 'idea bd প্রকাশনী', 'ideaabd প্রকাশন',
        'ideaabd publication', 'ideaabd prokashoni', 'Idea Prokashon',
    ];

    /** Added to the home page's keywords. */
    public const HOME_KEYWORDS = [
        'ideaabd book', 'ideaabd books', 'ideaabd bookstore', 'idea bd shop', 'ideaabd online shop', 'ideaabd official', 'ideaabd boi',
        'প্রকাশনী', 'বই প্রকাশক', 'ভালো প্রকাশন', 'প্রথম সারির প্রকাশন', 'সেরা প্রকাশনী', 'বাংলাদেশী প্রকাশনী', 'অনলাইন বুকশপ',
        'বইয়ের দোকান', 'নতুন বই', 'বই সংগ্রহ', 'সৃজনশীল প্রকাশনী', 'বইমেলা প্রকাশনী',
        'book publisher', 'bangladeshi book publisher', 'book publisher bangladesh', 'bangla books', 'online book store bd',
        'top publisher bangladesh', 'best publication bd',
    ];

    /** The page's own keywords first, then the home page's brand and subject words, each once. */
    public static function keywords(?string $current, bool $home): string
    {
        $words = preg_split('/\s*,\s*/u', (string) $current, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($home) {
            $words = array_merge($words, self::BRAND_NAMES, self::HOME_KEYWORDS);
        }

        return implode(', ', array_values(array_intersect_key($words, array_unique(array_map('mb_strtolower', $words)))));
    }
}
