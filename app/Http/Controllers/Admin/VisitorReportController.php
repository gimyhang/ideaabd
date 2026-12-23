<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VisitorLog;
use App\Services\VisitorStats;
use App\Support\IpBlocklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Visitors (admin/visitor-reports): traffic, sources, devices, live feed — and the security controls
 * (suspicious IPs, block / unblock). Visitor rows hold IP addresses, so the whole page is for the admin only.
 */
class VisitorReportController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    public const PERIODS = ['today' => 'আজ', '7d' => '৭ দিন', '30d' => '৩০ দিন', '90d' => '৯০ দিন'];

    /** Search engines: shown, never suggested for blocking. */

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->isAdmin(), 403, 'ভিজিটর রিপোর্ট ও নিরাপত্তা শুধু অ্যাডমিনের জন্য।');
            return $next($request);
        });
    }

    public function index(Request $request): View
    {
        IpBlocklist::ensureSchema();
        $period = array_key_exists($request->input('period'), self::PERIODS) ? $request->input('period') : '7d';

        return view('admin.visitors.index', [
            'period'   => $period,
            'periods'  => self::PERIODS,
            'data'     => $this->report($period),
            'security' => $this->security($request),
            'storage'  => $this->storageStats(),
            'myIp'     => $request->ip(),
            'cloudflare' => [
                'on'      => \App\Support\Cloudflare::viaCloudflare($request),
                'country' => \App\Support\Cloudflare::country($request),
                'only'    => (bool) config('cloudflare.only'),
                'misconf' => \App\Support\Cloudflare::isEdge($request->ip()),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $period = array_key_exists($request->input('period'), self::PERIODS) ? $request->input('period') : '7d';
        if ($request->boolean('fresh')) {
            Cache::forget("visitors:report:v2:$period");
        }

        return response()->json($this->report($period));
    }

    /** Live count + the newest visits (after an id, for the auto-refreshing feed) or a searched/filtered page of them. */
    public function live(Request $request): JsonResponse
    {
        $after = (int) $request->input('after', 0);
        $q = trim((string) $request->input('q', ''));
        $filter = (string) $request->input('filter', 'all');
        $blocked = IpBlocklist::active();
        $myIp = (string) $request->ip();

        $isFiltered = $q !== '' || in_array($filter, ['human', 'bot', 'mobile', 'blocked'], true);

        $query = VisitorLog::query()
            ->when($after > 0 && !$isFiltered, fn ($w) => $w->where('id', '>', $after))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%' . $q . '%';
                $w->where(fn ($x) => $x->where('ip_address', 'like', $like)->orWhere('url', 'like', $like)->orWhere('page_title', 'like', $like)
                    ->orWhere('city', 'like', $like)->orWhere('country', 'like', $like)->orWhere('traffic_source', 'like', $like)->orWhere('device_name', 'like', $like));
            })
            ->when($filter === 'mobile', fn ($w) => $w->where('device', 'mobile'))
            ->when($filter === 'blocked', fn ($w) => $blocked ? $w->whereIn('ip_address', array_keys($blocked)) : $w->whereRaw('1 = 0'))
            ->with('user:id,name')
            ->latest('id')
            ->limit($isFiltered ? 120 : 30);

        $rows = $query->get(['id', 'ip_address', 'url', 'page_title', 'device', 'device_name', 'browser', 'os', 'country', 'country_code', 'city', 'traffic_source', 'user_id', 'visited_at', 'user_agent'])
            ->map(fn ($r) => [
                'id'      => $r->id,
                'ip'      => $r->ip_address,
                'mine'    => $r->ip_address === $myIp,
                'path'    => $this->path($r->url),
                'url'     => $r->url,
                'title'   => $this->title($r->page_title, $r->url),
                'device'  => $r->device ?: 'desktop',
                'client'  => trim(($r->browser ?: '') . ' · ' . ($r->os ?: ''), ' ·'),
                'place'   => trim(($r->city ? $r->city . ', ' : '') . ($r->country ?: ''), ', '),
                'flag'    => $this->flag($r->country_code),
                'source'  => $r->traffic_source ?: 'Direct',
                'user'    => $r->user?->name,
                'bot'     => $this->agentKind((string) $r->user_agent, $r->ip_address),
                'blocked' => isset($blocked[$r->ip_address]),
                'ago'     => optional($r->visited_at)->diffForHumans(null, true, true),
                'time'    => optional($r->visited_at)->format('d M, h:i:s A'),
                'ts'      => optional($r->visited_at)->timestamp,
            ]);

        if ($filter === 'bot') {
            $rows = $rows->filter(fn ($r) => $r['bot'] !== 'human');
        } elseif ($filter === 'human') {
            $rows = $rows->filter(fn ($r) => $r['bot'] === 'human');
        }

        return response()->json([
            'now'  => now()->timestamp,
            'live' => VisitorLog::where('visited_at', '>=', now()->subMinutes(5))->distinct('ip_address')->count('ip_address'),
            'rows' => $rows->take($isFiltered ? 60 : 30)->values(),
        ]);
    }

    /** Everything one IP did (last 200 visits). */
    public function ip(Request $request): JsonResponse
    {
        $ip = (string) $request->input('ip');
        abort_unless(IpBlocklist::valid($ip), 422);
        $rows = VisitorLog::where('ip_address', $ip)->latest('id')->limit(200)->get(['url', 'page_title', 'visited_at', 'user_agent', 'country', 'city', 'device_name', 'browser', 'os']);
        $first = VisitorLog::where('ip_address', $ip)->min('visited_at');
        $blockedRow = IpBlocklist::all()->firstWhere('ip', $ip);

        return response()->json([
            'ip'      => $ip,
            'total'   => VisitorLog::where('ip_address', $ip)->count(),
            'day'     => VisitorLog::where('ip_address', $ip)->where('visited_at', '>=', now()->subDay())->count(),
            'first'   => $first ? Carbon::parse($first)->format('d M Y, h:i A') : null,
            'place'   => trim(($rows->first()?->city ? $rows->first()->city . ', ' : '') . ($rows->first()?->country ?? ''), ', '),
            'agent'   => (string) $rows->first()?->user_agent,
            'kind'    => $this->agentKind((string) $rows->first()?->user_agent, $ip),
            'blocked' => $blockedRow ? ['reason' => $blockedRow->reason, 'until' => $blockedRow->expires_at ? Carbon::parse($blockedRow->expires_at)->format('d M, h:i A') : null] : null,
            'mine'    => $ip === $request->ip(),
            'visits'  => $rows->map(fn ($r) => ['path' => $this->path($r->url), 'title' => $this->title($r->page_title, $r->url), 'time' => optional($r->visited_at)->format('d M, h:i:s A')]),
        ]);
    }

    public function block(Request $request): RedirectResponse|JsonResponse
    {
        $v = $request->validate([
            'ip'       => 'required|ip',
            'duration' => 'required|in:60,1440,10080,forever',
            'reason'   => 'nullable|string|max:200',
        ]);
        $ip = trim($v['ip']);
        // never lock the admin out
        if ($ip === $request->ip()) {
            return $this->answer($request, false, 'এটি আপনার নিজের IP — ব্লক করলে আপনি নিজেই ঢুকতে পারবেন না।');
        }
        // Cloudflare's servers carry every visitor's traffic; this server and private addresses are our own.
        if (\App\Support\Cloudflare::isProtected($ip)) {
            return $this->answer($request, false, 'এটি Cloudflare বা এই সার্ভারের নিজস্ব IP — ব্লক করলে সব ভিজিটর আটকে যাবে, তাই ব্লক করা হয়নি।');
        }
        $adminIp = VisitorLog::where('ip_address', $ip)->whereHas('user', fn ($q) => $q->whereIn('role', ['admin', 'sub_admin']))->exists();
        if ($adminIp && !$request->boolean('force')) {
            return $this->answer($request, false, 'এই IP থেকে অ্যাডমিন / কর্মকর্তা লগিন করেছেন — ব্লক করা হয়নি।');
        }

        $minutes = $v['duration'] === 'forever' ? null : (int) $v['duration'];
        IpBlocklist::block($ip, $minutes, ($v['reason'] ?? '') ?: 'অ্যাডমিন ব্লক করেছেন', 'manual', $request->user()->id);
        $label = ['60' => '১ ঘণ্টা', '1440' => '২৪ ঘণ্টা', '10080' => '৭ দিন', 'forever' => 'স্থায়ীভাবে'][$v['duration']];
        $this->audit('ip_blocked', "IP {$ip} ব্লক ({$label})");

        return $this->answer($request, true, "{$ip} ব্লক হয়েছে — {$label}।", [
            'ip' => $ip,
            'blocked_list' => $this->serializedBlockedList(),
        ]);
    }

    /** One-click bulk block for multiple suspicious IPs. */
    public function blockBulk(Request $request): RedirectResponse|JsonResponse
    {
        $v = $request->validate([
            'ips'      => 'required|array|min:1|max:50',
            'ips.*'    => 'required|ip',
            'duration' => 'nullable|in:60,1440,10080,forever',
            'reason'   => 'nullable|string|max:200',
        ]);

        $duration = $v['duration'] ?? '1440';
        $minutes = $duration === 'forever' ? null : (int) $duration;
        $reason = ($v['reason'] ?? '') ?: 'এক-ক্লিকে সন্দেহজনক IP ব্লক';
        $myIp = (string) $request->ip();
        $ips = array_values(array_unique(array_map('trim', $v['ips'])));

        $adminIps = VisitorLog::whereIn('ip_address', $ips)
            ->whereHas('user', fn ($q) => $q->whereIn('role', ['admin', 'sub_admin']))
            ->distinct()->pluck('ip_address')->all();

        $blockedIps = [];
        $skipped = 0;
        foreach ($ips as $ip) {
            if ($ip === $myIp || in_array($ip, $adminIps, true) || \App\Support\Cloudflare::isProtected($ip)) {
                $skipped++;
                continue;
            }
            IpBlocklist::block($ip, $minutes, $reason, 'manual', $request->user()->id);
            $blockedIps[] = $ip;
        }

        if ($blockedIps) {
            $this->audit('ip_bulk_blocked', count($blockedIps) . 'টি IP একসাথে ব্লক: ' . implode(', ', array_slice($blockedIps, 0, 5)));
        }

        $msg = count($blockedIps) > 0
            ? count($blockedIps) . 'টি সন্দেহজনক IP ব্লক হয়েছে' . ($skipped ? " ({$skipped}টি নিরাপদ IP বাদ)" : '') . '।'
            : 'কোনো নতুন IP ব্লক করা হয়নি (নিজের/অ্যাডমিন IP বাদ দেওয়া হয়েছে)।';

        return $this->answer($request, count($blockedIps) > 0, $msg, [
            'blocked_ips'  => $blockedIps,
            'skipped'      => $skipped,
            'blocked_list' => $this->serializedBlockedList(),
        ]);
    }

    public function unblock(Request $request): RedirectResponse|JsonResponse
    {
        $v = $request->validate(['ip' => 'required|ip']);
        IpBlocklist::unblock($v['ip']);
        $this->audit('ip_unblocked', "IP {$v['ip']} আনব্লক");

        return $this->answer($request, true, "{$v['ip']} আবার ঢুকতে পারবে।", [
            'ip' => $v['ip'],
            'blocked_list' => $this->serializedBlockedList(),
        ]);
    }

    /** One-click UTF-8 CSV export for the selected period. */
    public function exportCsv(Request $request): StreamedResponse
    {
        $period = array_key_exists($request->input('period'), self::PERIODS) ? $request->input('period') : '7d';
        $report = $this->report($period);
        $filename = 'visitor-report-' . $period . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($report, $period) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens Bengali text cleanly
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['আইডিয়া প্রকাশন — ভিজিটর রিপোর্ট', self::PERIODS[$period] ?? $period, 'তৈরি: ' . now()->format('Y-m-d H:i')]);
            fputcsv($out, []);
            fputcsv($out, ['পেজ ভিউ', 'ইউনিক ভিজিটর', 'প্রতিজন পেজ', 'মোবাইল (%)', 'লগিন সদস্য']);
            fputcsv($out, [
                $report['kpi']['views'] ?? 0,
                $report['kpi']['uniques'] ?? 0,
                $report['kpi']['ppv'] ?? 0,
                $report['kpi']['mobile'] ?? 0,
                $report['kpi']['members'] ?? 0,
            ]);

            fputcsv($out, []);
            fputcsv($out, ['বেশি দেখা পেজ', 'পাথ', 'ভিউ', 'ইউনিক']);
            foreach ($report['pages'] ?? [] as $p) {
                fputcsv($out, [$p['title'] ?: $p['path'], $p['path'], $p['count'], $p['uniques']]);
            }

            fputcsv($out, []);
            fputcsv($out, ['বেশি দেখা বই', 'পাথ', 'ভিউ']);
            foreach ($report['books'] ?? [] as $b) {
                fputcsv($out, [$b['title'], $b['path'], $b['count']]);
            }

            fputcsv($out, []);
            fputcsv($out, ['ট্রাফিক উৎস', 'ভিউ']);
            foreach ($report['channels'] ?? [] as $c) {
                fputcsv($out, [$c['label'], $c['count']]);
            }

            fputcsv($out, []);
            fputcsv($out, ['দেশ', 'ভিউ']);
            foreach ($report['countries'] ?? [] as $c) {
                fputcsv($out, [$c['label'], $c['count']]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * One-click safe log maintenance: summarises finished days first so dashboard history stays intact,
     * then prunes old visitor_logs in small batches so SQLite never hits disk-quota spikes.
     */
    public function cleanupLogs(Request $request): RedirectResponse|JsonResponse
    {
        $v = $request->validate([
            'days' => 'required|in:0,7,15,30,90',
        ]);
        $days = (int) $v['days'];

        // Always summarise every finished day into visitor_daily_stats BEFORE deleting raw logs,
        // so all-time total visits and 30d/90d reports keep counting every deleted visit.
        $rolled = 0;
        if (VisitorStats::ready()) {
            $rounds = 0;
            do {
                $r = VisitorStats::rollup(25.0);
                $done = (int) ($r['done'] ?? 0);
                $rolled += $done;
                $rounds++;
            } while ($done > 0 && ($r['remaining'] ?? 0) > 0 && $rounds < 10);
        }

        $deleted = 0;
        if ($days > 0) {
            $cutoff = now()->subDays($days)->toDateTimeString();
            $driver = DB::connection()->getDriverName();
            if ($driver === 'sqlite') {
                $pdo = DB::connection()->getPdo();
                if (!$pdo->inTransaction()) {
                    try {
                        $pdo->exec('PRAGMA temp_store = MEMORY;');
                    } catch (\Throwable) {
                    }
                }
                $stmt = $pdo->prepare('DELETE FROM visitor_logs WHERE rowid IN (SELECT rowid FROM visitor_logs WHERE visited_at < ? LIMIT 25000)');
                $loops = 0;
                do {
                    $stmt->execute([$cutoff]);
                    $n = $stmt->rowCount();
                    $deleted += $n;
                    $loops++;
                } while ($n > 0 && $loops < 80);
            } else {
                $loops = 0;
                do {
                    $ids = DB::table('visitor_logs')->where('visited_at', '<', $cutoff)->limit(25000)->pluck('id');
                    if ($ids->isEmpty()) {
                        break;
                    }
                    $n = DB::table('visitor_logs')->whereIn('id', $ids)->delete();
                    $deleted += $n;
                    $loops++;
                } while ($n > 0 && $loops < 80);
            }
        }

        foreach (array_keys(self::PERIODS) as $p) {
            Cache::forget("visitors:report:v2:$p");
        }
        Cache::forget('visitors:storage:v1');

        $this->audit('visitor_logs_cleanup', "ভিজিটর লগ ক্লিনআপ ({$days} দিন): {$deleted}টি লগ মুছেছে, {$rolled} দিন সামারি");

        $msg = $days === 0
            ? ($rolled > 0 ? "{$rolled} দিনের ভিজিটর সামারি হালনাগাদ হয়েছে।" : 'সব দিনের সামারি আগেই হালনাগাদ আছে।')
            : ($deleted > 0 ? number_format($deleted) . "টি পুরোনো লগ ({$days} দিনের আগের) মুছে গেছে — টোটাল ভিজিট অক্ষত আছে।" : "{$days} দিনের আগের কোনো পুরোনো লগ নেই।");

        return $this->answer($request, true, $msg, [
            'deleted' => $deleted,
            'rolled'  => $rolled,
            'storage' => $this->storageStats(true),
        ]);
    }

    private function serializedBlockedList(): array
    {
        return IpBlocklist::all()->map(fn ($b) => [
            'ip'     => $b->ip,
            'source' => $b->source,
            'reason' => (string) $b->reason,
            'until'  => $b->expires_at ? Carbon::parse($b->expires_at)->diffForHumans(null, true) . ' বাকি' : 'স্থায়ী',
        ])->values()->all();
    }

    private function storageStats(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('visitors:storage:v1');
        }

        return Cache::remember('visitors:storage:v1', 60, function () {
            $driver = DB::connection()->getDriverName();
            $dbMb = null;
            if ($driver === 'sqlite') {
                $path = (string) config('database.connections.sqlite.database');
                if ($path && $path !== ':memory:' && is_file($path)) {
                    $dbMb = round(@filesize($path) / 1048576, 1);
                }
            }

            return [
                'rows'         => (int) DB::table('visitor_logs')->count(),
                'db_mb'        => $dbMb,
                'pending_days' => VisitorStats::ready() ? VisitorStats::pendingDays() : 0,
            ];
        });
    }

    // ── report data ──────────────────────────────────────────────────────────────────────────────────────

    private function range(string $period): array
    {
        $end = now();
        $start = match ($period) {
            'today' => now()->startOfDay(),
            '30d'   => now()->subDays(29)->startOfDay(),
            '90d'   => now()->subDays(89)->startOfDay(),
            default => now()->subDays(6)->startOfDay(),
        };
        $prevStart = $start->copy()->subSeconds($end->diffInSeconds($start));

        return [$start, $end, $prevStart];
    }

    public function report(string $period): array
    {
        return Cache::remember("visitors:report:v2:$period", 60, function () use ($period) {
            [$start, $end, $prevStart] = $this->range($period);
            $in = fn () => VisitorLog::query()->where('visited_at', '>=', $start);

            $kpi = $this->kpi($start, $end);
            $prev = $this->kpi($prevStart, $start);

            // trend: by hour for today, by day otherwise
            $hourly = $period === 'today';
            $bucket = $hourly ? 'SUBSTR(visited_at, 12, 2)' : 'SUBSTR(visited_at, 1, 10)';
            $raw = $in()->selectRaw("$bucket AS b, COUNT(*) AS v, COUNT(DISTINCT ip_address) AS u")->groupBy('b')->get()->keyBy('b');
            $labels = $views = $uniques = [];
            if ($hourly) {
                for ($h = 0; $h <= (int) now()->format('G'); $h++) {
                    $k = str_pad((string) $h, 2, '0', STR_PAD_LEFT);
                    $labels[] = Carbon::createFromTime($h)->format('g A');
                    $views[] = (int) ($raw[$k]->v ?? 0);
                    $uniques[] = (int) ($raw[$k]->u ?? 0);
                }
            } else {
                $dailySaved = VisitorStats::ready()
                    ? DB::table('visitor_daily_stats')
                        ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                        ->get(['date', 'views', 'uniques'])
                        ->keyBy('date')
                    : collect();

                for ($d = $start->copy(); $d <= $end; $d->addDay()) {
                    $k = $d->format('Y-m-d');
                    $labels[] = $d->format('d M');
                    $rawV = (int) ($raw[$k]->v ?? 0);
                    $rawU = (int) ($raw[$k]->u ?? 0);
                    $savV = (int) ($dailySaved[$k]->views ?? 0);
                    $savU = (int) ($dailySaved[$k]->uniques ?? 0);
                    // Use saved daily summary whenever raw logs for that day were pruned
                    $views[] = max($rawV, $savV);
                    $uniques[] = max($rawU, $savU);
                }
            }

            // weekday × hour heat (Sat first, as the week starts in Bangladesh)
            $heat = array_fill(0, 7, array_fill(0, 24, 0));
            $heatFrom = $period === 'today' ? now()->subDays(6)->startOfDay() : $start;
            VisitorLog::where('visited_at', '>=', $heatFrom)
                ->selectRaw('SUBSTR(visited_at, 1, 10) AS d, SUBSTR(visited_at, 12, 2) AS h, COUNT(*) AS c')
                ->groupBy('d', 'h')->get()
                ->each(function ($r) use (&$heat) {
                    $dow = (Carbon::parse($r->d)->dayOfWeek + 1) % 7; // Sat=0 … Fri=6
                    $heat[$dow][(int) $r->h] += (int) $r->c;
                });

            $group = function (string $col, int $limit, string $fallback) use ($in) {
                return $in()->selectRaw("COALESCE(NULLIF($col, ''), ?) AS k, COUNT(*) AS c", [$fallback])
                    ->groupBy('k')->orderByDesc('c')->limit($limit)->get()
                    ->map(fn ($r) => ['label' => (string) $r->k, 'count' => (int) $r->c])->values()->all();
            };

            $countries = $in()->selectRaw("COALESCE(NULLIF(country, ''), 'অজানা') AS k, MAX(country_code) AS cc, COUNT(*) AS c")
                ->groupBy('k')->orderByDesc('c')->limit(10)->get()
                ->map(fn ($r) => ['label' => (string) $r->k, 'flag' => $this->flag($r->cc), 'count' => (int) $r->c])->values()->all();

            $pages = $in()->selectRaw('url, MAX(page_title) AS t, COUNT(*) AS c, COUNT(DISTINCT ip_address) AS u')
                ->groupBy('url')->orderByDesc('c')->limit(10)->get()
                ->map(fn ($r) => ['path' => $this->path($r->url), 'url' => $r->url, 'title' => $this->title($r->t, $r->url), 'count' => (int) $r->c, 'uniques' => (int) $r->u])->values()->all();

            $books = $in()->where('url', 'like', '%/books/%')->selectRaw('url, MAX(page_title) AS t, COUNT(*) AS c')
                ->groupBy('url')->orderByDesc('c')->limit(8)->get()
                ->map(fn ($r) => ['path' => $this->path($r->url), 'url' => $r->url, 'title' => trim(preg_replace('/\s*[|—-]\s*(আইডিয়া প্রকাশন|ideaabd).*$/u', '', (string) $r->t)) ?: $this->path($r->url), 'count' => (int) $r->c])->values()->all();

            return [
                'period'   => $period,
                'kpi'      => $kpi,
                'prev'     => $prev,
                'all_time' => $this->allTimeTotals(),
                'trend'    => ['labels' => $labels, 'views' => $views, 'uniques' => $uniques, 'hourly' => $hourly],
                'heat'     => $heat,
                'devices'  => $group('device', 5, 'desktop'),
                'channels' => $group('traffic_source', 8, 'Direct'),
                'browsers' => $group('browser', 6, 'অজানা'),
                'os'       => $group('os', 6, 'অজানা'),
                'models'   => $group('device_name', 6, 'অজানা'),
                'countries'=> $countries,
                'pages'    => $pages,
                'books'    => $books,
                'built_at' => now()->format('h:i A'),
            ];
        });
    }

    /** Permanent all-time totals: combines rolled-up visitor_daily_stats with today's live logs so pruned logs still count. */
    private function allTimeTotals(): array
    {
        if (VisitorStats::ready()) {
            $h = VisitorStats::headline();
            $rolledTotal = (int) ($h['total_views'] ?? 0);
            $rolledUniques = (int) ($h['total_uniques'] ?? 0);
            if ($rolledTotal > 0) {
                return ['views' => $rolledTotal, 'uniques' => $rolledUniques];
            }
        }

        $r = VisitorLog::selectRaw('COUNT(*) AS v, COUNT(DISTINCT ip_address) AS u')->first();

        return ['views' => (int) ($r->v ?? 0), 'uniques' => (int) ($r->u ?? 0)];
    }

    private function kpi(Carbon $from, Carbon $to): array
    {
        $r = VisitorLog::where('visited_at', '>=', $from)->where('visited_at', '<', $to)
            ->selectRaw("COUNT(*) AS v, COUNT(DISTINCT ip_address) AS u,
                COALESCE(SUM(CASE WHEN device = 'mobile' THEN 1 ELSE 0 END), 0) AS m,
                COUNT(DISTINCT user_id) AS members")->first();
        $v = (int) $r->v;
        $u = (int) $r->u;

        // If older raw logs inside this window were cleaned up, preserve their counts from visitor_daily_stats.
        if (VisitorStats::ready() && $from->diffInHours($to) > 24) {
            $endDate = $to->copy()->subSecond()->toDateString();
            $todayDate = now()->toDateString();
            $savedEnd = $endDate >= $todayDate ? now()->subDay()->toDateString() : $endDate;

            if ($from->toDateString() <= $savedEnd) {
                $saved = DB::table('visitor_daily_stats')
                    ->whereBetween('date', [$from->toDateString(), $savedEnd])
                    ->selectRaw('COALESCE(SUM(views), 0) AS v, COALESCE(SUM(uniques), 0) AS u')
                    ->first();

                $todayStart = now()->startOfDay();
                $todayPart = $to->gte($todayStart)
                    ? VisitorLog::where('visited_at', '>=', $todayStart)->where('visited_at', '<=', $to)
                        ->selectRaw('COUNT(*) AS v, COUNT(DISTINCT ip_address) AS u')->first()
                    : (object) ['v' => 0, 'u' => 0];

                $mergedV = (int) ($saved->v ?? 0) + (int) ($todayPart->v ?? 0);
                $mergedU = (int) ($saved->u ?? 0) + (int) ($todayPart->u ?? 0);
                if ($mergedV > $v) {
                    $v = $mergedV;
                    $u = max($u, $mergedU);
                }
            }
        }

        return [
            'views'   => $v,
            'uniques' => $u,
            'ppv'     => $u ? round($v / $u, 1) : 0,
            'mobile'  => $v ? round((int) $r->m / max(1, (int) $r->v) * 100) : 0,
            'members' => (int) $r->members,
        ];
    }

    // ── security ────────────────────────────────────────────────────────────────────────────────────────

    /** Busy or robot-like IPs of the last 24 hours, with the reason they stand out. */
    private function security(Request $request): array
    {
        $since = now()->subDay();
        $blocked = IpBlocklist::active();
        $rows = VisitorLog::where('visited_at', '>=', $since)
            ->selectRaw("ip_address, COUNT(*) AS hits, COUNT(DISTINCT url) AS pages, MIN(visited_at) AS first_at, MAX(visited_at) AS last_at, MAX(user_agent) AS ua, MAX(country) AS country, MAX(country_code) AS cc, MAX(user_id) AS uid, SUM(CASE WHEN url LIKE '%/ebooks?%&%' OR url LIKE '%/books?%&%' OR url LIKE '%/shop?%&%' THEN 1 ELSE 0 END) AS filters")
            ->groupBy('ip_address')->orderByDesc('hits')->limit(200)->get();

        $suspects = [];
        $botHits = 0;
        foreach ($rows as $r) {
            $kind = $this->agentKind((string) $r->ua, $r->ip_address);
            $type = \App\Support\BotDetector::classify((string) $r->ua)['type'];
            $minutes = max(1, Carbon::parse($r->first_at)->diffInMinutes(Carbon::parse($r->last_at)));
            $rate = round($r->hits / $minutes, 1);
            [$risk, $why] = self::risk($kind, $type, (int) $r->hits, (int) $r->pages, (int) $r->filters, $rate);
            if ($kind !== 'human') { $botHits += $r->hits; }
            // members, real search engines, the admin's own IP and local / private addresses are never suspects
            $public = filter_var($r->ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            if ($risk >= 20 && $kind !== 'good' && !$r->uid && $public && $r->ip_address !== $request->ip()) {
                $suspects[] = [
                    'ip' => $r->ip_address, 'hits' => (int) $r->hits, 'pages' => (int) $r->pages, 'rate' => $rate,
                    'why' => $why, 'kind' => $kind, 'place' => (string) $r->country, 'flag' => $this->flag($r->cc),
                    'last' => Carbon::parse($r->last_at)->diffForHumans(), 'blocked' => isset($blocked[$r->ip_address]),
                    'score' => $risk * 1000 + min(999, (int) $r->hits),
                    'risk' => $risk, 'level' => $risk >= 60 ? 'high' : ($risk >= 35 ? 'mid' : 'low'),
                ];
            }
        }
        usort($suspects, fn ($a, $b) => $b['score'] <=> $a['score']);

        $list = IpBlocklist::all();

        return [
            'suspects'  => array_slice($suspects, 0, 15),
            'blocked'   => $list,
            'bot_hits'  => $botHits,
            'ips_24h'   => $rows->count(),
            'auto'      => $list->where('source', 'auto')->count(),
            'guard_on'  => (bool) config('security.enabled', true),
            'limits'    => ['per_min' => (int) config('security.global_per_minute', 240), 'strikes' => (int) config('security.strikes_to_block', 4), 'block_min' => (int) config('security.block_minutes', 60)],
        ];
    }

    /**
     * human | good (real search engine or link preview) | fake (claims to be Google/Bing… but is not) | bad (script, unknown bot).
     * Uses only a stored DNS verdict, never a lookup, so reports stay fast.
     */
    private function agentKind(string $ua, ?string $ip = null): string
    {
        $c = \App\Support\BotDetector::classify($ua);

        return match ($c['type']) {
            'search'  => $ip && \App\Support\BotDetector::known($ip) === false ? 'fake' : 'good',
            'preview' => 'good',
            'human'   => 'human',
            default   => 'bad',
        };
    }

    /**
     * How risky an IP's last 24 hours look, 0–100, with the reasons. Each sign adds points:
     * pretending to be a search engine weighs most, then scripts / no browser name, walking the filter
     * combinations, a fast steady pace, sheer volume and very many different pages.
     *
     * @return array{0:int,1:array<int,string>}
     */
    public static function risk(string $kind, string $type, int $hits, int $pages, int $filters, float $rate): array
    {
        $score = 0;
        $why = [];
        $add = function (int $pts, string $text) use (&$score, &$why) { $score += $pts; $why[] = $text; };

        if ($kind === 'fake') { $add(60, 'নকল সার্চ ইঞ্জিন (Google/Bing সেজেছে)'); }
        elseif ($type === 'tool') { $add(35, 'স্ক্রিপ্ট / টুল (curl, python…)'); }
        elseif ($type === 'empty') { $add(35, 'ব্রাউজারের নাম নেই'); }
        elseif ($type === 'bot') { $add(20, 'অজানা বট'); }

        if ($filters >= 20) { $add(25, number_format($filters) . 'টি ফিল্টার-কম্বিনেশন'); }
        if ($rate >= 20 && $hits >= 40) { $add(25, "মিনিটে ~{$rate} পেজ"); }
        elseif ($rate >= 8 && $hits >= 40) { $add(10, "মিনিটে ~{$rate} পেজ"); }
        if ($hits >= 300) { $add(15, number_format($hits) . ' বার / ২৪ ঘণ্টা'); }
        if ($pages >= 80) { $add(10, number_format($pages) . 'টি আলাদা পেজ'); }

        return [min(100, $score), $why];
    }

    /** Older rows stored a route name ("ebook.index") as the title; show a readable one instead. */
    private function title(?string $title, ?string $url): string
    {
        $title = (string) $title;
        if ($title === '' || preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)+$/i', $title)) {
            return \App\Http\Middleware\TrackVisitor::pageTitle((string) parse_url((string) $url, PHP_URL_PATH));
        }

        return $title;
    }

    private function path(?string $url): string
    {
        $p = (string) parse_url((string) $url, PHP_URL_PATH);
        $q = (string) parse_url((string) $url, PHP_URL_QUERY);

        return rawurldecode(($p ?: '/') . ($q ? '?' . $q : ''));
    }

    private function flag(?string $cc): string
    {
        $cc = strtoupper((string) $cc);
        if (strlen($cc) !== 2 || !ctype_alpha($cc)) {
            return '';
        }

        return mb_chr(ord($cc[0]) + 127397, 'UTF-8') . mb_chr(ord($cc[1]) + 127397, 'UTF-8');
    }

    private function answer(Request $request, bool $ok, string $msg, array $extra = []): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge(['ok' => $ok, 'message' => $msg], $extra), $ok ? 200 : 422);
        }

        return back()->with($ok ? 'success' : 'error', $msg);
    }

    private function audit(string $action, string $text): void
    {
        try {
            app(\App\Services\AdminAccessService::class)->log($action, $text);
        } catch (\Throwable) {
        }
    }
}
