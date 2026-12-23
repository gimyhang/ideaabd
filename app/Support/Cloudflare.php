<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Running the site behind Cloudflare, safely.
 *
 *  - Only Cloudflare's own servers (and this machine / its private network) are trusted as proxies, so a visitor
 *    cannot fake an IP with an X-Forwarded-For header and slip past blocks and rate limits.
 *  - Country and city headers (CF-IPCountry, CF-IPCity) are believed only when the request really came through
 *    Cloudflare; sent straight to the server they are ignored.
 *  - Cloudflare's servers, this server and private addresses can never be blocked, so a wrong setting can never
 *    block every visitor at once.
 *  - With CLOUDFLARE_ONLY=true the server refuses visitors who bypass Cloudflare (opt-in, see config/cloudflare.php).
 *
 * The address list is Cloudflare's published one (https://www.cloudflare.com/ips/); `php artisan cloudflare:refresh-ips`
 * (run weekly by the scheduler) keeps a fresh copy in storage/app/cloudflare-ips.json.
 */
class Cloudflare
{
    public const V4 = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    ];

    public const V6 = [
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** This machine and private networks (a local Nginx, a load balancer, Docker): never reachable from the internet. */
    public const LOCAL = ['127.0.0.0/8', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'];

    private static ?array $ranges = null;

    public static function file(): string
    {
        return dirname(__DIR__, 2) . '/storage/app/cloudflare-ips.json';
    }

    /** Cloudflare's address ranges: the refreshed copy when it looks right, otherwise the built-in list. */
    public static function ranges(): array
    {
        if (self::$ranges !== null) {
            return self::$ranges;
        }
        $list = array_merge(self::V4, self::V6);
        $file = self::file();
        if (is_file($file)) {
            $saved = json_decode((string) @file_get_contents($file), true);
            if (is_array($saved) && self::validList($saved)) {
                $list = array_values(array_unique(array_merge($saved, $list)));
            }
        }

        return self::$ranges = $list;
    }

    /** A downloaded list is used only if every line is a real network range and there are enough of them. */
    public static function validList(array $cidrs): bool
    {
        if (count($cidrs) < 10) {
            return false;
        }
        foreach ($cidrs as $c) {
            if (!is_string($c) || !preg_match('#^[0-9a-f:.]+/\d{1,3}$#i', $c)) {
                return false;
            }
            [$ip, $bits] = explode('/', $c);
            $v6 = str_contains($ip, ':');
            if (filter_var($ip, FILTER_VALIDATE_IP, $v6 ? FILTER_FLAG_IPV6 : FILTER_FLAG_IPV4) === false || (int) $bits > ($v6 ? 128 : 32) || (int) $bits < ($v6 ? 12 : 8)) {
                return false;
            }
        }

        return true;
    }

    /** Proxies whose forwarded headers are believed. TRUSTED_PROXIES in .env, when set, replaces this list. */
    public static function trustedProxies(): array
    {
        $env = trim((string) env('TRUSTED_PROXIES', ''));
        if ($env !== '' && $env !== '*') {
            return array_values(array_filter(array_map('trim', explode(',', $env))));
        }

        return array_merge(self::ranges(), self::LOCAL);
    }

    public static function isEdge(?string $ip): bool
    {
        return $ip !== null && $ip !== '' && IpUtils::checkIp($ip, self::ranges());
    }

    public static function isLocal(?string $ip): bool
    {
        return $ip !== null && $ip !== '' && IpUtils::checkIp($ip, self::LOCAL);
    }

    /**
     * The server that handed this request to us, looking past a local proxy (e.g. Nginx on the same machine):
     * for a request through Cloudflare this is a Cloudflare address.
     */
    public static function peer(Request $request): string
    {
        $peer = (string) $request->server('REMOTE_ADDR', '');
        if (self::isLocal($peer)) {
            $hops = array_values(array_filter(array_map('trim', explode(',', (string) $request->headers->get('X-Forwarded-For', '')))));
            // walk back from the closest hop, skipping our own proxies
            for ($i = count($hops) - 1; $i >= 0; $i--) {
                if (!self::isLocal($hops[$i])) {
                    return $hops[$i];
                }
            }
        }

        return $peer;
    }

    /** Did this request really come through Cloudflare? */
    public static function viaCloudflare(Request $request): bool
    {
        return self::isEdge(self::peer($request));
    }

    /** Visitor's country code from Cloudflare (T1 = Tor), or null when unknown or not from Cloudflare. */
    public static function country(Request $request): ?string
    {
        if (!self::viaCloudflare($request)) {
            return null;
        }
        $cc = strtoupper(trim((string) $request->header('CF-IPCountry', '')));

        return preg_match('/^[A-Z][A-Z0-9]$/', $cc) && $cc !== 'XX' ? $cc : null;
    }

    /** Visitor's city (only sent when "Add visitor location headers" is on in Cloudflare). */
    public static function city(Request $request): ?string
    {
        if (!self::viaCloudflare($request)) {
            return null;
        }
        $city = trim((string) $request->header('CF-IPCity', ''));

        return $city !== '' ? mb_substr(strip_tags($city), 0, 100) : null;
    }

    /**
     * Addresses that must never be blocked or rate limited: Cloudflare, this server and private networks.
     * If one of them shows up as "the visitor", the proxy setting is wrong, and blocking it would shut out everyone.
     */
    public static function isProtected(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }
        if (self::isEdge($ip) || self::isLocal($ip)) {
            return true;
        }
        $own = array_filter([$_SERVER['SERVER_ADDR'] ?? null, $_SERVER['LOCAL_ADDR'] ?? null]);

        return in_array($ip, $own, true);
    }

    /** Opt-in origin lock: refuse visitors that reach the server directly instead of through Cloudflare. */
    public static function bypassed(Request $request): bool
    {
        if (!config('cloudflare.only', false) || (app()->runningInConsole() && !app()->runningUnitTests())) {
            return false;
        }
        $peer = self::peer($request);

        return !self::isEdge($peer) && !self::isLocal($peer);
    }

    /** For tests: forget the cached list. */
    public static function flush(): void
    {
        self::$ranges = null;
    }
}
