<?php

namespace App\Console\Commands;

use App\Support\Cloudflare;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Downloads Cloudflare's published server addresses (rarely change) into storage/app/cloudflare-ips.json.
 * A download that fails or looks wrong is thrown away: the last good copy and the built-in list stay in use,
 * so this can never break the site.
 */
class RefreshCloudflareIps extends Command
{
    protected $signature = 'cloudflare:refresh-ips';

    protected $description = "Update the saved list of Cloudflare's server IP ranges";

    public function handle(): int
    {
        try {
            $list = [];
            foreach (['https://www.cloudflare.com/ips-v4', 'https://www.cloudflare.com/ips-v6'] as $url) {
                $res = Http::timeout(15)->get($url);
                if (!$res->successful()) {
                    throw new \RuntimeException("$url → HTTP " . $res->status());
                }
                $list = array_merge($list, preg_split('/\s+/', trim($res->body())) ?: []);
            }
            $list = array_values(array_unique(array_filter($list)));

            if (!Cloudflare::validList($list)) {
                throw new \RuntimeException('the downloaded list does not look like IP ranges');
            }

            @mkdir(dirname(Cloudflare::file()), 0775, true);
            file_put_contents(Cloudflare::file(), json_encode($list, JSON_PRETTY_PRINT), LOCK_EX);
            Cloudflare::flush();
            $this->info(count($list) . ' Cloudflare ranges saved.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->warn('Not updated (the current list stays in use): ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
