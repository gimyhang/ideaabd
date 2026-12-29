<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Bill;
use App\Models\Order;
use App\Models\User;
use App\Models\VisitorLog;
use App\Support\Bn;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Book\Models\Book;

/**
 * High-performance analytics and dashboard intelligence service.
 * Supports:
 *  - E-Commerce Book Orders & Revenue
 *  - Visitor Analytics (Daily, Monthly, Yearly, Custom Date Range)
 *  - Inventory Health & Low Stock Alerts
 *  - Payment Method Breakdown
 *  - Top Selling Books & Recent Pipelines
 */
class AdminDashboardService
{
    /** Count of seller/publisher/author signups still awaiting a decision. */
    /**
     * Stale-while-revalidate: within $fresh seconds the value is served as is; for the next
     * 10x window a stale copy is served instantly and refreshed after the response is sent,
     * so an admin never waits for the aggregate queries unless the cache is truly empty.
     */
    private function swr(string $key, int $fresh, \Closure $callback): mixed
    {
        // Name the slow part in the log, so a slow dashboard on the server can be traced without guessing.
        $timed = function () use ($key, $callback) {
            $t = microtime(true);
            try {
                return $callback();
            } finally {
                $s = microtime(true) - $t;
                if ($s > 2) {
                    \Illuminate\Support\Facades\Log::warning(sprintf('Admin dashboard: "%s" took %.1f s', $key, $s));
                }
            }
        };
        // every fresh value is also kept as a snapshot on disk, outside the cache
        $callback = function () use ($key, $timed) {
            $value = $timed();
            self::saveSnapshot($key, $value);

            return $value;
        };

        // Cache empty (cleared, deploy, full-disk clean-up): show the last snapshot at once and rebuild after the
        // response, instead of making the admin wait for every aggregate query (that was the ~1 minute after login).
        try {
            if (!Cache::has($key) && !Cache::has('illuminate:cache:flexible:created:' . $key) && ($snap = self::loadSnapshot($key)) !== null) {
                static $queued = [];
                if (!isset($queued[$key])) {
                    $queued[$key] = true;
                    app()->terminating(function () use ($key, $fresh, $callback) {
                        try {
                            \App\Support\QueryBudget::clear();
                            Cache::put($key, $callback(), $fresh * 10);
                            Cache::put('illuminate:cache:flexible:created:' . $key, \Illuminate\Support\Carbon::now()->getTimestamp(), $fresh * 10);
                        } catch (\Throwable) {
                        }
                    });
                }

                return $snap;
            }
        } catch (\Throwable) {
        }

        try {
            return Cache::flexible($key, [$fresh, $fresh * 10], $callback);
        } catch (\Throwable) {
            return Cache::remember($key, $fresh, $callback);
        }
    }

    /** Last computed value of a dashboard block, kept in storage/app/dashboard-snapshots (survives cache clears). */
    private static function snapshotPath(string $key): string
    {
        $dir = config('admin_dashboard.snapshot_dir') ?: storage_path('app/dashboard-snapshots');

        return rtrim($dir, '/\\') . '/' . sha1($key) . '.ser';
    }

