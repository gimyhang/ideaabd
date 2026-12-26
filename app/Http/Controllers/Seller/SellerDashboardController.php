<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Book\Models\Book;

class SellerDashboardController extends Controller
{
    /** Roles that can own bills. */
    private const SELLER_ROLES = [User::ROLE_ADMIN, User::ROLE_SUB_ADMIN, User::ROLE_SELLER];

    /**
     * Seller / sub-admin portal dashboard.
     * A seller sees their own bills. An admin sees all sellers, or one seller picked with ?seller_id=.
     */
    public function dashboard(Request $request): View
    {
        $user    = $request->user();
        $isAdmin = $user->isAdmin();

        $request->validate(['seller_id' => 'nullable|integer']);

        $sellersList = $isAdmin
            ? User::whereIn('role', self::SELLER_ROLES)->orderBy('name')->pluck('name', 'id')->all()
            : [];

        // an applicant waiting for appointment signs in as a customer, but the administrator opens their page to appoint
        if ($isAdmin && $request->filled('seller_id') && !isset($sellersList[(int) $request->input('seller_id')])) {
            $applicant = User::where('reg_type', 'seller')->find((int) $request->input('seller_id'));
            if ($applicant) {
                $sellersList[$applicant->id] = $applicant->name;
            }
        }

        // Only an admin can pick a seller, and only one that really can own bills.
        $sellerId = $isAdmin && $request->filled('seller_id') && isset($sellersList[(int) $request->input('seller_id')])
            ? (int) $request->input('seller_id')
            : null;

        $scope   = $isAdmin ? $sellerId : $user->id; // null = every seller (admin overview)
        $profile = $isAdmin
            ? ($sellerId ? User::find($sellerId) : null)
            : $user;

        $allBills = Bill::query()->when($scope, fn ($q) => $q->where('seller_id', $scope));
        $bills = (clone $allBills)->sales();   // money figures: invoices only, not challans or quotations

        // One query for every number on the cards.
        $todayStart     = now()->startOfDay()->toDateTimeString();
        $yesterdayStart = now()->subDay()->startOfDay()->toDateTimeString();
        $yesterdayCut   = now()->subDay()->toDateTimeString();                 // yesterday up to this time of day
        $monthStart     = now()->startOfMonth()->toDateTimeString();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth()->toDateTimeString();
        $lastMonthCut   = now()->subMonthNoOverflow()->toDateTimeString();      // last month up to the same day
        $stats = (clone $bills)->toBase()->selectRaw(
            "COUNT(*) AS bills,
             COALESCE(SUM(total), 0) AS sales,
             COALESCE(SUM(paid_amount), 0) AS paid,
             COALESCE(SUM(due_amount), 0) AS due,
             COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END), 0) AS paid_bills,
             COALESCE(SUM(CASE WHEN payment_status IS NULL OR payment_status <> 'paid' THEN 1 ELSE 0 END), 0) AS open_bills,
             COALESCE(SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END), 0) AS today_bills,
             COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS today_sales,
             COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS month_sales,
             COALESCE(SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN total ELSE 0 END), 0) AS yesterday_sales,
             COALESCE(SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN total ELSE 0 END), 0) AS last_month_sales,
             COALESCE(SUM(CASE WHEN created_at >= ? THEN paid_amount ELSE 0 END), 0) AS today_paid",
            [$todayStart, $todayStart, $monthStart, $yesterdayStart, $yesterdayCut, $lastMonthStart, $lastMonthCut, $todayStart]
        )->first();

        // Copies sold: read the items column a few hundred bills at a time. The total is cached for a minute per seller
        // because it scans every bill (it was the slowest part of this page).
        // The same pass also adds up copies and money per book, for "your best sellers".
        $tally = \Illuminate\Support\Facades\Cache::remember(
            'seller_dash_tally_' . ($scope ?: 'all') . '_' . ($stats->bills ?? 0) . '_' . (int) $stats->sales,
            60,
            function () use ($bills) {
                $sum = 0;
                $books = [];
                (clone $bills)->select(['id', 'items'])->chunkById(500, function ($chunk) use (&$sum, &$books) {
                    foreach ($chunk as $bill) {
                        foreach ((array) $bill->items as $item) {
                            $qty = max(0, (int) ($item['quantity'] ?? $item['qty'] ?? 1));
                            $sum += $qty;
                            $title = trim((string) ($item['title'] ?? ''));
                            if ($title === '' || $qty === 0) {
                                continue;
                            }
                            $id  = (int) ($item['book_id'] ?? 0);
                            $key = $id > 0 ? 'b' . $id : 't' . mb_strtolower($title);
                            $amount = isset($item['line_total']) ? (float) $item['line_total'] : $qty * (float) ($item['price'] ?? 0);
                            $books[$key] ??= ['id' => $id ?: null, 'title' => $title, 'qty' => 0, 'amount' => 0.0];
                            $books[$key]['qty'] += $qty;
                            $books[$key]['amount'] += $amount;
                        }
                    }
                });
                uasort($books, fn ($a, $b) => [$b['qty'], $b['amount']] <=> [$a['qty'], $a['amount']]);

                return ['sold' => $sum, 'books' => array_values(array_slice($books, 0, 6))];
            }
        );
        $itemsSold = (int) $tally['sold'];

        // Stock of those books right now (one query).
        $topBooks = collect($tally['books']);
        $stock = Book::whereIn('id', $topBooks->pluck('id')->filter()->all() ?: [0])->pluck('stock_quantity', 'id');
        $topBooks = $topBooks->map(fn ($b) => $b + ['stock' => $b['id'] !== null && $stock->has($b['id']) ? (int) $stock[$b['id']] : null]);

        // Sales per day for the last 30 days (one query).
        $from = now()->subDays(29)->startOfDay();
        $perDay = (clone $bills)->toBase()->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) AS d, COALESCE(SUM(total), 0) AS sales, COUNT(*) AS bills')
            ->groupBy('d')->get()->keyBy(fn ($r) => (string) $r->d);
        $days = [];
        for ($i = 0; $i < 30; $i++) {
            $d = $from->copy()->addDays($i);
            $row = $perDay->get($d->toDateString());
            $days[] = ['date' => $d, 'sales' => (float) ($row->sales ?? 0), 'bills' => (int) ($row->bills ?? 0)];
        }

        // Who owes the most (one query).
        $owed = (clone $bills)->toBase()->where('due_amount', '>', 0)
            ->selectRaw("MAX(COALESCE(NULLIF(customer_name, ''), 'নগদ গ্রাহক')) AS name, MAX(customer_phone) AS phone, SUM(due_amount) AS due, COUNT(*) AS bills, MIN(created_at) AS since")
            ->groupByRaw("CASE WHEN COALESCE(customer_name, '') = '' THEN COALESCE(customer_phone, '') ELSE customer_name END")->orderByDesc('due')->limit(5)->get();

        // Admin, all sellers: how each seller is doing (one query).
        $leaders = collect();
        if ($isAdmin && !$sellerId) {
            $leaders = Bill::sales()->toBase()->whereNotNull('seller_id')
                ->selectRaw('seller_id, COUNT(*) AS bills, COALESCE(SUM(total), 0) AS sales, COALESCE(SUM(due_amount), 0) AS due, COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS month', [$monthStart])
                ->groupBy('seller_id')->orderByDesc('sales')->limit(8)->get()
                ->each(fn ($r) => $r->name = $sellersList[$r->seller_id] ?? ('#' . $r->seller_id));
        }

        $recentBills = (clone $allBills)->with('seller:id,name')->latest('id')->take(10)->get();


        // Whose shop the banner describes: the seller (or the admin's own account), or nobody for the all-sellers view.
        $owner = $profile ?? ($isAdmin ? null : $user);

        return view('seller.dashboard', [
            'user'         => $user,
            'profile'      => $owner,
            'isAdmin'      => $isAdmin,
            'sellerId'     => $sellerId,
            'sellersList'  => $sellersList,
            'shopName'     => $owner ? (($owner->reg_data['shop_name'] ?? null) ?: ($owner->name . ' - বুকশপ')) : 'সকল বিক্রেতা',
            'shopAddress'  => $owner ? ($owner->reg_data['address'] ?? $owner->address ?? null) : null,
            'tradeLicense' => $owner ? ($owner->reg_data['trade_license'] ?? null) : null,
            'stats'        => $stats,
            'itemsSold'    => $itemsSold,
            'recentBills'  => $recentBills,
            'topBooks'     => $topBooks,
            'days'         => $days,
            'owed'         => $owed,
            'leaders'      => $leaders,
            'payPlan'      => $plan = $owner?->payPlan,
            'pay'          => $plan?->monthSummary(),
        ]);
    }
}
