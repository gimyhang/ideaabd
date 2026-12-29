<?php

namespace App\Support;

use App\Models\SellerPushKey;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Push messages to the sellers' browsers (Web Push with a VAPID key of our own). The message is empty: the browser then asks
 * the site what is new, so nothing about a seller passes through Google, Mozilla, Apple or Microsoft.
 */
final class SellerPush
{
    private const HOSTS = '~^https://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|[a-z0-9-]+\.notify\.windows\.com|[a-z0-9.-]+\.push\.apple\.com)/~';

    /** @var array<int, true> */
    private static array $queued = [];

    public static function allowed(string $url): bool
    {
        return (bool) preg_match(self::HOSTS, $url);
    }

    private static function file(): string
    {
        return storage_path('app/private/seller-push-key.pem');
    }

    /** Made once, the first time somebody turns push on. */
    private static function key(): ?\OpenSSLAsymmetricKey
    {
        if (is_file(self::file())) {
            return openssl_pkey_get_private((string) file_get_contents(self::file())) ?: null;
        }
        $options = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        $key = @openssl_pkey_new($options);
        if (!$key) {
            // Windows: PHP does not find an openssl.cnf by itself
            $config = tempnam(sys_get_temp_dir(), 'ossl');
            file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
            $options['config'] = $config;
            $key = @openssl_pkey_new($options);
        }
        $pem = '';
        if (!$key || !@openssl_pkey_export($key, $pem, null, $options)) {
            return null;
        }
        @mkdir(dirname(self::file()), 0700, true);
        $file = @fopen(self::file(), 'x');
        if ($file) {
            fwrite($file, $pem);
            fclose($file);
            @chmod(self::file(), 0600);
        }

        return openssl_pkey_get_private((string) @file_get_contents(self::file())) ?: null;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** What the browser needs to subscribe; null when this server cannot make a key. */
    public static function publicKey(): ?string
    {
        $key = self::key();
        $ec = $key ? openssl_pkey_get_details($key)['ec'] ?? null : null;

        return $ec ? self::b64("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)) : null;
    }

    /** Rings the seller's browsers after the answer has been sent, once per request. */
    public static function wake(int $userId): void
    {
        if (isset(self::$queued[$userId]) || !SchemaCache::has('seller_push_keys') || !SellerPushKey::where('user_id', $userId)->exists()) {
            return;
        }
        self::$queued[$userId] = true;
        defer(function () use ($userId) {
            unset(self::$queued[$userId]);
            self::ring($userId);
        });
    }

    public static function ring(int $userId): int
    {
        $public = self::publicKey();
        $done = 0;
        foreach ($public ? SellerPushKey::where('user_id', $userId)->limit(10)->get() : [] as $row) {
            if (!self::allowed($row->endpoint)) {
                continue;
            }
            try {
                $answer = Http::timeout(5)->withoutRedirecting()->withHeaders(['TTL' => '86400', 'Urgency' => 'normal', 'Authorization' => 'vapid t=' . self::token($row->endpoint) . ', k=' . $public])->withBody('', 'application/octet-stream')->post($row->endpoint);
                in_array($answer->status(), [404, 410], true) ? $row->delete() : ($done += $answer->successful() ? 1 : 0);
            } catch (\Throwable $e) {
                Log::warning('Seller push failed: ' . $e->getMessage());
            }
        }

        return $done;
    }

    /** A JWT signed with ES256: openssl gives DER, the standard wants r and s side by side. */
    public static function token(string $endpoint): string
    {
        $url = parse_url($endpoint);
        $body = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . self::b64(json_encode(['aud' => $url['scheme'] . '://' . $url['host'], 'exp' => time() + 43200, 'sub' => rtrim((string) config('app.url'), '/')], JSON_UNESCAPED_SLASHES));
        openssl_sign($body, $der, self::key(), OPENSSL_ALGO_SHA256);
        $at = 2;
        $raw = '';
        foreach ([0, 1] as $_) {
            $length = ord($der[$at + 1]);
            $raw .= str_pad(ltrim(substr($der, $at + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $length;
        }

        return $body . '.' . self::b64($raw);
    }
}
