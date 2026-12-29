<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Brings a picture from a link somebody typed. Only from the public internet: an address inside our own server or
 * network is refused, the connection is pinned to the address that was checked, and the certificate must be valid.
 */
final class RemoteImage
{
    private const MAX = 8 * 1024 * 1024;

    /** @return string|null the picture as a data: address (what ImageOptimizerService takes), or null when it cannot be had */
    public static function fetch(string $url): ?string
    {
        for ($hop = 0; $hop < 3; $hop++) {
            $ip = self::publicIp($url);
            if ($ip === null) {
                return null;
            }
            $p = parse_url($url);
            $port = $p['port'] ?? ($p['scheme'] === 'https' ? 443 : 80);
            $body = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE => ["{$p['host']}:{$port}:" . (str_contains($ip, ':') ? "[{$ip}]" : $ip)], CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'Mozilla/5.0', CURLOPT_PROXY => '',
                CURLOPT_WRITEFUNCTION => function ($ch, $part) use (&$body) {
                    $body .= $part;

                    return strlen($body) > self::MAX ? 0 : strlen($part);
                },
            ]);
            $ok = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            if ($code >= 300 && $code < 400 && $next !== '') {
                $url = $next;                                   // the new address is checked like the first
                continue;
            }
            $info = $ok && $code === 200 ? @getimagesizefromstring($body) : false;
            if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true) || $info[0] * $info[1] > 50_000_000) {
                return null;
            }

            return 'data:image/' . image_type_to_extension($info[2], false) . ';base64,' . base64_encode($body);
        }

        return null;
    }

    /** The address behind the link, when every address of that host is a public one. */
    public static function publicIp(string $url): ?string
    {
        $p = parse_url($url);
        if (! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || ! in_array($p['port'] ?? 443, [80, 443], true)) {
            return null;
        }
        $host = trim($p['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }
}
