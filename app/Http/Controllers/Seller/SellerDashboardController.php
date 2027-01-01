<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SubAdmin\BillingController;
use App\Models\Bill;
use App\Models\SellerCollection;
use App\Models\SellerNotice;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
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

        $request->validate(['seller_id' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        abort_unless(SellerLedger::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');

        $sellersList = $isAdmin
            ? User::whereIn('role', self::SELLER_ROLES)->orderBy('name')->pluck('name', 'id')->all()
            : [];

        // an applicant waiting for appointment signs in as a customer, but the administrator opens their page to appoint
        if ($isAdmin && $request->filled('seller_id') && !isset($sellersList[(int) $request->input('seller_id')])) {
            $applicant = \App\Support\AccountRole::whereHas(User::query(), 'seller')->find((int) $request->input('seller_id'));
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
        $today          = now()->toDateString();
        $yesterday      = now()->subDay()->toDateString();
        $monthStart     = now()->startOfMonth()->toDateString();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $lastMonthCut   = now()->subMonthNoOverflow()->addDay()->toDateString();   // last month up to the same day
        $stats = (clone $bills)->toBase()->selectRaw(
            "COUNT(*) AS bills,
             COALESCE(SUM(total), 0) AS sales,
             COALESCE(SUM(paid_amount), 0) AS paid,
             COALESCE(SUM(due_amount), 0) AS due,
             COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END), 0) AS paid_bills,
             COALESCE(SUM(CASE WHEN payment_status IS NULL OR payment_status <> 'paid' THEN 1 ELSE 0 END), 0) AS open_bills,
             COALESCE(SUM(CASE WHEN bill_date >= ? THEN 1 ELSE 0 END), 0) AS today_bills,
             COALESCE(SUM(CASE WHEN bill_date >= ? THEN total ELSE 0 END), 0) AS today_sales,
             COALESCE(SUM(CASE WHEN bill_date >= ? THEN total ELSE 0 END), 0) AS month_sales,
             COALESCE(SUM(CASE WHEN bill_date >= ? AND bill_date < ? AND created_at <= ? THEN total ELSE 0 END), 0) AS yesterday_sales,
             COALESCE(SUM(CASE WHEN bill_date >= ? AND bill_date < ? THEN total ELSE 0 END), 0) AS last_month_sales",
            [$today, $today, $monthStart, $yesterday, $today, now()->subDay()->toDateTimeString(), $lastMonthStart, $lastMonthCut]
        )->first();
        $money = SellerCollection::payments()->when($scope, fn ($q) => $q->where('seller_id', $scope));
        $stats->today_paid = (float) (clone $money)->between($today, $today)->sum('amount');   // received today, whatever day the bill is from

        // The tiles below the chart can look at a chosen stretch of days instead of everything
        $from = $request->input('from');
        $to = $request->input('to') ?: ($from ? $today : null);
        if ($to && !$from) {
            $from = '2000-01-01';
        }
        if ($from && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        $period = $stats;
        if ($from) {
            $bills->dated($from, $to);
            $period = (clone $bills)->toBase()->selectRaw("COUNT(*) AS bills, COALESCE(SUM(total), 0) AS sales, COALESCE(SUM(due_amount), 0) AS due,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END), 0) AS paid_bills,
                COALESCE(SUM(CASE WHEN payment_status IS NULL OR payment_status <> 'paid' THEN 1 ELSE 0 END), 0) AS open_bills")->first();
            $period->paid = (float) (clone $money)->between($from, $to)->sum('amount');
        }

        // Copies sold: read the items column a few hundred bills at a time. The total is cached for a minute per seller
        // because it scans every bill (it was the slowest part of this page).
        // The same pass also adds up copies and money per book, for "your best sellers".
        $tally = \Illuminate\Support\Facades\Cache::remember(
            'seller_dash_tally_' . ($scope ?: 'all') . '_' . $from . '_' . $to . '_' . $period->bills . '_' . (int) $period->sales . '_all',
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

                return ['sold' => $sum, 'books' => array_values(array_slice($books, 0, 200))];
            }
        );
        $itemsSold = (int) $tally['sold'];

        // Stock of those books right now (one query).
        $topBooks = collect(\App\Support\SellerScore::withCounter($tally['books'], \App\Models\PosSale::ofSellers($scope, $from, $to)))->take(6);
        $stock = Book::whereIn('id', $topBooks->pluck('id')->filter()->all() ?: [0])->pluck('stock_quantity', 'id');
        $topBooks = $topBooks->map(fn ($b) => $b + ['stock' => $b['id'] !== null && $stock->has($b['id']) ? (int) $stock[$b['id']] : null]);

        // Sales per day for the last 30 days (one query).
        $first = now()->subDays(29)->startOfDay();
        $perDay = (clone $allBills)->sales()->toBase()->where('bill_date', '>=', $first->toDateString())
            ->selectRaw('DATE(bill_date) AS d, COALESCE(SUM(total), 0) AS sales, COUNT(*) AS bills')
            ->groupBy('d')->get()->keyBy(fn ($r) => (string) $r->d);
        $days = [];
        for ($i = 0; $i < 30; $i++) {
            $d = $first->copy()->addDays($i);
            $row = $perDay->get($d->toDateString());
            $days[] = ['date' => $d, 'sales' => (float) ($row->sales ?? 0), 'bills' => (int) ($row->bills ?? 0)];
        }

        // Who owes the most (one query).
        $owed = (clone $allBills)->sales()->toBase()->where('due_amount', '>', 0)
            ->selectRaw("MAX(COALESCE(NULLIF(customer_name, ''), 'নগদ গ্রাহক')) AS name, MAX(customer_phone) AS phone, SUM(due_amount) AS due, COUNT(*) AS bills, MIN(bill_date) AS since")
            ->groupByRaw(BillingController::CUSTOMER_KEY)->orderByDesc('due')->limit(5)->get();

        // Orders from the website that belong to a seller (their link was used)
        $orders = \App\Models\Order::query()->when($scope, fn ($q) => $q->where('seller_id', $scope), fn ($q) => $q->whereNotNull('seller_id'))
            ->where('status', '<>', 'cancelled')
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from)->where('created_at', '<', \Illuminate\Support\Carbon::parse($to)->addDay()->toDateString()));
        $online = (clone $orders)->toBase()->selectRaw("COUNT(*) AS orders, COALESCE(SUM(total_amount), 0) AS total, COALESCE(SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered")->first();

        // Sales at the shop's counter in a seller's name
        $counter = \App\Models\PosSale::ofSellers($scope, $from, $to);
        $atCounter = (clone $counter)->toBase()->selectRaw('COUNT(*) AS bills, COALESCE(SUM(total), 0) AS total')->first();
        $atCounter->today = (float) \App\Models\PosSale::ofSellers($scope, $today, $today)->sum('total');   // today's, whatever period is chosen
        // the big figures are everything the seller sold: own bills and the counter together, each sale once
        $ownSales = (float) $period->sales;
        $stats->today_paid += $atCounter->today;   // a counter bill is paid on the spot
        $atFor = fn (string $a, string $b) => \App\Models\PosSale::ofSellers($scope, $a, $b);
        $stats->today_sales += $atCounter->today;
        $stats->today_bills += $atCounter->today > 0 ? $atFor($today, $today)->count() : 0;
        $stats->yesterday_sales += (float) $atFor($yesterday, $yesterday)->where('created_at', '<=', now()->subDay())->sum('total');
        $stats->month_sales += (float) $atFor($monthStart, $today)->sum('total');
        $stats->last_month_sales += (float) $atFor($lastMonthStart, now()->subMonthNoOverflow()->toDateString())->sum('total');
        $period->sales += (float) $atCounter->total;
        $period->bills += (int) $atCounter->bills;
        $period->paid += (float) $atCounter->total;
        $period->paid_bills += (int) $atCounter->bills;
        foreach ($atCounter->bills ? (clone $counter)->toBase()->select('items_json')->cursor() : [] as $row) {
            $itemsSold += (int) array_sum(array_column((array) json_decode((string) $row->items_json, true), 'quantity'));
        }
        $perDay = $atFor($first->toDateString(), $today)->toBase()->selectRaw('DATE(created_at) AS d, SUM(total) AS sales, COUNT(*) AS bills')->groupBy('d')->get()->keyBy(fn ($r) => (string) $r->d);
        foreach ($days as $i => $day) {
            if ($row = $perDay->get($day['date']->toDateString())) {
                $days[$i]['sales'] += (float) $row->sales;
                $days[$i]['bills'] += (int) $row->bills;
            }
        }

        // Admin, all sellers: every seller on one line, those without a sale too (three queries).
        $leaders = collect();
        if ($isAdmin && !$sellerId) {
            $sum = Bill::sales()->toBase()->whereNotNull('seller_id')
                ->selectRaw('seller_id, COALESCE(SUM(CASE WHEN bill_date >= ? THEN total ELSE 0 END), 0) AS today, COALESCE(SUM(CASE WHEN bill_date >= ? THEN total ELSE 0 END), 0) AS month', [$today, $monthStart])
                ->groupBy('seller_id')->get()->keyBy('seller_id');
            $atShop = \App\Support\PosTerminal::sellersReady() ? $atFor($monthStart, $today)->toBase()
                ->selectRaw('seller_id, COALESCE(SUM(CASE WHEN created_at >= ? THEN total ELSE 0 END), 0) AS today, COALESCE(SUM(total), 0) AS month', [$today])->groupBy('seller_id')->get()->keyBy('seller_id') : collect();
            $inPeriod = (clone $bills)->toBase()->whereNotNull('seller_id')
                ->selectRaw('seller_id, COUNT(*) AS bills, COALESCE(SUM(total), 0) AS sales, COALESCE(SUM(paid_amount), 0) AS paid, COALESCE(SUM(due_amount), 0) AS due')
                ->groupBy('seller_id')->get()->keyBy('seller_id');
            $byOrder = (clone $orders)->toBase()->selectRaw('seller_id, SUM(total_amount) AS total')->groupBy('seller_id')->pluck('total', 'seller_id');
            $byCounter = \App\Support\PosTerminal::sellersReady() ? (clone $counter)->toBase()->selectRaw('seller_id, SUM(total) AS total')->groupBy('seller_id')->pluck('total', 'seller_id') : collect();
            $ids = User::where('role', User::ROLE_SELLER)->pluck('id')->merge($sum->keys())->merge($byOrder->keys())->merge($byCounter->keys())->unique();
            $gone = User::withTrashed()->whereIn('id', $ids)->pluck('name', 'id');
            $leaders = $ids->map(fn ($id) => (object) [
                'seller_id' => $id, 'name' => $sellersList[$id] ?? $gone[$id] ?? ('#' . $id),
                'today' => (float) ($sum[$id]->today ?? 0) + (float) ($atShop[$id]->today ?? 0), 'month' => (float) ($sum[$id]->month ?? 0) + (float) ($atShop[$id]->month ?? 0),
                'sales' => (float) ($inPeriod[$id]->sales ?? 0) + (float) ($byCounter[$id] ?? 0), 'paid' => (float) ($inPeriod[$id]->paid ?? 0) + (float) ($byCounter[$id] ?? 0), 'due' => (float) ($inPeriod[$id]->due ?? 0),
                'bills' => (int) ($inPeriod[$id]->bills ?? 0), 'online' => (float) ($byOrder[$id] ?? 0), 'counter' => (float) ($byCounter[$id] ?? 0),
            ])->sortByDesc('sales')->values();
        }

        $recentBills = (clone $allBills)->with('seller:id,name')->orderByDesc('bill_date')->orderByDesc('id')->take(10)->get();

        // Whose shop the banner describes: the seller (or the admin's own account), or nobody for the all-sellers view.
        $owner = $profile ?? ($isAdmin ? null : $user);

        $isSeller = $owner && !$owner->isAdmin() && \App\Support\AccountRole::has($owner, 'seller');
        $history = $isSeller ? SellerPayPlan::history($owner->id) : [];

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
            'online'       => $online,
            'atCounter'    => $atCounter,
            'ownSales'     => $ownSales,
            'team'         => $isSeller ? \App\Support\FairTeam::forPage($owner->id) : null,
            'daily'        => $isSeller ? \App\Support\SellerScore::daily($owner->id, $history ? reset($history)['plan'] : null) : null,
            'counterSales' => (clone $counter)->latest('id')->limit(5)->get(),
            'onlineOrders' => (clone $orders)->latest('id')->limit(5)->get(['id', 'order_number', 'seller_id', 'status', 'total_amount', 'created_at']),
            'period'       => $period,
            'from'         => $from,
            'to'           => $to,
            'cashInHand'   => SellerLedger::cashInHand($scope),
            'isSeller'     => $isSeller,
            'payPlan'      => $history ? reset($history)['plan'] : null,
            'pay'          => $history ? reset($history) : null,
            'history'      => $history,
            'alerts'       => $owner && $isSeller ? \App\Support\SellerAlerts::of($owner) : [],
            'notices'      => $isAdmin ? collect() : SellerNotice::where('user_id', $user->id)->whereNull('read_at')->latest('id')->limit(5)->get(),
            'shopLink'     => $isSeller && SellerMoney::maySell($owner) ? route('seller.link', SellerMoney::code($owner)) : null,
        ]);
    }
}
