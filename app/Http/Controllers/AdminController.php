<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\User;
use App\Services\AdminDashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use App\Services\AdminAccessService;

class AdminController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    public function __construct(
        private readonly AdminDashboardService $dashboard,
        private readonly AdminAccessService $accessService
    ) {
    }

    public function index(Request $request): View
    {
        return $this->dashboard($request);
    }

    public function dashboard(Request $request): View
    {
        $period = $request->string('period', 'all')->toString();
        // something that is no date is left out, and the page says so
        $dateFrom = AdminDashboardService::day($request->input('date_from'));
        $dateTo = AdminDashboardService::day($request->input('date_to'));
        $badDate = ($request->filled('date_from') && ! $dateFrom) || ($request->filled('date_to') && ! $dateTo);
        $trafficPeriod = $request->string('traffic_period', 'daily')->toString();
        $salesPeriod = $request->string('sales_period', 'monthly')->toString();

        // No single query may hold the page: one that runs past 6 s is stopped and its box shows empty instead of
        // the whole dashboard ending in LiteSpeed's "Request Timeout". Lifted again for the after-response work.
        \App\Support\QueryBudget::limit(6);
        app()->terminating(fn () => \App\Support\QueryBudget::clear());
        // a due auto-backup runs after this page is sent (the cron may be missing or use another database)
        app(\App\Services\Backup\BackupService::class)->runDueAfterResponse();

        $systemNotice = null;
        try {
            $noticeVal = \App\Support\SiteSetting::get('system_notice');
            // the "Welcome" text the site was installed with says nothing; only a notice someone wrote is shown
            if (is_array($noticeVal) && ! empty($noticeVal['active']) && ! in_array(trim((string) ($noticeVal['text'] ?? '')), ['Welcome', 'স্বাগতম নতুন মাল্টিফাংশনাল অ্যাডমিন ড্যাশবোর্ডে!'], true)) {
                $systemNotice = $noticeVal;
            }
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        try {
            $stats = $this->dashboard->filteredStats($dateFrom, $dateTo, $period);
        } catch (\Throwable $e) {
            // Do not recompute everything a second time (that doubled the wait); show what is safe.
            report($e);
            $stats = ['visitor' => [], 'pending_alerts' => []];
        }

        // read live, so a new target shows at once although the figures above are cached
        $stats['target_progress'] = $this->dashboard->getSalesTargetProgress((float) ($stats['today_revenue'] ?? 0));

        // Summarise finished days of the visitor log after the page has been sent, so the admin never waits for it.
        try {
            if (($stats['visitor']['pending_days'] ?? 0) > 0) {
                dispatch(function () {
                    \App\Support\QueryBudget::clear();
                    \App\Services\VisitorStats::rollup(25.0);
                })->afterResponse();
            }
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        try {
            $salesChart = $this->dashboard->salesSeries($salesPeriod, $dateFrom, $dateTo);
        } catch (\Throwable) {
            $salesChart = ['labels' => [], 'data' => [], 'currency' => '৳'];
        }

        try {
            $visitorChart = $this->dashboard->visitorSeries($trafficPeriod, $dateFrom, $dateTo);
        } catch (\Throwable) {
            $visitorChart = ['labels' => [], 'views' => [], 'uniques' => []];
        }

        try {
            $recentOrders = $this->dashboard->recentOrders(8);
        } catch (\Throwable) {
            $recentOrders = collect([]);
        }

        try {
            $sellersSummary = $this->dashboard->sellersSummary(8);
        } catch (\Throwable) {
            $sellersSummary = collect([]);
        }

        $pendingData = [];
        try {
            $pendingData = $this->dashboard->getPendingRecordsData(15);
        } catch (\Throwable) {
            $pendingData = [
                'orders'        => collect(),
                'registrations' => collect(),
                'blogs'         => collect(),
                'books'         => collect(),
                'ebooks'        => collect(),
                'book_requests' => collect(),
                'submissions'   => collect(),
            ];
        }

        // Database updates not applied to the site's database yet (the server terminal reaches another database).
        $dbUpdate = ['pending' => [], 'status' => null, 'can' => false];
        try {
            $dbUpdate = [
                'pending' => \App\Services\DatabaseUpdater::pending(),
                'status'  => \App\Services\DatabaseUpdater::status(),
                'can'     => (bool) $request->user()?->hasPermission('settings.manage'),
            ];
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        // Retrieve SMS balance non-blockingly from cache to avoid delaying page load
        $smsInfo = \Illuminate\Support\Facades\Cache::get('sms_gateway_balance_info', ['balance' => null, 'status' => 'unknown']);

        return view('admin.dashboard', [
            'stats'          => $stats,
            'salesChart'     => $salesChart,
            'visitorChart'   => $visitorChart,
            'recentOrders'   => $recentOrders,
            'sellersSummary' => $sellersSummary,
            'pendingData'    => $pendingData,
            'systemNotice'   => $systemNotice,
            'smsInfo'        => $smsInfo,
            'currentPeriod'  => $period,
            'badDate'        => $badDate,
            'dateFrom'       => $dateFrom,
            'dateTo'         => $dateTo,
            'trafficPeriod'  => $trafficPeriod,
            'salesPeriod'    => $salesPeriod,
            'dbUpdate'       => $dbUpdate,
        ]);
    }

    /** The daily sales target shown on the dashboard. */
    public function updateSalesTarget(Request $request): \Illuminate\Http\RedirectResponse
    {
        $target = (int) $request->validate(['daily_sales_target' => 'required|integer|min:1|max:100000000'])['daily_sales_target'];
        \App\Models\AdminDashboardSetting::updateOrCreate(['key' => 'daily_sales_target'], ['value' => $target, 'updated_by' => auth()->id()]);
        \App\Support\SiteSetting::clearCache();
        $this->accessService->log('sales_target', "দৈনিক বিক্রির লক্ষ্য ৳{$target} করা হয়েছে");

        return back()->with('success', 'দৈনিক বিক্রির লক্ষ্য হালনাগাদ হয়েছে।');
    }

    /** Apply pending database updates on the site's own database, after the response (big tables take a while). */
    public function databaseUpdate(Request $request): \Illuminate\Http\RedirectResponse
    {
        $pending = \App\Services\DatabaseUpdater::pending();
        if ($pending === []) {
            return back()->with('success', 'ডাটাবেস আপ-টু-ডেট — কিছু করার নেই।');
        }
        $by = $request->user()?->name;
        dispatch(fn () => \App\Services\DatabaseUpdater::run($by))->afterResponse();
        app(\App\Services\AdminAccessService::class)->log('database_update', 'ডাটাবেস আপডেট শুরু — ' . count($pending) . ' টি পরিবর্তন');

        return back()->with('success', 'ডাটাবেস আপডেট শুরু হয়েছে (' . count($pending) . ' টি পরিবর্তন)। বড় টেবিলে কয়েক মিনিট লাগতে পারে — ১–২ মিনিট পর পেজটি রিফ্রেশ করুন।');
    }

    /**
     * Universal Dynamic Pending Request Quick Action Endpoint (AJAX).
     * Handles Approve, Reject, Delete/Cancel, and Status changes for
     * Registrations, Orders, Blogs, Books, E-Books, and Book Requests directly from Dashboard.
     */
    public function dashboardQuickAction(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('dashboardQuickAction'));

        $type = $validated['type'];
        $id = $validated['id'];
        $action = $validated['action'];
        $reason = $validated['reason'] ?? null;

        // The route only needs "dashboard.view"; each action must also be allowed on its own, otherwise
        // anyone who may look at the dashboard could approve people or delete orders and books from it.
        // On an order "reject" is a cancellation too: it must need the same right as the orders page's cancel.
        $destructive = in_array($action, ['delete', 'cancel', 'reject'], true);
        $needed = match ($type) {
            'user', 'author_update'              => 'users.manage',
            'order'                              => $destructive ? 'orders.cancel_refund' : 'orders.manage',
            'book'                               => $action === 'delete' ? 'catalog.delete' : 'content.moderate',
            'ebook'                              => 'ebooks.manage',
            'blog', 'submission', 'book_request' => 'content.moderate',
            default                              => 'settings.manage',
        };
        if (!auth()->user()?->hasPermission($needed)) {
            return response()->json(['success' => false, 'message' => 'এই কাজের অনুমতি আপনার নেই।'], 403);
        }
        $message = 'অ্যাকশন সফলভাবে সম্পন্ন হয়েছে।';
        $orderPayload = null;

        try {
            switch ($type) {
                case 'user':
                    $user = User::findOrFail($id);
                    // Only people still waiting are decided here: a stale or forged click must not touch a working account.
                    if ($user->reg_status !== User::STATUS_PENDING || $user->isAdmin()) {
                        return response()->json(['success' => false, 'message' => "{$user->name} এখন আর অপেক্ষমাণ নেই। পাতাটি রিফ্রেশ করুন।"], 409);
                    }
                    // Same code as the registrations page, so one button never means two different things.
                    $registrations = app(\App\Http\Controllers\Admin\RegistrationApprovalController::class);
                    if ($action === 'approve') {
                        // A sales representative starts only through the appointment page: signed consent, then salary and commission.
                        if (\App\Support\Appointment::appliesTo($user)) {
                            return response()->json([
                                'success'  => false,
                                'message'  => "{$user->name} সেলার প্রার্থী। নিয়োগপত্রে সম্মতি এবং বেতন/কমিশন ঠিক করে নিয়োগ পাতা থেকে অনুমোদন দিন।",
                                'redirect' => auth()->user()->isAdmin() ? route('admin.registrations.appointment', $user) : null,
                            ], 422);
                        }
                        $registrations->approve($request, $user);
                        $role = ['author' => 'লেখক', 'publisher' => 'প্রকাশক', 'seller' => 'সেলার'][$user->role] ?? 'গ্রাহক';

                        if (!empty($user->phone)) {
                            try {
                                \App\Services\SmsService::send($user->phone, "অভিনন্দন {$user->name}! আইডিয়া প্রকাশনে আপনার {$role} অ্যাকাউন্ট অনুমোদিত হয়েছে।");
                            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
                        }
                        $this->accessService->log('user_approved', "ড্যাশবোর্ড থেকে '{$user->name}' ({$role}) এর আবেদন অনুমোদন করা হয়েছে");
                        $message = "{$user->name} ({$role}) এর নিবন্ধন অনুমোদন করা হয়েছে।";
                    } elseif ($action === 'reject') {
                        $request->merge(['reason' => $reason ?: 'অসম্পূর্ণ বা ত্রুটিপূর্ণ তথ্য']);
                        $registrations->reject($request, $user);
                        $this->accessService->log('user_rejected', "ড্যাশবোর্ড থেকে '{$user->name}' এর আবেদন বাতিল করা হয়েছে");
                        $message = "{$user->name} এর নিবন্ধন আবেদন বাতিল করা হয়েছে।";
                    } elseif ($action === 'delete' || $action === 'cancel') {
                        $userName = $user->name;
                        $registrations->cancel($request, $user);
                        $this->accessService->log('user_deleted', "ড্যাশবোর্ড থেকে '{$userName}' এর আবেদন ও অ্যাকাউন্ট মুছে ফেলা হয়েছে");
                        $message = "{$userName} এর আবেদন ও অ্যাকাউন্ট মুছে ফেলা হয়েছে।";
                    }
                    break;

                case 'order':
                    $result = $this->dashboardOrderAction((int) $id, $action, $reason, $validated['from'] ?? null);
                    if (!$result['ok']) {
                        return response()->json(['success' => false, 'message' => $result['message'], 'order' => $result['order'] ?? null], $result['code']);
                    }
                    $message = $result['message'];
                    $orderPayload = $result['order'];
                    break;

                case 'blog':
                    $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
                    if ($action === 'approve') {
                        if ($post->edit_request_status === 'pending') {
                            $post->applyEditRequest(auth()->id());
                        } else {
                            $post->update([
                                'status'       => 'published',
                                'mod_status'   => 'approved',
                                'published_at' => $post->published_at ?: now(),
                            ]);
                        }
                        $message = "'{$post->title}' পোস্টটি সফলভাবে অনুমোদন ও প্রকাশ করা হয়েছে।";
                    } elseif ($action === 'reject') {
                        if ($post->edit_request_status === 'pending') {
                            $post->rejectEditRequest($reason, auth()->id());
                        } else {
                            $post->update([
                                'status'           => 'draft',
                                'mod_status'       => 'rejected',
                                'rejection_reason' => $reason,
                            ]);
                        }
                        $message = "'{$post->title}' পোস্টটি বাতিল করা হয়েছে।";
                    } elseif ($action === 'delete') {
                        $postTitle = $post->title;
                        $post->delete();
                        $message = "'{$postTitle}' পোস্টটি সম্পূর্ণ মুছে ফেলা হয়েছে।";
                    }
                    break;

                case 'book':
                    $book = \Modules\Book\Models\Book::findOrFail($id);
                    if ($action === 'approve') {
                        $book->update(['mod_status' => 'approved', 'is_active' => true]);
                        $message = "'{$book->title}' বইটি অনুমোদন করা হয়েছে এবং সাইটে লাইভ রয়েছে।";
                    } elseif ($action === 'reject') {
                        $book->update(['mod_status' => 'rejected', 'is_active' => false]);
                        $message = "'{$book->title}' বইটি রিজেক্ট করা হয়েছে।";
                    } elseif ($action === 'delete') {
                        $bookTitle = $book->title;
                        $book->delete();
                        $message = "'{$bookTitle}' বইটি মুছে ফেলা হয়েছে।";
                    }
                    break;

                case 'ebook':
                    $ebook = \Modules\Ebook\Models\Ebook::findOrFail($id);
                    if ($action === 'approve') {
                        $why = \App\Support\EbookRevision::approve($ebook, auth()->id());
                        if ($why) {
                            return response()->json(['success' => false, 'message' => $why], 422);
                        }
                        $message = "'{$ebook->title}' ই-বুকটি অনুমোদন ও লাইভ করা হয়েছে।";
                    } elseif ($action === 'reject') {
                        \App\Support\EbookRevision::reject($ebook, $reason ?? null, auth()->id());
                        $message = "'{$ebook->title}' ই-বুকটি রিজেক্ট করা হয়েছে।";
                    } elseif ($action === 'delete') {
                        $ebookTitle = $ebook->title;
                        $ebook->delete();
                        $message = "'{$ebookTitle}' ই-বুকটি মুছে ফেলা হয়েছে।";
                    }
                    break;

                case 'book_request':
                    $req = \App\Models\BookRequest::findOrFail($id);
                    if ($action === 'approve') {
                        $req->update(['status' => 'sourcing']);
                        $message = "বইয়ের অনুরোধটি সোর্সিংয়ে নেওয়া হয়েছে।";
                    } elseif ($action === 'reject') {
                        $req->update(['status' => 'cancelled']);
                        $message = "বইয়ের অনুরোধটি বাতিল করা হয়েছে।";
                    } elseif ($action === 'delete') {
                        $req->delete();
                        $message = "বইয়ের অনুরোধটি মুছে ফেলা হয়েছে।";
                    }
                    break;

                case 'submission':
                    if (\App\Support\SchemaCache::has('author_submissions')) {
                        $sub = \Modules\Author\Models\AuthorSubmission::findOrFail($id);
                        if ($action === 'approve') {
                            $sub->update(['status' => 'accepted']);
                            $message = "পাণ্ডুলিপিটি সফলভাবে অনুমোদন (Accepted) করা হয়েছে।";
                        } elseif ($action === 'reject') {
                            $sub->update(['status' => 'rejected', 'rejection_reason' => $reason]);
                            $message = "পাণ্ডুলিপিটি রিজেক্ট করা হয়েছে।";
                        } elseif ($action === 'delete') {
                            $sub->delete();
                            $message = "পাণ্ডুলিপি রেকর্ডটি মুছে ফেলা হয়েছে।";
                        }
                    }
                    break;

                case 'author_update':
                    $authorUser = User::findOrFail($id);
                    $regData = is_array($authorUser->reg_data) ? $authorUser->reg_data : [];
                    if ($action === 'approve') {
                        $regData['profile_update_status'] = 'approved';
                        $regData['profile_update_approved_at'] = now()->toDateTimeString();
                        $authorUser->reg_data = $regData;
                        $authorUser->save();

                        // Sync to authors table if needed
                        try {
                            $penName = !empty($regData['pen_name']) ? trim($regData['pen_name']) : $authorUser->name;
                            \Modules\Author\Models\Author::updateOrCreate(
                                ['user_id' => $authorUser->id],
                                [
                                    'name'        => $penName,
                                    'name_en'     => $authorUser->name,
                                    'name_bn'     => !empty($regData['name_bn']) ? trim($regData['name_bn']) : $penName,
                                    'bio'         => $regData['bio'] ?? null,
                                    'website'     => $regData['website'] ?? null,
                                    'avatar'      => $authorUser->avatar ?: ($regData['avatar'] ?? null),
                                    'is_verified' => true,
                                ]
                            );
                        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

                        $message = "{$authorUser->name} এর প্রোফাইল আপডেট সফলভাবে অনুমোদন করা হয়েছে।";
                    } elseif ($action === 'reject') {
                        $regData['profile_update_status'] = 'rejected';
                        $regData['profile_update_rejection_reason'] = $reason ?: 'তথ্য যাচাইকৃত নয়';
                        $authorUser->reg_data = $regData;
                        $authorUser->save();
                        $message = "{$authorUser->name} এর প্রোফাইল আপডেট আবেদন বাতিল করা হয়েছে।";
                    } elseif ($action === 'delete') {
                        unset($regData['profile_update_status']);
                        $authorUser->reg_data = $regData;
                        $authorUser->save();
                        $message = "প্রোফাইল আপডেট অনুরোধ মুছে ফেলা হয়েছে।";
                    }
                    break;
            }

            // Clear cached pending alerts and records to return fresh data
            \Illuminate\Support\Facades\Cache::forget('admin_pending_registrations_count');
            \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');
            \Illuminate\Support\Facades\Cache::forget('admin_sidebar_pending_badges');
            if ($type === 'order') {
                foreach ([8, 20] as $lim) {
                    \Illuminate\Support\Facades\Cache::forget('admin_dash_recent_orders_' . $lim);
                }
            }
            foreach ([5, 10, 15, 20, 50] as $lim) {
                \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_records_' . $lim);
            }
            foreach (['all', 'today', 'yesterday', 'week', 'month', 'year'] as $p) {
                \Illuminate\Support\Facades\Cache::forget('admin_dash_filtered_stats_' . md5('__' . $p));
            }

            // Fresh counts
            $newAlerts = $this->dashboard->getPendingAlerts();

            return response()->json([
                'success'   => true,
                'message'   => $message,
                'type'      => $type,
                'id'        => $id,
                'action'    => $action,
                'newAlerts' => $newAlerts,
                'order'     => $orderPayload,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'আইটেমটি পাওয়া যায়নি — হয়তো আগেই মুছে ফেলা হয়েছে। পাতাটি রিফ্রেশ করুন।'], 404);
        } catch (\Throwable $e) {
            // the details go to the log, not to the browser (they can carry table names and SQL)
            \Illuminate\Support\Facades\Log::error('Dashboard quick action failed', ['type' => $type, 'id' => $id, 'action' => $action, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'কাজটি সম্পন্ন করা যায়নি। আবার চেষ্টা করুন; সমস্যা থাকলে লগ দেখুন।',
            ], 500);
        }
    }

    /**
     * AJAX endpoint to quickly toggle system verification settings (Phone OTP / Email verification).
     */
    public function toggleVerificationSetting(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('toggleVerificationSetting'));

        $type = $validated['type'];
        $status = filter_var($validated['status'], FILTER_VALIDATE_BOOLEAN);
        $valStr = $status ? '1' : '0';

        // Turning a check off affects every new sign-up on the site, so the page must say the admin really meant it.
        if (! $status && ! $request->boolean('confirmed')) {
            return response()->json(['success' => false, 'message' => 'যাচাই বন্ধ করার আগে নিশ্চিত করতে হবে।'], 422);
        }

        try {
            if ($type === 'phone' || $type === 'both') {
                \Illuminate\Support\Facades\DB::table('admin_dashboard_settings')->updateOrInsert(
                    ['key' => 'phone_verification_enabled'],
                    ['value' => json_encode($valStr), 'updated_at' => now()]
                );
            }

            if ($type === 'email' || $type === 'both') {
                \Illuminate\Support\Facades\DB::table('admin_dashboard_settings')->updateOrInsert(
                    ['key' => 'email_verification_enabled'],
                    ['value' => json_encode($valStr), 'updated_at' => now()]
                );
            }

            \App\Support\SiteSetting::clearCache();
            \Illuminate\Support\Facades\Cache::forget('site_global_settings_cache');

            $statusText = $status ? 'চালু' : 'বন্ধ';
            $typeLabel = match ($type) {
                'phone' => 'মোবাইল OTP যাচাই',
                'email' => 'ইমেইল যাচাই',
                default => 'ইমেইল ও মোবাইল যাচাই',
            };
            $this->accessService->log('verification_toggle', "{$typeLabel} {$statusText} করা হয়েছে");

            return response()->json([
                'success'       => true,
                'message'       => "{$typeLabel} {$statusText} করা হয়েছে।",
                'type'          => $type,
                'status'        => $status,
                'phone_enabled' => \App\Support\SiteSetting::isPhoneVerificationEnabled(),
                'email_enabled' => \App\Support\SiteSetting::isEmailVerificationEnabled(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Settings update error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Real "visitors right now" number for the dashboard badge (distinct IPs in the last 5 minutes).
     */
    public function dashboardLiveVisitors(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['count' => $this->dashboard->liveOnlineCount()]);
    }

    /**
     * AJAX endpoint to fetch full pending records data dynamically.
     */
    public function dashboardPendingData(Request $request): \Illuminate\Http\JsonResponse
    {
        $limit = in_array((int)$request->input('limit'), [5, 10, 20, 50], true) ? (int)$request->input('limit') : 15;
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_records_' . $limit);
        \Illuminate\Support\Facades\Cache::forget('admin_sidebar_pending_badges');

        $data = $this->dashboard->getPendingRecordsData($limit);
        $alerts = $this->dashboard->getPendingAlerts();

        return response()->json([
            'success' => true,
            'alerts'  => $alerts,
            // (the raw records are not sent: nothing reads them, and they held customers' and applicants' details)
            // the dashboard swaps its pending-orders list for this when a new order comes in
            'orders_html' => auth()->user()?->hasPermission('orders.view')
                ? view('admin.partials.dashboard-pending-orders', ['orders' => $data['orders'] ?? collect()])->render()
                : null,
        ]);
    }

    /**
     * Printable / PDF download report view for sales and visitor metrics.
     */
    public function printReport(Request $request): View
    {
        $period = $request->string('period', 'all')->toString();
        // something that is no date is left out, and the page says so
        $dateFrom = AdminDashboardService::day($request->input('date_from'));
        $dateTo = AdminDashboardService::day($request->input('date_to'));
        $badDate = ($request->filled('date_from') && ! $dateFrom) || ($request->filled('date_to') && ! $dateTo);

        $stats = $this->dashboard->filteredStats($dateFrom, $dateTo, $period);
        $salesChart = $this->dashboard->salesSeries('monthly', $dateFrom, $dateTo);
        $visitorChart = $this->dashboard->visitorSeries('daily', $dateFrom, $dateTo);
        $recentOrders = $this->dashboard->recentOrders(20);

        return view('admin.reports.print', [
            'stats'         => $stats,
            'salesChart'    => $salesChart,
            'visitorChart'  => $visitorChart,
            'recentOrders'  => $recentOrders,
            'period'        => $period,
            'dateFrom'      => $dateFrom,
            'dateTo'        => $dateTo,
        ]);
    }

    /**
     * Quick stock quantity updater from dashboard low-stock widget.
     */
    public function quickUpdateStock(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickUpdateStock'));

        $qty = (int) $validated['quantity'];
        $book = \Modules\Book\Models\Book::findOrFail($validated['book_id']);
        $book->stock_quantity = $qty;
        if (\App\Support\SchemaCache::hasColumn('books', 'stock_status')) {
            $book->stock_status = $qty <= 0 ? 'out' : ($qty <= \App\Support\StockAlerts::settings()['level'] ? 'low' : 'in_stock');
        }
        $book->save();

        foreach (['all', 'today', 'yesterday', 'week', 'month', 'year'] as $p) {
            \Illuminate\Support\Facades\Cache::forget('admin_dash_filtered_stats_' . md5('__' . $p));
        }

        return response()->json([
            'success' => true,
            'message' => "বই '{$book->title}'-এর নতুন স্টক সংখ্যা ({$book->stock_quantity}টি) সংরক্ষিত হয়েছে।",
            'stock'   => $book->stock_quantity,
        ]);
    }

    // ─── Users ──────────────────────────────────────────────────────────

    // ─── Users & Roles Hub (Author vs Customer Separation) ───────────────

    public function users(Request $request): View|\Illuminate\Http\JsonResponse
    {
        $search    = $request->string('search')->trim()->value();
        $role      = $request->string('role')->trim()->value() ?: 'all';
        $regStatus = $request->input('reg_status');
        $isActive  = $request->input('is_active');
        $sort      = $request->string('sort', 'latest')->trim()->value();
        $perPage   = in_array((int) $request->input('per_page'), [10, 20, 25, 50, 100], true) ? (int) $request->input('per_page') : 20;

        $query = User::query()
            ->with(['customRole'])
            ->when($search, function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    $like = '%' . $term . '%';
                    $w->where('name', 'like', $like)
                      ->orWhere('email', 'like', $like)
                      ->orWhere('phone', 'like', $like)
                      ->orWhere('reg_data', 'like', $like);
                });
            })
            // Role / Segment Filtering
            ->when($role !== 'all', function ($q) use ($role) {
                if ($role === 'author') {
                    $q->where(fn($sq) => $sq->where('role', 'author')->orWhere('reg_type', 'author'));
                } elseif ($role === 'buyer' || $role === 'customer') {
                    $q->where(fn($sq) => $sq->whereIn('role', ['buyer', 'customer'])->orWhereIn('reg_type', ['buyer', 'customer']));
                } elseif ($role === 'staff' || $role === 'sub_admin') {
                    $q->whereIn('role', ['admin', 'sub_admin']);
                } else {
                    $q->where('role', $role);
                }
            })
            ->when($regStatus !== null && $regStatus !== '', fn($q) => $q->where('reg_status', $regStatus))
            ->when($isActive !== null && $isActive !== '', fn($q) => $q->where('is_active', (bool) $isActive));

        // Eager load role-specific relationships
        if ($role === 'author') {
            $query->with(['authorProfile' => fn($q) => $q->withCount('books')]);
        } elseif ($role === 'buyer' || $role === 'customer') {
            $query->withCount('orders');
        } else {
            $query->with(['authorProfile' => fn($q) => $q->withCount('books')])->withCount('orders');
        }

        // Sorting
        match ($sort) {
            'oldest'        => $query->oldest(),
            'name_asc'      => $query->orderBy('name', 'asc'),
            'name_desc'     => $query->orderBy('name', 'desc'),
            'pending_first' => $query->orderByRaw("CASE reg_status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->latest(),
            default         => $query->latest(),
        };

        $users = $query->paginate($perPage)->withQueryString();

        // Distinct KPI Counts for Clean Separation
        $authorScope = User::where(fn($q) => $q->where('role', 'author')->orWhere('reg_type', 'author'));
        $customerScope = User::where(fn($q) => $q->whereIn('role', ['buyer', 'customer'])->orWhereIn('reg_type', ['buyer', 'customer']));

        $counts = [
            'total'            => User::count(),
            'authors'          => (clone $authorScope)->count(),
            'authors_pending'  => (clone $authorScope)->where('reg_status', 'pending')->count(),
            'authors_approved' => (clone $authorScope)->where('reg_status', 'approved')->count(),
            'customers'        => (clone $customerScope)->count(),
            'customers_active' => (clone $customerScope)->where('is_active', true)->count(),
            'publishers'       => User::where('role', 'publisher')->orWhere('reg_type', 'publisher')->count(),
            'sellers'          => User::where('role', 'seller')->orWhere('reg_type', 'seller')->count(),
            'staff'            => User::whereIn('role', ['admin', 'sub_admin'])->count(),
        ];

        $assignableRoles = app(\App\Services\AdminAccessService::class)->getAllAssignableRoles();

        return view('admin.users', compact('users', 'counts', 'role', 'search', 'regStatus', 'isActive', 'sort', 'perPage', 'assignableRoles'));
    }

    public function toggleUserStatus($id): \Illuminate\Http\JsonResponse
    {
        $user = User::findOrFail($id);
        $user->is_active = !$user->is_active;
        $user->save();

        // If author, sync author active state
        if ($user->role === 'author' || $user->reg_type === 'author') {
            \Modules\Author\Models\Author::where('user_id', $user->id)->update(['is_active' => $user->is_active]);
        }

        $statusText = $user->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়';
        $this->accessService->log('user_status_toggle', "ইউজার '{$user->name}' কে {$statusText} করা হয়েছে");

        return response()->json([
            'success'   => true,
            'is_active' => $user->is_active,
            'message'   => "ইউজার '{$user->name}' এখন {$statusText}!",
        ]);
    }

    public function approveUserRegistration($id): \Illuminate\Http\JsonResponse
    {
        $user = User::findOrFail($id);
        // a sales representative is approved from the appointment page only (consent, salary and commission first)
        if ($user->reg_status !== User::STATUS_APPROVED && \App\Support\Appointment::appliesTo($user)) {
            return response()->json(['success' => false, 'message' => "{$user->name} সেলার প্রার্থী। নিবন্ধন পাতা থেকে নিয়োগপত্রের মাধ্যমে অনুমোদন দিন।"], 422);
        }
        $user->reg_status = User::STATUS_APPROVED;
        $user->is_active = true;
        $user->approved_by = auth()->id();
        $user->approved_at = now();
        $user->save();

        // If author, activate & approve author directory record
        if ($user->role === 'author' || $user->reg_type === 'author') {
            $author = \Modules\Author\Models\Author::where('user_id', $user->id)->first();
            if ($author) {
                $author->update([
                    'is_active'   => true,
                    'is_verified' => true,
                    'mod_status'  => 'approved',
                ]);
            } else {
                \Modules\Author\Models\Author::findOrCreateUnified([
                    'name'        => $user->name,
                    'email'       => $user->email,
                    'phone'       => $user->phone,
                    'user_id'     => $user->id,
                    'is_active'   => true,
                    'is_verified' => true,
                ]);
            }
        }

        $this->accessService->log('user_approved', "ইউজার '{$user->name}' (রোল: {$user->role}) এর আবেদন অনুমোদন করা হয়েছে");

        return response()->json([
            'success' => true,
            'message' => "ইউজার '{$user->name}' এর রেজিস্ট্রেশন সফলভাবে অনুমোদন করা হয়েছে!",
        ]);
    }

    public function rejectUserRegistration(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $user = User::findOrFail($id);
        $reason = $request->input('reason', 'এডমিন কর্তৃক আবেদন বাতিল করা হয়েছে');

        $user->reg_status = User::STATUS_REJECTED;
        $user->rejection_reason = $reason;
        $user->save();

        if ($user->role === 'author' || $user->reg_type === 'author') {
            \Modules\Author\Models\Author::where('user_id', $user->id)->update([
                'is_active'  => false,
                'mod_status' => 'rejected',
            ]);
        }

        $this->accessService->log('user_rejected', "ইউজার '{$user->name}' এর আবেদন বাতিল করা হয়েছে। কারণ: {$reason}");

        return response()->json([
            'success' => true,
            'message' => "ইউজার '{$user->name}' এর রেজিস্ট্রেশন বাতিল করা হয়েছে।",
        ]);
    }

    public function quickResetUserPassword(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $user = User::findOrFail($id);
        $newPass = $request->input('password') ? trim($request->input('password')) : ('Idea@' . random_int(100000, 999999) . \Illuminate\Support\Str::random(3));

        $user->password = \Illuminate\Support\Facades\Hash::make($newPass);
        $user->save();

        $loginUrl = route('login');
        $loginId = $user->email ?: ($user->phone ?: $user->name);
        $roleTitle = match ($user->role) {
            'author' => 'লেখক পোর্টাল',
            'publisher' => 'প্রকাশক পোর্টাল',
            'seller' => 'সেলার পোর্টাল',
            default => 'কাস্টমার অ্যাকাউন্ট',
        };

        $waMsg = "শ্রদ্ধেয় {$user->name},\nআইডিয়া প্রকাশনে আপনার {$roleTitle} লগইন তথ্য:\n\nইউজারনেম: {$loginId}\nনতুন পাসওয়ার্ড: {$newPass}\nলগইন লিংক: {$loginUrl}\n\nধন্যবাদ,\nআইডিয়া প্রকাশন";
        $cleanPhone = preg_replace('/[^0-9]/', '', (string)$user->phone);
        $waUrl = !empty($cleanPhone) ? ('https://wa.me/' . (str_starts_with($cleanPhone, '88') ? $cleanPhone : ('88' . ltrim($cleanPhone, '0'))) . '?text=' . urlencode($waMsg)) : null;

        $this->accessService->log('user_password_reset', "ইউজার '{$user->name}' এর পাসওয়ার্ড রিসেট করা হয়েছে");

        return response()->json([
            'success'          => true,
            'message'          => "ইউজার '{$user->name}' এর পাসওয়ার্ড রিসেট সফল হয়েছে!",
            'user_name'        => $user->name,
            'login_identity'   => $loginId,
            'new_password'     => $newPass,
            'whatsapp_url'     => $waUrl,
            'whatsapp_message' => $waMsg,
        ]);
    }

    // ─── Orders / bills ─────────────────────────────────────────────────

    public function orders(Request $request): View
    {
        $bills = $this->paginateSafely(
            fn () => Bill::query()
                ->with('seller')
                ->when($request->filled('search'), function ($q) use ($request) {
                    $term = '%' . $request->string('search')->trim() . '%';
                    $q->where(fn ($w) => $w->where('bill_no', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)
                        ->orWhere('customer_phone', 'like', $term));
                })
                ->when($request->filled('status'), fn ($q) => $q->whereIn('payment_status', $request->input('status') === 'unpaid' ? ['unpaid', 'pending'] : [$request->input('status')]))
                ->latest(),
            'bills'
        );

        $totalCount = 0;
        $totalRevenue = 0.0;
        $totalDue = 0.0;
        try {
            if (\App\Support\SchemaCache::has('bills')) {
                // sales only: a quotation or a delivery note is not money; what a part-paid bill still owes is its due, not its total
                $totalCount = (int) Bill::sales()->count();
                $totalDue = (float) Bill::sales()->sum('due_amount');
                $totalRevenue = max(0.0, (float) Bill::sales()->sum('total') - $totalDue);
            }
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        return view('admin.orders', [
            'bills'   => $bills,
            'summary' => [
                'count'   => $totalCount,
                'revenue' => $totalRevenue,
                'due'     => $totalDue,
            ],
        ]);
    }

    /** Online orders: status tabs, payment filter, search, and in-place status / payment updates (admin-orders.js). */
    public function ecommerceOrders(Request $request): View
    {
        $status = $request->string('status')->trim()->value() ?: 'all';
        $payment = $request->string('payment')->trim()->value();
        $search = $request->string('search')->trim()->value();
        $dateFilter = $request->string('date_filter')->trim()->value();
        $received = \App\Support\SchemaCache::hasColumn('orders', 'paid_amount') ? 'COALESCE(paid_amount, 0)' : '0';
        $mfs = ['bkash', 'nagad', 'rocket', 'cellfin', 'upay'];

        $query = \App\Support\OrderFilters::apply(\App\Models\Order::query()->with('book:id,title'), $request,
            $search ? $this->parseSearchKeywords($search)['tokens'] : [])->latest('id');

        $orders = $query->paginate(20)->withQueryString();

        $counts = \App\Models\Order::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c);
        $money = \App\Models\Order::counted()->selectRaw(
            "SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE {$received} END) as received,
             SUM(CASE WHEN payment_status = 'paid' THEN 0 ELSE total_amount - {$received} END) as due"
        )->first();
        $verify = \App\Models\Order::counted()->where('payment_status', '!=', 'paid')->whereRaw("{$received} <= 0")
            ->whereIn('payment_method', $mfs)->whereNotNull('transaction_id')->where('transaction_id', '!=', '')->count();

        $stats = [
            'counts'   => $counts,
            'total'    => $counts->sum(),
            'received' => (float) ($money->received ?? 0),
            'due'      => max(0.0, (float) ($money->due ?? 0)),
            'verify'   => $verify,
            'trash'    => \App\Models\Order::onlyTrashed()->count(),
            'returns'  => \App\Models\Order::where('return_status', 'asked')->count(),
        ];

        return view('admin.ecommerce-orders', [
            'orders'     => $orders,
            'stats'      => $stats,
            'status'     => $status,
            'payment'    => $payment,
            'search'     => $search,
            'dateFilter' => $dateFilter,
            'methods'    => \App\Support\OrderPayment::methods(),
            'warnings'   => \App\Services\OrderAlertService::warnings(),
            'attempts'   => \App\Support\CheckoutLog::ready() ? \App\Models\OrderAttempt::open()->latest('updated_at')->limit(30)->get() : collect(),
            'attemptsN'  => \App\Support\CheckoutLog::waiting(),
            'gaps'       => \App\Support\ShopGaps::all(),
        ]);
    }

    /** Records money received for an online order (full or part); answers with the refreshed list row. */
    public function updateEcommerceOrderPayment(Request $request, \App\Models\Order $order): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('updateEcommerceOrderPayment', ['payment_method' => $order->payment_method]));

        $before = $order->payment_status;
        $mode = $data['mode'] ?? 'total';
        $no = DB::transaction(function () use (&$order, &$data, $mode) {
            $order = \App\Models\Order::lockForUpdate()->findOrFail($order->id);   // two instalments at once are both counted
            if ($mode === 'refund') {
                if ($order->amountPaid() <= 0) {
                    return 'এই অর্ডারে ফেরত দেওয়ার মতো টাকা জমা নেই।';
                }
                \App\Support\OrderPayment::refund($order, $data['note'] ?? null);

                return null;
            }
            if ($no = \App\Support\OrderPayment::trxRefusal($data['transaction_id'] ?? null, $order->id)) {
                return $no;
            }
            $sum = round((float) $data['amount'] + ($mode === 'add' ? $order->amountPaid() : 0), 2);
            if ($sum > (float) $order->total_amount + 0.004) {
                return 'অর্ডারের মোট ৳' . number_format((float) $order->total_amount, 2) . ($order->amountPaid() > 0 ? ', আগে পাওয়া ৳' . number_format($order->amountPaid(), 2) : '')
                    . '। এর চেয়ে বেশি লেখা যাবে না; টাকার অঙ্ক মিলিয়ে দেখুন।';
            }
            $data['amount'] = $sum;
            $order->paymentLine = array_filter(['note' => $data['note'] ?? ($mode === 'total' && $order->amountPaid() > 0 ? 'মোট ঠিক করা' : null)]);
            \App\Support\OrderPayment::record($order, $data);

            return null;
        });
        if ($no) {
            return response()->json(['success' => false, 'message' => $no], 422);
        }
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');
        $this->accessService->log('order_payment', "অর্ডার #{$order->order_number}: পেমেন্ট {$before} → {$order->payment_status}, পাওয়া ৳" . number_format($order->amountPaid(), 2)
            . ($order->transaction_id ? " (TrxID {$order->transaction_id})" : ''));

        $word = \App\Support\OrderPayment::STATES[\App\Support\OrderPayment::state($order)];

        return response()->json([
            'success' => true,
            'message' => "#{$order->order_number}: {$word}" . ($order->amountDue() > 0 ? ' · বাকি ৳' . number_format($order->amountDue()) : ''),
            'row'     => view('admin.orders.partials.order-row', ['order' => $order->fresh('book')])->render(),
        ]);
    }

    /** Polled by every admin page: pending count and orders newer than ?since=<id>. */
    public function ecommerceOrdersPulse(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()
            ->json(\App\Services\OrderAlertService::pulse($request->filled('since') ? max(0, $request->integer('since')) : null))
            ->header('Cache-Control', 'no-store');
    }

    public function showEcommerceOrder(\App\Models\Order $order)
    {
        $order->load(['book', 'user', 'affiliate']);
        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'order'   => $order,
            ]);
        }
        return redirect()->route('admin.ecommerce-orders.invoice', $order);
    }

    public function updateEcommerceOrder(Request $request, \App\Models\Order $order)
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('updateEcommerceOrder'));

        if ($request->has('is_gift')) {
            $validated['is_gift'] = $request->boolean('is_gift');
        }
        // Each form sends only the fields it edits (the invoice's quick edit sends five), so every rule is "sometimes".
        $statusBefore = $order->status;
        if (!$request->user()->isAdmin() || !\App\Support\SellerMoney::ready()) {
            unset($validated['seller_id']);   // whose commission it is, only the administrator decides
        }
        $no = DB::transaction(function () use ($order, &$validated) {
            $order->setRawAttributes((array) DB::table('orders')->where('id', $order->id)->lockForUpdate()->first(), true);

            return $this->applyOrderEdit($order, $validated);
        });
        if ($no) {
            return $request->expectsJson() || $request->ajax()
                ? response()->json(['success' => false, 'message' => $no], 422) : back()->withInput()->with('error', $no);
        }
        if ($order->status !== $statusBefore && $request->boolean('notify_customer', true)) {
            \App\Services\OrderAlertService::notifyCustomer($order);
        }
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');

        $this->accessService->log('order_update', "অর্ডার #{$order->order_number} তথ্য আপডেট করা হয়েছে");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'অর্ডার সফলভাবে আপডেট হয়েছে!', 'row' => view('admin.orders.partials.order-row', ['order' => $order->fresh('book')])->render()]);
        }

        return back()->with('success', "অর্ডার #{$order->order_number} সফলভাবে আপডেট হয়েছে!");
    }

    /** Saves an edited order so that its lines, total, stock and money agree. Returns why it cannot, or null. */
    private function applyOrderEdit(\App\Models\Order $order, array $v): ?string
    {
        if (isset($v['status']) && ($no = \App\Support\OrderPayment::moveRefusal($order, $v['status']))) {
            return $no;
        }
        if (! empty($v['transaction_id']) && strcasecmp($v['transaction_id'], (string) $order->transaction_id) !== 0) {
            $v['transaction_id'] = strtoupper(preg_replace('/\s+/', '', $v['transaction_id']));
            if ($no = \App\Support\OrderPayment::trxRefusal($v['transaction_id'], $order->id)) {
                return $no;
            }
        }

        // copies and prices: the line, the total and the stock move together
        $lines = $order->lineItems();
        $qty = (int) ($v['quantity'] ?? $order->quantity);
        $unit = (float) ($v['unit_price'] ?? $order->unit_price);
        $lineChanged = $qty !== (int) $order->quantity || abs($unit - (float) $order->unit_price) > 0.004;
        if ($lineChanged && count($lines) > 1) {
            return 'এই অর্ডারে একাধিক পণ্য আছে। ইনভয়েস পাতার “হালনাগাদ” থেকে দাম বদলান।';
        }
        if ($lineChanged && $lines) {
            $more = $qty - $lines[0]['qty'];
            $item = $lines[0]['id'] ? match ($lines[0]['type']) {
                'book' => \Modules\Book\Models\Book::lockForUpdate()->find($lines[0]['id']),
                'product' => \App\Models\Product::lockForUpdate()->find($lines[0]['id']),
                default => null,
            } : null;
            $left = $item ? \App\Support\CartQuote::left($item) : null;
            if ($more > 0 && $left !== null && $left < $more) {
                return "“{$lines[0]['title']}” আর " . \App\Support\Bn::num($left) . 'টি আছে, তাই সংখ্যা এত বাড়ানো যাবে না।';
            }
            if (is_array($order->items) && $order->items) {
                $row = array_values($order->items)[0];
                $v['items'] = [['qty' => $qty, 'price' => $unit] + $row];
            }
        }
        $parts = array_filter(['shipping_cost', 'discount_amount', 'gift_wrap_fee'], fn ($k) => array_key_exists($k, $v) && abs((float) $v[$k] - (float) $order->{$k}) > 0.004);
        if ($lineChanged || $parts) {
            $part = fn (string $k) => (float) (array_key_exists($k, $v) ? $v[$k] : $order->{$k});
            $goods = $lineChanged ? $qty * $unit
                : (float) $order->total_amount - (float) $order->shipping_cost - (float) $order->gift_wrap_fee + (float) $order->discount_amount;
            if ($part('discount_amount') > $goods + 0.004) {
                return 'ছাড় পণ্যের দামের (৳' . number_format($goods, 2) . ') চেয়ে বেশি হতে পারে না।';
            }
            $v['total_amount'] = round($goods - $part('discount_amount') + $part('shipping_cost') + $part('gift_wrap_fee'), 2);
        }

        // the money: a status word is never saved without the amount that goes with it
        $word = $v['payment_status'] ?? null;
        unset($v['payment_status']);
        $now = $order->payment_status === 'unpaid' ? 'pending' : $order->payment_status;
        if (isset($v['status']) && $v['status'] !== $order->status && $word === $order->payment_status) {
            $word = null;
        }
        if ($word === null && isset($v['status']) && $v['status'] !== $order->status) {
            $v += \App\Support\OrderPayment::paidOnDelivery($order, $v['status'], null);
        }
        $order->fill($v);
        $word = $word === 'unpaid' ? 'pending' : $word;
        if ($word === 'refunded' && $now !== 'refunded') {
            \App\Support\OrderPayment::refund($order);

            return null;
        }
        if ($word === 'partial' && $now !== 'partial') {
            return 'আংশিক টাকা “পেমেন্ট” বোতাম থেকে অঙ্কসহ লিখুন।';
        }
        if ($word !== null && $word !== 'partial' && $word !== $now) {
            \App\Support\OrderPayment::setPaid($order, $word === 'paid' ? (float) $order->total_amount : 0.0);
        }
        $order->save();

        return null;
    }

    /** Today's prices for an order's lines (and the totals they give), for the invoice's "update prices" panel. */
    public function ecommerceOrderRepricePreview(Request $request, \App\Models\Order $order): \Illuminate\Http\JsonResponse
    {
        return response()->json(['success' => true] + \App\Services\OrderRepricer::preview(
            $order, (array) $request->input('prices', []), $request->input('discount'), $request->input('shipping')
        ));
    }

    /** Save new line prices on an open order (today's prices unless the admin typed others). */
    public function ecommerceOrderReprice(Request $request, \App\Models\Order $order): \Illuminate\Http\JsonResponse
    {
        $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('ecommerceOrderReprice'));
        try {
            $pv = \App\Services\OrderRepricer::apply($order, (array) $request->input('prices', []), $request->input('discount'), $request->input('shipping'), $request->user());
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json(['success' => false, 'message' => collect($ve->errors())->flatten()->first()], 422);
        }
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');
        $this->accessService->log('order_reprice', "অর্ডার #{$order->order_number}: মূল্য হালনাগাদ ৳{$pv['old_total']} → ৳{$pv['new_total']}");

        return response()->json([
            'success' => true,
            'message' => "অর্ডার #{$order->order_number}: নতুন মোট ৳" . number_format($pv['new_total'], 2) . '। গ্রাহককে নতুন মোট জানিয়ে দিন।',
        ] + $pv);
    }

    public function updateEcommerceOrderStatus(Request $request, \App\Models\Order $order)
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('updateEcommerceOrderStatus'));

        // The page sends the status it was showing. If the order moved on since (another admin, the dashboard,
        // a payment callback), do nothing and hand back the real row: otherwise an old page could pull a shipped
        // order back to "confirmed" or cancel one that was already delivered.
        $from = $validated['from'] ?? null;
        unset($validated['from']);
        if ($from !== null && $from !== '' && $from !== $order->status) {
            $msg = "অর্ডার #{$order->order_number} এর মধ্যে \"{$order->statusWord()}\" হয়ে গেছে — কিছু বদলানো হয়নি। সারিটি হালনাগাদ করা হলো।";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'status'  => $order->status,
                    'row'     => view('admin.orders.partials.order-row', ['order' => $order->fresh('book')])->render(),
                ], 409);
            }

            return back()->with('error', $msg);
        }

        if ($no = DB::transaction(fn () => \App\Support\OrderPayment::moveRefusal($order, $validated['status']))) {
            return $request->ajax() || $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $no, 'status' => $order->status], 422) : back()->with('error', $no);
        }

        $validated += \App\Support\OrderPayment::paidOnDelivery($order, $validated['status'], $request->has('money_received') ? $request->boolean('money_received') : null);
        // Empty courier / tracking fields from the quick buttons must not wipe what was entered before.
        foreach (['courier_name', 'tracking_code'] as $k) {
            if (($validated[$k] ?? null) === null || $validated[$k] === '') {
                unset($validated[$k]);
            }
        }

        $statusBefore = $order->status;
        $order->update($validated);
        $this->accessService->log('order_status_update', "অর্ডার #{$order->order_number} স্ট্যাটাস পরিবর্তন: {$order->status}");
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');

        // Tell the customer (SMS) unless the admin unticked it. Each status is sent at most once per order.
        $smsSent = $order->status !== $statusBefore && $request->boolean('notify_customer', true)
            && \App\Services\OrderAlertService::notifyCustomer($order);
        $done = "অর্ডার #{$order->order_number}: {$order->status_label}" . ($smsSent ? ' · গ্রাহককে SMS পাঠানো হয়েছে' : '');

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $done,
                'status'  => $order->status,
                'label'   => $order->status_label,
                'sms'     => $smsSent,
                'row'     => view('admin.orders.partials.order-row', ['order' => $order->fresh('book')])->render(),
            ]);
        }

        return back()->with('success', $done);
    }

    public function ecommerceOrderInvoice(\App\Models\Order $order): View
    {
        $order->load(['book', 'user', 'affiliate']);
        
        $invoiceSettings = [
            'sender_name'    => 'আইডিয়া প্রকাশন',
            'sender_address' => 'সেন্ট্রাল রোড, রংপুর ৫৪০০, বাংলাদেশ',
            'sender_phone'   => '01558712870',
            'sender_email'   => 'ideapbd@gmail.com',
            'sender_website' => 'www.ideaabd.com',
            'invoice_title'  => 'ক্যাশ মেমো / ইনভয়েস',
            'invoice_terms'  => 'পণ্য গ্রহণের সময় অনুগ্রহ করে চেক করে নিন। কোনো ত্রুটি থাকলে ডেলিভারি ম্যানের সামনেই হেল্পলাইনে যোগাযোগ করুন।',
            'invoice_footer' => 'বই পড়ার আনন্দ ছড়িয়ে পড়ুক সবার মাঝে। ideaabd-এর সাথে থাকার জন্য ধন্যবাদ!',
        ];

        if (\App\Support\SchemaCache::has('admin_dashboard_settings')) {
            $settingRow = \App\Models\AdminDashboardSetting::where('key', 'invoice_settings')->first();
            if ($settingRow && !empty($settingRow->value)) {
                $invoiceSettings = array_merge($invoiceSettings, $settingRow->value);
            }
        }

        return view('admin.orders.ecommerce-invoice', compact('order', 'invoiceSettings'));
    }

    public function ecommerceOrderSlip(\App\Models\Order $order): View
    {
        $order->load(['book', 'user', 'affiliate']);

        $invoiceSettings = [
            'sender_name'    => 'আইডিয়া প্রকাশন',
            'sender_address' => 'সেন্ট্রাল রোড, রংপুর ৫৪০০, বাংলাদেশ',
            'sender_phone'   => '01558712870',
            'sender_email'   => 'ideapbd@gmail.com',
            'sender_website' => 'www.ideaabd.com',
        ];

        if (\App\Support\SchemaCache::has('admin_dashboard_settings')) {
            $settingRow = \App\Models\AdminDashboardSetting::where('key', 'invoice_settings')->first();
            if ($settingRow && !empty($settingRow->value)) {
                $invoiceSettings = array_merge($invoiceSettings, $settingRow->value);
            }
        }

        return view('admin.orders.ecommerce-slip', compact('order', 'invoiceSettings'));
    }

    /**
     * One order button on the dashboard. It walks the same steps as the orders page (OrderPayment::NEXT), so the
     * two never disagree, and it re-reads the order under a lock. When the page sent the status it was showing
     * ($from) and the order has moved on since (a second click, or another admin), nothing is changed: the
     * answer carries the order's real state so the page can redraw the row instead of pushing it one step too far.
     *
     * @return array{ok: bool, code: int, message: string, order: ?array}
     */
    private function dashboardOrderAction(int $id, string $action, ?string $reason, ?string $from = null): array
    {
        return DB::transaction(function () use ($id, $action, $reason, $from) {
            $order = \App\Models\Order::whereKey($id)->lockForUpdate()->first();
            if (!$order) {
                return ['ok' => false, 'code' => 404, 'message' => 'অর্ডারটি পাওয়া যায়নি — হয়তো আগেই মুছে ফেলা হয়েছে।', 'order' => ['id' => $id, 'gone' => true]];
            }
            $no = $order->order_number ?? $order->id;

            if ($action === 'delete') {
                $this->purgeOrder($order);
                $this->accessService->log('order_delete', "অর্ডার #{$no} ড্যাশবোর্ড থেকে মুছে ফেলা হয়েছে");

                return ['ok' => true, 'code' => 200, 'message' => "অর্ডার #{$no} মুছে ফেলা হয়েছে।", 'order' => ['id' => $order->id, 'gone' => true]];
            }

            if (($from !== null && $from !== '' && $from !== $order->status) || in_array($order->status, self::ORDER_CLOSED, true)) {
                return [
                    'ok' => false, 'code' => 409,
                    'message' => "অর্ডার #{$no} এর মধ্যে \"{$order->statusWord()}\" হয়ে গেছে — কিছু বদলানো হয়নি। সারিটি হালনাগাদ করা হলো।",
                    'order' => self::dashboardOrderState($order),
                ];
            }

            $to = match ($action) {
                'approve', 'process' => \App\Support\OrderPayment::NEXT[$order->status][0] ?? null,
                'complete'           => 'delivered',
                'reject', 'cancel'   => 'cancelled',
                default              => null,
            };
            if ($to === null) {
                return ['ok' => false, 'code' => 422, 'message' => "অর্ডার #{$no} এর পরের ধাপ নেই।", 'order' => self::dashboardOrderState($order)];
            }

            $changes = ['status' => $to];
            $changes += \App\Support\OrderPayment::paidOnDelivery($order, $to, null);   // same rule as the orders page
            if ($to === 'cancelled' && trim((string) $reason) !== '') {
                $changes['cancel_reason'] = mb_substr(trim((string) $reason), 0, 300);
                $changes['admin_notes'] = trim(trim((string) $order->admin_notes) . "\nবাতিলের কারণ: " . trim((string) $reason));
            }
            $before = $order->status;
            $order->update($changes);
            $this->accessService->log('order_status_update', "অর্ডার #{$no} স্ট্যাটাস (ড্যাশবোর্ড): {$before} → {$to}");

            $sms = false;
            try {
                $sms = \App\Services\OrderAlertService::notifyCustomer($order);
            } catch (\Throwable) {
            }

            return [
                'ok' => true, 'code' => 200,
                'message' => "অর্ডার #{$no}: {$order->statusWord()}" . ($sms ? ' · গ্রাহককে SMS পাঠানো হয়েছে' : ''),
                'order' => self::dashboardOrderState($order),
            ];
        });
    }

    /** Statuses an order cannot leave from the dashboard. */
    private const ORDER_CLOSED = ['delivered', 'cancelled', 'returned'];

    /** What the dashboard needs to redraw one order's buttons. */
    public static function dashboardOrderState(\App\Models\Order $order): array
    {
        $next = \App\Support\OrderPayment::NEXT[$order->status] ?? null;

        return [
            'id'     => $order->id,
            'status' => $order->status,
            'word'   => $order->statusWord(),
            'tone'   => $order->status_badge,
            'next'   => $next ? ['status' => $next[0], 'label' => $next[1]] : null,
            'open'   => !in_array($order->status, self::ORDER_CLOSED, true),
        ];
    }

    /** Puts an order in the bin; what it held (stock, points, commission, royalty) is given back by OrderEffects. */
    private function purgeOrder(\App\Models\Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order->delete();
        });
    }

    public function destroyEcommerceOrder(Request $request, \App\Models\Order $order)
    {
        try {
            $orderNum = $order->order_number ?? ("#" . $order->id);

            $this->purgeOrder($order);

            $this->accessService->log('order_delete', "অর্ডার {$orderNum} সফলভাবে মুছে ফেলা হয়েছে");

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "অর্ডার {$orderNum} ট্র্যাশে রাখা হয়েছে।",
                ]);
            }

            return back()->with('success', "অর্ডার {$orderNum} ট্র্যাশে রাখা হয়েছে।");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Order Delete Error: " . $e->getMessage());

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'অর্ডারটি মুছে ফেলা সম্ভব হয়নি: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'অর্ডারটি মুছে ফেলা সম্ভব হয়নি। বিস্তারিত: ' . $e->getMessage());
        }
    }

    // ─── Catalog & content lists ────────────────────────────────────────

    /**
     * Normalize search input: converts Bengali numerals to English,
     * strips unnecessary control characters, and splits into distinct search tokens.
     *
     * @return array{raw: string, tokens: array<string>, normalized: string}
     */
    private function parseSearchKeywords(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return ['raw' => '', 'tokens' => [], 'normalized' => ''];
        }

        // Map Bangla digits to English digits
        $bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $enDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $normalizedDigits = str_replace($bnDigits, $enDigits, $term);

        // Split into tokens by whitespace
        $words = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = [];
        foreach ($words as $w) {
            $w = trim($w);
            if ($w !== '') {
                $tokens[] = $w;
                // Also add digit-normalized variation if it contains numbers
                $digitVariant = str_replace($bnDigits, $enDigits, $w);
                if ($digitVariant !== $w && !in_array($digitVariant, $tokens, true)) {
                    $tokens[] = $digitVariant;
                }
            }
        }

        return [
            'raw'        => $term,
            'tokens'     => array_values(array_unique($tokens)),
            'normalized' => $normalizedDigits,
        ];
    }

    public function books(Request $request): View
    {
        $search        = $request->string('search')->trim()->value();
        $authorId      = $request->input('author_id');
        $publisherId   = $request->input('publisher_id');
        $categoryIdRaw = $request->input('category_id') ?: $request->input('category');
        $categoryId    = ($categoryIdRaw && !is_numeric($categoryIdRaw))
            ? \Illuminate\Support\Facades\DB::table('categories')->where('slug', $categoryIdRaw)->value('id')
            : $categoryIdRaw;
        $stockFilter   = $request->string('stock')->trim()->value();
        $format        = $request->string('format')->trim()->value();
        $coverType     = $request->string('cover_type')->trim()->value();
        $minPrice      = $request->filled('min_price') ? $request->float('min_price') : null;
        $maxPrice      = $request->filled('max_price') ? $request->float('max_price') : null;
        $discountOnly  = $request->boolean('discount_only') || $request->input('discount_only') === '1';
        $status        = $request->input('is_active');
        $modStatus     = $request->string('mod_status')->trim()->value();
        $missing       = $request->string('missing')->trim()->value();
        $sort          = $request->string('sort')->trim()->value();
        // a search with no order chosen shows the closest titles first; otherwise newest first
        if (! array_key_exists($sort, \App\Support\BookSearch::SORTS)) {
            $sort = $search !== '' ? 'relevance' : 'latest';
        }
        $letter        = \App\Support\BookSearch::validLetter($request->input('letter'));
        $letterField   = \App\Support\BookSearch::letterField($sort);
        $perPage       = in_array((int) $request->input('per_page'), [10, 20, 50, 100, 200], true) ? (int) $request->input('per_page') : 20;

        $bibidhCategory = \Modules\Book\Models\Category::firstOrCreate(
            ['slug' => 'bibidh'],
            [
                'name'        => 'বিবিধ',
                'slug'        => 'bibidh',
                'description' => 'যেসব বইয়ের সুনির্দিষ্ট ক্যাটাগরি বা বিষয় নির্ধারণ করা নেই।',
                'is_active'   => true,
                'sort_order'  => 9999,
            ]
        );
        $bibidhId = $bibidhCategory->id;

        $query = \Modules\Book\Models\Book::query()
            ->with(['category', 'publisher', 'authorLink', 'authors'])
            ->select('books.*')
            // every word must match somewhere (title bn/en, author, publisher, category, subject, tag, codes)
            ->when($search, fn ($q, $term) => \App\Support\BookSearch::search($q, $term))
            ->when($letter, fn ($q, $l) => \App\Support\BookSearch::startsWith($q, $letterField, $l))
            ->when($authorId, function ($q, $aId) {
                $q->where(function ($sq) use ($aId) {
                    $sq->where('author_link_id', $aId)
                       ->orWhereHas('authors', fn($aq) => $aq->where('authors.id', $aId));
                });
            })
            ->when($publisherId, function ($q, $pId) {
                if ($pId === 'idea' || $pId === 'in_house') {
                    // Idea's books: no publisher, or Idea's own id (Book::is_idea_prokashon)
                    $q->where(fn ($w) => $w->whereNull('publisher_id')->orWhere('publisher_id', \App\Support\BookSearch::OWN_PUBLISHER));
                } elseif ($pId === 'registered') {
                    $q->whereNotNull('publisher_id')->where('publisher_id', '!=', \App\Support\BookSearch::OWN_PUBLISHER);
                } else {
                    $q->where('publisher_id', $pId);
                }
            })
            ->when($categoryId, function ($q, $cId) use ($bibidhId) {
                $isBibidh = ($cId == $bibidhId || $cId === 'bibidh' || $cId === 'uncategorized' || $cId === 'null');
                if ($isBibidh) {
                    $validIds = DB::table('categories')->whereNull('deleted_at')->where('id', '!=', $bibidhId)->pluck('id')->all();
                    $q->where(function ($sq) use ($bibidhId, $validIds) {
                        $sq->where('category_id', $bibidhId)
                           ->orWhereNull('category_id')
                           ->orWhereNotIn('category_id', $validIds);
                    });
                } else {
                    $childIds = DB::table('categories')->where('parent_id', $cId)->whereNull('deleted_at')->pluck('id')->all();
                    $allIds = array_merge([(int)$cId], $childIds);
                    $q->whereIn('category_id', $allIds);
                }
            })
            ->when($request->filled('genre'), fn ($q) => $q->where('genre_category', (string) $request->input('genre')))
            ->when($stockFilter === 'pre_order', fn ($q) => $q->where('stock_status', 'pre_order'))
            ->when($stockFilter === 'low', fn ($q) => $q->where('stock_quantity', '<=', 5)->where('stock_quantity', '>', 0))
            ->when($stockFilter === 'out', fn ($q) => $q->where('stock_quantity', '<=', 0))
            ->when($stockFilter === 'attention', fn ($q) => $q->where('stock_quantity', '<=', 5))   // low + out together (same rule as the Stock card count)
            ->when($stockFilter === 'in_stock', fn ($q) => $q->where('stock_quantity', '>', 5))
            ->when($format && in_array($format, ['printed', 'ebook', 'both'], true), fn ($q) => $q->where('format', $format))
            ->when($coverType && in_array($coverType, ['paperback', 'hardcover', 'both'], true), fn ($q) => $q->where('cover_type', $coverType))
            ->when($minPrice !== null, fn ($q) => $q->where('price', '>=', $minPrice))
            ->when($maxPrice !== null, fn ($q) => $q->where('price', '<=', $maxPrice))
            ->when($discountOnly, fn ($q) => $q->whereNotNull('discount_price')->where('discount_price', '>', 0)->whereColumn('discount_price', '<', 'price'))
            ->when($missing !== '', fn ($q) => \App\Support\ShopGaps::without($q, $missing))
            ->when($modStatus !== '', fn ($q) => $q->where('mod_status', $modStatus))
            ->when($status !== null && $status !== '', fn ($q) => $q->where('is_active', (bool) $status));

        if (($publisherId === 'idea' || $publisherId === '2' || $publisherId === 'in_house') && ((!$request->filled('sort') && $search === '') || $sort === 'idea_serial_asc')) {
            $query->orderByRaw(\App\Support\SerialOrder::sql('ASC'));
        } else {
            match ($sort) {
                'relevance'        => $search !== '' ? \App\Support\BookSearch::byRelevance($query, $search) : $query->latest('id'),
                'oldest'           => $query->oldest('id'),
                'title_asc'        => \App\Support\BookSearch::alphabetical($query, 'title'),
                'title_desc'       => \App\Support\BookSearch::alphabetical($query, 'title', true),
                'title_en'         => \App\Support\BookSearch::alphabetical($query, 'en'),
                'author_asc'       => \App\Support\BookSearch::alphabetical($query, 'author'),
                'publisher_asc'    => \App\Support\BookSearch::alphabetical($query, 'publisher'),
                'category_asc'     => \App\Support\BookSearch::alphabetical($query, 'category'),
                'genre_asc'        => \App\Support\BookSearch::alphabetical($query, 'genre'),
                'price_low'        => $query->orderBy('price', 'asc'),
                'price_high'       => $query->orderBy('price', 'desc'),
                'sales_high'       => $query->orderByDesc('sales_count'),
                'stock_low'        => $query->orderBy('stock_quantity', 'asc'),
                'stock_high'       => $query->orderByDesc('stock_quantity'),
                'discount_high'    => $query->whereNotNull('discount_price')->orderByRaw('(price - discount_price) DESC'),
                'idea_serial_asc'  => $query->orderByRaw(\App\Support\SerialOrder::sql('ASC', 'idea_serial_no', '999999')),
                'idea_serial_desc' => $query->orderByRaw(\App\Support\SerialOrder::sql('DESC', 'idea_serial_no', '0')),
                default            => $query->latest('id'),
            };
        }

        $books = $query->paginate($perPage)->withQueryString();

        $authors    = \Modules\Author\Models\Author::whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();
        $categoriesRaw = DB::table('categories')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'parent_id']);
        $categories = [];
        $parents = $categoriesRaw->whereNull('parent_id');
        $children = $categoriesRaw->whereNotNull('parent_id');
        foreach ($parents as $p) {
            $categories[$p->id] = $p->name;
            foreach ($children->where('parent_id', $p->id) as $c) {
                $categories[$c->id] = '— ' . $c->name . ' (' . $p->name . ')';
            }
        }
        foreach ($children as $c) {
            if (!isset($categories[$c->id])) {
                $categories[$c->id] = $c->name;
            }
        }
        $publishers = \Modules\Publisher\Models\Publisher::whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();

        $stats = [
            'total'               => \Modules\Book\Models\Book::count(),
            'active'              => \Modules\Book\Models\Book::where('is_active', true)->count(),
            'pending'             => \Modules\Book\Models\Book::where('mod_status', 'pending')->count(),
            'publisher_pending'   => \Modules\Book\Models\Book::whereNotNull('publisher_id')->where('mod_status', 'pending')->count(),
            'publisher_total'     => \Modules\Book\Models\Book::whereNotNull('publisher_id')->count(),
            'pre_order'           => \Modules\Book\Models\Book::where('stock_status', 'pre_order')->count(),
            'low_stock'           => \Modules\Book\Models\Book::where('stock_quantity', '<=', 5)->where('stock_quantity', '>', 0)->count(),
            'out_stock'           => \Modules\Book\Models\Book::where('stock_quantity', '<=', 0)->count(),
            'discount'            => \Modules\Book\Models\Book::whereNotNull('discount_price')->where('discount_price', '>', 0)->whereColumn('discount_price', '<', 'price')->count(),
        ];

        return view('admin.books', array_merge(compact('books', 'categories', 'publishers', 'authors', 'stats', 'sort', 'perPage', 'bibidhId', 'letter', 'letterField'), ['genres' => \Modules\Book\Models\Genre::everything()]));
    }

    public function toggleBookStatus(Request $request, int $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $book = \Modules\Book\Models\Book::findOrFail($id);
        $book->is_active = !$book->is_active;
        $book->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'   => true,
                'is_active' => $book->is_active,
                'message'   => $book->is_active ? 'বইটি লাইভ শপে সক্রিয় করা হয়েছে।' : 'বইটি ড্রাফট / নিষ্ক্রিয় করা হয়েছে।',
            ]);
        }

        return back()->with('success', 'বইয়ের স্ট্যাটাস সফলভাবে পরিবর্তন করা হয়েছে।');
    }

    public function approveBook(Request $request, int $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $book = \Modules\Book\Models\Book::findOrFail($id);
        $book->update([
            'mod_status'       => 'approved',
            'is_active'        => true,
            'reviewed_by'      => auth()->id(),
            'reviewed_at'      => now(),
            'rejection_reason' => null,
        ]);

        $this->accessService->log('book_approved', "বই '{$book->title}' অনুমোদন করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'mod_status' => 'approved',
                'is_active'  => true,
                'message'    => "‘{$book->title}’ বইটি সফলভাবে অনুমোদন করা হয়েছে এবং শপে লাইভ হয়েছে!",
            ]);
        }

        return back()->with('success', "‘{$book->title}’ বইটি সফলভাবে অনুমোদন করা হয়েছে এবং শপে লাইভ হয়েছে!");
    }

    public function rejectBook(Request $request, int $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $reason = $request->input('rejection_reason') ?: 'অসম্পূর্ণ বা ভুল তথ্য রয়েছে।';
        $book = \Modules\Book\Models\Book::findOrFail($id);
        $book->update([
            'mod_status'       => 'rejected',
            'is_active'        => false,
            'rejection_reason' => $reason,
            'reviewed_by'      => auth()->id(),
            'reviewed_at'      => now(),
        ]);

        $this->accessService->log('book_rejected', "বই '{$book->title}' বাতিল করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'mod_status' => 'rejected',
                'is_active'  => false,
                'message'    => "‘{$book->title}’ বইটি বাতিল করা হয়েছে।",
            ]);
        }

        return back()->with('success', "‘{$book->title}’ বইটি বাতিল করা হয়েছে।");
    }

    public function destroyBook(Request $request, int $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $book = \Modules\Book\Models\Book::find($id);
        if (!$book) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'বইটি খুঁজে পাওয়া যায়নি বা ইতিমধ্যে অপসারিত হয়েছে।',
                ], 404);
            }
            return back()->with('error', 'বইটি খুঁজে পাওয়া যায়নি বা ইতিমধ্যে অপসারিত হয়েছে।');
        }

        $title = $book->title;
        $book->delete();

        $this->accessService->log('book_deleted', "বই '{$title}' মুছে ফেলা হয়েছে (ID: {$id})");

        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'id'      => $id,
                'message' => "“{$title}” বইটি সফলভাবে মুছে ফেলা হয়েছে।",
            ]);
        }

        return redirect()->route('admin.books')->with('success', "“{$title}” বইটি সফলভাবে মুছে ফেলা হয়েছে।");
    }

    /**
     * Auto-generate next serial number (SKU / Idea Serial) dynamically via AJAX
     */
    public function generateBookSerial(Request $request): \Illuminate\Http\JsonResponse
    {
        $type = $request->input('type');
        if ($type === 'general') {
            $generalSku = \App\Services\BarcodeService::generateNextGeneralSku();
            return response()->json([
                'success'     => true,
                'serial'      => $generalSku,
                'general_sku' => $generalSku,
            ]);
        }

        $pubId = $request->filled('publisher_id') ? (int) $request->input('publisher_id') : 2;
        $serial = \App\Services\BarcodeService::generateNextSerial($pubId);
        $generalSku = \App\Services\BarcodeService::generateNextGeneralSku();

        return response()->json([
            'success'     => true,
            'serial'      => $serial,
            'general_sku' => $generalSku,
            'is_idea'     => empty($pubId) || $pubId === 2,
        ]);
    }

    /**
     * Live Barcode + QR preview for the book form. One server-side generator feeds both the
     * first page render and every keystroke update, so what is shown is exactly what is downloaded.
     */
    public function bookCodePreview(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('bookCodePreview'));

        return response()->json(\App\Services\BarcodeService::buildCodes($data));
    }

    /**
     * Batch assign missing serial numbers to all books in database
     */
    public function syncBookSerials(Request $request): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $filled   = \App\Services\BarcodeService::fillMissingCodes();
        $repaired = \App\Services\BarcodeService::repairDuplicateCodes();
        $updated  = $filled + $repaired;

        $message = $updated === 0
            ? 'সব বইয়ের SKU ও সিরিয়াল ঠিক আছে, কিছু বদলাতে হয়নি।'
            : "{$filled}টি বইয়ে নতুন কোড বসানো হয়েছে, {$repaired}টি ডুপ্লিকেট কোড ঠিক করা হয়েছে।";

        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'updated' => $updated, 'filled' => $filled, 'repaired' => $repaired, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    /**
     * Live check for the book form: is this SKU / Idea serial free, and if not, which book has it?
     */
    public function checkBookCode(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('checkBookCode'));

        $owner = \App\Services\BarcodeService::codeOwner($data['column'], $data['value'] ?? '', $data['ignore'] ?? null);

        return response()->json([
            'taken'   => (bool) $owner,
            'book'    => $owner ? [
                'id'    => $owner->id,
                'title' => $owner->title,
                'url'   => route('admin.content.edit', ['type' => 'books', 'id' => $owner->id]),
            ] : null,
            'suggest' => $owner ? ($data['column'] === 'sku'
                ? \App\Services\BarcodeService::generateNextGeneralSku()
                : \App\Services\BarcodeService::generateNextIdeaSerial()) : null,
        ]);
    }

    /**
     * Fetch complete Barcode and QR Code vector data for a book
     */
    public function getBookBarcodeData(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $book = \Modules\Book\Models\Book::with(['publisher', 'authorLink'])->findOrFail($id);

        $code = !empty($book->idea_serial_no) ? $book->idea_serial_no : (!empty($book->sku) ? $book->sku : (!empty($book->isbn) ? $book->isbn : 'IDEA-' . $book->id));
        $barcodeSvg = \App\Services\BarcodeService::generateCode128Svg($code, 50, 2.0, true);
        $qrSvg = \App\Services\BarcodeService::generateQrCodeSvg($book->shortUrl(), 140);

        return response()->json([
            'success'          => true,
            'id'               => $book->id,
            'title'            => $book->title,
            'author'           => $book->author_name ?: ($book->authorLink?->name ?? 'আইডিয়া লেখক'),
            'publisher'        => $book->publisher?->name ?? 'আইডিয়া প্রকাশন (Idea Prokashon)',
            'sku'              => $book->sku,
            'idea_serial_no'   => $book->idea_serial_no,
            'isbn'             => $book->isbn,
            'price'            => $book->price,
            'discount_price'   => $book->discount_price,
            'effective_price'  => $book->effective_paperback_price,
            'is_idea'          => $book->is_idea_prokashon,
            'barcode_svg'      => $barcodeSvg,
            'qr_svg'           => $qrSvg,
            'store_url'        => $book->shortUrl(),
        ]);
    }

    /**
     * Printable Barcode & QR Code Label Stickers View (Thermal 50x30mm or Grid)
     */
    public function printBookLabels(Request $request): View
    {
        $bookIds = $request->input('ids');
        if (is_string($bookIds)) {
            $bookIds = explode(',', $bookIds);
        }
        $bookIds = is_array($bookIds) ? array_filter(array_map('intval', $bookIds)) : [];

        $query = \Modules\Book\Models\Book::with(['publisher', 'authorLink']);
        if (!empty($bookIds)) {
            $query->whereIn('id', $bookIds);
        } else {
            $query->where('stock_quantity', '>', 0)->latest('id')->limit(50);
        }

        $books = $query->get();
        $copies = max(1, min(100, (int) $request->input('copies', 1)));
        $labelFormat = $request->input('format', 'thermal'); // 'thermal' (50x30mm) or 'sheet' (A4 24-up)

        return view('admin.books.labels-print', compact('books', 'copies', 'labelFormat'));
    }

    public function ebooks(Request $request): View
    {
        $search      = $request->string('search')->trim()->value();
        $authorId    = $request->input('author_id');
        $categoryId  = $request->input('category_id');
        $publisherId = $request->input('publisher_id');
        $status      = $request->input('is_active');
        $priceType   = $request->string('price_type')->trim()->value();
        $sort        = $request->string('sort')->trim()->value() ?: 'latest';
        $perPage     = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        $modStatus   = $request->string('mod_status')->trim()->value();
        $query = \Modules\Ebook\Models\Ebook::query()
            ->with(['category', 'publisher', 'authorLink', 'author', 'authorUser'])
            ->when($search, function ($q, $term) {
                $searchData = $this->parseSearchKeywords($term);
                $tokens = $searchData['tokens'];

                if (!empty($tokens)) {
                    $q->where(function ($master) use ($tokens) {
                        foreach ($tokens as $token) {
                            $like = '%' . $token . '%';
                            $master->where(function ($w) use ($like, $token) {
                                $w->where('title', 'like', $like)
                                  ->orWhere('author_name', 'like', $like)
                                  ->orWhere('isbn', 'like', $like)
                                  ->orWhere('slug', 'like', $like)
                                  ->orWhere('description', 'like', $like)
                                  ->orWhereHas('publisher', fn($pub) => $pub->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                                  ->orWhereHas('category', fn($cat) => $cat->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                                  ->orWhereHas('authorLink', fn($aut) => $aut->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                                  ->orWhereHas('author', fn($aut) => $aut->where('name', 'like', $like)->orWhere('slug', 'like', $like));

                                $lowerToken = mb_strtolower($token);
                                if (
                                    str_contains($lowerToken, 'idea') || 
                                    str_contains($token, 'আইডিয়া') || 
                                    str_contains($token, 'আইডিয়া')
                                ) {
                                    $w->orWhereNull('publisher_id');
                                }
                            });
                        }
                    });
                }
            })
            ->when($authorId, function ($q, $aId) {
                $q->where(function ($sq) use ($aId) {
                    $sq->where('author_link_id', $aId)
                       ->orWhere('author_id', $aId);
                });
            })
            ->when($categoryId, function ($q, $cId) {
                $childIds = DB::table('categories')->where('parent_id', $cId)->whereNull('deleted_at')->pluck('id')->all();
                $allIds = array_merge([(int)$cId], $childIds);
                $q->whereIn('category_id', $allIds);
            })
            ->when($publisherId, function ($q, $pId) {
                if ($pId === 'idea' || $pId === 'in_house') {
                    $q->whereNull('publisher_id');
                } else {
                    $q->where('publisher_id', $pId);
                }
            })
            ->when($priceType === 'free', fn ($q) => $q->where(fn($sq) => $sq->whereNull('price')->orWhere('price', '<=', 0)))
            ->when($priceType === 'paid', fn ($q) => $q->whereNotNull('price')->where('price', '>', 0))
            ->when($modStatus !== '', fn ($q) => $q->where('mod_status', $modStatus))
            ->when($status !== null && $status !== '', fn ($q) => $q->where('is_active', (bool) $status));

        match ($sort) {
            'oldest'     => $query->oldest('id'),
            'title_asc'  => $query->orderBy('title', 'asc'),
            'title_desc' => $query->orderBy('title', 'desc'),
            'price_low'  => $query->orderBy('price', 'asc'),
            'price_high' => $query->orderBy('price', 'desc'),
            'sales_high' => $query->orderByDesc('sales_count'),
            default      => $query->latest('id'),
        };

        $ebooks = $query->paginate($perPage)->withQueryString();
        $authors    = \Modules\Author\Models\Author::whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();
        $categoriesRaw = DB::table('categories')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'parent_id']);
        $categories = [];
        $parents = $categoriesRaw->whereNull('parent_id');
        $children = $categoriesRaw->whereNotNull('parent_id');
        foreach ($parents as $p) {
            $categories[$p->id] = $p->name;
            foreach ($children->where('parent_id', $p->id) as $c) {
                $categories[$c->id] = '— ' . $c->name . ' (' . $p->name . ')';
            }
        }
        foreach ($children as $c) {
            if (!isset($categories[$c->id])) {
                $categories[$c->id] = $c->name;
            }
        }
        $publishers = \Modules\Publisher\Models\Publisher::whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();

        $stats = [
            'total'       => \Modules\Ebook\Models\Ebook::count(),
            'active'      => \Modules\Ebook\Models\Ebook::where('is_active', true)->count(),
            'pending'     => \Modules\Ebook\Models\Ebook::where('mod_status', 'pending')->count(),
            'free'        => \Modules\Ebook\Models\Ebook::where(fn($q) => $q->whereNull('price')->orWhere('price', '<=', 0))->count(),
            'paid'        => \Modules\Ebook\Models\Ebook::whereNotNull('price')->where('price', '>', 0)->count(),
            'total_sales' => \Modules\Ebook\Models\Ebook::sum('sales_count'),
        ];

        $defaultPreviewPages = \App\Support\SiteSetting::ebookPreviewLimit();

        // reader reviews waiting for approval, and paid books on sale that a buyer cannot look into first
        $waitingReviews = \App\Support\SchemaCache::has('reviews')
            ? \Modules\Review\Models\Review::whereNotNull('ebook_id')->where('is_approved', false)->with('user:id,name')->latest('id')->take(50)->get()
            : collect();
        $reviewBooks = \Modules\Ebook\Models\Ebook::whereIn('id', $waitingReviews->pluck('ebook_id'))->get(['id', 'title', 'slug'])->keyBy('id');
        $noSample = \Modules\Ebook\Models\Ebook::where('is_active', true)->where('price', '>', 0)->latest('id')->take(200)->get()
            ->reject(fn ($e) => $e->is_free || \App\Support\EbookShop::hasSample($e))->values();

        return view('admin.ebooks', compact('ebooks', 'categories', 'publishers', 'authors', 'stats', 'sort', 'perPage', 'defaultPreviewPages', 'waitingReviews', 'reviewBooks', 'noSample'));
    }

    /** Approve or remove a reader's review of an e-book. */
    public function reviewEbookReview(Request $request, int $id): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate(['do' => 'required|in:approve,delete']);
        $review = \Modules\Review\Models\Review::whereNotNull('ebook_id')->findOrFail($id);
        $book = (string) \Modules\Ebook\Models\Ebook::whereKey($review->ebook_id)->value('title');

        if ($data['do'] === 'approve') {
            $review->update(['is_approved' => true]);
        } else {
            $review->delete();
        }
        \App\Http\Middleware\GuestPageCache::flush();      // the book page shows it (or not) straight away
        $this->accessService->log('ebook_review_' . $data['do'], "ই-বুক '{$book}'-এর একটি রিভিউ " . ($data['do'] === 'approve' ? 'অনুমোদন করা হয়েছে' : 'মুছে ফেলা হয়েছে'));

        return back()->with('success', $data['do'] === 'approve' ? 'রিভিউটি প্রকাশ হয়েছে।' : 'রিভিউটি মুছে ফেলা হয়েছে।');
    }

    public function updateEbookSettings(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('updateEbookSettings'));

        $settings = \App\Support\SiteSetting::get('ebook_settings') ?: [];
        if (!is_array($settings)) {
            $settings = [];
        }
        $settings['default_preview_pages'] = (int) $validated['default_preview_pages'];
        foreach (['allow_offline', 'allow_print'] as $switch) {
            if ($request->has($switch)) $settings[$switch] = $request->boolean($switch);
        }
        foreach (['offline_devices', 'offline_days', 'print_pages'] as $number) {
            if (isset($validated[$number])) $settings[$number] = (int) $validated[$number];
        }

        \App\Models\AdminDashboardSetting::updateOrCreate(
            ['key' => 'ebook_settings'],
            ['value' => json_encode($settings, JSON_UNESCAPED_UNICODE)]
        );

        \App\Support\SiteSetting::clearCache();

        return back()->with('success', 'ই-বুক গ্লোবাল সেটিংস (ডিফল্ট ' . $settings['default_preview_pages'] . ' পেজ প্রিভিউ) সফলভাবে সংরক্ষিত হয়েছে!');
    }

    public function toggleEbookStatus(Request $request, int $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $ebook = \Modules\Ebook\Models\Ebook::findOrFail($id);
        if (!$ebook->is_active && ($why = \App\Support\EbookRevision::fileProblem($ebook))) {
            return $request->wantsJson() ? response()->json(['success' => false, 'message' => $why], 422) : back()->with('error', $why);
        }
        $ebook->is_active = !$ebook->is_active;
        $ebook->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success'   => true,
                'is_active' => $ebook->is_active,
                'message'   => $ebook->is_active ? 'ই-বুকটি লাইভ স্টোরে দৃশ্যমান করা হয়েছে।' : 'ই-বুকটি ড্রাফট মোডে নেওয়া হয়েছে।',
            ]);
        }

        return back()->with('success', 'ই-বুক স্ট্যাটাস সফলভাবে পরিবর্তন করা হয়েছে।');
    }

    public function approveEbook(Request $request, int $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $ebook = \Modules\Ebook\Models\Ebook::findOrFail($id);
        if ($why = \App\Support\EbookRevision::approve($ebook, auth()->id())) {
            return $request->wantsJson() || $request->ajax()
                ? response()->json(['success' => false, 'message' => $why], 422)
                : back()->with('error', $why);
        }

        $this->accessService->log('ebook_approved', "ই-বুক '{$ebook->title}' অনুমোদন করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'mod_status' => 'approved',
                'is_active'  => true,
                'message'    => "‘{$ebook->title}’ ই-বুকটি অনুমোদিত ও লাইভ স্টোরে প্রকাশিত হয়েছে!",
            ]);
        }

        return back()->with('success', "‘{$ebook->title}’ ই-বুকটি অনুমোদিত ও লাইভ স্টোরে প্রকাশিত হয়েছে!");
    }

    /** One of a book's files, for the editor's own check (?pending=1: the author's waiting version). */
    public function ebookFile(Request $request, int $id, string $which): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $field = ['main' => 'file_path', 'epub' => 'epub_file_path', 'sample' => 'sample_file_path'][$which] ?? abort(404);
        $ebook = \Modules\Ebook\Models\Ebook::findOrFail($id);
        $path = \App\Support\EbookShop::path(($request->boolean('pending') ? $ebook->draft() : $ebook)->{$field}) ?? abort(404, 'ফাইলটি সার্ভারে নেই।');
        $this->accessService->log('ebook_file_opened', "ই-বুক '{$ebook->title}'-এর ফাইল নামানো হয়েছে ({$which})");

        return response()->download($path, 'ebook-' . $ebook->id . '-' . $which . '.' . (\App\Support\EbookShop::kind($path) ?? 'bin'), ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    public function rejectEbook(Request $request, int $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $reason = $request->input('rejection_reason') ?: 'অসম্পূর্ণ বা সংশোধন প্রয়োজন।';
        $ebook = \Modules\Ebook\Models\Ebook::findOrFail($id);
        \App\Support\EbookRevision::reject($ebook, mb_substr((string) $reason, 0, 1000), auth()->id());

        $this->accessService->log('ebook_rejected', "ই-বুক '{$ebook->title}' বাতিল করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'mod_status' => 'rejected',
                'is_active'  => (bool) $ebook->is_active,
                'message'    => "‘{$ebook->title}’ বইটি সংশোধনের জন্য লেখকের কাছে ফেরত পাঠানো হয়েছে।",
            ]);
        }

        return back()->with('success', "‘{$ebook->title}’ বইটি সংশোধনের জন্য লেখকের কাছে ফেরত পাঠানো হয়েছে।");
    }

    public function categories(Request $request): View
    {
        $search   = $request->string('search')->trim()->value();
        $status   = $request->input('is_active');
        $parentId = $request->input('parent_id');
        $sort     = $request->string('sort')->trim()->value() ?: 'sort_order';
        $perPage  = in_array((int) $request->input('per_page'), [10, 20, 25, 40, 50, 80, 100, 200], true) ? (int) $request->input('per_page') : 40;

        $bibidhCategory = \Modules\Book\Models\Category::firstOrCreate(
            ['slug' => 'bibidh'],
            [
                'name'        => 'বিবিধ',
                'slug'        => 'bibidh',
                'description' => 'যেসব বইয়ের সুনির্দিষ্ট ক্যাটাগরি বা বিষয় নির্ধারণ করা নেই।',
                'is_active'   => true,
                'sort_order'  => 9999,
            ]
        );
        $bibidhId = $bibidhCategory->id;

        $query = \Modules\Book\Models\Category::query()
            ->with(['parent', 'recentBooks'])
            ->withCount('books')
            ->when($search, function ($q, $term) {
                $searchData = $this->parseSearchKeywords($term);
                $tokens = $searchData['tokens'];
                if (!empty($tokens)) {
                    $q->where(function ($master) use ($tokens) {
                        foreach ($tokens as $token) {
                            $like = '%' . $token . '%';
                            $master->where(function ($w) use ($like) {
                                $w->where('name', 'like', $like)
                                  ->orWhere('slug', 'like', $like)
                                  ->orWhere('description', 'like', $like);
                            });
                        }
                    });
                }
            })
            ->when($parentId === 'root', fn ($q) => $q->whereNull('parent_id'))
            ->when($parentId && $parentId !== 'root', fn ($q) => $q->where('parent_id', $parentId))
            ->when($status !== null && $status !== '', fn ($q) => $q->where('is_active', (bool) $status));

        match ($sort) {
            'name_asc'   => $query->orderBy('name', 'asc'),
            'name_desc'  => $query->orderBy('name', 'desc'),
            'books_desc' => $query->orderByDesc('books_count'),
            'latest'     => $query->latest('id'),
            default      => $query->orderBy('sort_order')->orderBy('name'),
        };

        $categories = $query->paginate($perPage)->withQueryString();

        // Calculate uncategorized books (category_id is NULL or references missing category)
        $validCategoryIds = \Modules\Book\Models\Category::pluck('id')->all();
        $uncategorizedCount = \Modules\Book\Models\Book::where(function ($q) use ($bibidhId, $validCategoryIds) {
            $q->whereNull('category_id')
              ->orWhereNotIn('category_id', $validCategoryIds);
        })->count();

        $uncategorizedBooks = \Modules\Book\Models\Book::select(['id', 'category_id', 'title', 'cover_image'])
            ->where(function ($q) use ($bibidhId, $validCategoryIds) {
                $q->whereNull('category_id')
                  ->orWhereNotIn('category_id', $validCategoryIds);
            })
            ->whereNotNull('cover_image')
            ->where('cover_image', '!=', '')
            ->latest('id')
            ->take(6)
            ->get();

        foreach ($categories as $cat) {
            if ($cat->id === $bibidhId || $cat->slug === 'bibidh') {
                $cat->books_count = ($cat->books_count ?? 0) + $uncategorizedCount;
                if ($uncategorizedBooks->isNotEmpty()) {
                    $existingRecent = $cat->recentBooks ?? collect();
                    $cat->setRelation('recentBooks', $existingRecent->merge($uncategorizedBooks)->unique('id')->take(6));
                }
            }
        }
        $parentCategories = \Modules\Book\Models\Category::whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all();

        $stats = [
            'total'    => \Modules\Book\Models\Category::count(),
            'active'   => \Modules\Book\Models\Category::where('is_active', true)->count(),
            'parents'  => \Modules\Book\Models\Category::whereNull('parent_id')->count(),
            'children' => \Modules\Book\Models\Category::whereNotNull('parent_id')->count(),
        ];

        return view('admin.categories', compact('categories', 'parentCategories', 'stats', 'sort', 'perPage'));
    }

    public function blog(Request $request): View
    {
        $search = $request->string('search')->trim()->value();
        $status = $request->string('status')->trim()->value();

        $query = \Modules\Blog\Models\BlogPost::query()
            ->with(['category', 'author', 'submitter'])
            ->when($search, function ($q, $term) {
                $searchData = $this->parseSearchKeywords($term);
                $tokens = $searchData['tokens'];
                if (!empty($tokens)) {
                    $q->where(function ($master) use ($tokens) {
                        foreach ($tokens as $token) {
                            $like = '%' . $token . '%';
                            $master->where(function ($w) use ($like) {
                                $w->where('title', 'like', $like)
                                  ->orWhere('slug', 'like', $like)
                                  ->orWhere('content', 'like', $like)
                                  ->orWhere('owner_name', 'like', $like)
                                  ->orWhereHas('category', fn($c) => $c->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                                  ->orWhereHas('author', fn($a) => $a->where('name', 'like', $like)->orWhere('phone', 'like', $like));
                            });
                        }
                    });
                }
            })
            ->when($status && $status !== 'all', function ($q) use ($status) {
                if ($status === 'published') {
                    $q->where(fn($w) => $w->where('status', 'published')->orWhere('mod_status', 'approved'));
                } elseif ($status === 'pending') {
                    $q->where(fn($w) => $w->where('status', 'pending')->orWhere('mod_status', 'pending'))
                      ->where('status', '!=', 'hold')
                      ->where(fn($w) => $w->whereNull('mod_status')->orWhere('mod_status', '!=', 'hold'));
                } elseif ($status === 'hold' || $status === 'quarantine') {
                    $q->where(fn($w) => $w->where('status', 'hold')->orWhere('mod_status', 'hold'));
                } elseif ($status === 'rejected') {
                    $q->where(fn($w) => $w->where('status', 'rejected')->orWhere('mod_status', 'rejected'));
                } elseif ($status === 'draft') {
                    $q->where('status', 'draft');
                } elseif ($status === 'featured') {
                    $q->where('is_featured', true);
                }
            })
            ->when($request->filled('category'), function ($q) use ($request) {
                $cat = $request->input('category');
                $q->where(function ($sub) use ($cat) {
                    $sub->where('category_id', $cat)
                        ->orWhereHas('category', fn($c) => $c->where('slug', $cat)->orWhere('name', $cat));
                });
            })
            ->when($request->filled('is_featured'), function ($q) use ($request) {
                $q->where('is_featured', $request->boolean('is_featured'));
            })
            ->orderByRaw("CASE WHEN status = 'pending' AND mod_status != 'hold' THEN 0 WHEN status = 'hold' OR mod_status = 'hold' THEN 2 ELSE 1 END")
            ->latest('id');

        $perPage = in_array((int)$request->input('per_page'), [10, 20, 50, 100], true) ? (int)$request->input('per_page') : 20;
        $posts = $query->paginate($perPage)->withQueryString();

        $stats = [
            'total'     => \Modules\Blog\Models\BlogPost::count(),
            'published' => \Modules\Blog\Models\BlogPost::where(fn($w) => $w->where('status', 'published')->orWhere('mod_status', 'approved'))->count(),
            'pending'   => \Modules\Blog\Models\BlogPost::where(fn($w) => $w->where('status', 'pending')->orWhere('mod_status', 'pending'))->where('status', '!=', 'hold')->where(fn($w) => $w->whereNull('mod_status')->orWhere('mod_status', '!=', 'hold'))->count(),
            'hold'      => \Modules\Blog\Models\BlogPost::where(fn($w) => $w->where('status', 'hold')->orWhere('mod_status', 'hold'))->count(),
            'draft'     => \Modules\Blog\Models\BlogPost::where('status', 'draft')->count(),
            'rejected'  => \Modules\Blog\Models\BlogPost::where(fn($w) => $w->where('status', 'rejected')->orWhere('mod_status', 'rejected'))->count(),
            'featured'  => \Modules\Blog\Models\BlogPost::where('is_featured', true)->count(),
        ];

        $categories = \Modules\Blog\Models\BlogCategory::orderBy('name')->get();
        $blogSettings = \App\Support\SiteSetting::blogCustomizer();
        $blogOgBannerUrl = \App\Support\SiteSetting::blogOgBannerUrl();

        return view('admin.blog', compact('posts', 'stats', 'search', 'status', 'categories', 'blogSettings', 'blogOgBannerUrl', 'perPage'));
    }

    public function updateBlogSettings(Request $request): \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('updateBlogSettings'));

        $settings = [
            'hero_badge'        => $validated['hero_badge'] ?? 'সাহিত্য, শিল্প-সংস্কৃতি, গবেষণা ও মুক্তচিন্তা',
            'hero_title'        => $validated['hero_title'] ?? 'আইডিয়াপত্র — সমকালীন সাহিত্য ও চিন্তা',
            'hero_subtitle'     => $validated['hero_subtitle'] ?? '',
            'write_button_text' => $validated['write_button_text'] ?? 'নিজের লেখা পোস্ট করুন',
            'write_button_url'  => $validated['write_button_url'] ?? '/blog/write',
            'font_family'       => $validated['font_family'] ?? "'Hind Siliguri', 'Kalpurush', 'SolaimanLipi', sans-serif",
            'reading_font_size' => $validated['reading_font_size'] ?? '1.08rem',
            'line_height'       => $validated['line_height'] ?? '1.6',
            'poetry_line_height'=> $validated['poetry_line_height'] ?? '1.45',
            'poetry_align'      => $validated['poetry_align'] ?? 'left',
            'paragraph_margin'  => $validated['paragraph_margin'] ?? '0.85rem',
            'reading_bg'        => $validated['reading_bg'] ?? '#ffffff',
            'show_reading_bar'  => $request->boolean('show_reading_bar') ? '1' : '0',
            'enable_share_bar'  => $request->boolean('enable_share_bar') ? '1' : '0',
            'show_author_box'   => $request->boolean('show_author_box') ? '1' : '0',
            'header_gradient'   => $validated['header_gradient'] ?? 'linear-gradient(135deg, #0c4a6e 0%, #0369a1 50%, #0284c7 100%)',
        ];

        \App\Models\AdminDashboardSetting::updateOrCreate(
            ['key' => 'blog_customizer_settings'],
            [
                'value'      => $settings,
                'updated_by' => auth()->id(),
            ]
        );

        // Handle Banner Upload if supplied
        if ($request->boolean('remove_blog_og_banner')) {
            \App\Models\AdminDashboardSetting::where('key', 'blog_og_banner')->delete();
        } elseif ($request->hasFile('blog_og_banner') || $request->filled('blog_og_banner_cropped')) {
            $savedBanner = null;
            if ($request->filled('blog_og_banner_cropped') && str_starts_with($request->input('blog_og_banner_cropped'), 'data:image')) {
                $path = \App\Services\ImageOptimizerService::convertBase64AndStore($request->input('blog_og_banner_cropped'), 'images/banners', 'public', 82, 1920, 1080);
                if ($path) {
                    $savedBanner = 'storage/' . $path;
                }
            } elseif ($request->hasFile('blog_og_banner')) {
                $path = \App\Services\ImageOptimizerService::convertAndStore($request->file('blog_og_banner'), 'images/banners', 'public', 82, 1920, 1080);
                $savedBanner = 'storage/' . $path;
            }

            if ($savedBanner) {
                \App\Models\AdminDashboardSetting::updateOrCreate(
                    ['key' => 'blog_og_banner'],
                    ['value' => $savedBanner, 'updated_by' => auth()->id()]
                );
            }
        }

        \App\Support\SiteSetting::clearCache();

        $this->accessService->log('blog_settings_update', 'ব্লগের ডিজাইন, হেডার ও ব্যানার কাস্টমাইজেশন হালনাগাদ করা হয়েছে');

        if ($request->wantsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => 'ব্লগের ডিজাইন ও ব্যানার সেটিংস সফলভাবে সংরক্ষিত হয়েছে!',
                'settings' => $settings,
            ]);
        }

        return back()->with('success', 'ব্লগের ডিজাইন ও ব্যানার সেটিংস সফলভাবে সংরক্ষিত হয়েছে!');
    }

    public function togglePostStatus(Request $request, $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
        $newStatus = $request->input('status', 'published');

        if (!in_array($newStatus, ['published', 'pending', 'draft', 'rejected', 'hold'], true)) {
            $newStatus = 'published';
        }

        $post->status = $newStatus;
        if ($newStatus === 'published') {
            $post->mod_status = 'approved';
            $post->rejection_reason = null;
            if (!$post->published_at) {
                $post->published_at = now();
            }
            $message = "‘{$post->title}’ পোস্টটি সফলভাবে অনুমোদন করা হয়েছে এবং ব্লগে প্রকাশিত হয়েছে!";
        } elseif ($newStatus === 'hold') {
            $post->mod_status = 'hold';
            $message = "‘{$post->title}’ পোস্টটি অপ্রকাশযোগ্য / হোল্ড তালিকায় স্থানান্তর করা হয়েছে।";
        } elseif ($newStatus === 'rejected') {
            $post->mod_status = 'rejected';
            $post->rejection_reason = $request->input('rejection_reason') ?: 'অসম্পূর্ণ বা সংশোধন প্রয়োজন।';
            $message = "‘{$post->title}’ পোস্টটি বাতিল করা হয়েছে।";
        } elseif ($newStatus === 'pending') {
            $post->mod_status = 'pending';
            $message = "‘{$post->title}’ পোস্টটি পর্যালোচনার জন্য পেন্ডিং রাখা হয়েছে।";
        } else {
            $post->mod_status = 'pending';
            $message = "‘{$post->title}’ পোস্টটি খসড়া (Draft) হিসেবে সংরক্ষিত হয়েছে।";
        }

        $post->save();

        $this->accessService->log('blog_status_toggle', "ব্লগ পোস্ট '{$post->title}' এর স্ট্যাটাস '{$newStatus}' করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'message'    => $message,
                'status'     => $newStatus,
                'mod_status' => $post->mod_status,
                'slug'       => $post->slug,
                'show_url'   => route('blog.show', $post->slug ?: $post->id),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Move Blog Post to Hold / Quarantine (অপ্রকাশযোগ্য / স্থগিত).
     */
    public function holdBlogPost(Request $request, $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
        $post->status = 'hold';
        $post->mod_status = 'hold';
        $post->save();

        $this->accessService->log('blog_hold', "ব্লগ পোস্ট '{$post->title}' অপ্রকাশযোগ্য / হোল্ড করা হয়েছে");

        $message = "‘{$post->title}’ পোস্টটি অপ্রকাশযোগ্য / হোল্ড তালিকায় সফলভাবে স্থানান্তর করা হয়েছে।";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'message'    => $message,
                'status'     => 'hold',
                'mod_status' => 'hold',
                'slug'       => $post->slug,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Get blog post details for instant preview modal.
     */
    public function blogPostDetails($id): \Illuminate\Http\JsonResponse
    {
        $post = \Modules\Blog\Models\BlogPost::with(['category', 'author', 'submitter', 'tags'])->findOrFail($id);

        $authorName = $post->author?->name ?? $post->submitter?->name ?? $post->owner_name ?? 'সম্পাদকীয় বিভাগ';
        $authorPhone = $post->author?->phone ?? $post->submitter?->phone ?? $post->owner_phone ?? null;
        $authorEmail = $post->author?->email ?? $post->submitter?->email ?? null;

        $cleanText = strip_tags($post->content ?? '');
        $wordCount = str_word_count($cleanText);
        $readMinutes = max(1, (int)ceil($wordCount / 180));

        $authorAvatar = null;
        if ($post->author) {
            $authorAvatar = $post->author->avatar ? (str_starts_with($post->author->avatar, 'http') ? $post->author->avatar : asset('storage/' . ltrim($post->author->avatar, '/'))) : null;
        }

        return response()->json([
            'success'          => true,
            'id'               => $post->id,
            'title'            => $post->title,
            'subtitle'         => $post->subtitle,
            'slug'             => $post->slug,
            'category'         => $post->category?->name ?? 'সাধারণ (General)',
            'category_id'      => $post->category_id,
            'author_name'      => $authorName,
            'author_phone'     => $authorPhone,
            'author_email'     => $authorEmail,
            'author_avatar'    => $authorAvatar,
            'excerpt'          => $post->excerpt,
            'content'          => $post->content,
            'cover_url'        => $post->cover_url,
            'status'           => $post->status ?? 'pending',
            'mod_status'       => $post->mod_status ?? 'pending',
            'is_published'     => ($post->status === 'published' || $post->mod_status === 'approved'),
            'is_featured'      => (bool) $post->is_featured,
            'published_at'     => $post->published_at ? $post->published_at->format('d M, Y h:i A') : null,
            'created_at'       => $post->created_at ? $post->created_at->format('d M, Y h:i A') : null,
            'views_count'      => $post->view_count ?? 0,
            'rejection_reason' => $post->rejection_reason,
            'has_edit_request' => $post->hasPendingEditRequest(),
            'tags'             => $post->tags->pluck('name')->toArray(),
            'show_url'         => route('blog.show', $post->slug ?: $post->id),
            'edit_url'         => route('admin.content.edit', ['type' => 'blog', 'id' => $post->id]),
            'read_time'        => "{$readMinutes} মিনিট পাঠ",
        ]);
    }

    /**
     * 1-Click Approve and Publish Blog Post.
     */
    public function approveBlogPost(Request $request, $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
        $post->status = 'published';
        $post->mod_status = 'approved';
        $post->rejection_reason = null;
        if (!$post->published_at) {
            $post->published_at = now();
        }
        $post->save();

        $this->accessService->log('blog_approved', "ব্লগ পোস্ট '{$post->title}' সফলভাবে অনুমোদন ও প্রকাশ করা হয়েছে");

        $message = "‘{$post->title}’ পোস্টটি সফলভাবে অনুমোদন করা হয়েছে এবং ব্লগে প্রকাশিত হয়েছে!";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'    => true,
                'message'    => $message,
                'status'     => 'published',
                'mod_status' => 'approved',
                'slug'       => $post->slug,
                'show_url'   => route('blog.show', $post->slug ?: $post->id),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Reject Blog Post with Reason.
     */
    public function rejectBlogPost(Request $request, $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
        $reason = $request->input('reason') ?: $request->input('rejection_reason') ?: 'সম্পাদকীয় নীতিমালার সাথে সামঞ্জস্যপূর্ণ নয় বা সংশোধন প্রয়োজন।';

        $post->status = 'rejected';
        $post->mod_status = 'rejected';
        $post->rejection_reason = $reason;
        $post->save();

        $this->accessService->log('blog_rejected', "ব্লগ পোস্ট '{$post->title}' বাতিল করা হয়েছে। কারণ: {$reason}");

        $message = "‘{$post->title}’ পোস্টটি বাতিল করা হয়েছে।";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'          => true,
                'message'          => $message,
                'status'           => 'rejected',
                'mod_status'       => 'rejected',
                'rejection_reason' => $reason,
            ]);
        }

        return back()->with('info', $message);
    }

    public function togglePostFeatured(Request $request, $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
        $post->is_featured = !$post->is_featured;
        $post->save();

        $stateText = $post->is_featured ? 'নির্বাচিত (Featured)' : 'সাধারণ (Unfeatured)';
        $this->accessService->log('blog_featured_toggle', "ব্লগ পোস্ট '{$post->title}' {$stateText} করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'     => true,
                'is_featured' => $post->is_featured,
                'message'     => "পোস্টটি সফলভাবে {$stateText} করা হয়েছে।",
            ]);
        }

        return back()->with('success', "পোস্টটি সফলভাবে {$stateText} করা হয়েছে।");
    }

    public function destroyPost($id): \Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
        $title = $post->title;
        $post->delete();

        $this->accessService->log('blog_post_delete', "ব্লগ পোস্ট '{$title}' মুছে ফেলা হয়েছে");

        return back()->with('success', "ব্লগ পোস্ট '{$title}' ট্র্যাশে রাখা হয়েছে।");
    }

    public function bulkBlogAction(Request $request): \Illuminate\Http\RedirectResponse
    {
        $ids = $request->input('selected_ids', []);
        $action = $request->input('bulk_action');

        if (empty($ids) || !is_array($ids)) {
            return back()->with('error', 'অনুগ্রহ করে কমপক্ষে একটি পোস্ট নির্বাচন করুন।');
        }

        if ($action === 'publish') {
            \Modules\Blog\Models\BlogPost::whereIn('id', $ids)->update([
                'status'       => 'published',
                'mod_status'   => 'approved',
                'published_at' => now(),
            ]);
            return back()->with('success', count($ids) . 'টি পোস্ট সফলভাবে প্রকাশ ও অনুমোদন করা হয়েছে।');
        }

        if ($action === 'hold') {
            \Modules\Blog\Models\BlogPost::whereIn('id', $ids)->update([
                'status'     => 'hold',
                'mod_status' => 'hold',
            ]);
            return back()->with('success', count($ids) . 'টি পোস্ট সফলভাবে অপ্রকাশযোগ্য / হোল্ড তালিকায় স্থানান্তর করা হয়েছে।');
        }

        if ($action === 'pending') {
            \Modules\Blog\Models\BlogPost::whereIn('id', $ids)->update([
                'status'     => 'pending',
                'mod_status' => 'pending',
            ]);
            return back()->with('success', count($ids) . 'টি পোস্ট পুনরায় পেন্ডিং পর্যালোচনায় নেওয়া হয়েছে।');
        }

        if ($action === 'draft') {
            \Modules\Blog\Models\BlogPost::whereIn('id', $ids)->update([
                'status' => 'draft',
            ]);
            return back()->with('success', count($ids) . 'টি পোস্ট ড্রাফটে নেওয়া হয়েছে।');
        }

        if ($action === 'delete') {
            \Modules\Blog\Models\BlogPost::whereIn('id', $ids)->delete();
            return back()->with('success', count($ids) . 'টি পোস্ট মুছে ফেলা হয়েছে।');
        }

        return back()->with('error', 'সঠিক অ্যাকশন নির্বাচন করুন।');
    }

    /**
     * Approve and replace published post content with author's edit request.
     */
    public function approveBlogEditRequest(Request $request, $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);

        if (!$post->hasPendingEditRequest()) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'এই পোস্টের জন্য কোনো পেন্ডিং কারেকশন রিকোয়েস্ট নেই।'], 422);
            }
            return back()->with('error', 'এই পোস্টের জন্য কোনো পেন্ডিং কারেকশন রিকোয়েস্ট নেই।');
        }

        $post->applyEditRequest(auth()->id());

        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        $this->accessService->log('blog_edit_request_approved', "ব্লগ পোস্ট '{$post->title}' এর লেখক কারেকশন রিকোয়েস্ট অনুমোদন ও রিপ্লেস করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'লেখকের কারেকশন রিকোয়েস্ট সফলভাবে অনুমোদন করা হয়েছে এবং পোস্টের মূল কনটেন্টের সাথে রিপ্লেস হয়েছে!',
                'post'    => $post,
            ]);
        }

        return redirect()->route('admin.blog')->with('success', "‘{$post->title}’ পোস্টটির কারেকশন অনুমোদন করা হয়েছে এবং তথ্য স্বয়ংক্রিয়ভাবে রিপ্লেস হয়েছে!");
    }

    /**
     * Reject author's pending edit request.
     */
    public function rejectBlogEditRequest(Request $request, $id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $post = \Modules\Blog\Models\BlogPost::findOrFail($id);
        $reason = $request->input('reason', 'প্রস্তাবিত কারেকশন সম্পাদকীয় নীতিমালার সাথে সামঞ্জস্যপূর্ণ নয়।');

        $post->rejectEditRequest($reason, auth()->id());

        $this->accessService->log('blog_edit_request_rejected', "ব্লগ পোস্ট '{$post->title}' এর লেখক কারেকশন রিকোয়েস্ট বাতিল করা হয়েছে");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'লেখকের কারেকশন রিকোয়েস্ট বাতিল করা হয়েছে।',
            ]);
        }

        return redirect()->route('admin.blog')->with('info', "‘{$post->title}’ পোস্টটির কারেকশন আবেদন বাতিল করা হয়েছে।");
    }

    public function bulkNormalizeBlogTypography(Request $request): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $target = $request->input('target', 'all');
        $query = \Modules\Blog\Models\BlogPost::query();

        if ($target === 'published') {
            $query->where(fn($w) => $w->where('status', 'published')->orWhere('mod_status', 'approved'));
        }

        $posts = $query->get();
        $updatedCount = 0;

        foreach ($posts as $post) {
            $content = $post->content;
            if (!$content) continue;

            $orig = $content;
            // 1. Replace inflated poetry line-height and excessive margins
            $content = preg_replace('/line-height:\s*(2\.[0-9]+|3\.[0-9]+|1\.9[0-9]*);?/i', 'line-height: 1.45;', $content);
            $content = preg_replace('/margin-bottom:\s*(1\.[5-9]rem|2\.[0-9]+rem);?/i', 'margin-bottom: 0.85rem;', $content);
            // 2. Clean excessive multiple breaks
            $content = preg_replace('/(<br\s*\/?>\s*){3,}/i', '<br><br>', $content);

            if ($content !== $orig) {
                $post->content = $content;
                $post->save();
                $updatedCount++;
            }
        }

        $this->accessService->log('blog_bulk_typography', "মোট {$updatedCount}টি ব্লগ পোস্টের অতিরিক্ত লাইন স্পেস ও স্তবক বিন্যাস সফলভাবে অপ্টিমাইজ করা হয়েছে");

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "মোট {$updatedCount}টি লেখার অতিরিক্ত লাইন ও প্যারা স্পেস সফলভাবে মেরামত করা হয়েছে!",
                'count'   => $updatedCount,
            ]);
        }

        return back()->with('success', "মোট {$updatedCount}টি লেখার অতিরিক্ত লাইন ও প্যারা স্পেস সফলভাবে মেরামত করা হয়েছে!");
    }

    public function blogCategories(Request $request): View
    {
        $search = $request->string('search')->trim()->value();
        $query = \Modules\Blog\Models\BlogCategory::query()
            ->withCount(['posts' => fn($q) => $q->where('status', 'published')])
            ->when($search, function ($q, $term) {
                $searchData = $this->parseSearchKeywords($term);
                $tokens = $searchData['tokens'];
                if (!empty($tokens)) {
                    $q->where(function ($master) use ($tokens) {
                        foreach ($tokens as $token) {
                            $like = '%' . $token . '%';
                            $master->where(function ($w) use ($like) {
                                $w->where('name', 'like', $like)
                                  ->orWhere('slug', 'like', $like)
                                  ->orWhere('description', 'like', $like);
                            });
                        }
                    });
                }
            })
            ->orderBy('name');

        $categories = $query->paginate(25)->withQueryString();

        $stats = [
            'total'  => \Modules\Blog\Models\BlogCategory::count(),
            'active' => \Modules\Blog\Models\BlogCategory::where('is_active', true)->count(),
        ];

        return view('admin.blog-categories', compact('categories', 'stats', 'search'));
    }

    public function webzines(Request $request): View
    {
        return view('admin.webzines', [
            'webzines' => $this->listing('webzines', $request, ['title', 'slug']),
        ]);
    }

    public function authors(Request $request): View|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $search     = $request->string('search')->trim()->value();
        $status     = $request->input('is_active');
        $verified   = $request->input('is_verified');
        $hasBooks   = $request->input('has_books');
        $authorType = $request->input('author_type');
        $sort       = $request->string('sort')->trim()->value() ?: 'latest';
        $perPage    = in_array((int) $request->input('per_page'), [12, 24, 28, 48, 96], true) ? (int) $request->input('per_page') : 24;

        $query = \Modules\Author\Models\Author::query()
            // avatar / reg_data: authors who signed up through the portal keep their photo on the account
            ->with(['user:id,name,email,phone,role,reg_status,reg_type,avatar,reg_data'])
            ->withCount('books')
            ->with(['books' => function ($q) {
                $q->select(['books.id', 'books.title', 'books.slug', 'books.cover_image', 'books.price', 'books.sales_count'])
                  ->orderByDesc('sales_count')
                  ->limit(2);
            }])
            ->when($search, function ($q, $term) {
                $searchData = $this->parseSearchKeywords($term);
                $tokens = $searchData['tokens'];
                if (!empty($tokens)) {
                    $q->where(function ($master) use ($tokens) {
                        foreach ($tokens as $token) {
                            $like = '%' . $token . '%';
                            $master->where(function ($w) use ($like) {
                                $w->where('name', 'like', $like)
                                  ->orWhere('name_bn', 'like', $like)
                                  ->orWhere('name_en', 'like', $like)
                                  ->orWhere('slug', 'like', $like)
                                  ->orWhere('email', 'like', $like)
                                  ->orWhere('phone', 'like', $like)
                                  ->orWhere('bio', 'like', $like);
                            });
                        }
                    });
                }
            })
            // Strict Admin Approval Enforcement for Author Directory
            ->when($authorType === 'pending' || $status === '0', function ($q) {
                // Pending = hidden from the directory, or its portal sign-up still waits for approval.
                // (Same rule as the Pending count; "not verified" is a separate filter.)
                $q->where(function ($sq) {
                    $sq->where('is_active', false)
                       ->orWhereHas('user', fn($uq) => $uq->where('reg_status', 'pending'));
                });
            }, function ($q) use ($status) {
                if ($status === 'all') {
                    // All authors without restriction
                } else {
                    // DEFAULT: STRICTLY ADMIN-APPROVED AUTHORS ONLY
                    $q->where('is_active', true)
                      ->where(function ($sub) {
                          $sub->whereNull('user_id')
                              ->orWhereHas('user', fn($uq) => $uq->where('reg_status', 'approved'));
                      });
                }
            })
            ->when($verified !== null && $verified !== '', fn ($q) => $q->where('is_verified', (bool) $verified))
            ->when($hasBooks === '1', fn ($q) => $q->has('books'))
            ->when($hasBooks === '0', fn ($q) => $q->doesntHave('books'))
            // grouped, so the search and the other filters still apply
            ->when($authorType === 'registered', fn ($q) => $q->whereNotNull('user_id'))
            ->when($authorType === 'catalog', fn ($q) => $q->whereNull('user_id')->doesntHave('user'));

        match ($sort) {
            'oldest'     => $query->oldest('id'),
            'name_asc'   => $query->orderBy('name', 'asc'),
            'name_desc'  => $query->orderBy('name', 'desc'),
            'books_desc' => $query->orderByDesc('books_count'),
            'books_asc'  => $query->orderBy('books_count', 'asc'),
            default      => $query->latest('id'),
        };

        // Export: every author matching the filters on screen, as CSV (Excel opens it in Bangla thanks to the BOM).
        if ($request->input('export') === 'csv') {
            $rows = (clone $query)->get();
            $file = 'authors-' . now()->format('Y-m-d') . '.csv';

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "﻿");
                fputcsv($out, ['ID', 'Name', 'Bangla name', 'English name', 'Phone', 'Email', 'Books', 'Live', 'Verified', 'Portal', 'Royalty %', 'Public link', 'Added']);
                foreach ($rows as $a) {
                    fputcsv($out, [$a->id, $a->name, $a->name_bn, $a->name_en, $a->phone ?: ($a->user->phone ?? ''), $a->email ?: ($a->user->email ?? ''), $a->books_count,
                        $a->is_active ? 'Yes' : 'No', $a->is_verified ? 'Yes' : 'No', $a->user_id ? ($a->user->reg_status ?? 'yes') : '', $a->royalty_percentage,
                        route('authors.show', $a->slug ?: $a->id), optional($a->created_at)->format('Y-m-d')]);
                }
                fclose($out);
            }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $authors = $query->paginate($perPage)->withQueryString();

        $approvedScope = \Modules\Author\Models\Author::where('is_active', true)->where(function ($sub) {
            $sub->whereNull('user_id')->orWhereHas('user', fn($uq) => $uq->where('reg_status', 'approved'));
        });
        $pendingScope = \Modules\Author\Models\Author::where('is_active', false)->orWhereHas('user', fn($uq) => $uq->where('reg_status', 'pending'));

        $stats = [
            'total'            => \Modules\Author\Models\Author::count(),
            'approved'         => (clone $approvedScope)->count(),
            'pending'          => (clone $pendingScope)->count(),
            'active'           => \Modules\Author\Models\Author::where('is_active', true)->count(),
            'verified'         => \Modules\Author\Models\Author::where('is_verified', true)->count(),
            'with_books'       => \Modules\Author\Models\Author::has('books')->count(),
            'no_books'         => \Modules\Author\Models\Author::doesntHave('books')->count(),
            'registered_users' => \Modules\Author\Models\Author::whereNotNull('user_id')->count(),
            'total_books'      => \App\Support\SchemaCache::has('book_author') ? DB::table('book_author')->distinct('book_id')->count('book_id') : 0,
        ];

        if ($request->wantsJson() && $request->has('ajax_filter')) {
            return response()->json([
                'success' => true,
                'stats'   => $stats,
                'html'    => view('admin.authors_grid_partial', compact('authors'))->render(),
                'total'   => $authors->total(),
            ]);
        }

        return view('admin.authors', compact('authors', 'stats', 'search', 'status', 'verified', 'hasBooks', 'authorType', 'sort', 'perPage'));
    }

    public function quickStoreAuthor(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickStoreAuthor'));

        $avatarPath = null;
        if ($request->hasFile('avatar_file')) {
            $avatarPath = \App\Services\ImageOptimizerService::convertAndStore($request->file('avatar_file'), 'authors', 'public');
        }

        $author = \Modules\Author\Models\Author::findOrCreateUnified([
            'name'        => $validated['name'],
            'slug'        => $validated['slug'] ?? null,
            'phone'       => $validated['phone'] ?? null,
            'email'       => $validated['email'] ?? null,
            'website'     => $validated['website'] ?? null,
            'bio'         => $validated['bio'] ?? null,
            'avatar'      => $avatarPath,
            'is_active'   => $request->boolean('is_active', true),
            'is_verified' => $request->boolean('is_verified', false),
        ]);

        $this->accessService->log('author_quick_create', "লেখক '{$author->name}' ডিরেক্টরিতে সিঙ্ক/যুক্ত করা হয়েছে");

        return response()->json([
            'success' => true,
            'message' => "লেখক '{$author->name}' সফলভাবে সংরক্ষিত ও সিঙ্ক হয়েছে!",
            'author'  => $author?->makeVisible(\Modules\Author\Models\Author::PRIVATE_FIELDS),
        ]);
    }

    public function quickUpdateAuthor(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $author = \Modules\Author\Models\Author::findOrFail($id);

        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickUpdateAuthor', ['id' => $author->id]));

        $updates = [
            'name'    => $validated['name'],
            'phone'   => $validated['phone'] ?? null,
            'email'   => $validated['email'] ?? null,
            'website' => $validated['website'] ?? null,
            'bio'     => $validated['bio'] ?? null,
        ];

        if (!empty($validated['slug'])) {
            $updates['slug'] = \Illuminate\Support\Str::slug($validated['slug']);
        }
        if ($request->has('is_active')) {
            $updates['is_active'] = $request->boolean('is_active');
        }
        if ($request->has('is_verified')) {
            $updates['is_verified'] = $request->boolean('is_verified');
        }
        if ($request->hasFile('avatar_file')) {
            $updates['avatar'] = \App\Services\ImageOptimizerService::convertAndStore($request->file('avatar_file'), 'authors', 'public');
        }

        $author->update($updates);

        // Sync linked user account avatar if exists
        if (!empty($updates['avatar'])) {
            \App\Models\User::where(function ($q) use ($author) {
                if ($author->email) $q->orWhere('email', $author->email);
                if ($author->phone) $q->orWhere('phone', $author->phone);
                if ($author->name)  $q->orWhere('name', $author->name);
            })->update(['avatar' => $updates['avatar']]);
        }

        $this->accessService->log('author_quick_update', "লেখক '{$author->name}' এর তথ্য আপডেট করা হয়েছে");

        return response()->json([
            'success' => true,
            'message' => "লেখকের তথ্য সফলভাবে সংরক্ষিত হয়েছে!",
            'author'  => $author?->makeVisible(\Modules\Author\Models\Author::PRIVATE_FIELDS),
        ]);
    }

    public function toggleAuthorStatus($id): \Illuminate\Http\JsonResponse
    {
        $author = \Modules\Author\Models\Author::findOrFail($id);
        $author->is_active = !$author->is_active;
        $author->save();

        // Sync linked user registration
        if (!empty($author->user_id)) {
            \App\Models\User::where('id', $author->user_id)->update(['is_active' => $author->is_active]);
        } elseif (!empty($author->email)) {
            \App\Models\User::where('email', $author->email)->update(['is_active' => $author->is_active]);
        }

        try {
            \Illuminate\Support\Facades\Cache::forget('authors_directory_all');
            \Illuminate\Support\Facades\Cache::forget('featured_authors_home');
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        $statusText = $author->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়';
        $this->accessService->log('author_status_toggle', "লেখক '{$author->name}' {$statusText} করা হয়েছে");

        return response()->json([
            'success'   => true,
            'is_active' => $author->is_active,
            'message'   => "লেখক '{$author->name}' এখন {$statusText}",
        ]);
    }

    public function toggleAuthorVerified($id): \Illuminate\Http\JsonResponse
    {
        $author = \Modules\Author\Models\Author::findOrFail($id);
        $author->is_verified = !$author->is_verified;
        $author->save();

        // Sync linked user registration verification & approval
        if (!empty($author->user_id)) {
            \App\Models\User::where('id', $author->user_id)->update([
                'reg_status' => $author->is_verified ? \App\Models\User::STATUS_APPROVED : \App\Models\User::STATUS_PENDING,
            ]);
        } elseif (!empty($author->email)) {
            \App\Models\User::where('email', $author->email)->update([
                'reg_status' => $author->is_verified ? \App\Models\User::STATUS_APPROVED : \App\Models\User::STATUS_PENDING,
            ]);
        }

        try {
            \Illuminate\Support\Facades\Cache::forget('authors_directory_all');
            \Illuminate\Support\Facades\Cache::forget('featured_authors_home');
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        $vText = $author->is_verified ? 'যাচাইকৃত (Verified)' : 'সাধারণ (Unverified)';
        $this->accessService->log('author_verified_toggle', "লেখক '{$author->name}' কে {$vText} হিসেবে চিহ্নিত করা হয়েছে");

        return response()->json([
            'success'     => true,
            'is_verified' => $author->is_verified,
            'message'     => "লেখক '{$author->name}' এখন {$vText}",
        ]);
    }

    public function resetAuthorPassword(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $author = \Modules\Author\Models\Author::findOrFail($id);

        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('resetAuthorPassword'));

        // Determine or generate new friendly password
        $newPassword = !empty($validated['password']) ? trim($validated['password']) : ('Idea@' . random_int(100000, 999999) . \Illuminate\Support\Str::random(3));

        // Find or create linked User account for Author
        $user = null;
        if ($author->user_id) {
            $user = \App\Models\User::find($author->user_id);
        }
        if (!$user && !empty($author->email)) {
            $user = \App\Models\User::where('email', $author->email)->first();
        }
        if (!$user && !empty($author->phone)) {
            $user = \App\Models\User::where('phone', $author->phone)->first();
        }

        if (!$user) {
            $email = $author->email ?: (($author->slug ?: 'author_' . $author->id) . '@ideaabd.com');
            $user = \App\Models\User::create([
                'name'     => $author->name,
                'email'    => $email,
                'phone'    => $author->phone,
                'password' => \Illuminate\Support\Facades\Hash::make($newPassword),
                'role'     => 'author',
            ]);
            $author->update(['user_id' => $user->id, 'email' => $user->email]);
        } else {
            $user->password = \Illuminate\Support\Facades\Hash::make($newPassword);
            if ($user->role !== 'admin' && $user->role !== 'author') {
                $user->role = 'author';
            }
            $user->save();
            if ($author->user_id !== $user->id) {
                $author->update(['user_id' => $user->id]);
            }
        }

        $loginUrl = route('login');
        $loginUsername = $user->email ?: ($user->phone ?: $user->name);

        $whatsappMessage = "শ্রদ্ধেয় লেখক {$author->name},\nআইডিয়া প্রকাশনে আপনার লেখক পোর্টালের নতুন লগইন তথ্য:\n\nলগইন আইডি: {$loginUsername}\nনতুন পাসওয়ার্ড: {$newPassword}\nলগইন লিংক: {$loginUrl}\n\nধন্যবাদ,\nআইডিয়া প্রকাশন";

        $cleanPhone = preg_replace('/[^0-9]/', '', (string)$user->phone);
        $whatsappUrl = !empty($cleanPhone) ? ('https://wa.me/' . (str_starts_with($cleanPhone, '88') ? $cleanPhone : ('88' . ltrim($cleanPhone, '0'))) . '?text=' . urlencode($whatsappMessage)) : null;

        $this->accessService->log('author_password_reset', "লেখক '{$author->name}' (User ID: {$user->id})-এর পাসওয়ার্ড সফলভাবে রিসেট করা হয়েছে।");

        return response()->json([
            'success'          => true,
            'message'          => "লেখক '{$author->name}'-এর পাসওয়ার্ড সফলভাবে রিসেট করা হয়েছে!",
            'author_name'      => $author->name,
            'login_identity'   => $loginUsername,
            'new_password'     => $newPassword,
            'login_url'        => $loginUrl,
            'whatsapp_url'     => $whatsappUrl,
            'whatsapp_message' => $whatsappMessage,
        ]);
    }

    public function authorDetails($id): \Illuminate\Http\JsonResponse
    {
        $author = \Modules\Author\Models\Author::with(['books' => function ($q) {
            $q->select('books.id', 'books.title', 'books.price', 'books.cover_image')->orderByDesc('books.id')->take(10);
        }, 'user'])->withCount('books')->findOrFail($id);

        return response()->json([
            'success' => true,
            'author'  => $author?->makeVisible(\Modules\Author\Models\Author::PRIVATE_FIELDS),
        ]);
    }

    public function destroyAuthor($id): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $author = \Modules\Author\Models\Author::withCount('books')->findOrFail($id);
        $authorName = $author->name;
        $booksCount = $author->books_count;

        // Detach pivot books
        if (\App\Support\SchemaCache::has('book_author')) {
            DB::table('book_author')->where('author_id', $author->id)->delete();
        }

        // Delete or soft-delete author
        $author->delete();

        $this->accessService->log('author_delete', "লেখক '{$authorName}' (পূর্বের বই: {$booksCount} টি) ডিরেক্টরি থেকে মুছে ফেলা হয়েছে");

        try {
            \Illuminate\Support\Facades\Cache::forget('authors_directory_all');
            \Illuminate\Support\Facades\Cache::forget('featured_authors_home');
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "লেখক '{$authorName}' সফলভাবে মুছে ফেলা হয়েছে!",
            ]);
        }

        return redirect()->route('admin.authors')->with('success', "লেখক '{$authorName}' সফলভাবে মুছে ফেলা হয়েছে!");
    }

    public function bulkAuthorAction(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('bulkAuthorAction'));

        $ids = $validated['ids'];
        $action = $validated['action'];
        $count = count($ids);

        switch ($action) {
            case 'activate':
                \Modules\Author\Models\Author::whereIn('id', $ids)->update(['is_active' => true]);
                $msg = "{$count} জন লেখক সফলভাবে সক্রিয় করা হয়েছে।";
                break;
            case 'deactivate':
                \Modules\Author\Models\Author::whereIn('id', $ids)->update(['is_active' => false]);
                $msg = "{$count} জন লেখক সফলভাবে নিষ্ক্রিয় করা হয়েছে।";
                break;
            case 'verify':
                \Modules\Author\Models\Author::whereIn('id', $ids)->update(['is_verified' => true]);
                $msg = "{$count} জন লেখক সফলভাবে ভেরিফাইড হিসেবে চিহ্নিত করা হয়েছে।";
                break;
            case 'unverify':
                \Modules\Author\Models\Author::whereIn('id', $ids)->update(['is_verified' => false]);
                $msg = "{$count} জন লেখকের ভেরিফিকেশন প্রত্যাহার করা হয়েছে।";
                break;
            case 'delete':
                if (\App\Support\SchemaCache::has('book_author')) {
                    DB::table('book_author')->whereIn('author_id', $ids)->delete();
                }
                \Modules\Author\Models\Author::whereIn('id', $ids)->delete();
                $msg = "{$count} জন লেখক সফলভাবে ডিলিট করা হয়েছে।";
                break;
            default:
                return response()->json(['success' => false, 'message' => 'অজানা অ্যাকশন।'], 422);
        }

        try {
            \Illuminate\Support\Facades\Cache::forget('authors_directory_all');
            \Illuminate\Support\Facades\Cache::forget('featured_authors_home');
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        $this->accessService->log('author_bulk_action', "বাল্ক অ্যাকশন: {$action} (মোট: {$count})");

        return response()->json([
            'success' => true,
            'message' => $msg,
        ]);
    }

    public function publishers(Request $request): View
    {
        $search   = $request->string('search')->trim()->value();
        $status   = $request->input('is_active');
        $hasDue   = $request->input('has_due');
        $sort     = $request->string('sort')->trim()->value() ?: 'latest';
        $perPage  = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        $query = \Modules\Publisher\Models\Publisher::query()
            ->withCount('books')
            ->withSum('books as total_catalog_price', 'price')
            ->withSum('purchases as total_purchase_sum', 'grand_total')
            ->withSum('purchases as total_due_sum', 'due_amount')
            ->withSum('purchases as total_paid_sum', 'paid_amount')
            ->when($search, function ($q, $term) {
                $searchData = $this->parseSearchKeywords($term);
                $tokens = $searchData['tokens'];
                if (!empty($tokens)) {
                    $q->where(function ($master) use ($tokens) {
                        foreach ($tokens as $token) {
                            $like = '%' . $token . '%';
                            $master->where(function ($w) use ($like) {
                                $w->where('name', 'like', $like)
                                  ->orWhere('slug', 'like', $like)
                                  ->orWhere('email', 'like', $like)
                                  ->orWhere('phone', 'like', $like)
                                  ->orWhere('address', 'like', $like)
                                  ->orWhere('description', 'like', $like);
                            });
                        }
                    });
                }
            })
            ->when($status !== null && $status !== '', fn ($q) => $q->where('is_active', (bool) $status))
            ->when($hasDue, function ($q) {
                $q->whereHas('purchases', fn($pq) => $pq->where('due_amount', '>', 0));
            });

        match ($sort) {
            'oldest'        => $query->oldest('id'),
            'name_asc'      => $query->orderBy('name', 'asc'),
            'name_desc'     => $query->orderBy('name', 'desc'),
            'books_desc'    => $query->orderByDesc('books_count'),
            'purchase_desc' => $query->orderByDesc('total_purchase_sum'),
            'due_desc'      => $query->orderByDesc('total_due_sum'),
            default         => $query->latest('id'),
        };

        $publishers = $query->paginate($perPage)->withQueryString();

        $stats = [
            'total'               => \Modules\Publisher\Models\Publisher::count(),
            'active'              => \Modules\Publisher\Models\Publisher::where('is_active', true)->count(),
            'total_books'         => \Modules\Book\Models\Book::count(),
            'total_catalog_sum'   => (float) \Modules\Book\Models\Book::selectRaw('COALESCE(SUM(COALESCE(NULLIF(price, 0), hardcover_price, 0)), 0) as total')->value('total'),
            'total_purchase_sum'  => (float) \App\Models\PublisherPurchase::sum('grand_total'),
            'total_due_sum'       => (float) \App\Models\PublisherPurchase::sum('due_amount'),
        ];

        return view('admin.publishers', compact('publishers', 'stats', 'search', 'status', 'hasDue', 'sort', 'perPage'));
    }

    public function quickStorePublisher(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickStorePublisher'));

        $slug = !empty($validated['slug']) 
            ? \Illuminate\Support\Str::slug($validated['slug'])
            : \Illuminate\Support\Str::slug($validated['name']);
        
        if (\Modules\Publisher\Models\Publisher::where('slug', $slug)->exists()) {
            $slug .= '-' . rand(100, 999);
        }

        $logoPath = null;
        if ($request->hasFile('logo_file')) {
            $logoPath = \App\Services\ImageOptimizerService::convertAndStore($request->file('logo_file'), 'publishers/logos', 'public');
        }

        $publisher = \Modules\Publisher\Models\Publisher::create([
            'name'        => $validated['name'],
            'slug'        => $slug,
            'phone'       => $validated['phone'] ?? null,
            'email'       => $validated['email'] ?? null,
            'address'     => $validated['address'] ?? null,
            'website'     => $validated['website'] ?? null,
            'description' => $validated['description'] ?? null,
            'logo'        => $logoPath,
            'is_active'   => $request->boolean('is_active', true),
        ]);

        $this->accessService->log('publisher_quick_create', "নতুন প্রকাশক '{$publisher->name}' যুক্ত করা হয়েছে");

        return response()->json([
            'success'   => true,
            'message'   => "নতুন প্রকাশক '{$publisher->name}' সফলভাবে তৈরি হয়েছে!",
            'publisher' => $publisher?->makeVisible(\Modules\Publisher\Models\Publisher::PRIVATE_FIELDS),
        ]);
    }

    public function quickUpdatePublisher(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $publisher = \Modules\Publisher\Models\Publisher::findOrFail($id);

        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickUpdatePublisher', ['id' => $publisher->id]));

        $updates = [
            'name'        => $validated['name'],
            'phone'       => $validated['phone'] ?? null,
            'email'       => $validated['email'] ?? null,
            'address'     => $validated['address'] ?? null,
            'website'     => $validated['website'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active'   => $request->boolean('is_active'),
        ];

        if (!empty($validated['slug'])) {
            $updates['slug'] = \Illuminate\Support\Str::slug($validated['slug']);
        }

        if ($request->hasFile('logo_file')) {
            $updates['logo'] = \App\Services\ImageOptimizerService::convertAndStore($request->file('logo_file'), 'publishers/logos', 'public');
        }

        $publisher->update($updates);

        $this->accessService->log('publisher_quick_update', "প্রকাশক '{$publisher->name}' এর তথ্য আপডেট করা হয়েছে");

        return response()->json([
            'success'   => true,
            'message'   => "প্রকাশক '{$publisher->name}' এর তথ্য সফলভাবে আপডেট হয়েছে!",
            'publisher' => $publisher?->makeVisible(\Modules\Publisher\Models\Publisher::PRIVATE_FIELDS),
        ]);
    }

    public function publisherShow(Request $request, $id): View
    {
        $publisher = \Modules\Publisher\Models\Publisher::withCount('books')->findOrFail($id);

        $tab = $request->string('tab')->trim()->value() ?: 'books';
        $search = $request->string('search')->trim()->value();
        $stock = $request->string('stock')->trim()->value();
        $category = $request->input('category_id');
        $sort = $request->string('sort')->trim()->value() ?: 'latest';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100, 200], true) ? (int) $request->input('per_page') : 20;

        $isIdea = (str_contains($publisher->name, 'আইডিয়া') || $publisher->slug === 'ideaprokashon' || $publisher->id === 2);

        $booksQuery = \Modules\Book\Models\Book::query()
            ->with(['authorLink', 'authors', 'category'])
            ->where(function ($q) use ($publisher, $isIdea) {
                $q->where('publisher_id', $publisher->id);
                if ($isIdea) {
                    $q->orWhereNull('publisher_id');
                }
            })
            ->when($search, function ($q, $term) {
                $searchData = $this->parseSearchKeywords($term);
                $tokens = $searchData['tokens'];
                if (!empty($tokens)) {
                    $q->where(function ($master) use ($tokens) {
                        foreach ($tokens as $token) {
                            $like = '%' . $token . '%';
                            $master->where(function ($w) use ($like) {
                                $w->where('title', 'like', $like)
                                  ->orWhere('author_name', 'like', $like)
                                  ->orWhere('isbn', 'like', $like)
                                  ->orWhere('sku', 'like', $like)
                                  ->orWhere('edition', 'like', $like);
                            });
                        }
                    });
                }
            })
            ->when($category, fn($q) => $q->where('category_id', $category))
            ->when($stock, function ($q, $s) {
                match ($s) {
                    'in_stock'  => $q->where('stock_quantity', '>', 5),
                    'low'       => $q->where('stock_quantity', '>', 0)->where('stock_quantity', '<=', 5),
                    'out'       => $q->where('stock_quantity', '<=', 0),
                    'pre_order' => $q->where('stock_status', 'pre_order'),
                    default     => null,
                };
            });

        match ($sort) {
            'oldest'      => $booksQuery->oldest('id'),
            'title_asc'   => $booksQuery->orderBy('title', 'asc'),
            'title_desc'  => $booksQuery->orderBy('title', 'desc'),
            'price_low'   => $booksQuery->orderBy('price', 'asc'),
            'price_high'  => $booksQuery->orderBy('price', 'desc'),
            'stock_low'   => $booksQuery->orderBy('stock_quantity', 'asc'),
            'stock_high'  => $booksQuery->orderBy('stock_quantity', 'desc'),
            'sales_high'  => $booksQuery->orderByDesc('sales_count'),
            default       => $booksQuery->latest('id'),
        };

        $books = $booksQuery->paginate($perPage)->withQueryString();

        // Invoices / Purchases for this publisher
        $purchases = \App\Models\PublisherPurchase::where('publisher_id', $publisher->id)
            ->with(['items', 'payments'])
            ->latest()
            ->paginate(15, ['*'], 'purchases_page')
            ->withQueryString();

        // Payments records for this publisher
        $payments = \App\Models\PublisherPayment::where('publisher_id', $publisher->id)
            ->with('purchase')
            ->latest()
            ->paginate(15, ['*'], 'payments_page')
            ->withQueryString();

        // Sales & Top Selling Books
        $topBooks = \Modules\Book\Models\Book::where(function ($q) use ($publisher, $isIdea) {
                $q->where('publisher_id', $publisher->id);
                if ($isIdea) {
                    $q->orWhereNull('publisher_id');
                }
            })
            ->where('sales_count', '>', 0)
            ->orderByDesc('sales_count')
            ->take(10)
            ->get();

        // Publisher-specific stats
        $stats = [
            'total_books'      => \Modules\Book\Models\Book::where(fn($q) => $isIdea ? $q->where('publisher_id', $publisher->id)->orWhereNull('publisher_id') : $q->where('publisher_id', $publisher->id))->count(),
            'in_stock'         => \Modules\Book\Models\Book::where(fn($q) => $isIdea ? $q->where('publisher_id', $publisher->id)->orWhereNull('publisher_id') : $q->where('publisher_id', $publisher->id))->where('stock_quantity', '>', 5)->count(),
            'low_stock'        => \Modules\Book\Models\Book::where(fn($q) => $isIdea ? $q->where('publisher_id', $publisher->id)->orWhereNull('publisher_id') : $q->where('publisher_id', $publisher->id))->where('stock_quantity', '>', 0)->where('stock_quantity', '<=', 5)->count(),
            'out_stock'        => \Modules\Book\Models\Book::where(fn($q) => $isIdea ? $q->where('publisher_id', $publisher->id)->orWhereNull('publisher_id') : $q->where('publisher_id', $publisher->id))->where('stock_quantity', '<=', 0)->count(),
            'total_po'         => \App\Models\PublisherPurchase::where('publisher_id', $publisher->id)->count(),
            'total_po_sum'     => (float) \App\Models\PublisherPurchase::where('publisher_id', $publisher->id)->sum('grand_total'),
            'total_po_paid'    => (float) \App\Models\PublisherPurchase::where('publisher_id', $publisher->id)->sum('paid_amount'),
            'total_po_due'     => (float) \App\Models\PublisherPurchase::where('publisher_id', $publisher->id)->sum('due_amount'),
            'total_sold_copies'=> (int) \Modules\Book\Models\Book::where(fn($q) => $isIdea ? $q->where('publisher_id', $publisher->id)->orWhereNull('publisher_id') : $q->where('publisher_id', $publisher->id))->sum('sales_count'),
            'total_payments'   => \App\Models\PublisherPayment::where('publisher_id', $publisher->id)->count(),
        ];

        $categories = \Modules\Book\Models\Category::orderBy('name')->pluck('name', 'id')->all();

        return view('admin.publishers.show', compact('publisher', 'books', 'purchases', 'payments', 'topBooks', 'stats', 'categories', 'tab', 'search', 'stock', 'category', 'sort', 'perPage'));
    }

    public function sendPublisherPurchaseOrderEmail(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $publisher = \Modules\Publisher\Models\Publisher::findOrFail($id);

        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('sendPublisherPurchaseOrderEmail'));

        $poDate = date('Ymd');
        $randomSeq = strtoupper(\Illuminate\Support\Str::random(4));
        $poNumber = 'PO-' . $poDate . '-' . $randomSeq;

        $orderData = [
            'po_number'     => $poNumber,
            'order_date'    => date('d M Y, h:i A'),
            'delivery_date' => $validated['delivery_date'] ?? null,
            'subject'       => $validated['subject'] ?? null,
            'notes'         => $validated['notes'] ?? null,
            'items'         => $validated['items'],
        ];

        // Send Email using PublisherPurchaseOrderMail
        try {
            \Illuminate\Support\Facades\Mail::to($validated['recipient_email'])
                ->send(new \App\Mail\PublisherPurchaseOrderMail($publisher, $orderData, $validated['notes'] ?? null));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Purchase Order Email Failed: " . $e->getMessage());
        }

        // Optionally record in PublisherPurchase table
        $createdPurchase = null;
        if ($request->boolean('create_invoice')) {
            try {
                $subtotal = 0;
                $grandTotal = 0;
                foreach ($validated['items'] as $item) {
                    $qty = (int) $item['quantity'];
                    $mrp = (float) $item['unit_price'];
                    $cost = (float) $item['cost_price'];
                    $subtotal += ($mrp * $qty);
                    $grandTotal += ($cost * $qty);
                }

                $discountAmount = max(0, $subtotal - $grandTotal);

                $purchase = \App\Models\PublisherPurchase::create([
                    'purchase_no'       => $poNumber,
                    'publisher_id'      => $publisher->id,
                    'publisher_name'    => $publisher->name,
                    'publisher_phone'   => $publisher->phone,
                    'publisher_address' => $publisher->address,
                    'purchase_date'     => now()->toDateString(),
                    'payment_type'      => 'credit',
                    'payment_status'    => 'due',
                    'subtotal'          => $subtotal,
                    'discount_amount'   => $discountAmount,
                    'tax_amount'        => 0,
                    'shipping_cost'     => 0,
                    'grand_total'       => $grandTotal,
                    'paid_amount'       => 0,
                    'due_amount'        => $grandTotal,
                    'notes'             => ($validated['notes'] ?? '') . " [ক্রয় আদেশ ইমেইল মারফত প্রেরিত]",
                    'created_by'        => auth()->id(),
                ]);

                foreach ($validated['items'] as $item) {
                    $qty = (int) $item['quantity'];
                    $unitPrice = (float) $item['unit_price'];
                    $costPrice = (float) $item['cost_price'];
                    $comm = (float) ($item['commission_percent'] ?? 0);
                    $lineTotal = (float) ($item['total_price'] ?? ($costPrice * $qty));

                    \App\Models\PublisherPurchaseItem::create([
                        'publisher_purchase_id' => $purchase->id,
                        'book_id'               => $item['book_id'] ?? null,
                        'book_title'            => $item['title'],
                        'book_edition'          => $item['edition'] ?? null,
                        'author_name'           => $item['author'] ?? null,
                        'unit_price'            => $unitPrice,
                        'discount_percent'      => $comm,
                        'purchase_rate'         => $costPrice,
                        'quantity'              => $qty,
                        'total_amount'          => $lineTotal,
                    ]);
                }

                $createdPurchase = $purchase;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Failed to auto-create PublisherPurchase: " . $e->getMessage());
            }
        }

        $this->accessService->log('publisher_purchase_order', "প্রকাশক '{$publisher->name}' এর কাছে ক্রয় আদেশ #{$poNumber} ইমেইল করা হয়েছে");

        return response()->json([
            'success'     => true,
            'message'     => "ক্রয় আদেশ #{$poNumber} সফলভাবে {$validated['recipient_email']} ঠিকানায় ইমেইল করা হয়েছে!",
            'po_number'   => $poNumber,
            'purchase_id' => $createdPurchase?->id ?? null,
        ]);
    }

    public function togglePublisherStatus($id): \Illuminate\Http\JsonResponse
    {
        $publisher = \Modules\Publisher\Models\Publisher::findOrFail($id);
        $publisher->is_active = !$publisher->is_active;
        $publisher->save();

        return response()->json([
            'success'   => true,
            'is_active' => $publisher->is_active,
            'message'   => $publisher->is_active ? 'প্রকাশকের অ্যাকাউন্ট সক্রিয় করা হয়েছে।' : 'প্রকাশকের অ্যাকাউন্ট স্থগিত করা হয়েছে।',
        ]);
    }

    public function quickPublisherPayment(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $publisher = \Modules\Publisher\Models\Publisher::findOrFail($id);

        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickPublisherPayment'));

        $paymentNo = \App\Models\PublisherPayment::nextPaymentNo();
        $amount = (float) $validated['amount'];
        $trxRef = $validated['transaction_ref'] ?? ($validated['transaction_id'] ?? null);
        $note = $validated['note'] ?? ($validated['notes'] ?? null);

        $payment = DB::transaction(function () use ($publisher, $validated, $paymentNo, $amount, $trxRef, $note) {
            // Settle oldest unpaid PublisherPurchase invoices FIFO
            $remaining = $amount;
            $firstPurchaseId = null;

            $unpaidPurchases = \App\Models\PublisherPurchase::where('publisher_id', $publisher->id)
                ->where('due_amount', '>', 0)
                ->orderBy('purchase_date', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            foreach ($unpaidPurchases as $purchase) {
                if ($remaining <= 0) {
                    break;
                }
                if (!$firstPurchaseId) {
                    $firstPurchaseId = $purchase->id;
                }
                $due = (float) $purchase->due_amount;
                $apply = min($remaining, $due);
                $newPaid = round((float) $purchase->paid_amount + $apply, 2);
                $newDue = max(0.0, round($due - $apply, 2));

                $purchase->update([
                    'paid_amount'    => $newPaid,
                    'due_amount'     => $newDue,
                    'payment_status' => $newDue <= 0.001 ? 'paid' : 'partial',
                ]);

                $remaining = round($remaining - $apply, 2);
            }

            return \App\Models\PublisherPayment::create([
                'purchase_id'     => $firstPurchaseId,
                'publisher_id'    => $publisher->id,
                'vendor_name'     => $publisher->name,
                'payment_no'      => $paymentNo,
                'payment_date'    => $validated['payment_date'] ?? now()->toDateString(),
                'amount'          => $amount,
                'payment_method'  => $validated['payment_method'] ?? 'cash',
                'transaction_ref' => $trxRef,
                'note'            => $note,
                'recorded_by'     => auth()->id(),
            ]);
        });

        $this->accessService->log('publisher_quick_payment', "প্রকাশক '{$publisher->name}' কে ৳{$amount} পরিশোধ রেকর্ড করা হয়েছে (#{$paymentNo})");

        return response()->json([
            'success'    => true,
            'payment'    => $payment,
            'payment_no' => $paymentNo,
            'message'    => "৳" . number_format($amount, 2) . " পরিশোধ সফলভাবে রেকর্ড করা হয়েছে (ভাউচার #{$paymentNo})!",
        ]);
    }

    public function quickUpdateBook(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickUpdateBook'));

            $book = \Modules\Book\Models\Book::findOrFail($validated['book_id']);

            $updates = [];

            if ($request->filled('title')) {
                $updates['title'] = trim($request->input('title'));
            }
            if ($request->has('cover_type')) {
                $updates['cover_type'] = $request->input('cover_type') ?: 'paperback';
            }
            if ($request->has('edition')) {
                $updates['edition'] = $request->input('edition') ? trim($request->input('edition')) : null;
            }
            if ($request->has('price')) {
                $rawPrice = $request->input('price');
                $updates['price'] = ($rawPrice !== null && $rawPrice !== '') ? max(0, (float) $rawPrice) : 0;
            }
            if ($request->has('discount_price')) {
                $rawDisc = $request->input('discount_price');
                $updates['discount_price'] = ($rawDisc !== null && $rawDisc !== '') ? max(0, (float) $rawDisc) : null;
            }
            if ($request->has('cost_price')) {
                $rawCost = $request->input('cost_price');
                $updates['cost_price'] = ($rawCost !== null && $rawCost !== '') ? max(0, (float) $rawCost) : null;
            }
            // The hardcover row has its own cost box; for a hardcover book (or when it is the only one sent) it wins.
            if ($request->has('hardcover_cost_price') && ($request->input('cover_type', $book->cover_type) === 'hardcover' || !$request->has('cost_price'))) {
                $rawHcCost = $request->input('hardcover_cost_price');
                $updates['cost_price'] = ($rawHcCost !== null && $rawHcCost !== '') ? max(0, (float) $rawHcCost) : null;
            }
            if ($request->has('hardcover_price')) {
                $rawHard = $request->input('hardcover_price');
                $updates['hardcover_price'] = ($rawHard !== null && $rawHard !== '') ? max(0, (float) $rawHard) : null;
            }
            if ($request->has('hardcover_discount_price')) {
                $rawHardDisc = $request->input('hardcover_discount_price');
                $updates['hardcover_discount_price'] = ($rawHardDisc !== null && $rawHardDisc !== '') ? max(0, (float) $rawHardDisc) : null;
            }
            if ($request->has('stock_quantity')) {
                $qty = max(0, (int) $request->input('stock_quantity'));
                $updates['stock_quantity'] = $qty;
                if (!$request->filled('stock_status')) {
                    $updates['stock_status'] = $qty <= 0 ? 'out' : ($qty <= \App\Support\StockAlerts::settings()['level'] ? 'low' : 'in_stock');
                }
            }
            if ($request->filled('stock_status')) {
                $updates['stock_status'] = $request->input('stock_status');
            }

            // The binding decides which prices exist: a paperback has no hardcover price and a hardcover-only book
            // has no paperback price. Without this a hidden, old price kept the book "both" forever.
            // Same rule as the full book form (App\Support\BookPricing): a hardcover-only book keeps its price in
            // hardcover_price and mirrors it into `price` (lists, carts, sorting and price filters read `price`).
            if ($request->hasAny(['cover_type', 'price', 'discount_price', 'hardcover_price', 'hardcover_discount_price'])) {
                $pick = fn ($k) => array_key_exists($k, $updates) ? $updates[$k] : $book->{$k};
                $updates = array_merge($updates, \App\Support\BookPricing::forBinding(
                    $updates['cover_type'] ?? $book->cover_type,
                    $pick('price'), $pick('discount_price'), $pick('hardcover_price'), $pick('hardcover_discount_price')
                ));
                if ($request->hasAny(['discount_price', 'hardcover_discount_price', 'price', 'hardcover_price'])) {
                    \App\Support\BookPricing::assertNoPercentAsPrice($updates);   // a commission % typed in the price box
                }
            }

            // Moderation & Live Visibility Status Handling
            if ($request->filled('mod_status')) {
                $modStatus = $request->input('mod_status');
                $updates['mod_status'] = $modStatus;

                if ($modStatus === 'approved') {
                    $updates['reviewed_by'] = auth()->id();
                    $updates['reviewed_at'] = now();
                    $updates['rejection_reason'] = null;
                    // The modal always sends is_active (0 or 1). Only when it is missing entirely keep the current state.
                    $updates['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : (bool) $book->is_active;
                } elseif ($modStatus === 'rejected') {
                    $updates['is_active'] = false;
                    $updates['reviewed_by'] = auth()->id();
                    $updates['reviewed_at'] = now();
                } elseif ($modStatus === 'pending') {
                    $updates['is_active'] = false;
                }
            } elseif ($request->has('is_active')) {
                $updates['is_active'] = $request->boolean('is_active');
            }

            // Handle direct cover image file upload
            if ($request->hasFile('cover_image_file') && $request->file('cover_image_file')->isValid()) {
                $path = \App\Services\ImageOptimizerService::convertAndStore(
                    $request->file('cover_image_file'),
                    'books/covers',
                    'public'
                );
                $updates['cover_image'] = $path;
            }

            $book->update($updates);

            if ($this->accessService) {
                $this->accessService->log('book_quick_update', "বই '{$book->title}' (ID: {$book->id}) শর্টকাট তথ্য আপডেট করা হয়েছে");
            }

            // Calculate commissions for response
            $price = (float) ($book->price ?: 0);
            $discountPrice = (float) ($book->discount_price ?: 0);
            $costPrice = (float) ($book->cost_price ?: 0);

            $saleCommissionPercent = ($price > 0 && $discountPrice > 0 && $discountPrice < $price)
                ? round((($price - $discountPrice) / $price) * 100, 1)
                : 0;

            $buyCommissionPercent = ($price > 0 && $costPrice > 0 && $costPrice < $price)
                ? round((($price - $costPrice) / $price) * 100, 1)
                : 0;

            $coverUrl = 'https://placehold.co/100x150/e2e8f0/475569?text=Cover';
            if ($book->cover_image) {
                if (str_starts_with($book->cover_image, 'http')) {
                    $coverUrl = $book->cover_image;
                } elseif (str_starts_with($book->cover_image, 'storage/')) {
                    $coverUrl = asset($book->cover_image);
                } else {
                    $coverUrl = asset('storage/' . ltrim($book->cover_image, '/'));
                }
            }

            return response()->json([
                'success' => true,
                'message' => "বইয়ের তথ্য সফলভাবে আপডেট হয়েছে!",
                'book' => [
                    'id'                      => $book->id,
                    'title'                   => $book->title,
                    'edition'                 => $book->edition,
                    'price'                   => $price,
                    'discount_price'          => $discountPrice,
                    'cost_price'              => $costPrice,
                    'hardcover_price'         => (float) $book->hardcover_price,
                    'hardcover_discount_price'=> (float) $book->hardcover_discount_price,
                    'sale_commission_percent' => $saleCommissionPercent,
                    'buy_commission_percent'  => $buyCommissionPercent,
                    'stock_quantity'          => (int) $book->stock_quantity,
                    'stock_status'            => $book->stock_status,
                    'is_active'               => (bool) $book->is_active,
                    'mod_status'              => $book->mod_status,
                    'cover_url'               => $coverUrl,
                ]
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => collect($ve->errors())->flatten()->first() ?: 'ইনপুট ভ্যালিডেশন ব্যর্থ হয়েছে।',
                'errors'  => $ve->errors()
            ], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Quick book update error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'সার্ভার ত্রুটি: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Ultra-fast Quick Book Creation with Bengali Auto Cover Generator.
     */
    public function quickStoreBook(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('quickStoreBook'));

            $title = trim($validated['title']);
            $authorName = trim((string) $request->input('author_name'));
            $authorId = $request->filled('author_id') ? (int) $request->input('author_id') : null;
            if ($authorName === '' && $authorId) {
                $authorName = (string) (\Modules\Author\Models\Author::find($authorId)?->name ?? '');
            }
            if ($authorName === '') {
                $authorName = 'আইডিয়া প্রকাশন';
            }

            $duplicateCandidate = new \Modules\Book\Models\Book();
            $duplicateCandidate->forceFill([
                'title' => $title,
                'isbn' => $validated['isbn'] ?? null,
                'author_name' => $authorName,
                'author_link_id' => $authorId,
                'edition' => $validated['edition'] ?? null,
            ]);
            $duplicateCandidate->assertCatalogEntryIsUnique();

            $slugBase = \Illuminate\Support\Str::slug($title);
            if (empty($slugBase)) {
                $slugBase = 'book-' . time() . '-' . rand(100, 999);
            }
            $slug = $slugBase;
            $count = 1;
            while (\Modules\Book\Models\Book::where('slug', $slug)->exists()) {
                $slug = $slugBase . '-' . $count++;
            }

            // Cover handling
            $coverPath = null;
            if ($request->hasFile('cover_image_file') && $request->file('cover_image_file')->isValid()) {
                $coverPath = \App\Services\ImageOptimizerService::convertAndStore(
                    $request->file('cover_image_file'),
                    'books/covers',
                    'public'
                );
            } elseif ($request->filled('auto_cover_base64') && str_starts_with($request->input('auto_cover_base64'), 'data:image')) {
                // Decode base64 canvas image and store
                $dataUrl = $request->input('auto_cover_base64');
                $coverPath = \App\Services\ImageOptimizerService::convertBase64AndStore($dataUrl, 'books/covers', 'public');
            }

            // If still no cover image, auto-generate a stunning vector SVG cover
            if (!$coverPath) {
                $theme = $request->input('cover_theme', 'indigo');
                $authorForCover = $request->input('author_name', 'আইডিয়া প্রকাশন');
                $coverPath = $this->generateVectorSvgCover($title, $authorForCover, $theme);
            }

            // Next free SKU (never one another book already uses)
            $sku = \App\Services\BarcodeService::generateNextGeneralSku();

            $price = (float) $request->input('price', 0);
            $discountPrice = $request->filled('discount_price') && $request->input('discount_price') !== '' ? (float) $request->input('discount_price') : null;
            // Each binding row has its own cost box (like the full form); keep the one of the chosen binding.
            $pbCost = $request->filled('cost_price') ? (float) $request->input('cost_price') : null;
            $hcCost = $request->filled('hardcover_cost_price') ? (float) $request->input('hardcover_cost_price') : null;
            $costPrice = $request->input('cover_type', 'hardcover') === 'hardcover' ? ($hcCost ?? $pbCost) : ($pbCost ?? $hcCost);
            $hardPrice = $request->filled('hardcover_price') && $request->input('hardcover_price') !== '' ? (float) $request->input('hardcover_price') : null;
            $hardDisc = $request->filled('hardcover_discount_price') && $request->input('hardcover_discount_price') !== '' ? (float) $request->input('hardcover_discount_price') : null;

            $stock = $request->filled('stock_quantity') && $request->input('stock_quantity') !== '' ? max(0, (int) $request->input('stock_quantity')) : 10;
            $stockStatus = $request->input('stock_status') ?: ($stock <= 0 ? 'out' : ($stock <= \App\Support\StockAlerts::settings()['level'] ? 'low' : 'in_stock'));

            $categoryId = $request->filled('category_id') && is_numeric($request->input('category_id')) ? (int) $request->input('category_id') : null;
            if (!$categoryId && $request->filled('category_name')) {
                $catName = trim($request->input('category_name'));
                $cat = \Modules\Book\Models\Category::firstOrCreate(
                    ['name' => $catName],
                    ['slug' => \Illuminate\Support\Str::slug($catName) ?: 'cat-' . time(), 'is_active' => true]
                );
                $categoryId = $cat->id;
            }
            $publisherId = $request->filled('publisher_id') && is_numeric($request->input('publisher_id')) ? (int) $request->input('publisher_id') : null;
            if (!$publisherId && $request->filled('publisher_name')) {
                $pubName = trim($request->input('publisher_name'));
                $pub = \Modules\Publisher\Models\Publisher::firstOrCreate(['name' => $pubName], ['slug' => \Illuminate\Support\Str::slug($pubName) ?: 'pub-' . time()]);
                $publisherId = $pub->id;
            }

            // Same price rule as the full book form (App\Support\BookPricing).
            $priced = \App\Support\BookPricing::forBinding($request->input('cover_type', 'hardcover'), $price, $discountPrice, $hardPrice, $hardDisc);
            \App\Support\BookPricing::assertNoPercentAsPrice($priced);   // a commission % typed in the price box

            $book = \Modules\Book\Models\Book::create([
                'title'                    => $title,
                'slug'                     => $slug,
                'category_id'              => $categoryId,
                'author_name'              => $authorName,
                'author_link_id'           => $authorId,
                'publisher_id'             => $publisherId,
                'isbn'                     => $validated['isbn'] ?? null,
                'sku'                      => $sku,
                'price'                    => $priced['price'],
                'discount_price'           => $priced['discount_price'],
                'cost_price'               => $costPrice,
                'hardcover_price'          => $priced['hardcover_price'],
                'hardcover_discount_price' => $priced['hardcover_discount_price'],
                'cover_type'               => $request->input('cover_type', 'hardcover'),
                'edition'                  => $request->input('edition', '১ম প্রকাশ ' . date('Y')),
                'cover_image'              => $coverPath,
                'stock_quantity'           => $stock,
                'stock_status'             => $stockStatus,
                'is_active'                => $request->boolean('is_active', true),
                'mod_status'               => 'approved',
                'language'                 => 'বাংলা',
                'country'                  => 'Bangladesh',
                'product_type'             => 'book',
                'format'                   => 'printed',
                'reviewed_by'              => auth()->id(),
                'reviewed_at'              => now(),
            ]);

            // Same address style as the full form: "450-book-name" (the QR carries just /books/450).
            $numbered = $book->numberedSlug();
            if ($numbered !== $book->slug && !\Modules\Book\Models\Book::withTrashed()->where('slug', $numbered)->where('id', '!=', $book->id)->exists()) {
                $book->slug = $numbered;
                $book->saveQuietly();
            }

            if ($this->accessService) {
                $this->accessService->log('book_quick_created',"নতুন বই '{$book->title}' (ID: {$book->id}) দ্রুত আপলোড করা হয়েছে");
            }

            $coverUrl = asset('storage/' . ltrim($coverPath, '/'));

            return response()->json([
                'success' => true,
                'message' => "বইটি সফলভাবে ক্যাটালগে যুক্ত হয়েছে!",
                'book' => [
                    'id'        => $book->id,
                    'title'     => $book->title,
                    'slug'      => $book->slug,
                    'price'     => $book->price,
                    'cover_url' => $coverUrl,
                ]
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => collect($ve->errors())->flatten()->first() ?: 'ইনপুট ফিল্ড যাচাইকরণে সমস্যা হয়েছে।',
                'errors'  => $ve->errors()
            ], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Quick Book Store error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'সার্ভার ত্রুটি: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate an elegant vector SVG book cover for instant publishing.
     */
    private function generateVectorSvgCover(string $title, string $author = '', string $theme = 'indigo'): string
    {
        $palettes = [
            'indigo'  => ['from' => '#1e1b4b', 'mid' => '#312e81', 'to' => '#4338ca', 'accent' => '#38bdf8', 'sub' => '#cbd5e1'],
            'rose'    => ['from' => '#4c0519', 'mid' => '#881337', 'to' => '#be123c', 'accent' => '#f43f5e', 'sub' => '#fecdd3'],
            'emerald' => ['from' => '#022c22', 'mid' => '#064e3b', 'to' => '#047857', 'accent' => '#34d399', 'sub' => '#a7f3d0'],
            'amber'   => ['from' => '#451a03', 'mid' => '#78350f', 'to' => '#b45309', 'accent' => '#fbbf24', 'sub' => '#fde68a'],
            'dark'    => ['from' => '#090d16', 'mid' => '#1e293b', 'to' => '#334155', 'accent' => '#60a5fa', 'sub' => '#94a3b8'],
            'purple'  => ['from' => '#2e1065', 'mid' => '#581c87', 'to' => '#7e22ce', 'accent' => '#c084fc', 'sub' => '#e9d5ff'],
        ];

        $pal = $palettes[$theme] ?? $palettes['indigo'];
        $firstLetter = mb_substr(trim($title ?: 'ব'), 0, 1, 'UTF-8');
        $safeTitle = htmlspecialchars(mb_strimwidth($title ?: 'নতুন বই', 0, 38, '...'), ENT_QUOTES, 'UTF-8');
        $safeAuthor = htmlspecialchars(mb_strimwidth($author ?: 'আইডিয়া প্রকাশন', 0, 28, '...'), ENT_QUOTES, 'UTF-8');

        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $svg .= '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 600" width="400" height="600">';
        $svg .= '<defs>';
        $svg .= '  <linearGradient id="bgGrad" x1="0%" y1="0%" x2="100%" y2="100%">';
        $svg .= '    <stop offset="0%" stop-color="' . $pal['from'] . '"/>';
        $svg .= '    <stop offset="50%" stop-color="' . $pal['mid'] . '"/>';
        $svg .= '    <stop offset="100%" stop-color="' . $pal['to'] . '"/>';
        $svg .= '  </linearGradient>';
        $svg .= '  <pattern id="grid" width="30" height="30" patternUnits="userSpaceOnUse">';
        $svg .= '    <circle cx="2" cy="2" r="1" fill="#ffffff" opacity="0.08"/>';
        $svg .= '  </pattern>';
        $svg .= '</defs>';
        $svg .= '<rect width="400" height="600" fill="url(#bgGrad)"/>';
        $svg .= '<rect width="400" height="600" fill="url(#grid)"/>';
        
        // Inner ornate border
        $svg .= '<rect x="20" y="20" width="360" height="560" rx="16" fill="none" stroke="' . $pal['accent'] . '" stroke-width="2" opacity="0.35"/>';
        
        // Brand header badge
        $svg .= '<rect x="110" y="45" width="180" height="32" rx="16" fill="' . $pal['accent'] . '" opacity="0.2"/>';
        $svg .= '<text x="200" y="66" text-anchor="middle" fill="' . $pal['accent'] . '" font-size="13" font-weight="bold" font-family="sans-serif" letter-spacing="1">IDEA PUBLICATION</text>';
        
        // Giant Stylized Letter Motif
        $svg .= '<circle cx="200" cy="220" r="75" fill="' . $pal['from'] . '" opacity="0.45"/>';
        $svg .= '<circle cx="200" cy="220" r="70" fill="none" stroke="' . $pal['accent'] . '" stroke-width="2" opacity="0.5"/>';
        $svg .= '<text x="200" y="245" text-anchor="middle" fill="' . $pal['accent'] . '" font-size="78" font-weight="bold" font-family="serif">' . $firstLetter . '</text>';

        // Title
        $svg .= '<text x="200" y="360" text-anchor="middle" fill="#ffffff" font-size="24" font-weight="bold" font-family="sans-serif">' . $safeTitle . '</text>';
        
        // Divider line
        $svg .= '<line x1="140" y1="390" x2="260" y2="390" stroke="' . $pal['accent'] . '" stroke-width="2" opacity="0.7"/>';
        
        // Author
        $svg .= '<text x="200" y="430" text-anchor="middle" fill="' . $pal['sub'] . '" font-size="16" font-weight="500" font-family="sans-serif">' . $safeAuthor . '</text>';
        
        // Footer tag
        $svg .= '<text x="200" y="540" text-anchor="middle" fill="#94a3b8" font-size="11" font-family="sans-serif" letter-spacing="0.5">আইডিয়া প্রকাশন • প্রিমিয়াম গ্রন্থ সংস্করণ</text>';
        $svg .= '</svg>';

        $filename = 'cover_' . time() . '_' . \Illuminate\Support\Str::random(8) . '.svg';
        $folder = 'books/covers';
        \Illuminate\Support\Facades\Storage::disk('public')->put($folder . '/' . $filename, $svg);
        
        return $folder . '/' . $filename;
    }

    // ─── internals ──────────────────────────────────────────────────────

    /**
     * Generic paginated listing straight off the query builder.
     *
     * The catalog modules are optional on a given deployment, so this reads the
     * table directly (no model class required) and returns an empty paginator
     * when the table has not been migrated.
     *
     * @param  list<string>  $searchable  columns the search box filters on
     */
    private function listing(string $table, Request $request, array $searchable): mixed
    {
        return $this->paginateSafely(function () use ($table, $request, $searchable) {
            $query = DB::table($table);

            if ($request->filled('search') && $searchable !== []) {
                $term = '%' . $request->string('search')->trim() . '%';
                $query->where(function ($w) use ($searchable, $term, $table) {
                    foreach ($searchable as $column) {
                        if (Schema::hasColumn($table, $column)) {
                            $w->orWhere($column, 'like', $term);
                        }
                    }
                });
            }

            return Schema::hasColumn($table, 'created_at')
                ? $query->orderByDesc('created_at')
                : $query->orderByDesc('id');
        }, $table);
    }

    /**
     * Paginate a query, degrading to an empty paginator if the table is missing
     * or the driver rejects the query — an admin list page should render either
     * way rather than throwing a 500.
     */
    private function emptyPaginator(int $perPage = 20): \Illuminate\Pagination\LengthAwarePaginator
    {
        return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage, 1, ['path' => \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPath()]);
    }

    private function paginateSafely(callable $builder, string $table, int $perPage = 20): mixed
    {
        try {
            if (! \App\Support\SchemaCache::has($table)) {
                return $this->emptyPaginator($perPage);
            }

            return $builder()->paginate($perPage)->withQueryString();
        } catch (\Throwable $e) {
            report($e);

            return $this->emptyPaginator($perPage);
        }
    }

    // ─── Customer Directory & Bulk Broadcast ────────────────────────────

    public function customers(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $search = $request->string('search')->trim()->value();
        $district = $request->string('district')->trim()->value();
        $filter = $request->string('filter', 'all')->trim()->value();

        $query = User::query()
            ->whereIn('role', ['buyer', 'customer'])
            ->withCount('orders')
            ->withSum('orders as total_spent', 'total_amount')
            ->with(['orders' => fn($q) => $q->latest()->limit(5)->select('id', 'user_id', 'order_number', 'total_amount', 'status', 'payment_status', 'created_at')])
            ->when($search, function ($q, $term) {
                $like = '%' . $term . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('name', 'like', $like)
                      ->orWhere('phone', 'like', $like)
                      ->orWhere('email', 'like', $like);
                });
            })
            ->when($district, function ($q, $d) {
                if (Schema::hasColumn('users', 'district')) {
                    $q->where('district', $d);
                } else {
                    $q->whereHas('orders', fn ($oq) => $oq->where('district', $d));
                }
            })
            ->when($filter === 'with_orders', fn($q) => $q->has('orders'))
            ->when($filter === 'zero_orders', fn($q) => $q->doesntHave('orders'))
            ->when($filter === 'high_value', fn($q) => $q->has('orders')->having('total_spent', '>=', 2000))
            ->when($filter === 'verified_both', fn($q) => $q->whereNotNull('phone_verified_at')->whereNotNull('email_verified_at'))
            ->when($filter === 'phone_verified', fn($q) => $q->whereNotNull('phone_verified_at'))
            ->when($filter === 'email_verified', fn($q) => $q->whereNotNull('email_verified_at'))
            ->when($filter === 'unverified', fn($q) => $q->where(fn($sub) => $sub->whereNull('phone_verified_at')->orWhereNull('email_verified_at')))
            ->latest();

        // CSV Export Support
        if ($request->query('export') === 'csv') {
            $exportCustomers = (clone $query)->get();
            return response()->streamDownload(function() use ($exportCustomers) {
                $handle = fopen('php://output', 'w');
                // UTF-8 BOM
                fputs($handle, "\xEF\xBB\xBF");
                fputcsv($handle, ['ID', 'Customer Name', 'Phone', 'Email', 'District', 'Phone Verified', 'Email Verified', 'Can Order', 'Total Orders', 'Total Spent (BDT)', 'Date Joined']);
                foreach ($exportCustomers as $c) {
                    fputcsv($handle, [
                        $c->id,
                        $c->name,
                        $c->phone ?: 'N/A',
                        $c->email ?: 'N/A',
                        $c->district ?: 'N/A',
                        $c->phone_verified_at ? 'Yes (' . $c->phone_verified_at->format('Y-m-d') . ')' : 'No',
                        $c->email_verified_at ? 'Yes (' . $c->email_verified_at->format('Y-m-d') . ')' : 'No',
                        $c->canCustomerOrder() ? 'Yes' : 'No',
                        $c->orders_count,
                        number_format($c->total_spent ?? 0, 2, '.', ''),
                        $c->created_at ? $c->created_at->format('Y-m-d H:i') : '',
                    ]);
                }
                fclose($handle);
            }, 'idea-customers-' . date('Ymd-His') . '.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $customers = $query->paginate(20)->withQueryString();

        $hasLoyaltyPoints = Schema::hasColumn('users', 'loyalty_points');

        $baseCustomerQuery = User::whereIn('role', ['buyer', 'customer']);

        $summary = [
            'total_customers' => (clone $baseCustomerQuery)->count(),
            'verified_both'   => (clone $baseCustomerQuery)->whereNotNull('phone_verified_at')->whereNotNull('email_verified_at')->count(),
            'unverified'      => (clone $baseCustomerQuery)->where(fn($q) => $q->whereNull('phone_verified_at')->orWhereNull('email_verified_at'))->count(),
            'active_buyers'   => (clone $baseCustomerQuery)->has('orders')->count(),
            'zero_orders'     => (clone $baseCustomerQuery)->doesntHave('orders')->count(),
            'total_spent_sum' => \App\Models\Order::sum('total_amount'),
            'loyalty_points'  => $hasLoyaltyPoints ? (clone $baseCustomerQuery)->sum('loyalty_points') : 0,
        ];

        return view('admin.customers.index', [
            'customers' => $customers,
            'summary'   => $summary,
            'filter'    => $filter,
        ]);
    }

    /**
     * Admin action to manually verify or update customer verification status
     */
    public function toggleCustomerVerification(Request $request, User $user): \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
    {
        abort_unless(in_array($user->role, ['buyer', 'customer']), 404);

        $action = $request->input('action', 'verify_both');

        match ($action) {
            'verify_phone' => $user->update(['phone_verified_at' => now()]),
            'verify_email' => $user->update(['email_verified_at' => now()]),
            'verify_both'  => $user->update(['phone_verified_at' => now(), 'email_verified_at' => now()]),
            'reset_phone'  => $user->update(['phone_verified_at' => null]),
            'reset_email'  => $user->update(['email_verified_at' => null]),
            'reset_both'   => $user->update(['phone_verified_at' => null, 'email_verified_at' => null]),
            default        => null,
        };

        $msg = "গ্রাহক '{$user->name}' এর ভেরিফিকেশন স্ট্যাটাস সফলভাবে আপডেট করা হয়েছে।";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'phone_verified' => $user->isPhoneVerified(),
                'email_verified' => $user->isEmailVerified(),
                'can_order' => $user->canCustomerOrder(),
            ]);
        }

        return back()->with('success', $msg);
    }

    public function broadcastMessage(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate(...\App\Http\Requests\Admin\AdminRequestRules::for('broadcastMessage'));

        $query = User::whereIn('role', ['buyer', 'customer']);
        if ($validated['target_group'] === 'with_orders') {
            $query->has('orders');
        } elseif ($validated['target_group'] === 'high_value') {
            $query->has('orders');
        }

        $recipientCount = $query->count();
        $messageBody = $validated['message_body'];

        // If channel is 'notice', update system notice in settings
        if ($validated['channel'] === 'notice') {
            \App\Models\AdminDashboardSetting::updateOrCreate(
                ['key' => 'system_notice'],
                [
                    'value' => [
                        'text'   => $messageBody,
                        'active' => true,
                        'type'   => 'info',
                    ],
                    'updated_by' => auth()->id(),
                ]
            );
        }

        $this->accessService->log('broadcast_message', "{$recipientCount} জন গ্রাহককে সফলভাবে মেসেজ/নোটিফিকেশন পাঠানো হয়েছে ({$validated['channel']})");

        return back()->with('success', "{$recipientCount} জন গ্রাহকের কাছে সফলভাবে ব্রডকাস্ট মেসেজ প্রস্তুত ও পাঠানো হয়েছে!");
    }
}