    private static function saveSnapshot(string $key, mixed $value): void
    {
        try {
            $path = self::snapshotPath($key);
            $dir = dirname($path);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return;
            }
            $data = serialize($value);
            if (strlen($data) > 2 * 1024 * 1024) {
                return;                      // only small summaries belong here
            }
            $tmp = $path . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, $data) !== false) {
                @rename($tmp, $path);
            }
        } catch (\Throwable) {
        }
    }

    private static function loadSnapshot(string $key): mixed
    {
        try {
            $path = self::snapshotPath($key);
            if (!is_file($path) || filemtime($path) < time() - 7 * 86400) {
                return null;                 // older than a week: compute fresh
            }
            $raw = @file_get_contents($path);
            if ($raw === false || $raw === '') {
                return null;
            }
            $value = @unserialize($raw);

            return ($value === false && $raw !== serialize(false)) ? null : $value;
        } catch (\Throwable) {
            return null;
        }
    }

    /** After money was written down, or an order came in or changed: the figures of the dashboard are worked out anew at the next look, not shown from an older copy. */
    public static function forgetMoney(): void
    {
        if (app()->bound('dashboard.forget-money')) {
            return;                          // once a request, after the answer is sent
        }
        app()->instance('dashboard.forget-money', true);
        app()->terminating(function () {
            app()->forgetInstance('dashboard.forget-money');
            self::dropMoney();
        });
    }

    private static function dropMoney(): void
    {
        $keys = ['admin_dash_pending_alerts', 'admin_dash_getLiveTransactionsFeed', 'admin_dash_sales_series_' . md5('daily__'), 'admin_dash_sales_series_' . md5('monthly__'), 'admin_dash_sales_series_' . md5('yearly__')];
        foreach ([5, 6, 8, 10] as $n) {
            array_push($keys, 'admin_dash_sellers_summary_' . $n, 'admin_dash_top_sellers_' . $n, 'admin_dash_recent_bills_' . $n);
        }
        foreach ([5, 8, 10, 15, 20, 50] as $n) {
            array_push($keys, 'admin_dash_recent_orders_' . $n, 'admin_dash_pending_records_' . $n);
        }
        foreach (['all', 'today', 'yesterday', 'week', 'month', 'year'] as $p) {
            $keys[] = 'admin_dash_filtered_stats_' . md5('__' . $p);
        }
        rescue(function () use ($keys) {
            foreach ($keys as $key) {
                Cache::forget($key);
                Cache::forget('illuminate:cache:flexible:created:' . $key);
                @unlink(self::snapshotPath($key));
            }
        }, null, false);
    }

    public function pendingRegistrations(): int
    {
        return $this->swr('admin_pending_registrations_count', 180, function () {
            return $this->safe(fn () => User::where(fn ($q) => $q->whereIn('role', ['seller', 'publisher', 'author'])->orWhereIn('reg_type', ['seller', 'publisher', 'author']))
                ->where('reg_status', User::STATUS_PENDING)
                ->count(), 0);
        });
    }

    /**
     * Real-time actionable alerts for pending items requiring admin approval/handling.
     */
    public function getPendingAlerts(): array
    {
        return $this->swr('admin_dash_pending_alerts', 180, function () {
        $countsRow = $this->safe(function () {
            // `orders` has no deleted_at column: filtering on it made this whole query fail, so every
            // alert (orders, books, blogs …) silently showed 0 and new orders never lit up the bell.
            $orderSoftDelete = \App\Support\SchemaCache::hasColumn('orders', 'deleted_at') ? ' AND `deleted_at` IS NULL' : '';
            $parts = [
                "(SELECT COUNT(*) FROM `orders` WHERE `status` = 'pending'{$orderSoftDelete}) AS `pending_orders`",
            ];
            if ($this->hasTable('books')) {
                $parts[] = "(SELECT COUNT(*) FROM `books` WHERE `mod_status` = 'pending' AND `deleted_at` IS NULL) AS `pending_books`";
            }
            if ($this->hasTable('ebooks')) {
                $parts[] = "(SELECT COUNT(*) FROM `ebooks` WHERE `mod_status` = 'pending' AND `deleted_at` IS NULL) AS `pending_ebooks`";
            }
            if ($this->hasTable('blog_posts')) {
                $parts[] = "(SELECT COUNT(*) FROM `blog_posts` WHERE (`status` = 'pending' OR `mod_status` = 'pending' OR `edit_request_status` = 'pending') AND `deleted_at` IS NULL) AS `pending_blogs`";
            }
            if ($this->hasTable('book_requests')) {
                $parts[] = "(SELECT COUNT(*) FROM `book_requests` WHERE `status` = 'pending') AS `pending_book_reqs`";
            }
            if ($this->hasTable('author_submissions')) {
                $parts[] = "(SELECT COUNT(*) FROM `author_submissions` WHERE `status` = 'pending') AS `pending_subs`";
            }
            return DB::selectOne('SELECT ' . implode(', ', $parts));
        }, null);

            $pendingOrders = (int) ($countsRow->pending_orders ?? 0);
            $pendingBooks = (int) ($countsRow->pending_books ?? 0);
            $pendingEbooks = (int) ($countsRow->pending_ebooks ?? 0);
            $pendingBlogs = (int) ($countsRow->pending_blogs ?? 0);
            $pendingBookRequests = (int) ($countsRow->pending_book_reqs ?? 0);
            $pendingSubmissions = (int) ($countsRow->pending_subs ?? 0);

            $pendingRegistrations = 0;
            $authorUpdates = 0;
            if ($this->hasTable('users')) {
                $uRow = $this->safe(fn () => User::selectRaw("
                    SUM(CASE WHEN (role IN ('seller', 'publisher', 'author') OR reg_type IN ('seller', 'publisher', 'author')) AND reg_status = ? THEN 1 ELSE 0 END) as pending_regs,
                    SUM(CASE WHEN role = 'author' AND (reg_data LIKE ? OR reg_data LIKE ? OR reg_data LIKE ? OR reg_data LIKE ?) THEN 1 ELSE 0 END) as author_upd
                ", [
                    User::STATUS_PENDING,
                    '%"profile_update_status":"updated"%',
                    '%"profile_update_status":"pending"%',
                    '%"profile_update_status": "updated"%',
                    '%"profile_update_status": "pending"%',
                ])->first(), null);
                $pendingRegistrations = (int) ($uRow->pending_regs ?? 0);
                $authorUpdates = (int) ($uRow->author_upd ?? 0);
            }

            $totalCount = $pendingOrders + $pendingRegistrations + $pendingBooks + $pendingEbooks + $pendingBlogs + $pendingBookRequests + $pendingSubmissions + $authorUpdates;

            return [
                'total_count'          => $totalCount,
                'has_alerts'           => $totalCount > 0,
                'orders'               => $pendingOrders,
                'registrations'        => $pendingRegistrations,
                'author_updates'       => $authorUpdates,
                'books'                => $pendingBooks,
                'ebooks'               => $pendingEbooks,
                'blogs'                => $pendingBlogs,
                'book_requests'        => $pendingBookRequests,
                'submissions'          => $pendingSubmissions,
            ];
        });
    }

    /**
     * Fetch complete detailed models of pending items for the interactive dashboard action modal.
     */
    public function getPendingRecordsData(int $limit = 10): array
    {
        return $this->swr('admin_dash_pending_records_' . $limit, 180, function () use ($limit) {
            return $this->getPendingRecordsDataUncached($limit);
        });
    }

    protected function getPendingRecordsDataUncached(int $limit = 10): array
    {
        $alerts = $this->getPendingAlerts();

        $orders = ($alerts['orders'] ?? 0) > 0
            ? $this->safe(fn () => Order::where('status', 'pending')
                ->with(['book', 'user'])
                ->latest()
                ->limit($limit)
                ->get(), collect())
            : collect();

        $registrations = ($alerts['registrations'] ?? 0) > 0
            ? $this->safe(fn () => User::where(fn ($q) => $q->whereIn('role', ['seller', 'publisher', 'author'])->orWhereIn('reg_type', ['seller', 'publisher', 'author']))
                ->where('reg_status', User::STATUS_PENDING)
                ->latest()
                ->limit($limit)
                ->get(), collect())
            : collect();

        $blogs = collect();
        if (($alerts['blogs'] ?? 0) > 0 && \App\Support\SchemaCache::has('blog_posts')) {
            $blogs = $this->safe(fn () => \Modules\Blog\Models\BlogPost::where(function ($q) {
                $q->where('status', 'pending')
                  ->orWhere('mod_status', 'pending')
                  ->orWhere('edit_request_status', 'pending');
            })->with(['author', 'submitter', 'category'])->latest()->limit($limit)->get(), collect());
        }

        $books = collect();
        if (($alerts['books'] ?? 0) > 0 && \App\Support\SchemaCache::has('books')) {
            $books = $this->safe(fn () => \Modules\Book\Models\Book::where('mod_status', 'pending')
                ->with(['category', 'publisher'])
                ->latest()
                ->limit($limit)
                ->get(), collect());
        }

        $ebooks = collect();
        if (($alerts['ebooks'] ?? 0) > 0 && \App\Support\SchemaCache::has('ebooks')) {
            $ebooks = $this->safe(fn () => \Modules\Ebook\Models\Ebook::where('mod_status', 'pending')
                ->with(['category'])
                ->latest()
                ->limit($limit)
                ->get(), collect());
        }

        $bookRequests = collect();
        if (($alerts['book_requests'] ?? 0) > 0 && \App\Support\SchemaCache::has('book_requests')) {
            $bookRequests = $this->safe(fn () => \App\Models\BookRequest::where('status', 'pending')
                ->latest()
                ->limit($limit)
                ->get(), collect());
        }

        $submissions = collect();
        if (($alerts['submissions'] ?? 0) > 0 && \App\Support\SchemaCache::has('author_submissions')) {
            $submissions = $this->safe(fn () => \Modules\Author\Models\AuthorSubmission::where('status', 'pending')
                ->with(['author', 'category'])
                ->latest()
                ->limit($limit)
                ->get(), collect());
        }

        $authorUpdates = ($alerts['author_updates'] ?? 0) > 0
            ? $this->safe(fn () => User::where('role', 'author')
                ->where(function ($q) {
                    $q->where('reg_data', 'like', '%"profile_update_status":"updated"%')
                      ->orWhere('reg_data', 'like', '%"profile_update_status":"pending"%')
                      ->orWhere('reg_data', 'like', '%"profile_update_status": "updated"%')
                      ->orWhere('reg_data', 'like', '%"profile_update_status": "pending"%');
                })
                ->latest()
                ->limit($limit)
                ->get(), collect())
            : collect();

        return [
            'orders'         => $orders,
            'registrations'  => $registrations,
            'author_updates' => $authorUpdates,
            'blogs'          => $blogs,
            'books'          => $books,
            'ebooks'         => $ebooks,
            'book_requests'  => $bookRequests,
            'submissions'    => $submissions,
        ];
    }

    /**
     * Backward-compatible stats() method.
     */
    public function stats(): array
    {
        $filtered = $this->filteredStats();
        return array_merge([
            'total_orders'  => $filtered['filtered_orders'] ?? 0,
            'revenue_total' => $filtered['filtered_revenue'] ?? 0.0,
            'revenue_due'   => 0.0,
        ], $filtered);
    }

    /**
     * Comprehensive Headline and Filtered Statistics for any date range.
     */
    public function filteredStats(?string $from = null, ?string $to = null, string $period = 'all'): array
    {
        $cacheKey = 'admin_dash_filtered_stats_' . md5(($from ?? '') . '_' . ($to ?? '') . '_' . $period);

        return $this->swr($cacheKey, 300, function () use ($from, $to, $period) {
            $today = now()->startOfDay();
            $thisMonth = now()->startOfMonth();
            $thisYear = now()->startOfYear();

            // Determine filter boundaries
            [$startDate, $endDate, $filterLabel] = $this->resolveDateRange($from, $to, $period);

            // 1. E-Commerce Orders Analytics (Combined into 1 query instead of 11)
            // cancelled, returned and refunded orders are not sales: neither their number nor their money is counted
            $orderQuery = Order::counted();
            if ($startDate && $endDate) {
                $orderQuery->whereBetween('created_at', [$startDate, $endDate]);
            }

            $orderAgg = $this->safe(fn () => (clone $orderQuery)->selectRaw("
                COUNT(*) as filtered_orders_count,
                COALESCE(SUM(total_amount), 0) as filtered_revenue,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) as paid_revenue,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
                SUM(CASE WHEN status IN ('processing', 'shipped') THEN 1 ELSE 0 END) as processing_orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders
            ")->first(), null);

            $filteredOrdersCount = (int) ($orderAgg->filtered_orders_count ?? 0);
            $filteredRevenue = (float) ($orderAgg->filtered_revenue ?? 0.0);
            $paidRevenue = (float) ($orderAgg->paid_revenue ?? 0.0);
            $pendingOrders = (int) ($orderAgg->pending_orders ?? 0);
            $processingOrders = (int) ($orderAgg->processing_orders ?? 0);
            $deliveredOrders = (int) ($orderAgg->delivered_orders ?? 0);

            // 2. Today's Pulse (Combined into 1 query instead of 3)
            $yesterdayStart = now()->subDay()->startOfDay();
            $yesterdayEnd = now()->subDay()->endOfDay();
            $pulseAgg = $this->safe(fn () => Order::counted()->where('created_at', '>=', $yesterdayStart)->selectRaw("
                SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as today_orders,
                COALESCE(SUM(CASE WHEN created_at >= ? THEN total_amount ELSE 0 END), 0) as today_revenue,
                COALESCE(SUM(CASE WHEN created_at BETWEEN ? AND ? THEN total_amount ELSE 0 END), 0) as yesterday_revenue
            ", [$today, $today, $yesterdayStart, $yesterdayEnd])->first(), null);

            $todayOrders = (int) ($pulseAgg->today_orders ?? 0);
            $todayRevenue = (float) ($pulseAgg->today_revenue ?? 0.0);
            $yesterdayRevenue = (float) ($pulseAgg->yesterday_revenue ?? 0.0);
            
            // Counter (POS) sales and seller invoices are money earned too: every total below counts them with the web orders.
            $onlineToday = $todayRevenue;
            $counterToday = $this->counterTotals($today, now()->endOfDay());
            $counterPeriod = $this->counterTotals($startDate, $endDate);
            // … and so are the shop's own invoices and challans (accounting)
            $invoicePeriod = $this->invoiceTotals($startDate, $endDate);
            $todayRevenue += $counterToday['sales'] + $this->invoiceTotals($today, now()->endOfDay())['sales'];
            $yesterdayRevenue += $this->counterTotals($yesterdayStart, $yesterdayEnd)['sales'] + $this->invoiceTotals($yesterdayStart, $yesterdayEnd)['sales'];
            $onlineRevenue = $filteredRevenue;
            $filteredRevenue += $counterPeriod['sales'] + $invoicePeriod['sales'];

            $revenueGrowth = $yesterdayRevenue > 0 
                ? round((($todayRevenue - $yesterdayRevenue) / $yesterdayRevenue) * 100, 1) 
                : ($todayRevenue > 0 ? 100 : 0);

            // 3. Visitor traffic, read from daily summaries (VisitorStats). This used to count the whole
            //    visitor_logs table (all-time + year with several COUNT DISTINCTs) on every refresh, which is
            //    what made the dashboard time out once the log grew large.
            $visitorStats = [
                'today_views' => 0, 'today_uniques' => 0, 'month_views' => 0, 'month_uniques' => 0,
                'year_views' => 0, 'year_uniques' => 0, 'total_views' => 0, 'total_uniques' => 0,
                'filtered_views' => 0, 'filtered_uniques' => 0,
            ];
            if (\App\Services\VisitorStats::ready()) {
                $visitorStats = $this->safe(fn () => \App\Services\VisitorStats::headline($startDate, $endDate, ($from || $to) ? null : $period), $visitorStats);
            }
            $visitorStats['pending_days'] = \App\Services\VisitorStats::ready() ? \App\Services\VisitorStats::pendingDays() : 0;
            $visitorStats['rollup_error'] = \App\Services\VisitorStats::lastError();

            // 4. Inventory Health (Low Stock & Out of Stock)
            $lowStockBooks = collect();
            $outOfStockCount = 0;
            if (\App\Support\SchemaCache::has('books') && \App\Support\SchemaCache::hasColumn('books', 'stock_quantity')) {
                // what the shop shows and has to have on the shelf: not hidden books, not pre-orders
                $onShelf = fn () => Book::where('is_active', true)->where(fn ($q) => $q->whereNull('stock_status')->orWhere('stock_status', '!=', 'pre_order'));
                $lowStockBooks = $this->safe(fn () => $onShelf()->where('stock_quantity', '<=', 5)
                    ->orderBy('stock_quantity', 'asc')
                    ->limit(8)
                    ->get(), collect());

                $outOfStockCount = (int) $this->safe(fn () => $onShelf()->where('stock_quantity', '<=', 0)->count(), 0);
            }

            // 5. Payment Gateway Split
            $byMethod = $this->safe(fn () => (clone $orderQuery)->toBase()->selectRaw("LOWER(COALESCE(NULLIF(payment_method, ''), 'cod')) as m, SUM(total_amount) as t")->groupBy('m')->pluck('t', 'm')->all(), []);
            $paymentSplit = array_fill_keys(['bkash', 'nagad', 'rocket', 'upay', 'cellfin', 'card', 'bank', 'cod', 'other'], 0.0);
            foreach ($byMethod as $m => $t) {
                $m = in_array($m, ['sslcommerz', 'online'], true) ? 'card' : (isset($paymentSplit[$m]) ? $m : 'other');   // every order is in one of them
                $paymentSplit[$m] += (float) $t;
            }

            // 6. Top Selling Books
            $topBooks = collect();
            if (\App\Support\SchemaCache::has('books')) {
                $topBooks = $this->safe(fn () => Book::whereNull('deleted_at')
                    ->where('sales_count', '>', 0)
                    ->orderByDesc('sales_count')
                    ->limit(5)
                    ->get(), collect());
            }

            // 7. Recent Customer Book Requests
            $bookRequests = collect();
            if (\App\Support\SchemaCache::has('book_requests')) {
                $bookRequests = $this->safe(fn () => DB::table('book_requests')->latest()->limit(5)->get(), collect());
            }

            // 8. Worldwide Multi-Currency Conversions
            $currencyService = app(\App\Services\CurrencyService::class);
            $revenueUsd = $currencyService->convertFromBdt($filteredRevenue, 'USD');
            $revenueEur = $currencyService->convertFromBdt($filteredRevenue, 'EUR');
            $todayRevenueUsd = $currencyService->convertFromBdt($todayRevenue, 'USD');

            // 9. Counter sales of today (stall POS + invoices)
            $posStats = [
                'today_sales' => $counterToday['sales'],
                'today_count' => $counterToday['count'],
                'today_sellers' => $this->sellerSales($today, now()->endOfDay()),
            ];

            // 10. Subscriptions (Kindle Unlimited Model)
            $subStats = ['active_count' => 0, 'total_revenue' => 0.0];
            if (\App\Support\SchemaCache::has('user_subscriptions')) {
                $subRow = $this->safe(fn () => DB::table('user_subscriptions')
                    ->where('status', 'active')
                    ->selectRaw("SUM(CASE WHEN expires_at >= ? THEN 1 ELSE 0 END) as active_cnt, COALESCE(SUM(amount_paid), 0) as total_rev", [now()])
                    ->first(), null);
                $subStats['active_count'] = (int) ($subRow->active_cnt ?? 0);
                $subStats['total_revenue'] = (float) ($subRow->total_rev ?? 0.0);
            }

            // 11. Affiliates & Influencers
            $affiliateStats = ['total_partners' => 0, 'unpaid_balance' => 0.0];
            if (\App\Support\SchemaCache::has('affiliates')) {
                $affRow = $this->safe(fn () => DB::table('affiliates')->selectRaw('COUNT(*) as cnt, COALESCE(SUM(balance), 0) as bal')->first(), null);
                $affiliateStats['total_partners'] = (int) ($affRow->cnt ?? 0);
                $affiliateStats['unpaid_balance'] = (float) ($affRow->bal ?? 0.0);
            }

            $userTotalsRow = $this->safe(fn () => User::selectRaw("
                COUNT(*) as total_users,
                SUM(CASE WHEN role IN ('customer', 'buyer') THEN 1 ELSE 0 END) as total_customers
            ")->first(), null);
            $pendingAlertsData = $this->getPendingAlerts();

            return [
                'filter_label'        => $filterLabel,
                'start_date'          => $startDate?->format('Y-m-d'),
                'end_date'            => $endDate?->format('Y-m-d'),
                'filtered_orders'     => $filteredOrdersCount,
                'filtered_revenue'    => $filteredRevenue,
                'online_revenue'      => $onlineRevenue,
                'counter_revenue'     => $counterPeriod['sales'],
                'seller_revenue'      => $this->sellerSales($startDate, $endDate),
                'invoice_revenue'     => $invoicePeriod['sales'],
                'today_online'        => $onlineToday,
                'revenue_usd'         => $revenueUsd,
                'revenue_eur'         => $revenueEur,
                'paid_revenue'        => $paidRevenue,
                'pending_orders'      => $pendingOrders,
                'processing_orders'   => $processingOrders,
                'delivered_orders'    => $deliveredOrders,
                'today_orders'        => $todayOrders,
                'today_revenue'       => $todayRevenue,
                'today_revenue_usd'   => $todayRevenueUsd,
                'revenue_growth'      => $revenueGrowth,
                'visitor'             => $visitorStats,
                'low_stock_books'     => $lowStockBooks,
                'out_of_stock_count'  => $outOfStockCount,
                'payment_split'       => $paymentSplit,
                'top_books'           => $topBooks,
                'book_requests'       => $bookRequests,
                'pos'                 => $posStats,
                'subscriptions'       => $subStats,
                'affiliates'          => $affiliateStats,
                // 13. Real-Time Live Sales & Transactions Pulse Stream (Web Orders + POS Bills + E-Books)
                'live_feed'           => $this->getLiveTransactionsFeed(),

                // 14. Multi-Channel Revenue Split (E-Commerce vs POS vs E-Books vs B2B)
                'channel_split'       => $this->getMultiChannelRevenueSplit($onlineRevenue, null, $startDate, $endDate),

                // 15. Server Infrastructure & System Health Metrics
                'system_health'       => $this->getSystemHealthMetrics(),

                // 16. Author Royalties & Financial Pipeline
                'royalties_pipeline'  => $this->getRoyaltiesPipeline(),

                // 17. Daily & Monthly Sales Target Progress
                'target_progress'     => $this->getSalesTargetProgress($todayRevenue),

                // 18. CEO Executive Departmental Staff & HR Metrics (Digital Marketing, Content & Editorial, Technical & IT, Operations & Support)
                'employee_departments'=> $this->getDepartmentalEmployeeStats(),

                // 19. Global Traffic & Live Geo Intelligence
                'global_traffic'      => $globalTraffic = $this->getGlobalTrafficData($visitorStats['total_views']),
                'country_traffic'     => $globalTraffic['country_traffic'] ?? [],

                'total_books'         => $this->count('books'),
                'total_ebooks'        => $this->count('ebooks'),
                'total_authors'       => $this->count('authors'),
                'total_publishers'    => $this->count('publishers'),
                'total_users'         => (int) ($userTotalsRow->total_users ?? 0),
                'total_customers'     => (int) ($userTotalsRow->total_customers ?? 0),
                'pending_regs'        => (int) ($pendingAlertsData['registrations'] ?? 0),
                'pending_alerts'      => $pendingAlertsData,
            ];
        });
    }

    /**
     * Get Real-time Live Transactions across E-Commerce, POS Counter Bills, and E-Books.
     */
    public function getLiveTransactionsFeed(): array
    {
        return $this->swr('admin_dash_getLiveTransactionsFeed', 15, fn () => $this->getLiveTransactionsFeedUncached());
    }

    protected function getLiveTransactionsFeedUncached(): array
    {
        $feed = [];

        // 1. Recent Orders
        if (\App\Support\SchemaCache::has('orders')) {
            $orders = $this->safe(fn () => Order::with('user')->latest()->limit(5)->get(), collect());
            foreach ($orders as $order) {
                $feed[] = [
                    'id'          => $order->id,
                    'type'        => 'web_order',
                    'channel'     => 'অনলাইন',
                    'channel_icon'=> 'fa-cart-shopping',
                    'badge_bg'    => 'bg-primary-subtle text-primary',
                    'customer'    => $order->customer_name ?: ($order->user?->name ?? 'গ্রাহক'),
                    'amount'      => (float) ($order->total_amount ?? 0),
                    'status'      => $order->status ?? 'pending',
                    'status_label'=> $order->statusWord(),
                    'created_at'  => $order->created_at,
                    'time_ago'    => $order->created_at ? $order->created_at->locale('bn')->diffForHumans() : '',
                ];
            }
        }

        // 2. Recent POS Bills
        if (\App\Support\SchemaCache::has('bills')) {
            $bills = $this->safe(fn () => Bill::once()->latest()->limit(5)->get(), collect());
            foreach ($bills as $bill) {
                $feed[] = [
                    'id'          => $bill->id,
                    'type'        => 'pos_bill',
                    'channel'     => 'বিল',
                    'channel_icon'=> 'fa-cash-register',
                    'badge_bg'    => 'bg-success-subtle text-success',
                    'customer'    => $bill->customer_name ?: 'সরাসরি ক্রেতা',
                    'amount'      => (float) $bill->total,
                    'status'      => $bill->payment_status ?: 'paid',
                    'status_label'=> ['paid' => 'পরিশোধিত', 'partial' => 'আংশিক পরিশোধ'][$bill->payment_status] ?? 'বাকি',
                    'created_at'  => $bill->created_at,
                    'time_ago'    => $bill->created_at ? $bill->created_at->locale('bn')->diffForHumans() : '',
                ];
            }
        }

        // 3. Stall counter sales
        if (\App\Support\SchemaCache::has('pos_sales')) {
            $sales = $this->safe(fn () => \App\Models\PosSale::where('status', '!=', 'voided')->latest()->limit(5)->get(), collect());
            foreach ($sales as $sale) {
                $feed[] = [
                    'id'          => $sale->id,
                    'type'        => 'pos_sale',
                    'channel'     => 'কাউন্টার',
                    'channel_icon'=> 'fa-cash-register',
                    'badge_bg'    => 'bg-warning-subtle text-warning-emphasis',
                    'customer'    => $sale->customer_name ?: 'সরাসরি ক্রেতা',
                    'amount'      => (float) $sale->total,
                    'status'      => 'paid',
                    'status_label'=> 'বিক্রি সম্পন্ন',
                    'created_at'  => $sale->created_at,
                    'time_ago'    => $sale->created_at ? $sale->created_at->locale('bn')->diffForHumans() : '',
                ];
            }
        }

        // Sort combined feed by timestamp descending and take top 6
        usort($feed, function ($a, $b) {
            $tA = $a['created_at'] ? strtotime((string) $a['created_at']) : 0;
            $tB = $b['created_at'] ? strtotime((string) $b['created_at']) : 0;
            return $tB <=> $tA;
        });

        return array_slice($feed, 0, 6);
    }

    /** What of a bill has been collected: a paid bill counts in full (old paid bills carry no paid_amount), any other by what was paid. */
    private const BILL_COLLECTED = "CASE WHEN payment_status = 'paid' OR COALESCE(paid_amount, 0) > total THEN total ELSE COALESCE(paid_amount, 0) END";

    /**
     * Sales made face to face: stall POS sales plus invoices (challans, quotations and voided sales are not income).
     *
     * @return array{sales: float, count: int}
     */
    private function counterTotals(?Carbon $from = null, ?Carbon $to = null): array
    {
        $sales = 0.0;
        $count = 0;
        foreach ($this->counterQueries($from, $to) as [$query]) {
            $row = $this->safe(fn () => $query->selectRaw('COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS rev')->first(), null);
            $sales += (float) ($row->rev ?? 0);
            $count += (int) ($row->cnt ?? 0);
        }

        return ['sales' => $sales, 'count' => $count];
    }

    /** @return array{sales: float, count: int} the shop's own invoices and challans */
    private function invoiceTotals(?Carbon $from = null, ?Carbon $to = null): array
    {
        $days = $this->safe(fn () => \App\Support\CashFigures::invoiceSales($from?->toDateString(), $to?->toDateString()), []);

        return ['sales' => (float) array_sum(array_column($days, 'total')), 'count' => (int) array_sum(array_column($days, 'count'))];
    }

    /** Invoices of the sellers alone, by the date of the bill. */
    private function sellerSales(?Carbon $from = null, ?Carbon $to = null): float
    {
        return \App\Support\SchemaCache::has('bills')
            ? (float) $this->safe(fn () => ($from && $to ? Bill::once()->dated($from->toDateString(), $to->toDateString()) : Bill::once())->sum('total'), 0.0) : 0.0;
    }

    /** @return array<int, array{0: \Illuminate\Database\Query\Builder, 1: string}> the query and the column with its day */
    private function counterQueries(?Carbon $from, ?Carbon $to): array
    {
        $queries = [];
        if (\App\Support\SchemaCache::has('pos_sales')) {
            $sales = \App\Models\PosSale::where('status', '!=', 'voided');
            $queries[] = [($from && $to ? $sales->whereBetween('created_at', [$from, $to]) : $sales)->toBase(), 'created_at'];
        }
        if (\App\Support\SchemaCache::has('bills')) {
            // the date on the bill, as every other page has it: one written later still belongs to its own day
            $bills = Bill::once();
            $queries[] = [($from && $to ? $bills->dated($from->toDateString(), $to->toDateString()) : $bills)->toBase(), 'bill_date'];
        }

        return $queries;
    }

    /** Web orders and counter sales added up per day, month or year (the first $length characters of the date). */
    private function salesBuckets(Carbon $from, Carbon $to, int $length): \Illuminate\Support\Collection
    {
        $sum = [];
        $online = Order::counted()->whereBetween('created_at', [$from, $to])->toBase();
        foreach (array_merge([[$online, 'created_at', 'total_amount']], array_map(fn ($q) => [...$q, 'total'], $this->counterQueries($from, $to))) as [$query, $day, $column]) {
            $rows = $this->safe(fn () => $query->selectRaw("SUBSTR({$day}, 1, {$length}) AS slot, SUM({$column}) AS total_rev, COUNT(*) AS total_cnt")->groupBy('slot')->get(), collect());
            foreach ($rows as $row) {
                $sum[$row->slot] ??= (object) ['total_rev' => 0.0, 'total_cnt' => 0];
                $sum[$row->slot]->total_rev += (float) $row->total_rev;
                $sum[$row->slot]->total_cnt += (int) $row->total_cnt;
            }
        }
        foreach ($this->safe(fn () => \App\Support\CashFigures::invoiceSales($from->toDateString(), $to->toDateString()), []) as $day => $row) {
            $slot = substr((string) $day, 0, $length);
            $sum[$slot] ??= (object) ['total_rev' => 0.0, 'total_cnt' => 0];
            $sum[$slot]->total_rev += $row['total'];
            $sum[$slot]->total_cnt += $row['count'];
        }

        return collect($sum);
    }

    /**
     * Get Multi-Channel Revenue Distribution Split (all channels over the same period).
     */
    public function getMultiChannelRevenueSplit(float $totalEcomRevenue, ?float $precomputedSubRevenue = null, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $within = fn ($q) => $from && $to ? $q->whereBetween('created_at', [$from, $to]) : $q;
        $posRevenue = $this->counterTotals($from, $to)['sales'];
        $subRevenue = $precomputedSubRevenue ?? (\App\Support\SchemaCache::has('user_subscriptions') ? (float) $this->safe(fn () => $within(DB::table('user_subscriptions')->where('status', 'active'))->sum('amount_paid'), 0.0) : 0.0);
        $b2bRevenue = $this->invoiceTotals($from, $to)['sales'];

        $grandTotal = $totalEcomRevenue + $posRevenue + $subRevenue + $b2bRevenue;
        if ($grandTotal <= 0) {
            $grandTotal = 1; // Prevent division by zero
        }

        return [
            'ecom'       => ['amount' => $totalEcomRevenue, 'share' => round(($totalEcomRevenue / $grandTotal) * 100, 1)],
            'pos'        => ['amount' => $posRevenue, 'share' => round(($posRevenue / $grandTotal) * 100, 1)],
            'ebook'      => ['amount' => $subRevenue, 'share' => round(($subRevenue / $grandTotal) * 100, 1)],
            'b2b'        => ['amount' => $b2bRevenue, 'share' => round(($b2bRevenue / $grandTotal) * 100, 1)],
            'grand_total'=> $grandTotal,
        ];
    }

    /**
     * Get Server Infrastructure & Storage Health Metrics.
     */
    public function getSystemHealthMetrics(): array
    {
        return $this->swr('admin_dash_getSystemHealthMetrics', 60, fn () => $this->getSystemHealthMetricsUncached());
    }

    protected function getSystemHealthMetricsUncached(): array
    {
        // Real values only (shared hosting may hide them): never show made-up sizes.
        $diskTotal = (float) (@disk_total_space(base_path()) ?: 0);
        $diskFree  = (float) (@disk_free_space(base_path()) ?: 0);
        $diskUsed  = max(0, $diskTotal - $diskFree);
        $diskUsedPercent = $diskTotal > 0 ? round(($diskUsed / $diskTotal) * 100, 1) : 0;

        $dbVersion = 'MySQL 8.0';
        try {
            $pdo = DB::connection()->getPdo();
            $dbVersion = $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
        } catch (\Throwable $e) {
            // fallback
        }

        return [
            'php_version'       => PHP_VERSION,
            'db_version'        => $dbVersion,
            'disk_total_gb'     => round($diskTotal / (1024 * 1024 * 1024), 1),
            'disk_used_gb'      => round($diskUsed / (1024 * 1024 * 1024), 1),
            'disk_free_gb'      => round($diskFree / (1024 * 1024 * 1024), 1),
            'disk_used_percent' => $diskUsedPercent,
            'cache_driver'      => config('cache.default', 'file'),
            'queue_connection'  => config('queue.default', 'sync'),
            'app_environment'   => config('app.env', 'production'),
            // Based on what can actually be measured here: free disk space.
            'status'            => $diskTotal <= 0 ? 'ডিস্কের তথ্য পাওয়া যায়নি'
                : ($diskUsedPercent >= 95 ? 'ঝুঁকি: ডিস্ক প্রায় ভর্তি' : ($diskUsedPercent >= 85 ? 'সতর্কতা: ডিস্ক ৮৫%+ ভর্তি' : 'স্বাভাবিক')),
            'status_level'      => $diskTotal <= 0 ? 'unknown' : ($diskUsedPercent >= 95 ? 'danger' : ($diskUsedPercent >= 85 ? 'warning' : 'ok')),
        ];
    }

    /**
     * Get Author Royalties Pipeline.
     */
    public function getRoyaltiesPipeline(): array
    {
        return $this->swr('admin_dash_getRoyaltiesPipeline', 120, fn () => $this->getRoyaltiesPipelineUncached());
    }

    protected function getRoyaltiesPipelineUncached(): array
    {
        $accruedPool = 0.0;
        $pendingPayouts = 0.0;
        $paidThisMonth = 0.0;
        $monthStart = now()->startOfMonth();

        if (\App\Support\SchemaCache::has('author_royalties')) {
            $rRow = $this->safe(fn () => DB::table('author_royalties')->selectRaw("
                COALESCE(SUM(royalty_amount), 0) as pool,
                COALESCE(SUM(CASE WHEN status IN ('pending', 'earned') THEN royalty_amount ELSE 0 END), 0) as pending_amt
            ")->first(), null);
            $accruedPool += (float) ($rRow->pool ?? 0.0);
            $pendingPayouts += (float) ($rRow->pending_amt ?? 0.0);
        }

        if (\App\Support\SchemaCache::has('author_honorariums')) {
            $hRow = $this->safe(fn () => DB::table('author_honorariums')->selectRaw("
                COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN author_amount ELSE 0 END), 0) as pool,
                COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN author_amount ELSE 0 END), 0) as pending_amt
            ")->first(), null);
            $accruedPool += (float) ($hRow->pool ?? 0.0);
            $pendingPayouts += (float) ($hRow->pending_amt ?? 0.0);
        }

        // Money leaves by a payout, on the day it was handled; a royalty row edited today was not paid today.
        if (\App\Support\SchemaCache::has('author_payout_requests')) {
            $paidThisMonth = (float) $this->safe(fn () => DB::table('author_payout_requests')->where('status', 'paid')
                ->whereRaw('COALESCE(processed_at, created_at) >= ?', [$monthStart])->sum('amount'), 0.0);
        }

        return [
            'accrued_pool'    => $accruedPool,
            'pending_payouts' => $pendingPayouts,
            'paid_this_month' => $paidThisMonth,
        ];
    }

    /**
     * Get Daily Sales Target Progress.
     */
    public function getSalesTargetProgress(float $todayRevenue): array
    {
        // set on the dashboard itself; 50,000 until someone does
        $dailyTarget = (float) \App\Support\SiteSetting::get('daily_sales_target', 0);
        $dailyTarget = $dailyTarget > 0 ? $dailyTarget : 50000.0;
        $achievementPercent = min(100, round(($todayRevenue / $dailyTarget) * 100, 1));
        $remaining = max(0, $dailyTarget - $todayRevenue);

        return [
            'daily_target'        => $dailyTarget,
            'today_revenue'       => $todayRevenue,
            'achievement_percent' => $achievementPercent,
            'remaining'           => $remaining,
        ];
    }

    /**
     * Sales and Revenue Series for Chart.js (Daily, Monthly, Yearly).
     */
    public function salesSeries(string $period = 'monthly', ?string $from = null, ?string $to = null): array
    {
        $cacheKey = 'admin_dash_sales_series_' . md5($period . '_' . ($from ?? '') . '_' . ($to ?? ''));

        return $this->swr($cacheKey, 300, function () use ($period, $from, $to) {
            $labels = [];
            $revenue = [];
            $orders = [];

            [$first, $last] = $this->range($from, $to);
            // a day each for up to two months; a longer range is drawn by month, and one of more than three years by year
            if ($first && $period === 'daily' && $first->diffInDays($last) > 62) {
                $period = 'monthly';
            }
            if ($first && $period !== 'daily' && $period !== 'yearly' && $first->diffInMonths($last) > 36) {
                $period = 'yearly';
            }

            if ($period === 'daily') {
                // Last 14 days or custom range
                $start = $first?->copy() ?? now()->subDays(13)->startOfDay();
                $end = $last?->copy() ?? now()->endOfDay();
                $days = (int) floor($start->diffInDays($end)) + 1;

                $aggregates = $this->salesBuckets($start, $end, 10);

                for ($i = 0; $i < $days; $i++) {
                    $day = $start->copy()->addDays($i);
                    $key = $day->format('Y-m-d');
                    $row = $aggregates->get($key);

                    $labels[] = Bn::date($day);
                    $revenue[] = round((float) ($row->total_rev ?? 0), 2);
                    $orders[] = (int) ($row->total_cnt ?? 0);
                }
            } elseif ($period === 'yearly') {
                // Last 5 years
                $endYear = $last ? $last->year : now()->year;
                $startYear = max($first ? $first->year : $endYear - 4, $endYear - 14);
                $yrStart = Carbon::createFromDate($startYear, 1, 1)->startOfDay();
                $yrEnd = Carbon::createFromDate($endYear, 12, 31)->endOfDay();

                $aggregates = $this->salesBuckets($yrStart, $yrEnd, 4);

                for ($yr = $startYear; $yr <= $endYear; $yr++) {
                    $row = $aggregates->get((string) $yr);
                    $labels[] = Bn::num($yr) . ' সাল';
                    $revenue[] = round((float) ($row->total_rev ?? 0), 2);
                    $orders[] = (int) ($row->total_cnt ?? 0);
                }
            } else {
                // Last 12 months (Default) - Single query instead of 24 queries
                $start = $first ? $first->copy()->startOfMonth() : now()->startOfMonth()->subMonths(11);
                $end = $last ? $last->copy()->endOfMonth() : now()->endOfMonth();
                $months = ($end->year - $start->year) * 12 + $end->month - $start->month + 1;

                $aggregates = $this->salesBuckets($start, $end, 7);

                for ($i = 0; $i < $months; $i++) {
                    $month = $start->copy()->addMonths($i);
                    $key = $month->format('Y-m');
                    $row = $aggregates->get($key);

                    $labels[] = Bn::date($month);
                    $revenue[] = round((float) ($row->total_rev ?? 0), 2);
                    $orders[] = (int) ($row->total_cnt ?? 0);
                }
            }

            return ['labels' => $labels, 'revenue' => $revenue, 'orders' => $orders];
        });
    }

    /**
     * Visitor Traffic Series for Chart.js (Daily, Monthly, Yearly).
     */
    public function visitorSeries(string $period = 'daily', ?string $from = null, ?string $to = null): array
    {
        $cacheKey = 'admin_dash_visitor_series_' . md5($period . '_' . ($from ?? '') . '_' . ($to ?? ''));

        return $this->swr($cacheKey, 300, function () use ($period, $from, $to) {

            if (!$this->hasTable('visitor_logs')) {
                return ['labels' => ['Today'], 'views' => [0], 'uniques' => [0]];
            }

            [$first, $last] = $this->range($from, $to);
            // Daily summaries: no scan of the raw log beyond today.
            if (\App\Services\VisitorStats::ready()) {
                return $this->safe(fn () => \App\Services\VisitorStats::series(
                    in_array($period, ['monthly', 'yearly'], true) ? $period : 'daily',
                    $first,
                    $last,
                    fn (Carbon $d, string $kind) => $kind === 'yearly' ? Bn::num($d->year) . ' সাল' : Bn::date($d)
                ), ['labels' => [], 'views' => [], 'uniques' => []]);
            }

            // Summary tables missing (database update not run yet): show today only. Counting months or years of the
            // raw log here is exactly what timed the dashboard out on a large visitor_logs table.
            $today = $this->safe(fn () => VisitorLog::where('visited_at', '>=', now()->startOfDay())
                ->selectRaw('COUNT(*) AS v, COUNT(DISTINCT ip_address) AS u')->first(), null);

            return ['labels' => [Bn::date(now())], 'views' => [(int) ($today->v ?? 0)], 'uniques' => [(int) ($today->u ?? 0)], 'needs_update' => true];
        });
    }

    /**
     * Recent Orders Stream with Buyer details.
     */
    public function recentOrders(int $limit = 8)
    {
        return $this->swr('admin_dash_recent_orders_' . $limit, 180, fn () => $this->safe(fn () => Order::with('book')->latest()->limit($limit)->get(), collect()));
    }

    public function recentBills(int $limit = 8)
    {
        return $this->swr('admin_dash_recent_bills_' . $limit, 180, fn () => $this->safe(fn () => Bill::with('seller')->latest()->limit($limit)->get(), collect()));
    }

    public function recentRegistrations(int $limit = 6)
    {
        return $this->swr('admin_dash_recent_regs_' . $limit, 180, fn () => $this->safe(fn () => User::where(fn ($q) => $q->whereIn('role', ['seller', 'publisher', 'author'])->orWhereIn('reg_type', ['seller', 'publisher', 'author']))
            ->where('reg_status', User::STATUS_PENDING)
            ->latest()->limit($limit)->get(), collect()));
    }

    public function roleBreakdown(): array

    {

        return $this->swr('admin_dash_roleBreakdown', 300, fn () => $this->roleBreakdownUncached());

    }


    protected function roleBreakdownUncached(): array
    {
        return $this->safe(fn () => User::select('role', DB::raw('count(*) as aggregate'))
            ->groupBy('role')
            ->pluck('aggregate', 'role')
            ->toArray(), []);
    }

    public function userGrowth(int $months = 6): array
    {
        return ['labels' => [], 'counts' => []];
    }

    public function topSellers(int $limit = 5)
    {
        return $this->swr('admin_dash_top_sellers_' . $limit, 120, fn () => $this->safe(fn () => Bill::once()->select('seller_id', DB::raw('SUM(total) as revenue'), DB::raw('COUNT(*) as bills'))
            ->groupBy('seller_id')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->with('seller')
            ->get(), collect()));
    }

    /**
     * Comprehensive seller accounting & revenue breakdown for Admin Dashboard.
     */
    public function sellersSummary(int $limit = 6): array
    {
        return $this->swr('admin_dash_sellers_summary_' . $limit, 300, function () use ($limit) {
            return $this->safe(function () use ($limit) {
            $totalSellers = User::where('role', User::ROLE_SELLER)->count();
            $todayStart = today()->toDateString();
            $monthStart = now()->startOfMonth()->toDateString();
            $monthEnd = now()->startOfMonth()->addMonth()->toDateString();

            $collected = self::BILL_COLLECTED;
            $billStats = Bill::once()->selectRaw("
                COUNT(*) as total_bills,
                COALESCE(SUM(total), 0) as total_sales,
                COALESCE(SUM({$collected}), 0) as total_paid,
                COALESCE(SUM(total - ({$collected})), 0) as total_due,
                COALESCE(SUM(CASE WHEN bill_date >= ? THEN total ELSE 0 END), 0) as today_sales,
                COALESCE(SUM(CASE WHEN bill_date >= ? AND bill_date < ? THEN total ELSE 0 END), 0) as this_month_sales
            ", [$todayStart, $monthStart, $monthEnd])->first();

            $totalBills = (int) ($billStats->total_bills ?? 0);
            $totalSales = (float) ($billStats->total_sales ?? 0.0);
            $totalPaid = (float) ($billStats->total_paid ?? 0.0);
            $totalDue = (float) ($billStats->total_due ?? 0.0);
            $todaySales = (float) ($billStats->today_sales ?? 0.0);
            $thisMonthSales = (float) ($billStats->this_month_sales ?? 0.0);

            $sellersBreakdown = Bill::once()->select(
                    'seller_id',
                    DB::raw('COUNT(*) as total_bills'),
                    DB::raw('SUM(total) as total_sales'),
                    DB::raw("SUM({$collected}) as collected_total"),
                    DB::raw("SUM(total - ({$collected})) as due_total"),
                    DB::raw('MAX(bill_date) as last_sale_at')
                )
                ->groupBy('seller_id')
                ->orderByDesc('total_sales')
                ->with('seller')
                ->limit($limit)
                ->get();

            // what the shop and the seller owe each other, from the same source as the seller's own page
            $owed = \App\Support\SellerLedger::ready();
            foreach ($sellersBreakdown as $row) {
                $isSeller = $owed && $row->seller && ($row->seller->role === User::ROLE_SELLER || $row->seller->reg_type === 'seller');
                $history = $isSeller ? \App\Models\SellerPayPlan::history((int) $row->seller_id) : [];
                $row->is_seller = $isSeller;
                $row->commission = (float) ($history[now()->format('Y-m')]['commission'] ?? 0);
                $row->payable = round(array_sum(array_column($history, 'due')), 2);
                $row->paid_out = $isSeller ? (float) \App\Models\SellerPayout::live()->where('user_id', $row->seller_id)->sum('amount') : 0.0;
                $row->cash = $isSeller ? \App\Support\SellerLedger::cashInHand((int) $row->seller_id) : 0.0;
            }

            return [
                'more'              => max(0, $totalSellers - $sellersBreakdown->where('is_seller', true)->count()),
                'waiting'           => \App\Support\CashFigures::withSellers(),
                'total_sellers'     => $totalSellers,
                'total_bills'       => $totalBills,
                'total_sales'       => $totalSales,
                'total_paid'        => $totalPaid,
                'total_due'         => $totalDue,
                'today_sales'       => $todaySales,
                'this_month_sales'  => $thisMonthSales,
                'sellers_breakdown' => $sellersBreakdown,
            ];
        }, [
            'total_sellers'     => 0,
            'total_bills'       => 0,
            'total_sales'       => 0.0,
            'total_paid'        => 0.0,
            'total_due'         => 0.0,
            'today_sales'       => 0.0,
            'this_month_sales'  => 0.0,
            'sellers_breakdown' => collect(),
        ]);
        });
    }

    /** A real calendar day as typed (YYYY-MM-DD), or null. */
    public static function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && $m[1] >= 2000 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /**
     * The days asked for. One date alone is enough ("from" runs to today, "to" starts at the first record), two in the
     * wrong order are turned round, and something that is no date is ignored.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function range(mixed $from, mixed $to): array
    {
        [$from, $to] = [self::day($from), self::day($to)];
        if (! $from && ! $to) {
            return [null, null];
        }
        if (! $from) {
            $oldest = $this->safe(fn () => Order::min('created_at'), null);
            $from = min($to, $oldest ? substr((string) $oldest, 0, 10) : '2020-01-01');
        }
        $to ??= max($from, now()->toDateString());
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    /**
     * Resolve filter dates into Carbon instances.
     */
    private function resolveDateRange(?string $from, ?string $to, string $period): array
    {
        [$startDate, $endDate] = $this->range($from, $to);
        if ($startDate) {
            $filterLabel = ! self::day($from) ? Bn::date($endDate) . ' পর্যন্ত' : Bn::date($startDate) . ' থেকে ' . (self::day($to) ? Bn::date($endDate) : 'আজ');

            return [$startDate, $endDate, $filterLabel];
        }

        return match ($period) {
            'today' => [now()->startOfDay(), now()->endOfDay(), 'আজ'],
            'yesterday' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay(), 'গতকাল'],
            'week'  => [now()->subDays(6)->startOfDay(), now()->endOfDay(), 'শেষ ৭ দিন'],
            'month' => [now()->startOfMonth(), now()->endOfMonth(), 'এই মাস'],
            'year'  => [now()->startOfYear(), now()->endOfYear(), 'এই বছর'],
            default => [null, null, 'সব সময়'],
        };
    }

    /**
     * Get CEO Executive Employee & Departmental Division Statistics.
     * Covers: Digital Marketing, Content & Editorial, Technical & IT, Operations & Support.
     */
     public function getDepartmentalEmployeeStats(): array
     {
         return $this->swr('admin_dash_getDepartmentalEmployeeStats', 300, fn () => $this->getDepartmentalEmployeeStatsUncached());
     }

     protected function getDepartmentalEmployeeStatsUncached(): array
     {
         if (!\App\Support\SchemaCache::has('idea_employees')) {
             return [
                 'total_employees'     => 0,
                 'active_employees'    => 0,
                 'total_monthly_payroll'=> 0.0,
                 'departments'         => [],
                 'recent_employees'    => collect(),
             ];
         }
 
         return $this->safe(function () {
             $employees = \App\Models\IdeaEmployee::query()->whereNull('deleted_at')->get();
             $totalEmployees = $employees->count();
             $activeEmployees = $employees->where('status', 'active')->count();
             $monthlyPayroll = (float) $employees->where('status', 'active')->where(function($e) {
                 return in_array($e->employment_type, ['monthly', null], true);
             })->sum('basic_salary');
 
             // Department Buckets
             $deptBuckets = [
                 'digital_marketing' => [
                     'key'         => 'digital_marketing',
                     'title'       => 'Digital Marketing',
                     'title_bn'    => 'ডিজিটাল মার্কেটিং',
                     'short'       => 'Marketing',
                     'icon'        => 'fa-solid fa-bullhorn',
                     'color'       => '#2563eb',
                     'bg_light'    => '#eff6ff',
                     'border'      => '#bfdbfe',
                     'filter_slug' => 'Digital Marketing',
                     'count'       => 0,
                     'active'      => 0,
                     'payroll'     => 0.0,
                     'skills'      => ['SEO', 'Meta Ads', 'Content Marketing', 'Media Buying', 'Social Media'],
                 ],
                 'content_editorial' => [
                     'key'         => 'content_editorial',
                     'title'       => 'Content & Editorial',
                     'title_bn'    => 'কনটেন্ট ও সম্পাদকীয়',
                     'short'       => 'Editorial',
                     'icon'        => 'fa-solid fa-feather-pointed',
                     'color'       => '#ca8a04',
                     'bg_light'    => '#fefce8',
                     'border'      => '#fef08a',
                     'filter_slug' => 'Content & Editorial',
                     'count'       => 0,
                     'active'      => 0,
                     'payroll'     => 0.0,
                     'skills'      => ['Manuscript Review', 'Proofreading', 'Book Editing', 'Composing', 'Translation'],
                 ],
                 'technical_it' => [
                     'key'         => 'technical_it',
                     'title'       => 'Technical & IT',
                     'title_bn'    => 'টেকনিক্যাল ও আইটি',
                     'short'       => 'Technical',
                     'icon'        => 'fa-solid fa-laptop-code',
                     'color'       => '#16a34a',
                     'bg_light'    => '#f0fdf4',
                     'border'      => '#bbf7d0',
                     'filter_slug' => 'Technical & IT',
                     'count'       => 0,
                     'active'      => 0,
                     'payroll'     => 0.0,
                     'skills'      => ['Web & App Dev', 'Server Admin', 'Database', 'UI/UX', 'IT Maintenance'],
                 ],
                 'operations_support' => [
                     'key'         => 'operations_support',
                     'title'       => 'Operations & Support',
                     'title_bn'    => 'অপারেশন্স ও কাস্টমার সাপোর্ট',
                     'short'       => 'Operations',
                     'icon'        => 'fa-solid fa-headset',
                     'color'       => '#ea580c',
                     'bg_light'    => '#fff7ed',
                     'border'      => '#fed7aa',
                     'filter_slug' => 'Operations & Support',
                     'count'       => 0,
                     'active'      => 0,
                     'payroll'     => 0.0,
                     'skills'      => ['CRM Support', 'Order Dispatch', 'Logistics', 'Inventory', 'Office Support'],
                 ],
                 'press_artisans' => [
                     'key'         => 'press_artisans',
                     'title'       => 'Press & Production Artisans',
                     'title_bn'    => 'ছাপাখানা ও বাঁধাই কারিগর',
                     'short'       => 'Press',
                     'icon'        => 'fa-solid fa-book-bookmark',
                     'color'       => '#7e22ce',
                     'bg_light'    => '#f3e8ff',
                     'border'      => '#d8b4fe',
                     'filter_slug' => 'ছাপাখানা ও বাঁধাই',
                     'count'       => 0,
                     'active'      => 0,
                     'payroll'     => 0.0,
                     'skills'      => ['Book Binding', 'Forma Pasting', 'Offset Press', 'Paper Cutting', 'Lamination'],
                 ],
             ];
 
             foreach ($employees as $emp) {
                 $cat = $emp->getRoleCategory();
                 $targetBucket = match($cat) {
                     'digital_marketing'  => 'digital_marketing',
                     'content_editorial'  => 'content_editorial',
                     'technical_it'       => 'technical_it',
                     'operations_support' => 'operations_support',
                     'artisan'            => 'press_artisans',
                     default              => 'operations_support',
                 };
 
                 $deptBuckets[$targetBucket]['count']++;
                 if ($emp->status === 'active') {
                     $deptBuckets[$targetBucket]['active']++;
                     $deptBuckets[$targetBucket]['payroll'] += (float) $emp->basic_salary;
                 }
             }
 
            $chartLabels = [];
            $chartCounts = [];
            $chartPayrolls = [];
            $chartColors = [];

            // Calculate percentage share & prepare chart series
            foreach ($deptBuckets as $key => $data) {
                $deptBuckets[$key]['share_percent'] = $totalEmployees > 0 
                    ? round(($data['count'] / $totalEmployees) * 100, 1) 
                    : 0;

                $chartLabels[] = $data['short'];
                $chartCounts[] = $data['count'];
                $chartPayrolls[] = $data['payroll'];
                $chartColors[] = $data['color'];
            }

            $allEmployees = $employees
                ->sortByDesc('id')
                ->values()
                ->map(function ($emp) {
                    $cat = $emp->getRoleCategory();
                    $cfg = $emp->getRoleConfig();
                    $emp->bucket_key = match($cat) {
                        'digital_marketing'  => 'digital_marketing',
                        'content_editorial'  => 'content_editorial',
                        'technical_it'       => 'technical_it',
                        'operations_support' => 'operations_support',
                        'artisan'            => 'press_artisans',
                        default              => 'operations_support',
                    };
                    $emp->role_cfg = $cfg;
                    return $emp;
                });

            return [
                'total_employees'      => $totalEmployees,
                'active_employees'     => $activeEmployees,
                'total_monthly_payroll'=> $monthlyPayroll,
                'departments'          => $deptBuckets,
                'chart_data'           => [
                    'labels'   => $chartLabels,
                    'counts'   => $chartCounts,
                    'payrolls' => $chartPayrolls,
                    'colors'   => $chartColors,
                ],
                'all_employees'        => $allEmployees,
                'recent_employees'     => $allEmployees->take(8),
            ];
        }, [
            'total_employees'      => 0,
            'active_employees'     => 0,
            'total_monthly_payroll'=> 0.0,
            'departments'          => [],
            'chart_data'           => ['labels' => [], 'counts' => [], 'payrolls' => [], 'colors' => []],
            'all_employees'        => collect(),
            'recent_employees'     => collect(),
        ]);
     }

    /**
     * Get Dynamic Global Traffic, Live Online Counter & Device Intelligence.
     */
    public function getGlobalTrafficData(?int $precomputedTotal = null): array
    {
        return $this->swr('admin_dash_getGlobalTrafficData', 30, fn () => $this->getGlobalTrafficDataUncached($precomputedTotal));
    }

    /**
     * Visitors on the site right now: distinct IPs that loaded a public page in the last 5 minutes
     * (TrackVisitor records those; admin pages and background requests are not counted).
     * null when visits are not being recorded at all, so the dashboard can say so instead of guessing.
     */
    public function liveOnlineCount(): ?int
    {
        if (!\App\Support\SchemaCache::has('visitor_logs')) {
            return null;
        }

        return Cache::remember('admin_dash_live_online', 20, function () {
            return $this->safe(
                fn () => (int) \App\Models\VisitorLog::where('visited_at', '>=', now()->subMinutes(5))->distinct('ip_address')->count('ip_address'),
                null
            );
        });
    }

    protected function getGlobalTrafficDataUncached(?int $precomputedTotal = null): array
    {
        $hasLogs = \App\Support\SchemaCache::has('visitor_logs');
        $liveOnlineCount = $this->liveOnlineCount();

        $summaries = \App\Services\VisitorStats::ready();
        // Never COUNT(*) the whole log here: the headline already knows the total (from daily summaries).
        $totalVisitorsCount = (int) ($precomputedTotal ?? 0);

        // Real numbers only: with no recorded visits the lists are simply empty.
        $countryTraffic = $this->safe(function () use ($hasLogs, $summaries, $totalVisitorsCount) {
            if (!$hasLogs || !$summaries || $totalVisitorsCount === 0) {
                return [];
            }

            $total = max(1, $totalVisitorsCount);
            $records = collect(\App\Services\VisitorStats::topCountries(6))
                ->map(fn ($r) => (object) ['country' => $r['country'], 'country_code' => $r['code'], 'total' => $r['visitors']]);

            $flagEmojis = [
                'BD' => '🇧🇩', 'US' => '🇺🇸', 'GB' => '🇬🇧', 'SA' => '🇸🇦', 'AE' => '🇦🇪',
                'CA' => '🇨🇦', 'IN' => '🇮🇳', 'AU' => '🇦🇺', 'MY' => '🇲🇾', 'SG' => '🇸🇬', 'DE' => '🇩🇪', 'IT' => '🇮🇹'
            ];

            return $records->map(function ($row) use ($total, $flagEmojis) {
                $code = strtoupper((string) ($row->country_code ?: 'BD'));

                return [
                    'country'  => $row->country ?: $code,
                    'code'     => $code,
                    'flag'     => $flagEmojis[$code] ?? '',
                    'visitors' => (int) $row->total,
                    'share'    => round(($row->total / $total) * 100, 1) . '%',
                ];
            })->all();
        }, []);

        $deviceSplit = $this->safe(function () use ($hasLogs, $summaries, $totalVisitorsCount) {
            if (!$hasLogs || !$summaries || $totalVisitorsCount === 0) {
                return ['mobile' => 0, 'desktop' => 0, 'tablet' => 0];
            }
            $byDevice = \App\Services\VisitorStats::devices();
            $counted = max(1, (int) ($byDevice['mobile'] ?? 0) + (int) ($byDevice['desktop'] ?? 0) + (int) ($byDevice['tablet'] ?? 0));

            return [
                'mobile'  => (int) round(((int) ($byDevice['mobile'] ?? 0) / $counted) * 100),
                'desktop' => (int) round(((int) ($byDevice['desktop'] ?? 0) / $counted) * 100),
                'tablet'  => (int) round(((int) ($byDevice['tablet'] ?? 0) / $counted) * 100),
            ];
        }, ['mobile' => 0, 'desktop' => 0, 'tablet' => 0]);

        return [
            'live_online'    => $liveOnlineCount,
            'country_traffic'=> $countryTraffic,
            'device_split'   => $deviceSplit,
        ];
    }

    private static array $tableCache = [];

    private static array $tableCountsMemo = [];

    private function count(string $table): ?int
    {
        if (! $this->hasTable($table)) {
            return null;
        }

        if (empty(self::$tableCountsMemo)) {
            $parts = [];
            foreach (['books', 'ebooks', 'authors', 'publishers'] as $t) {
                if ($this->hasTable($t)) {
                    $hasDel = \App\Support\SchemaCache::hasColumn($t, 'deleted_at');
                    $where = $hasDel ? ' WHERE deleted_at IS NULL' : '';
                    $parts[] = "(SELECT COUNT(*) FROM `{$t}`{$where}) AS `{$t}_cnt`";
                }
            }
            if (!empty($parts)) {
                $row = $this->safe(fn () => DB::selectOne('SELECT ' . implode(', ', $parts)), null);
                if ($row) {
                    foreach (['books', 'ebooks', 'authors', 'publishers'] as $t) {
                        $prop = "{$t}_cnt";
                        if (isset($row->$prop)) {
                            self::$tableCountsMemo[$t] = (int) $row->$prop;
                        }
                    }
                }
            }
        }

        if (isset(self::$tableCountsMemo[$table])) {
            return self::$tableCountsMemo[$table];
        }

        return self::$tableCountsMemo[$table] = (int) $this->safe(fn () => DB::table($table)->whereNull('deleted_at')->count(), 0);
    }

    private function hasTable(string $table): bool
    {
        if (isset(self::$tableCache[$table])) {
            return self::$tableCache[$table];
        }

        return self::$tableCache[$table] = $this->safe(fn () => \App\Support\SchemaCache::has($table), false);
    }

    private function safe(callable $query, mixed $fallback = null): mixed
    {
        try {
            return $query();
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
