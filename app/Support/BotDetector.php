<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Tells what kind of client a request comes from, by its User-Agent, and checks that a client calling itself
 * Googlebot / Bingbot / … really belongs to that search engine (reverse DNS, then forward DNS back to the same IP:
 * the method Google and Bing publish). Anyone can write "Googlebot" in a User-Agent; only Google owns googlebot.com.
 *
 * The DNS check never slows a page down: the first request of an IP is let through as a search engine and the
 * check runs after the page has been sent; the verdict is kept for a day.
 *
 * Types: search (claims a known search engine), preview (link previews: Facebook, WhatsApp…), tool (scripts:
 * curl, python, headless browsers…), bot (any other self-declared bot / crawler), empty (no User-Agent), human.
 */
class BotDetector
{
    /** User-Agent word → host names its real servers resolve to */
    public const SEARCH = [
        'googlebot'             => ['googlebot.com', 'google.com', 'googleusercontent.com'],
        'google-inspectiontool' => ['googlebot.com', 'google.com'],
        'googleother'           => ['googlebot.com', 'google.com'],
        'adsbot-google'         => ['googlebot.com', 'google.com'],
        'mediapartners-google'  => ['googlebot.com', 'google.com'],
        'bingbot'               => ['search.msn.com'],
        'adidxbot'              => ['search.msn.com'],
        'yandexbot'             => ['yandex.ru', 'yandex.net', 'yandex.com'],
        'applebot'              => ['applebot.apple.com'],
        'baiduspider'           => ['baidu.com', 'baidu.jp'],
    ];

    public const PREVIEW = ['facebookexternalhit', 'facebookcatalog', 'whatsapp', 'telegrambot', 'twitterbot', 'linkedinbot', 'slackbot', 'discordbot', 'skypeuripreview', 'pinterestbot', 'duckduckbot'];

    public const TOOLS = ['curl', 'wget', 'python', 'java/', 'go-http', 'okhttp', 'httpclient', 'libwww', 'axios', 'node-fetch', 'scrapy', 'headless', 'phantom', 'puppeteer', 'playwright', 'selenium', 'httpx', 'aiohttp', 'php/', 'perl', 'ruby', 'postman'];

    public const BOT_WORDS = ['bot', 'crawl', 'spider', 'scrap', 'archiver', 'slurp'];

    /** For tests: replace the DNS check. fn (string $ip, array $suffixes): bool */
    public static ?\Closure $resolver = null;

    /** ['type' => …, 'engine' => the SEARCH key for a search engine, else null] */
    public static function classify(?string $userAgent): array
    {
        $ua = strtolower(trim((string) $userAgent));
        if ($ua === '') {
            return ['type' => 'empty', 'engine' => null];
        }
        foreach (array_keys(self::SEARCH) as $engine) {
            if (str_contains($ua, $engine)) {
                return ['type' => 'search', 'engine' => $engine];
            }
        }
        foreach (self::PREVIEW as $p) {
            if (str_contains($ua, $p)) {
                return ['type' => 'preview', 'engine' => null];
            }
        }
        foreach (self::TOOLS as $t) {
            if (str_contains($ua, $t)) {
                return ['type' => 'tool', 'engine' => null];
            }
        }
        foreach (self::BOT_WORDS as $w) {
            if (str_contains($ua, $w)) {
                return ['type' => 'bot', 'engine' => null];
            }
        }

        return ['type' => 'human', 'engine' => null];
    }

    /**
     * Is this IP really the search engine it claims to be? true / false when known, null while the check is pending
     * (it is then started after the response, so the visitor never waits for DNS).
     */
    public static function verdict(string $ip, string $engine): ?bool
    {
        $known = self::known($ip);
        if ($known !== null) {
            return $known;
        }
        if (Cache::add("bot:verifying:$ip", 1, 120)) {
            $check = fn () => self::verifyNow($ip, $engine);
            function_exists('defer') && !app()->runningInConsole() ? defer($check) : $check();
        }

        return self::known($ip);
    }

    /** The stored verdict only, never a DNS lookup (for reports). */
    public static function known(string $ip): ?bool
    {
        $v = Cache::get("bot:verified:$ip");

        return $v === null ? null : (bool) $v;
    }

    public static function verifyNow(string $ip, string $engine): bool
    {
        $suffixes = self::SEARCH[$engine] ?? [];
        try {
            $ok = $suffixes && (self::$resolver ? (bool) (self::$resolver)($ip, $suffixes) : self::dnsCheck($ip, $suffixes));
        } catch (\Throwable) {
            $ok = false;
        }
        // a failed lookup may be the DNS server's fault: decide again in an hour instead of a day
        Cache::put("bot:verified:$ip", $ok ? 1 : 0, $ok ? 86400 : 3600);

        return $ok;
    }

    private static function dnsCheck(string $ip, array $suffixes): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $host = strtolower(rtrim((string) @gethostbyaddr($ip), '.'));
        if ($host === '' || $host === $ip) {
            return false;
        }
        $owned = false;
        foreach ($suffixes as $s) {
            if ($host === $s || str_ends_with($host, '.' . $s)) {
                $owned = true;
                break;
            }
        }
        if (!$owned) {
            return false;
        }
        // the name must lead back to the same address (anyone can set a fake reverse name for their own IP)
        $back = str_contains($ip, ':')
            ? array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')
            : (@gethostbynamel($host) ?: []);
        foreach ($back as $a) {
            if (@inet_pton($a) === @inet_pton($ip)) {
                return true;
            }
        }

        return false;
    }

    /** A catalogue page with two or more filters at once (author + category + publisher + sort …). */
    public static function isFilterCombination(string $path, array $query): bool
    {
        $path = trim($path, '/');
        if (!in_array($path, ['ebooks', 'books', 'shop'], true)) {
            return false;
        }

        return count(array_diff(array_keys($query), ['page'])) >= 2;
    }
}
