<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Visitor logs keep each visitor's full IP only as long as it is useful (abuse checks, blocking). After that the
 * address is cut to its network (IPv4 /24, IPv6 /48), so old rows still count visits but no longer point to a person.
 */
class AnonymiseVisitorIps extends Command
{
    protected $signature = 'privacy:anonymise-visitors {--days=90 : Keep full IPs this many days}';

    protected $description = 'Shorten IP addresses in visitor logs older than the retention period';

    public function handle(): int
    {
        if (!Schema::hasTable('visitor_logs')) {
            return self::SUCCESS;
        }
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $done = 0;

        DB::table('visitor_logs')
            ->where('visited_at', '<', $cutoff)
            ->whereNotNull('ip_address')
            ->where('ip_address', 'not like', '%.0')
            ->where('ip_address', 'not like', '%::')
            ->select('id', 'ip_address')
            ->orderBy('id')
            ->chunkById(1000, function ($rows) use (&$done) {
                foreach ($rows as $row) {
                    $short = self::shorten((string) $row->ip_address);
                    if ($short !== $row->ip_address) {
                        DB::table('visitor_logs')->where('id', $row->id)->update(['ip_address' => $short]);
                        $done++;
                    }
                }
            });

        $this->info("Anonymised {$done} visitor IP(s).");

        return self::SUCCESS;
    }

    public static function shorten(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $bin = inet_pton($ip);

            return inet_ntop(substr($bin, 0, 6) . str_repeat("\0", 10));
        }

        return null;
    }
}
