<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\CustomerInvoiceMail;
use App\Models\IdeaAccountingEntry;
use App\Models\IdeaInvoice;
use App\Models\IdeaInvoicePayment;
use App\Models\IdeaEmployee;
use App\Models\IdeaSalaryPayment;
use App\Models\IdeaEmployeeWorkLog;
use App\Models\Order;
use App\Models\Bill;
use App\Models\PosSale;
use App\Models\PublisherPurchase;
use App\Models\SellerEntry;
use App\Models\SellerPayout;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Support\BillMoney;
use App\Support\CashFigures;
use App\Support\SellerLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use App\Services\IdeaInvoiceItemService;
use Modules\Book\Models\Book;

class IdeaAccountingController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;

    /**
     * Unified Dynamic Accounting, Billing & Financial Hub.
     * কেন্দ্রীয় ডাইনামিক রুট: অনলাইন ও অফলাইন বিলিং কনফ্লিক্ট-মুক্ত, সকল আয়, ব্যয়, বিল, মেমো এক জায়গায় সার্চযোগ্য।
     */
    public function index(Request $request): View|JsonResponse
    {
        $text = fn (string $key) => is_string($v = $request->input($key)) ? trim($v) : '';
        $stream = $text('stream') ?: 'all'; // 'all', 'income', 'expense', 'online', 'offline', 'invoices', 'purchases'
        $search = $text('search') ?: $text('q');
        $datePreset = $text('date_preset');
        $paymentStatus = $text('payment_status') ?: null; // 'paid', 'partial', 'unpaid'
        $paymentMethod = $text('payment_method') ?: null;
        $category = $text('category') ?: null;
        $type = $text('type') ?: null; // invoice, challan, quotation, tender
        $proposalStatus = $text('proposal_status') ?: null;
        $dateFrom = self::day($request->input('date_from'));
        $dateTo = self::day($request->input('date_to'));
        if ($datePreset !== '' && ($range = self::presetDays($datePreset))) {
            [$dateFrom, $dateTo] = $range;
        }
        if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        // 1. Orders that already have a bill are shown (and counted) through that bill.
        $syncedOrdersMap = IdeaInvoice::whereIn('type', ['invoice', 'challan'])
            ->whereNotNull('reference_no')->where('reference_no', '!=', '')
            ->get(['id', 'invoice_no', 'reference_no', 'paid_amount', 'grand_total', 'due_amount'])
            ->keyBy('reference_no')->all();

        // 2. Every book is asked for its ids and days only; the 25 rows of this page are then read in full, so the
        //    list holds every record and not just the latest few hundred.
        $like = '%' . $search . '%';
        $has = fn (string $table) => \App\Support\SchemaCache::has($table);
        $dated = fn ($q, string $column) => $q
            ->when($dateFrom, fn ($x) => $x->whereDate($column, '>=', $dateFrom))
            ->when($dateTo, fn ($x) => $x->whereDate($column, '<=', $dateTo));
        // titles inside "items" are kept as JSON, Bangla letters written as \u09xx; MySQL also reads "\" in a pattern as an escape
        $inJson = '%' . str_replace('\\', DB::getDriverName() === 'sqlite' ? '\\' : '\\\\', trim((string) json_encode($search), '"')) . '%';
        $found = fn ($q, array $columns) => $q->when($search !== '', fn ($x) => $x->where(function ($w) use ($columns, $like, $inJson) {
            foreach ($columns as $column) {
                $w->orWhere($column, 'like', $like);
                if (in_array($column, ['items', 'items_json'], true)) {
                    $w->orWhere($column, 'like', $inJson);
                }
            }
        }));
        $methodLike = fn ($q, string $column = 'payment_method') => $q->when($paymentMethod, fn ($x) => $x->where($column, 'like', "%{$paymentMethod}%"));
        // paid / partial / unpaid by the money itself
        $moneyState = fn ($q, string $paid, string $total) => match ($paymentStatus) {
            'paid'    => $q->whereRaw("({$paid}) >= {$total} - 0.004"),
            'partial' => $q->whereRaw("({$paid}) > 0 AND ({$paid}) < {$total} - 0.004"),
            'unpaid'  => $q->whereRaw("({$paid}) <= 0 AND {$total} > 0"),
            default   => $q,
        };
        $booksOnly = ! $category || $category === 'books';   // counter sales and seller bills are of books alone
        $goods = \App\Support\OrderGoods::class;               // an order may hold books, stationery and other goods together

        $streams = [
            'entry' => [$has('idea_accounting_entries') && in_array($stream, ['all', 'income', 'expense'], true) && ! in_array($paymentStatus, ['partial', 'unpaid'], true), 'entry_date', 'হিসাবের এন্ট্রি', IdeaAccountingEntry::class, ['creator', 'invoice'],
                fn () => $found($methodLike(CashFigures::ownEntries(IdeaAccountingEntry::query()))
                    ->when(in_array($stream, ['income', 'expense'], true), fn ($q) => $q->where('type', $stream))
                    ->when($category, fn ($q) => $q->where('category', $category)), ['title', 'entry_no', 'party_name', 'voucher_no', 'notes'])],
            'invoice' => [in_array($stream, ['all', 'invoices'], true), 'invoice_date', 'বিল', IdeaInvoice::class, ['creator', 'payments'],
                fn () => $found($methodLike(IdeaInvoice::query())
                    ->when($type, fn ($q) => $q->where('type', $type))
                    ->when($proposalStatus, function ($q, $status) {
                        if ($status === 'expired') {
                            $q->whereIn('type', ['quotation', 'tender'])
                                ->whereIn('proposal_status', ['draft', 'sent'])
                                ->whereDate('valid_until', '<', today());
                        } elseif (in_array($status, ['draft', 'sent'], true)) {
                            $q->where('proposal_status', $status)
                                ->where(fn ($w) => $w->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()));
                        } else {
                            $q->where('proposal_status', $status);
                        }
                    })
                    ->when($category, fn ($q) => $q->where(fn ($w) => $w->where('sales_category', $category)->when($category === 'books', fn ($x) => $x->orWhereNull('sales_category'))))
                    ->when($paymentStatus, fn ($q) => $q->where('payment_status', $paymentStatus)->when(! $type, fn ($x) => $x->whereIn('type', ['invoice', 'challan']))),
                    ['invoice_no', 'customer_name', 'customer_org', 'customer_phone', 'customer_email', 'reference_no', 'subject', 'notes', 'items'])],
            'order' => [$has('orders') && in_array($stream, ['all', 'online'], true), 'created_at', 'অনলাইন অর্ডার', Order::class, ['book'],
                fn () => $found($moneyState($methodLike($goods::scope(Order::query(), $category))
                    ->when($stream === 'all', fn ($q) => $q->whereNotIn('order_number', CashFigures::billedOrders()))
                    ->when($paymentStatus, fn ($q) => $q->counted()), Order::paidSql(), 'total_amount'),
                    ['order_number', 'customer_name', 'customer_phone', 'customer_address', 'tracking_code', 'transaction_id', 'items'])],
            'pos' => [$has('pos_sales') && $booksOnly && in_array($stream, ['all', 'offline'], true), 'created_at', 'কাউন্টার বিক্রি', PosSale::class, ['cashier', 'register'],
                fn () => $found($moneyState($methodLike(PosSale::query())
                    ->when($paymentStatus, fn ($q) => $q->where('status', '!=', 'voided')), 'paid_cash + paid_online', 'total'),
                    ['receipt_no', 'customer_name', 'customer_phone', 'trx_id', 'notes', 'items_json'])],
            'bill' => [$has('bills') && $booksOnly && in_array($stream, ['all', 'offline'], true), 'bill_date', 'সেলার বিল', Bill::class, ['seller', 'customer'],
                fn () => $found($moneyState($methodLike(Bill::once()), 'paid_amount', 'total'),
                    ['bill_no', 'customer_name', 'customer_phone', 'customer_org', 'notes', 'items'])],
            'purchase' => [$has('publisher_purchases') && in_array($stream, ['all', 'expense', 'purchases'], true), 'purchase_date', 'ক্রয়', PublisherPurchase::class, ['publisher'],
                fn () => $found($moneyState($methodLike(PublisherPurchase::query(), 'payment_type')
                    ->when($category, fn ($q) => $q->where(fn ($w) => $w->where('purchase_category', $category)->when($category === 'books', fn ($x) => $x->orWhereNull('purchase_category')))), 'paid_amount', 'grand_total'),
                    ['purchase_no', 'vendor_name', 'supplier_name', 'vendor_phone', 'publisher_memo_no'])],
            // what sellers were paid, and what they spent from the sales cash
            'payout' => [$sellerOut = SellerLedger::ready() && ! $category && in_array($stream, ['all', 'expense'], true) && ! in_array($paymentStatus, ['partial', 'unpaid'], true),
                'paid_on', 'সেলারদের পরিশোধ', SellerPayout::class, ['user'],
                fn () => $found($methodLike(SellerPayout::live(), 'method'), ['seller_name', 'reference', 'receipt_code', 'note'])],
            'sellerentry' => [$sellerOut, 'entry_date', 'সেলারদের খরচ ও অগ্রিম', SellerEntry::class, ['user'],
                fn () => $found($methodLike(SellerEntry::approved()->outOfOffice(), 'method'), ['note'])
                    ->when($search !== '', fn ($q) => $q->orWhere(fn ($w) => $w->approved()->outOfOffice()->whereIn('user_id', User::withTrashed()->where('name', 'like', $like)->select('id'))))],
        ];

        $index = [];
        $streamErrors = [];   // shown on the page: an unread book must not look like an empty one
        foreach ($streams as $key => [$wanted, $dateColumn, $label, , , $query]) {
            if (! $wanted) {
                continue;
            }
            try {
                foreach ($dated($query(), $dateColumn)->toBase()->get(['id', $dateColumn . ' as day']) as $r) {
                    $index[] = [(string) $r->day, (int) $r->id, $key];
                }
            } catch (\Throwable $e) {
                report($e);
                $streamErrors[] = $label;
            }
        }
        usort($index, fn ($a, $b) => [substr($b[0], 0, 10), $b[0], $b[1]] <=> [substr($a[0], 0, 10), $a[0], $a[1]]);

        $perPage = 25;
        $currentPage = max(1, min((int) \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage(), 1000000));
        $slice = array_slice($index, ($currentPage - 1) * $perPage, $perPage);
        $models = [];
        foreach (collect($slice)->groupBy(2) as $key => $rows) {
            [, , , $class, $with] = $streams[$key];
            $models[$key] = $class::with($with)->whereIn('id', $rows->pluck(1))->get()->keyBy('id');
        }
        $paginatedRecords = new \Illuminate\Pagination\LengthAwarePaginator(
            collect($slice)->map(fn ($r) => isset($models[$r[2]][$r[1]]) ? $this->normalizeAccountingRecord($r[2], $models[$r[2]][$r[1]], $syncedOrdersMap) : null)->filter()->values(),
            count($index),
            $perPage,
            $currentPage,
            ['path' => \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query()]
        );

        // 3. Figures for the chosen days
        $agg = function (string $table, callable $query, string $dateColumn, string $select) use ($has, $dated, &$streamErrors) {
            if (! $has($table)) {
                return null;
            }
            try {
                return $dated($query(), $dateColumn)->toBase()->selectRaw($select)->first();
            } catch (\Throwable $e) {
                report($e);
                $streamErrors[] = $table;

                return null;
            }
        };
        $sums = fn (string $total, string $paid, string $due) => "COUNT(*) as cnt, COALESCE(SUM({$total}), 0) as amt, COALESCE(SUM({$paid}), 0) as paid, COALESCE(SUM({$due}), 0) as due";

        $invoicesCount = $dated(IdeaInvoice::query(), 'invoice_date')->count();
        $invAgg = $agg('idea_invoices', fn () => IdeaInvoice::whereIn('type', ['invoice', 'challan']), 'invoice_date', $sums('grand_total', 'paid_amount', 'due_amount'));
        // "previous due" printed on a bill is already counted on the older bill it came from
        $carry = \App\Support\CustomerDues::all();
        $carryRows = $carry ? $dated(IdeaInvoice::whereIn('id', array_keys($carry)), 'invoice_date')->get(['id', 'due_amount']) : collect();
        $invoicesTotal = round((float) ($invAgg->amt ?? 0) - $carryRows->sum(fn ($d) => $carry[$d->id]['carried']), 2);
        $invoicesPaid = (float) ($invAgg->paid ?? 0);
        $invoicesDue = max(0.0, round((float) ($invAgg->due ?? 0) - $carryRows->sum(fn ($d) => (float) $d->due_amount - $carry[$d->id]['open']), 2));

        $allOrders = $agg('orders', fn () => Order::query(), 'created_at', 'COUNT(*) as cnt');
        $saleOrders = $agg('orders', fn () => Order::counted(), 'created_at', $sums('total_amount', Order::paidSql(), 'total_amount - (' . Order::paidSql() . ')'));
        $freeOrders = $agg('orders', fn () => Order::counted()->whereNotIn('order_number', CashFigures::billedOrders()), 'created_at', $sums('total_amount', Order::paidSql(), 'total_amount - (' . Order::paidSql() . ')'));
        $freeCount = $agg('orders', fn () => Order::whereNotIn('order_number', CashFigures::billedOrders()), 'created_at', 'COUNT(*) as cnt');
        $allOrdersCount = (int) ($allOrders->cnt ?? 0);
        $unbilledCount = (int) ($freeCount->cnt ?? 0);
        $allOrdersAmount = (float) ($saleOrders->amt ?? 0);

        $posAgg = $agg('pos_sales', fn () => PosSale::where('status', '!=', 'voided'), 'created_at', $sums('total', 'paid_cash + paid_online', 'CASE WHEN total > paid_cash + paid_online THEN total - paid_cash - paid_online ELSE 0 END'));
        $billAgg = $agg('bills', fn () => Bill::once(), 'bill_date', $sums('total', 'paid_amount', 'due_amount'));
        $purAgg = $agg('publisher_purchases', fn () => PublisherPurchase::query(), 'purchase_date', $sums('grand_total', 'paid_amount', 'due_amount'));
        $entAgg = $agg('idea_accounting_entries', fn () => CashFigures::ownEntries(IdeaAccountingEntry::query()), 'entry_date', "
            SUM(CASE WHEN type = 'income' THEN 1 ELSE 0 END) as inc_cnt, SUM(CASE WHEN type = 'expense' THEN 1 ELSE 0 END) as exp_cnt,
            COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as inc_total,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as exp_total,
            COALESCE(SUM(CASE WHEN type = 'income' AND invoice_id IS NOT NULL THEN amount ELSE 0 END), 0) as inv_cash");
        $sellerOutCount = SellerLedger::ready() ? (int) ($agg('seller_payouts', fn () => SellerPayout::live(), 'paid_on', 'COUNT(*) as cnt')->cnt ?? 0)
            + (int) ($agg('seller_entries', fn () => SellerEntry::approved()->outOfOffice(), 'entry_date', 'COUNT(*) as cnt')->cnt ?? 0) : 0;
        $incomeCount = (int) ($entAgg->inc_cnt ?? 0);
        $expenseCount = (int) ($entAgg->exp_cnt ?? 0);
        $incomeLedgerTotal = (float) ($entAgg->inc_total ?? 0);
        $invoiceCashTotal = (float) ($entAgg->inv_cash ?? 0);

        // Cash in and out by day: the same source the profit report reads
        $cash = CashFigures::daily();
        $streamErrors = array_values(array_unique(array_merge($streamErrors, array_values(CashFigures::$failed))));
        $span = fn (?string $from, ?string $to) => CashFigures::totals($cash, $from, $to);
        $chosen = $span($dateFrom, $dateTo);
        $todayCash = $span(today()->toDateString(), today()->toDateString());
        $monthCash = $span(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());

        $totalTurnover = $invoicesTotal + (float) ($freeOrders->amt ?? 0) + (float) ($posAgg->amt ?? 0) + (float) ($billAgg->amt ?? 0);
        $totalCollected = $chosen['in'];
        $totalDue = $invoicesDue + (float) ($freeOrders->due ?? 0) + (float) ($posAgg->due ?? 0) + (float) ($billAgg->due ?? 0);
        $totalExpenses = $chosen['out'];
        $netBalance = $totalCollected - $totalExpenses;
        [$todayIncome, $todayExpense, $thisMonthIncome, $thisMonthExpense] = [$todayCash['in'], $todayCash['out'], $monthCash['in'], $monthCash['out']];
        $thisMonthNet = $thisMonthIncome - $thisMonthExpense;

        $categories = IdeaAccountingEntry::categories();
        $breakdown = fn (string $kind, int $take) => $dated(CashFigures::ownEntries(IdeaAccountingEntry::where('type', $kind)), 'entry_date')
            ->select('category', DB::raw('SUM(amount) as total'))
            ->groupBy('category')->orderByDesc('total')->take($take)->get();
        $expenseBreakdown = $breakdown('expense', 8);
        $incomeBreakdown = $breakdown('income', 6);
        foreach (array_diff_key($chosen['out_by'], ['entries' => 1]) as $book => $paidOut) {
            if ($paidOut > 0) {
                $expenseBreakdown = $expenseBreakdown->push((object) ['category' => CashFigures::LABELS[$book] ?? $book, 'total' => $paidOut]);
            }
        }
        $expenseBreakdown = $expenseBreakdown->sortByDesc('total')->values();
        if (($bySellers = $chosen['in_by']['bills'] ?? 0) > 0) {
            $incomeBreakdown = $incomeBreakdown->push((object) ['category' => 'সেলার বিলের টাকা (অফিসে এসেছে)', 'total' => $bySellers])->sortByDesc('total')->values();
        }

        // Six months, counted from the first of the month so that the 31st never skips or repeats one
        $trendMonths = $trendIncome = $trendExpense = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = Carbon::now()->startOfMonth()->subMonths($i);
            $month = $span($m->toDateString(), $m->copy()->endOfMonth()->toDateString());
            $trendMonths[] = $m->format('M Y');
            $trendIncome[] = $month['in'];
            $trendExpense[] = $month['out'];
        }
        $posCount = (int) ($posAgg->cnt ?? 0);
        $billsCount = (int) ($billAgg->cnt ?? 0);
        $purchasesCount = (int) ($purAgg->cnt ?? 0);

        $stats = [
            'total_turnover'       => $totalTurnover,
            'total_collected'      => $totalCollected,
            'total_due'            => $totalDue,
            'total_expenses'       => $totalExpenses,
            'net_balance'          => $netBalance,
            'all_count'            => $incomeCount + $expenseCount + $invoicesCount + $unbilledCount + $posCount + $billsCount + $purchasesCount + $sellerOutCount,
            'income_count'         => $incomeCount,
            'expense_count'        => $expenseCount + $purchasesCount + $sellerOutCount,
            'online_count'         => $allOrdersCount,
            'online_synced_count'  => $allOrdersCount - $unbilledCount,
            'online_unsynced_count'=> $unbilledCount,
            'offline_count'        => $posCount + $billsCount,
            'pos_count'            => $posCount,
            'bills_count'          => $billsCount,
            'invoices_count'       => $invoicesCount,
            'purchases_count'      => $purchasesCount,
            'invoices_total'       => $invoicesTotal,
            'invoices_paid'        => $invoicesPaid,
            'invoices_cash'        => $invoiceCashTotal,
            'invoices_withheld'    => max(0, round($invoicesPaid - $invoiceCashTotal, 2)),
            'invoices_due'         => $invoicesDue,
            'orders_total'         => $allOrdersAmount,
            'orders_due'           => (float) ($freeOrders->due ?? 0),
            'pos_total'            => (float) ($posAgg->amt ?? 0),
            'pos_paid'             => (float) ($posAgg->paid ?? 0),
            'pos_due'              => (float) ($posAgg->due ?? 0),
            'bills_total'          => (float) ($billAgg->amt ?? 0),
            'bills_paid'           => (float) ($billAgg->paid ?? 0),
            'bills_cash'           => (float) ($chosen['in_by']['bills'] ?? 0),
            'bills_waiting'        => CashFigures::withSellers($dateFrom, $dateTo),
            'sellers_paid'         => (float) ($chosen['out_by']['sellers'] ?? 0),
            'bills_due'            => (float) ($billAgg->due ?? 0),
            'purchases_total'      => (float) ($purAgg->amt ?? 0),
            'purchases_paid'       => (float) ($purAgg->paid ?? 0),
            'purchases_due'        => (float) ($purAgg->due ?? 0),
            'today_income'         => $todayIncome,
            'today_expense'        => $todayExpense,
            'this_month_income'    => $thisMonthIncome,
            'this_month_expense'   => $thisMonthExpense,
            'this_month_net'       => $thisMonthNet,
        ];

        $preOrders = \App\Support\PreOrders::ready() ? \App\Support\PreOrders::money() : null;

        // Legacy compatibility variables for existing partials/modals
        $entries = $paginatedRecords;
        $totalIncome = $incomeLedgerTotal;
        $totalExpense = $totalExpenses;
        $totalInvoiced = $invoicesTotal;
        $totalInvoicePaid = $invoicesPaid;
        $totalInvoiceDue = $invoicesDue;
        $invoiceSettings = self::getInvoiceSettings();

        // AJAX response for snappy instant live search & tab switching
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'count'   => $paginatedRecords->total(),
                'stats'   => $stats,
                'html'    => view('admin.accounting.partials.table_rows', ['records' => $paginatedRecords])->render(),
                'pagination' => (string) $paginatedRecords->links('pagination::bootstrap-5'),
            ]);
        }

        return view('admin.accounting.index', compact(
            'paginatedRecords', 'entries', 'stats', 'stream', 'search', 'datePreset',
            'dateFrom', 'dateTo', 'paymentStatus', 'paymentMethod', 'category', 'type',
            'proposalStatus',
            'totalIncome', 'totalExpense', 'netBalance', 'todayIncome', 'todayExpense',
            'thisMonthIncome', 'thisMonthExpense', 'thisMonthNet', 'totalInvoiced',
            'totalInvoicePaid', 'totalInvoiceDue', 'categories', 'expenseBreakdown',
            'incomeBreakdown', 'trendMonths', 'trendIncome', 'trendExpense', 'invoiceSettings', 'streamErrors', 'preOrders'
        ));
    }

    /** 'Y-m-d' from what was typed (Bangla digits too), or null when it is no date. */
    private static function day(mixed $value): ?string
    {
        $v = is_string($value) ? trim(\App\Support\BanglaText::fold($value)) : '';
        if (! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    }

    /** @return array{0: string, 1: string}|null first and last day of a shortcut */
    private static function presetDays(string $preset): ?array
    {
        $month = now()->startOfMonth();   // from the 1st: the 31st less one month is not last month

        return match ($preset) {
            'today'      => [today()->toDateString(), today()->toDateString()],
            'yesterday'  => [today()->subDay()->toDateString(), today()->subDay()->toDateString()],
            'this_week'  => [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()],
            'this_month' => [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()],
            'last_month' => [$month->copy()->subMonth()->toDateString(), $month->copy()->subMonth()->endOfMonth()->toDateString()],
            'this_year'  => [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()],
            default      => null,
        };
    }

    /** A number typed with Bangla digits or commas. */
    private static function number(mixed $value, float $default = 0): float
    {
        $v = str_replace([',', ' '], '', \App\Support\BanglaText::fold(is_scalar($value) ? (string) $value : ''));

        return is_numeric($v) ? (float) $v : $default;
    }

    /**
     * Store new income or expense transaction entry.
     */
    public function storeEntry(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'type'           => 'required|in:income,expense',
            'category'       => 'nullable|string|max:100',
            'custom_category'=> 'nullable|string|max:100',
            'title'          => 'required|string|max:255',
            'amount'         => 'required|numeric|min:0.01|max:9999999999',
            'entry_date'     => 'required|date',
            'voucher_no'     => 'nullable|string|max:100',
            'payment_method' => 'required|string|max:50',
            'party_name'     => 'nullable|string|max:255',
            'notes'          => 'nullable|string|max:3000',
            'item_name'      => 'nullable|array',
            'item_name.*'    => 'nullable|string|max:255',
            'item_qty'       => 'nullable|array',
            'item_price'     => 'nullable|array',
            'item_total'     => 'nullable|array',
        ], [
            'type.required'     => 'লেনদেনের ধরন (আয় বা ব্যয়) নির্বাচন করুন।',
            'title.required'    => 'বিবরণ লিখুন।',
            'amount.required'   => 'টাকার পরিমাণ দিন।',
        ]);

        $category = !empty($validated['custom_category']) 
            ? trim($validated['custom_category']) 
            : ($validated['category'] ?? ($validated['type'] === 'income' ? 'সাধারণ বিক্রয় ও আয়' : 'বিবিধ খরচ (Miscellaneous Expense)'));

        // Format dynamic line items if provided
        $notesText = $validated['notes'] ?? '';
        if (!empty($validated['item_name']) && is_array($validated['item_name'])) {
            $itemLines = [];
            foreach ($validated['item_name'] as $idx => $name) {
                $name = trim((string)$name);
                if (empty($name)) continue;
                $qty = self::number($validated['item_qty'][$idx] ?? 1, 1);
                $price = self::number($validated['item_price'][$idx] ?? 0);
                $total = self::number($validated['item_total'][$idx] ?? null, round($qty * $price, 2));
                $itemLines[] = "• {$name} — {$qty} টি/একক @ ৳{$price} = ৳{$total}";
            }
            if (!empty($itemLines)) {
                $breakdownString = "\n[মালামাল ও আইটেমের বিবরণ / Itemized List]:\n" . implode("\n", $itemLines);
                $notesText = trim($notesText . $breakdownString);
            }
        }

        $entryNo = IdeaAccountingEntry::generateEntryNo($validated['type'] === 'income' ? 'INC' : 'EXP');

        $entry = IdeaAccountingEntry::create([
            'entry_no'       => $entryNo,
            'type'           => $validated['type'],
            'category'       => $category,
            'title'          => $validated['title'],
            'amount'         => (float) $validated['amount'],
            'entry_date'     => $validated['entry_date'],
            'voucher_no'     => $validated['voucher_no'] ?? null,
            'payment_method' => $validated['payment_method'],
            'party_name'     => $validated['party_name'] ?? null,
            'notes'          => $notesText ?: null,
            'created_by'     => auth()->id(),
        ]);

        $msg = $validated['type'] === 'income' ? 'নতুন আয় এন্ট্রি সংরক্ষিত হয়েছে।' : 'নতুন ব্যয় / ক্রয়ের হিসাব সফলভাবে সংরক্ষিত হয়েছে।';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'entry'   => $entry,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Delete accounting entry.
     */
    public function destroyEntry(IdeaAccountingEntry $entry): RedirectResponse
    {
        $also = $entry->deleteWithSource();

        return back()->with('success', 'লেনদেনটি মুছে ফেলা হয়েছে।' . ($also !== '' ? " সঙ্গে {$also}-ও বাদ গেছে।" : ''));
    }

    /**
     * Invoices Route Alias -> Dynamic Central Hub.
     * সমস্ত ইনভয়েস ও মেমো রিকোয়েস্টকে কেন্দ্রীয় একক ডাইনামিক রুটে রিডাইরেক্ট করে।
     */
    public function invoices(Request $request): mixed
    {
        $allowedParams = $request->only([
            'type', 'status', 'search', 'q', 'from', 'to',
            'date_from', 'date_to', 'page', 'per_page', 'calculator',
            'sort', 'direction', 'payment_status', 'payment_method', 'proposal_status', 'date_preset', 'category', 'sales_category',
        ]);
        // older links used shorter names
        foreach (['from' => 'date_from', 'to' => 'date_to', 'status' => 'payment_status', 'sales_category' => 'category', 'q' => 'search'] as $old => $new) {
            if (isset($allowedParams[$old])) {
                $allowedParams[$new] ??= $allowedParams[$old];
                unset($allowedParams[$old]);
            }
        }

        return redirect()->route('admin.accounting.index', array_merge(['stream' => 'invoices'], $allowedParams));
    }

    /**
     * Unified Normalization Engine for All Accounting, Billing & Ledger Records.
     * সকল আয়, ব্যয়, অনলাইন ও অফলাইন বিলিং রেকর্ডকে একটি ইউনিফায়েড অবজেক্টে রূপান্তর করে।
     */
    protected function normalizeAccountingRecord(string $stream, mixed $item, array $syncedOrdersMap = []): object
    {
        $record = $this->buildAccountingRecord($stream, $item, $syncedOrdersMap);

        // only invoices carry a proposal status; the list view reads it from every row
        if (!property_exists($record, 'proposal_status')) {
            $record->proposal_status = null;
        }

        return $record;
    }

    /** Money that went to a seller, or that a seller spent from the sales cash, as a row of the list. Changed on the seller's own page. */
    private static function sellerOutRecord(string $stream, SellerPayout|SellerEntry $item): object
    {
        $pay = $stream === 'payout';
        $name = $item->user?->name ?? ($pay ? $item->seller_name : null) ?? ('#' . $item->user_id);
        $date = Carbon::parse($pay ? $item->paid_on : $item->entry_date);
        $month = \App\Support\Bn::digits(Carbon::createFromFormat('!Y-m', $item->month)->locale('bn')->translatedFormat('F Y'));
        $no = $pay ? $item->receipt_no : 'SE-' . str_pad((string) $item->id, 5, '0', STR_PAD_LEFT);
        $url = ! $item->user_id ? null : ($pay ? route('admin.registrations.pay', [$item->user_id, 'month' => $item->month]) : route('admin.seller-ledger.show', [$item->user_id, 'month' => $item->month]));
        $paper = $pay && $url ? route('admin.registrations.receipt', [$item->user_id, $item->id]) : $url;
        $label = $pay ? 'সেলারের বেতন-কমিশন' : ($item->kind === 'advance' ? 'সেলারকে অগ্রিম' : 'সেলারের খরচ');

        return (object) (array_fill_keys(['party_phone', 'customer_phone', 'party_org', 'customer_org', 'party_address', 'customer_address', 'online_order_number',
            'synced_invoice_no', 'synced_invoice_id', 'sync_url', 'edit_url', 'receipt_url', 'quick_pay_url', 'delete_url'], null) + [
            'id' => $item->id, 'global_id' => $stream . '_' . $item->id, 'stream' => 'expense', 'stream_label' => 'SELLER',
            'stream_badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'channel' => 'seller', 'channel_label' => 'SELLER', 'channel_badge_class' => 'badge-expense',
            'doc_no' => $no, 'invoice_no' => $no, 'doc_type' => $label, 'doc_icon' => 'fa-solid fa-user-tag text-danger', 'reference_no' => $pay ? $item->reference : null,
            'date' => $date, 'invoice_date' => $date, 'party_name' => $name, 'customer_name' => $name,
            'category' => 'sellers', 'sales_category' => 'sellers', 'category_label' => $label, 'items_count' => 1,
            'items_summary' => $month . ($pay ? '' : ($item->category_label ? ' · ' . $item->category_label : '')),
            'total_amount' => (float) $item->amount, 'grand_total' => (float) $item->amount, 'paid_amount' => (float) $item->amount, 'due_amount' => 0.0,
            'payment_method' => $item->method ?: 'cash', 'payment_status' => 'paid', 'is_online_order' => false, 'is_synced' => false, 'can_sync_invoice' => false,
            'view_url' => $url, 'print_url' => $paper, 'slip_url' => $paper, 'notes' => $item->note, 'raw_model' => $item,
        ]);
    }

    /** The same for the profit report's list of transactions. */
    private static function sellerOutEntries(string $from, string $to): \Illuminate\Support\Collection
    {
        if (! SellerLedger::ready()) {
            return collect();
        }

        return SellerPayout::live()->with('user:id,name,deleted_at')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->get()->map(fn ($p) => self::sellerOutRecord('payout', $p))
            ->concat(SellerEntry::approved()->outOfOffice()->with('user:id,name,deleted_at')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->get()->map(fn ($e) => self::sellerOutRecord('sellerentry', $e)))
            ->map(fn ($r) => (new IdeaAccountingEntry)->forceFill(['type' => 'expense', 'entry_no' => $r->doc_no, 'voucher_no' => $r->doc_no, 'title' => $r->category_label . ': ' . $r->items_summary,
                'category' => $r->category_label, 'amount' => $r->total_amount, 'entry_date' => $r->date->toDateString(), 'payment_method' => $r->payment_method, 'party_name' => $r->party_name, 'notes' => $r->notes]));
    }

    /** "প্রথম বইয়ের নাম ও আরও ২টি" */
    private static function titles(mixed $items): string
    {
        $titles = array_values(array_filter(array_map(fn ($i) => is_array($i) ? trim((string) ($i['title'] ?? $i['name'] ?? '')) : '', (array) $items)));

        return $titles ? $titles[0] . (count($titles) > 1 ? ' ও আরও ' . \App\Support\Bn::num(count($titles) - 1) . 'টি' : '') : '';
    }

    protected function buildAccountingRecord(string $stream, mixed $item, array $syncedOrdersMap = []): object
    {
        if ($stream === 'entry') {
            $isIncome = ($item->type === 'income');
            $date = $item->entry_date ? Carbon::parse($item->entry_date) : ($item->created_at ? Carbon::parse($item->created_at) : null);
            $amount = (float) $item->amount;

            return (object) [
                'id'                      => $item->id,
                'global_id'               => 'entry_' . $item->id,
                'stream'                  => $isIncome ? 'income' : 'expense',
                'stream_label'            => $isIncome ? 'INC' : 'EXP',
                'stream_badge_class'      => $isIncome ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle',
                'channel'                 => 'ledger',
                'channel_label'           => $isIncome ? 'CASH' : 'EXPENSE',
                'channel_badge_class'     => $isIncome ? 'badge-income' : 'badge-expense',
                'doc_no'                  => $item->entry_no ?: ('ENT-' . $item->id),
                'invoice_no'              => $item->entry_no ?: ('ENT-' . $item->id),
                'doc_type'                => $isIncome ? 'Income Voucher' : 'Expense Voucher',
                'doc_icon'                => $isIncome ? 'fa-solid fa-arrow-trend-up text-success' : 'fa-solid fa-arrow-trend-down text-danger',
                'reference_no'            => $item->voucher_no,
                'date'                    => $date,
                'invoice_date'            => $date,
                'party_name'              => $item->party_name ?: ($isIncome ? 'নাম লেখা নেই' : 'অফিস'),
                'customer_name'           => $item->party_name ?: ($isIncome ? 'নাম লেখা নেই' : 'অফিস'),
                'party_phone'             => null,
                'customer_phone'          => null,
                'party_org'               => null,
                'customer_org'            => null,
                'party_address'           => null,
                'customer_address'        => null,
                'category'                => $item->category ?: ($isIncome ? 'General Income' : 'Miscellaneous Expense'),
                'sales_category'          => 'ledger',
                'category_label'          => $item->category ?: ($isIncome ? 'সাধারণ আয়' : 'অন্যান্য খরচ'),
                'items_count'             => 1,
                'items_summary'           => $item->title,
                'total_amount'            => $amount,
                'grand_total'             => $amount,
                'paid_amount'             => $amount,
                'due_amount'              => 0.0,
                'payment_method'          => $item->payment_method ?: 'Cash',
                'payment_status'          => 'paid',
                'is_online_order'         => false,
                'online_order_number'     => null,
                'is_synced'               => false,
                'synced_invoice_no'       => null,
                'synced_invoice_id'       => null,
                'can_sync_invoice'        => false,
                'sync_url'                => null,
                'view_url'                => null,
                'edit_url'                => null,
                'print_url'               => route('admin.accounting.slip', ['type' => 'entry', 'id' => $item->id]),
                'slip_url'                => route('admin.accounting.slip', ['type' => 'entry', 'id' => $item->id]),
                'receipt_url'             => null,
                'quick_pay_url'           => null,
                'delete_url'              => route('admin.accounting.entries.destroy', $item->id),
                'notes'                   => $item->notes,
                'raw_model'               => $item,
            ];
        }

        if ($stream === 'order') {
            $goods = $item->lineItems();
            $kinds = \App\Support\OrderGoods::of($item);
            $bookTitle = $goods ? $goods[0]['title'] . (count($goods) > 1 ? ' ও আরও ' . \App\Support\Bn::num(count($goods) - 1) . 'টি' : '') : 'অনলাইন অর্ডার';
            $paid = $item->amountPaid();
            $due = $item->amountDue();
            $payStatus = ! \App\Support\OrderEffects::isLive($item) ? ($item->payment_status === 'refunded' ? 'refunded' : 'cancelled') : (($due <= 0.001) ? 'paid' : ($paid > 0.001 ? 'partial' : 'unpaid'));
            $date = $item->created_at ? Carbon::parse($item->created_at) : null;
            $docNo = $item->order_number ?: ('ORD-' . $item->id);

            $syncedInv = $syncedOrdersMap[$item->order_number] ?? null;
            $isSynced = !empty($syncedInv);

            return (object) [
                'id'                      => $item->id,
                'global_id'               => 'ord_' . $item->id,
                'stream'                  => 'online',
                'stream_label'            => 'ORD',
                'stream_badge_class'      => 'bg-success-subtle text-success border border-success-subtle',
                'channel'                 => 'online',
                'channel_label'           => 'ONLINE',
                'channel_badge_class'     => 'bg-success-subtle text-success border border-success-subtle',
                'doc_no'                  => $docNo,
                'invoice_no'              => $docNo,
                'doc_type'                => 'Online Customer Order',
                'doc_icon'                => 'fa-solid fa-cart-shopping text-success',
                'reference_no'            => $item->transaction_id ?: $item->tracking_code,
                'date'                    => $date,
                'invoice_date'            => $date,
                'party_name'              => $item->customer_name ?: 'Online Customer',
                'customer_name'           => $item->customer_name ?: 'Online Customer',
                'party_phone'             => $item->customer_phone,
                'customer_phone'          => $item->customer_phone,
                'party_org'               => $item->district ? "জেলা: {$item->district}" : null,
                'customer_org'            => $item->district ? "জেলা: {$item->district}" : null,
                'party_address'           => $item->customer_address,
                'customer_address'        => $item->customer_address,
                'category'                => $kinds[0],
                'sales_category'          => $kinds[0],
                'category_label'          => \App\Support\OrderGoods::label($kinds),
                'items_count'             => (int) (array_sum(array_column($goods, 'qty')) ?: 1),
                'items_summary'           => $bookTitle,
                'total_amount'            => (float) $item->total_amount,
                'grand_total'             => (float) $item->total_amount,
                'paid_amount'             => $paid,
                'due_amount'              => $due,
                'payment_method'          => $item->payment_method ?: 'cod',
                'payment_status'          => $payStatus,
                'is_online_order'         => true,
                'online_order_number'     => $item->order_number,
                'is_synced'               => $isSynced,
                'synced_invoice_no'       => $syncedInv?->invoice_no,
                'synced_invoice_id'       => $syncedInv?->id,
                'can_sync_invoice'        => !$isSynced && \App\Support\OrderEffects::isLive($item),
                'sync_url'                => route('admin.accounting.invoices.sync-order', $item->id),
                'view_url'                => route('admin.ecommerce-orders.show', $item->id),
                'edit_url'                => null,
                'print_url'               => route('admin.ecommerce-orders.slip', $item->id),
                'slip_url'                => route('admin.ecommerce-orders.slip', $item->id),
                'receipt_url'             => route('admin.ecommerce-orders.invoice', $item->id),
                'quick_pay_url'           => null,
                'delete_url'              => null,
                'notes'                   => $item->admin_notes ?: ($item->tracking_code ? "Tracking: {$item->tracking_code}" : null),
                'raw_model'               => $item,
            ];
        }

        if ($stream === 'pos') {
            $paid = (float) ($item->paid_cash + $item->paid_online);
            $total = (float) $item->total;
            $due = max(0.0, $total - $paid);
            $due = $item->status === 'voided' ? 0.0 : $due;
            $payStatus = ($item->status === 'voided') ? 'voided' : ($due <= 0.001 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'));
            $date = $item->created_at ? Carbon::parse($item->created_at) : null;
            $docNo = $item->receipt_no ?: ('POS-' . $item->id);
            $cashierName = $item->cashier?->name ?? 'স্টল অপারেটর';

            return (object) [
                'id'                      => $item->id,
                'global_id'               => 'pos_' . $item->id,
                'stream'                  => 'offline',
                'stream_label'            => 'POS',
                'stream_badge_class'      => 'bg-warning-subtle text-dark border border-warning-subtle',
                'channel'                 => 'offline_pos',
                'channel_label'           => 'STALL',
                'channel_badge_class'     => 'bg-warning-subtle text-dark border border-warning-subtle',
                'doc_no'                  => $docNo,
                'invoice_no'              => $docNo,
                'doc_type'                => 'Stall POS Sale',
                'doc_icon'                => 'fa-solid fa-cash-register text-warning',
                'reference_no'            => $item->trx_id,
                'date'                    => $date,
                'invoice_date'            => $date,
                'party_name'              => $item->customer_name ?: 'Counter Customer',
                'customer_name'           => $item->customer_name ?: 'Counter Customer',
                'party_phone'             => $item->customer_phone,
                'customer_phone'          => $item->customer_phone,
                'party_org'               => "কাউন্টার: {$cashierName}",
                'customer_org'            => "কাউন্টার: {$cashierName}",
                'party_address'           => 'Amar Ekushey Book Fair Stall',
                'customer_address'        => 'Amar Ekushey Book Fair Stall',
                'category'                => 'books',
                'sales_category'          => 'books',
                'category_label'          => 'বই',
                'items_count'             => is_array($item->items_json) ? count($item->items_json) : 1,
                'items_summary'           => is_array($item->items_json) ? count($item->items_json) . ' Books Sold' : 'Book Sale',
                'total_amount'            => $total,
                'grand_total'             => $total,
                'paid_amount'             => $paid,
                'due_amount'              => $due,
                'payment_method'          => $item->payment_method ?: 'Cash',
                'payment_status'          => $payStatus,
                'is_online_order'         => false,
                'online_order_number'     => null,
                'is_synced'               => false,
                'synced_invoice_no'       => null,
                'synced_invoice_id'       => null,
                'can_sync_invoice'        => false,
                'sync_url'                => null,
                'view_url'                => route('admin.pos.receipt', $item->id),
                'edit_url'                => null,
                'print_url'               => route('admin.pos.receipt', $item->id),
                'slip_url'                => route('admin.accounting.slip', ['type' => 'pos', 'id' => $item->id]),
                'receipt_url'             => route('admin.pos.receipt', $item->id),
                'quick_pay_url'           => null,
                'delete_url'              => null,
                'notes'                   => $item->notes,
                'raw_model'               => $item,
            ];
        }

        if ($stream === 'bill') {
            $sellerName = $item->seller?->name ?? 'সেলার স্টোর';
            $paid = (float) $item->paid_amount;
            $due = (float) $item->due_amount;
            $payStatus = ($due <= 0.001 && $item->total > 0.001) ? 'paid' : ($paid > 0.001 ? 'partial' : 'unpaid');
            $date = $item->bill_date ? Carbon::parse($item->bill_date) : ($item->created_at ? Carbon::parse($item->created_at) : null);
            $docNo = $item->bill_no ?: ('BILL-' . $item->id);

            return (object) [
                'id'                      => $item->id,
                'global_id'               => 'bill_' . $item->id,
                'stream'                  => 'offline',
                'stream_label'            => 'BILL',
                'stream_badge_class'      => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                'channel'                 => 'offline_bill',
                'channel_label'           => 'STORE',
                'channel_badge_class'     => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                'doc_no'                  => $docNo,
                'invoice_no'              => $docNo,
                'doc_type'                => 'Store Sales Bill',
                'doc_icon'                => 'fa-solid fa-store text-info',
                'reference_no'            => $item->reference_no,
                'date'                    => $date,
                'invoice_date'            => $date,
                'party_name'              => $item->customer_name ?: $sellerName,
                'customer_name'           => $item->customer_name ?: $sellerName,
                'party_phone'             => $item->customer_phone,
                'customer_phone'          => $item->customer_phone,
                'party_org'               => "সেলার: {$sellerName}",
                'customer_org'            => "সেলার: {$sellerName}",
                'party_address'           => $item->customer_address,
                'customer_address'        => $item->customer_address,
                'category'                => 'books',
                'sales_category'          => 'books',
                'category_label'          => 'বই',
                'items_count'             => is_array($item->items) ? count($item->items) : 1,
                'items_summary'           => self::titles($item->items) ?: 'সেলার বিল',
                'total_amount'            => (float) $item->total,
                'grand_total'             => (float) $item->total,
                'paid_amount'             => $paid,
                'due_amount'              => $due,
                'payment_method'          => $item->payment_method ?: 'cash',
                'payment_status'          => $payStatus,
                'is_online_order'         => false,
                'online_order_number'     => null,
                'is_synced'               => false,
                'synced_invoice_no'       => null,
                'synced_invoice_id'       => null,
                'can_sync_invoice'        => false,
                'sync_url'                => null,
                'view_url'                => route('subadmin.bills.show', $item->id),
                'edit_url'                => route('subadmin.bills.edit', $item->id),
                'print_url'               => route('subadmin.bills.receipt', $item->id),
                'slip_url'                => route('admin.accounting.slip', ['type' => 'bill', 'id' => $item->id]),
                'receipt_url'             => route('subadmin.bills.receipt', $item->id),
                'quick_pay_url'           => route('subadmin.bills.quick-pay', $item->id),
                'delete_url'              => route('subadmin.bills.destroy', $item->id),
                'notes'                   => $item->notes,
                'raw_model'               => $item,
            ];
        }

        if ($stream === 'purchase') {
            $supplierName = $item->party_name ?: 'সরবরাহকারী';
            $paid = (float) $item->paid_amount;
            $due = (float) $item->due_amount;
            $payStatus = ($due <= 0.001 && $item->grand_total > 0.001) ? 'paid' : ($paid > 0.001 ? 'partial' : 'unpaid');
            $date = $item->purchase_date ? Carbon::parse($item->purchase_date) : ($item->created_at ? Carbon::parse($item->created_at) : null);
            $docNo = $item->purchase_no ?: ('PUR-' . $item->id);

            return (object) [
                'id'                      => $item->id,
                'global_id'               => 'pur_' . $item->id,
                'stream'                  => 'purchases',
                'stream_label'            => 'PUR',
                'stream_badge_class'      => 'bg-purple-subtle text-purple border border-purple-subtle',
                'channel'                 => 'supplier',
                'channel_label'           => 'SUPPLIER',
                'channel_badge_class'     => 'bg-purple-subtle text-purple border border-purple-subtle',
                'doc_no'                  => $docNo,
                'invoice_no'              => $docNo,
                'doc_type'                => 'Press & Supplier Purchase',
                'doc_icon'                => 'fa-solid fa-boxes-packing text-purple',
                'reference_no'            => $item->publisher_memo_no,
                'date'                    => $date,
                'invoice_date'            => $date,
                'party_name'              => $supplierName,
                'customer_name'           => $supplierName,
                'party_phone'             => $item->party_phone,
                'customer_phone'          => $item->party_phone,
                'party_org'               => $item->vendor_name ?: $item->supplier_name,
                'customer_org'            => $item->vendor_name ?: $item->supplier_name,
                'party_address'           => $item->vendor_address,
                'customer_address'        => $item->vendor_address,
                'category'                => $item->purchase_category ?: 'books',
                'sales_category'          => $item->purchase_category ?: 'books',
                'category_label'          => 'ক্রয়',
                'items_count'             => 1,
                'items_summary'           => 'Publisher & Press Supply Bill',
                'total_amount'            => (float) $item->grand_total,
                'grand_total'             => (float) $item->grand_total,
                'paid_amount'             => $paid,
                'due_amount'              => $due,
                'payment_method'          => $item->payment_type ?: 'cash',
                'payment_status'          => $payStatus,
                'is_online_order'         => false,
                'online_order_number'     => null,
                'is_synced'               => false,
                'synced_invoice_no'       => null,
                'synced_invoice_id'       => null,
                'can_sync_invoice'        => false,
                'sync_url'                => null,
                'view_url'                => route('admin.purchases.show', $item->id),
                'edit_url'                => route('admin.purchases.edit', $item->id),
                'print_url'               => route('admin.purchases.show', $item->id),
                'slip_url'                => route('admin.accounting.slip', ['type' => 'purchase', 'id' => $item->id]),
                'receipt_url'             => route('admin.purchases.show', $item->id),
                'quick_pay_url'           => null,
                'delete_url'              => route('admin.purchases.destroy', $item->id),
                'notes'                   => $item->notes,
                'raw_model'               => $item,
            ];
        }

        if ($stream === 'payout' || $stream === 'sellerentry') {
            return self::sellerOutRecord($stream, $item);
        }

        // Default: Institutional Invoices (IdeaInvoice)
        $isOnlineOrder = !empty($item->reference_no) && isset($syncedOrdersMap[$item->reference_no]);
        $typeLabel = match($item->type) {
            'challan'   => 'Delivery Challan',
            'quotation' => 'Price Quotation',
            'tender'    => 'Tender Proposal',
            default     => ($isOnlineOrder ? 'Online Order Invoice' : 'Sales Invoice / Cash Memo'),
        };
        $icon = match($item->type) {
            'challan'   => 'fa-solid fa-truck text-success',
            'quotation' => 'fa-solid fa-file-lines text-warning',
            'tender'    => 'fa-solid fa-landmark text-primary',
            default     => ($isOnlineOrder ? 'fa-solid fa-cart-shopping text-success' : 'fa-solid fa-receipt text-primary'),
        };
        $date = $item->invoice_date ? Carbon::parse($item->invoice_date) : ($item->created_at ? Carbon::parse($item->created_at) : null);
        $isProposal = in_array($item->type, ['quotation', 'tender'], true);

        return (object) [
            'id'                      => $item->id,
            'global_id'               => 'inv_' . $item->id,
            'stream'                  => 'invoices',
            'stream_label'            => $isOnlineOrder ? 'ORD' : ($item->type === 'quotation' ? 'QUOT' : ($item->type === 'challan' ? 'CHAL' : ($item->type === 'tender' ? 'TEND' : 'INV'))),
            'stream_badge_class'      => $isOnlineOrder ? 'bg-success-subtle text-success border border-success-subtle' : ($item->type === 'quotation' ? 'bg-warning-subtle text-dark border border-warning-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle'),
            'channel'                 => $isOnlineOrder ? 'online_invoiced' : ($item->type === 'quotation' ? 'quotation' : 'institutional'),
            'channel_label'           => $isOnlineOrder ? 'ONLINE' : ($item->type === 'quotation' ? 'QUOTATION' : ($item->type === 'challan' ? 'CHALLAN' : ($item->type === 'tender' ? 'TENDER' : 'INVOICE'))),
            'channel_badge_class'     => $isOnlineOrder ? 'bg-success-subtle text-success border border-success-subtle' : ($item->type === 'quotation' ? 'bg-warning-subtle text-dark border border-warning-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle'),
            'doc_no'                  => $item->invoice_no,
            'invoice_no'              => $item->invoice_no,
            'doc_type'                => $typeLabel,
            'doc_icon'                => $icon,
            'reference_no'            => $item->reference_no,
            'date'                    => $date,
            'invoice_date'            => $date,
            'party_name'              => $item->customer_name ?: 'Client',
            'customer_name'           => $item->customer_name ?: 'Client',
            'party_phone'             => $item->customer_phone,
            'customer_phone'          => $item->customer_phone,
            'party_org'               => $item->customer_org,
            'customer_org'            => $item->customer_org,
            'party_address'           => $item->customer_address,
            'customer_address'        => $item->customer_address,
            'category'                => $item->sales_category ?: 'books',
            'sales_category'          => $item->sales_category ?: 'books',
            'category_label'          => match($item->sales_category) {
                'printing_goods' => 'ছাপার কাজ',
                'pvc_banner'     => 'ব্যানার',
                'stationery'     => 'স্টেশনারি',
                'books'          => 'বই',
                default          => (ucfirst((string)($item->sales_category ?: 'সাধারণ'))),
            },
            'items_count'             => is_array($item->items) ? count($item->items) : 1,
            'items_summary'           => self::titles($item->items) ?: ($item->subject ?: 'বিল'),
            'total_amount'            => (float) $item->grand_total,
            'grand_total'             => (float) $item->grand_total,
            'paid_amount'             => $isProposal ? 0.0 : (float) $item->paid_amount,
            'due_amount'              => $isProposal ? 0.0 : (float) $item->due_amount,
            'payment_method'          => $item->payment_method ?: 'cash',
            'payment_status'          => $isProposal ? null : ($item->payment_status ?: 'unpaid'),
            'proposal_status'         => $isProposal ? $item->effective_proposal_status : ($item->proposal_status === 'converted' ? 'converted' : null),
            'is_online_order'         => $isOnlineOrder,
            'online_order_number'     => $item->reference_no,
            'is_synced'               => true,
            'synced_invoice_no'       => $item->invoice_no,
            'synced_invoice_id'       => $item->id,
            'can_sync_invoice'        => false,
            'sync_url'                => null,
            'view_url'                => route('admin.accounting.invoices.show', $item->id),
            'edit_url'                => route('admin.accounting.invoices.edit', $item->id),
            'print_url'               => route('admin.accounting.invoices.show', $item->id),
            'slip_url'                => route('admin.accounting.slip', ['type' => 'invoice', 'id' => $item->id]),
            'receipt_url'             => route('admin.accounting.invoices.show', $item->id),
            'quick_pay_url'           => route('admin.accounting.invoices.quick-payment', $item->id),
            'delete_url'              => route('admin.accounting.invoices.destroy', $item->id),
            'notes'                   => $item->notes,
            'raw_model'               => $item,
        ];
    }

    /**
     * Universal Bill & Document Slip Viewer.
     * সকল বিল, মেমো, অর্ডার, পার্সেল এবং রসিদের জন্য কেন্দ্রীয় স্লিপ ও স্টিকার জেনারেটর।
     */
    public function billSlip(Request $request, string $type, int|string $id): View
    {
        $invoiceSettings = self::getInvoiceSettings();
        $slip = null;
        $order = null;

        if ($type === 'order' || $type === 'ecommerce') {
            $order = Order::with(['book', 'user', 'affiliate'])->findOrFail($id);
        } elseif ($type === 'invoice') {
            $invoice = IdeaInvoice::with(['payments', 'creator'])->findOrFail($id);
            $typeBadge = match($invoice->type) {
                'quotation' => 'QUOTATION',
                'tender'    => 'TENDER',
                'challan'   => 'CHALLAN',
                default     => 'INVOICE',
            };
            $firstItemTitle = is_array($invoice->items) && count($invoice->items)
                ? ($invoice->items[0]['title'] ?? $invoice->items[0]['name'] ?? 'Items')
                : ($invoice->subject ?: 'Invoice Items');
            $backUrl = ($invoice->type === 'quotation')
                ? route('admin.accounting.index', ['stream' => 'invoices', 'type' => 'quotation'])
                : route('admin.accounting.index', ['stream' => 'invoices']);

            $slip = [
                'type'             => 'invoice',
                'type_badge'       => $typeBadge,
                'doc_no'           => $invoice->invoice_no,
                'date'             => $invoice->invoice_date ? Carbon::parse($invoice->invoice_date)->format('d M, Y') : date('d M, Y'),
                'customer_name'    => $invoice->customer_name ?: 'Client',
                'customer_phone'   => $invoice->customer_phone,
                'customer_address' => $invoice->customer_address ?: ($invoice->customer_org ? 'Organization: ' . $invoice->customer_org : 'Client Address'),
                'customer_org'     => $invoice->customer_org,
                'total_amount'     => (float) $invoice->grand_total,
                'paid_amount'      => (float) $invoice->paid_amount,
                'due_amount'       => (float) $invoice->due_amount,
                'payment_status'   => $invoice->payment_status ?: 'paid',
                'payment_method'   => $invoice->payment_method ?: 'Cash',
                'items'            => is_array($invoice->items) ? $invoice->items : [],
                'items_count'      => is_array($invoice->items) ? count($invoice->items) : 1,
                'items_title'      => $firstItemTitle,
                'notes'            => $invoice->notes,
                'reference_no'     => $invoice->reference_no,
                'tracking_code'    => $invoice->reference_no,
                'back_url'         => $backUrl,
                'invoice_url'      => route('admin.accounting.invoices.show', $invoice->id),
            ];
        } elseif ($type === 'pos') {
            $pos = PosSale::with(['cashier'])->findOrFail($id);
            $cashierName = $pos->cashier?->name ?? 'স্টল অপারেটর';
            $paid = (float) ($pos->paid_cash + $pos->paid_online);
            $total = (float) $pos->total;
            $due = max(0.0, $total - $paid);
            $slip = [
                'type'             => 'pos',
                'type_badge'       => 'POS Memo',
                'doc_no'           => $pos->receipt_no ?: ('POS-' . $pos->id),
                'date'             => $pos->created_at ? Carbon::parse($pos->created_at)->format('d M, Y') : date('d M, Y'),
                'customer_name'    => $pos->customer_name ?: 'কাউন্টার ক্রেতা',
                'customer_phone'   => $pos->customer_phone,
                'customer_address' => 'অমর একুশে বইমেলা স্টল',
                'customer_org'     => "ক্যাশিয়ার: {$cashierName}",
                'total_amount'     => $total,
                'paid_amount'      => $paid,
                'due_amount'       => $due,
                'payment_status'   => ($due <= 0.001) ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
                'payment_method'   => $pos->payment_method ?: 'নগদ',
                'items'            => is_array($pos->items_json) ? $pos->items_json : [],
                'items_count'      => is_array($pos->items_json) ? count($pos->items_json) : 1,
                'items_title'      => is_array($pos->items_json) && count($pos->items_json) ? ($pos->items_json[0]['name'] ?? $pos->items_json[0]['title'] ?? 'স্টল বিক্রয়') : 'বইমেলা স্টল বই বিক্রয়',
                'notes'            => $pos->notes,
                'reference_no'     => $pos->trx_id,
                'tracking_code'    => $pos->trx_id,
                'back_url'         => route('admin.accounting.index', ['stream' => 'offline']),
                'invoice_url'      => route('admin.pos.receipt', $pos->id),
            ];
        } elseif ($type === 'bill') {
            $bill = Bill::with(['seller', 'customer'])->findOrFail($id);
            $sellerName = $bill->seller?->name ?? 'সেলার স্টোর';
            $slip = [
                'type'             => 'bill',
                'type_badge'       => 'Sales Bill',
                'doc_no'           => $bill->bill_no ?: ('BILL-' . $bill->id),
                'date'             => $bill->bill_date ? Carbon::parse($bill->bill_date)->format('d M, Y') : date('d M, Y'),
                'customer_name'    => $bill->customer_name ?: 'সম্মানিত ক্রেতা',
                'customer_phone'   => $bill->customer_phone,
                'customer_address' => $bill->customer_address ?: ($bill->customer_org ? 'প্রতিষ্ঠান: ' . $bill->customer_org : 'স্টোর গ্রাহক'),
                'customer_org'     => "স্টোর/সেলার: {$sellerName}",
                'total_amount'     => (float) $bill->total,
                'paid_amount'      => (float) $bill->paid_amount,
                'due_amount'       => (float) $bill->due_amount,
                'payment_status'   => $bill->payment_status ?: 'paid',
                'payment_method'   => $bill->payment_method ?: 'cash',
                'items'            => is_array($bill->items) ? $bill->items : [],
                'items_count'      => is_array($bill->items) ? count($bill->items) : 1,
                'items_title'      => is_array($bill->items) && count($bill->items) ? ($bill->items[0]['name'] ?? 'স্টোর আইটেম') : ($bill->subject ?: 'স্টোর বিক্রয়'),
                'notes'            => $bill->notes,
                'reference_no'     => $bill->reference_no,
                'tracking_code'    => $bill->reference_no,
                'back_url'         => route('admin.accounting.index', ['stream' => 'offline']),
                'invoice_url'      => route('subadmin.bills.receipt', $bill->id),
            ];
        } elseif ($type === 'purchase') {
            $purchase = PublisherPurchase::with(['publisher'])->findOrFail($id);
            $slip = [
                'type'             => 'purchase',
                'type_badge'       => 'ক্রয় ভাউচার / PURCHASE',
                'doc_no'           => $purchase->purchase_no ?: ('PUR-' . $purchase->id),
                'date'             => $purchase->purchase_date ? Carbon::parse($purchase->purchase_date)->format('d M, Y') : date('d M, Y'),
                'customer_name'    => $purchase->vendor_name ?: ($purchase->supplier_name ?: 'সরবরাহকারী'),
                'customer_phone'   => $purchase->vendor_phone,
                'customer_address' => $purchase->vendor_address ?: 'প্রেস / সাপ্লায়ার ঠিকানা',
                'customer_org'     => $purchase->publisher?->name ?? 'আইডিয়া প্রকাশন',
                'total_amount'     => (float) $purchase->grand_total,
                'paid_amount'      => (float) $purchase->paid_amount,
                'due_amount'       => (float) $purchase->due_amount,
                'payment_status'   => $purchase->payment_status ?: 'paid',
                'payment_method'   => $purchase->payment_type ?: 'cash',
                'items'            => [],
                'items_count'      => 1,
                'items_title'      => 'প্রেস, কাগজ ও বই সরবরাহ',
                'notes'            => $purchase->notes,
                'reference_no'     => $purchase->publisher_memo_no,
                'tracking_code'    => $purchase->publisher_memo_no,
                'back_url'         => route('admin.accounting.index', ['stream' => 'purchases']),
                'invoice_url'      => route('admin.purchases.show', $purchase->id),
            ];
        } elseif ($type === 'entry') {
            $entry = IdeaAccountingEntry::findOrFail($id);
            $isIncome = ($entry->type === 'income');
            $slip = [
                'type'             => 'entry',
                'type_badge'       => $isIncome ? 'আয় রসিদ / INCOME' : 'ব্যয় ভাউচার / EXPENSE',
                'doc_no'           => $entry->entry_no ?: ('ENT-' . $entry->id),
                'date'             => $entry->entry_date ? Carbon::parse($entry->entry_date)->format('d M, Y') : date('d M, Y'),
                'customer_name'    => $entry->party_name ?: ($isIncome ? 'গ্রাহক / উৎস' : 'অফিস / সেবা প্রদানকারী'),
                'customer_phone'   => null,
                'customer_address' => 'আইডিয়া প্রকাশন ও বুক শপ',
                'customer_org'     => 'ক্যাটাগরি: ' . ($entry->category ?: ($isIncome ? 'সাধারণ আয়' : 'সাধারণ ব্যয়')),
                'total_amount'     => (float) $entry->amount,
                'paid_amount'      => (float) $entry->amount,
                'due_amount'       => 0.0,
                'payment_status'   => 'paid',
                'payment_method'   => $entry->payment_method ?: 'cash',
                'items'            => [],
                'items_count'      => 1,
                'items_title'      => $entry->title,
                'notes'            => $entry->notes,
                'reference_no'     => $entry->voucher_no,
                'tracking_code'    => $entry->voucher_no,
                'back_url'         => route('admin.accounting.index', ['stream' => $isIncome ? 'income' : 'expense']),
                'invoice_url'      => null,
            ];
        } else {
            abort(404, 'Invalid slip type');
        }

        return view('admin.orders.ecommerce-slip', compact('slip', 'order', 'invoiceSettings'));
    }

    /**
     * Convert an online customer order into an official Idea Invoice & Memo.
     */
    public function syncOrderToInvoice(Order $order): RedirectResponse
    {
        // a quotation may carry the same number: that is not the bill of this order
        $existing = \App\Support\OrderInvoiceLink::invoiceOf($order);
        if ($existing) {
            return redirect()->route('admin.accounting.invoices.show', $existing->id)
                ->with('info', "এই অর্ডারের জন্য ইতিমধ্যে ইনভয়েস #{$existing->invoice_no} তৈরি করা আছে।");
        }

        if (! \App\Support\OrderEffects::isLive($order)) {
            return back()->with('error', 'বাতিল, ফেরত বা মুছে ফেলা অর্ডারের বিল তৈরি করা যায় না।');
        }

        $invoice = \App\Support\OrderInvoiceLink::quietly(fn () => DB::transaction(function () use ($order) {
            // Re-check inside the transaction so a double click cannot create two invoices.
            Order::whereKey($order->id)->lockForUpdate()->first();
            if (\App\Support\OrderInvoiceLink::invoiceOf($order)) {
                return null;
            }

            $figures = \App\Support\OrderInvoiceLink::figures($order);
            $invoice = IdeaInvoice::create($figures + [
                'invoice_no'       => IdeaInvoice::nextNumber('invoice', 'books'),
                'type'             => 'invoice',
                'sales_category'   => 'books',
                'subject'          => "অনলাইন অর্ডার #{$order->order_number} বিল ও চালান",
                'reference_no'     => $order->order_number,
                'customer_name'    => $order->customer_name ?: 'সম্মানিত অনলাইন ক্রেতা',
                'customer_phone'   => $order->customer_phone,
                'customer_address' => $order->customer_address,
                // the day of the sale, so the month's sales stay the same whether the order has a bill or not
                'invoice_date'     => $order->created_at ? $order->created_at->format('Y-m-d') : date('Y-m-d'),
                'tax'              => 0,
                'paid_amount'      => 0,
                'due_amount'       => (float) $order->total_amount,
                'payment_method'   => $order->payment_method ?: 'cash',
                'payment_status'   => 'unpaid',
                'notes'            => "অনলাইন শপ থেকে অর্ডার রূপান্তর। Trx ID: " . ($order->transaction_id ?: 'N/A'),
                'created_by'       => IdeaInvoicePayment::actorId(),
            ]);

            // what was received so far, each part on the day it came
            foreach (\App\Support\OrderInvoiceLink::received($order) as $part) {
                IdeaInvoicePayment::record($invoice, $part, IdeaInvoicePayment::actorId());
            }

            $invoice->recalculatePayments();

            return $invoice;
        }));

        if (!$invoice) {
            $existing = \App\Support\OrderInvoiceLink::invoiceOf($order);

            return redirect()->route('admin.accounting.invoices.show', $existing->id)
                ->with('info', "এই অর্ডারের জন্য ইতিমধ্যে ইনভয়েস #{$existing->invoice_no} তৈরি করা আছে।");
        }

        return redirect()->route('admin.accounting.invoices.show', $invoice->id)
            ->with('success', "অনলাইন অর্ডার #{$order->order_number} সফলভাবে প্রাতিষ্ঠানিক ইনভয়েস #{$invoice->invoice_no}-এ রূপান্তর করা হয়েছে!");
    }

    /**
     * Export filtered invoices to CSV, JSON, or formatted stream.
     */
    public function exportInvoices(Request $request): mixed
    {
        $text = fn (string $key) => $request->string($key)->trim()->value();
        $type = $text('type');
        $salesCategory = $text('sales_category');
        $status = $text('payment_status');
        $search = $text('search');
        $dateFrom = self::day($request->input('date_from'));
        $dateTo = self::day($request->input('date_to'));
        $format = $text('format') ?: 'csv';

        $query = IdeaInvoice::query()
            ->with('creator')
            ->when($type, fn($q) => $q->where('type', $type))
            ->when($salesCategory && in_array($salesCategory, ['books', 'stationery', 'printing_goods', 'other']), function($q) use ($salesCategory) {
                if ($salesCategory === 'books') {
                    $q->where(fn($sub) => $sub->where('sales_category', 'books')->orWhereNull('sales_category'));
                } else {
                    $q->where('sales_category', $salesCategory);
                }
            })
            ->when($status, fn($q) => $q->where('payment_status', $status))
            ->when($dateFrom, fn($q) => $q->whereDate('invoice_date', '>=', $dateFrom))
            ->when($dateTo, fn($q) => $q->whereDate('invoice_date', '<=', $dateTo))
            ->when($search, function ($q, $term) {
                $like = '%' . $term . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('invoice_no', 'like', $like)
                      ->orWhere('customer_name', 'like', $like)
                      ->orWhere('customer_org', 'like', $like)
                      ->orWhere('customer_phone', 'like', $like)
                      ->orWhere('customer_email', 'like', $like)
                      ->orWhere('reference_no', 'like', $like)
                      ->orWhere('subject', 'like', $like);
                });
            })
            ->latest('invoice_date')
            ->latest('id');

        $invoices = $query->get();

        if ($format === 'json') {
            return response()->json([
                'success' => true,
                'count'   => $invoices->count(),
                'data'    => $invoices,
            ]);
        }

        // CSV Export with UTF-8 BOM
        $filename = 'idea-invoices-' . date('Y-m-d-His') . '.csv';
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($invoices) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'Invoice / Document #',
                'Type',
                'Sales Category',
                'Date',
                'Due Date',
                'Customer Name',
                'Organization',
                'Phone',
                'Email',
                'Address',
                'Subject / Ref',
                'Subtotal (BDT)',
                'Discount (BDT)',
                'Tax/VAT (BDT)',
                'Grand Total (BDT)',
                'Paid Amount (BDT)',
                'Due Amount (BDT)',
                'Payment Status',
            ]);

            foreach ($invoices as $inv) {
                fputcsv($handle, array_map([OrderToolsController::class, 'cell'], [
                    $inv->invoice_no,
                    $inv->type_label,
                    $inv->category_label,
                    $inv->invoice_date ? $inv->invoice_date->format('Y-m-d') : '',
                    $inv->due_date ? $inv->due_date->format('Y-m-d') : '',
                    $inv->customer_name,
                    $inv->customer_org,
                    $inv->customer_phone,
                    $inv->customer_email,
                    $inv->customer_address,
                    $inv->subject ?: ($inv->reference_no ?: ''),
                    number_format((float)$inv->subtotal, 2, '.', ''),
                    number_format((float)$inv->discount, 2, '.', ''),
                    number_format((float)$inv->tax, 2, '.', ''),
                    number_format((float)$inv->grand_total, 2, '.', ''),
                    number_format((float)$inv->paid_amount, 2, '.', ''),
                    number_format((float)$inv->due_amount, 2, '.', ''),
                    strtoupper($inv->payment_status ?? 'unpaid'),
                ]));
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Handle Bulk Actions for Invoices & Documents.
     */
    public function bulkActionInvoices(Request $request): JsonResponse|RedirectResponse
    {
        $action = $request->input('action');
        $ids = $request->input('invoice_ids', []);

        if (is_string($ids)) {
            $ids = array_filter(explode(',', $ids));
        }

        if (empty($ids) || !is_array($ids)) {
            $msg = 'অনুগ্রহ করে অন্তত একটি ডকুমেন্ট নির্বাচন করুন।';
            return $request->expectsJson() ? response()->json(['success' => false, 'message' => $msg], 422) : back()->with('error', $msg);
        }

        $count = count($ids);
        $updated = 0;

        switch ($action) {
            case 'delete':
                DB::transaction(function () use ($ids, &$updated) {
                    foreach (IdeaInvoice::whereIn('id', $ids)->get() as $inv) {
                        $inv->deleteWithLedger();
                        $updated++;
                    }
                });
                $message = "সফলভাবে {$updated} টি ডকুমেন্ট মুছে ফেলা হয়েছে।";
                break;

            case 'mark_paid':
                DB::transaction(function () use ($ids, &$updated) {
                    foreach (IdeaInvoice::whereIn('id', $ids)->get() as $inv) {
                        if (!$inv->acceptsPayments()) {
                            continue;
                        }
                        $remaining = $inv->remainingDue();
                        if ($remaining > 0) {
                            IdeaInvoicePayment::record($inv, [
                                'amount'         => $remaining,
                                'payment_date'   => now()->toDateString(),
                                'payment_method' => $inv->payment_method ?: 'cash',
                                'note'           => 'Bulk mark paid',
                            ], IdeaInvoicePayment::actorId());
                        }
                        $inv->recalculatePayments();
                        $updated++;
                    }
                });
                $message = "সফলভাবে {$updated} টি ডকুমেন্ট পরিশোধিত (Paid) চিহ্নিত করা হয়েছে। কোটেশন/দরপত্র বাদ দেওয়া হয়েছে।";
                break;

            case 'mark_unpaid':
                DB::transaction(function () use ($ids, &$updated) {
                    foreach (IdeaInvoice::whereIn('id', $ids)->get() as $inv) {
                        if (!$inv->acceptsPayments()) {
                            continue;
                        }
                        $inv->clearPayments();
                        $inv->recalculatePayments();
                        $updated++;
                    }
                });
                $message = "সফলভাবে {$updated} টি ডকুমেন্ট বকেয়া (Unpaid) চিহ্নিত করা হয়েছে। সংশ্লিষ্ট পেমেন্ট ও আয়ের এন্ট্রি সরানো হয়েছে।";
                break;

            case 'convert_to_invoice':
            case 'convert_to_challan':
                $target = $action === 'convert_to_invoice' ? 'invoice' : 'challan';
                DB::transaction(function () use ($ids, $target, &$updated) {
                    foreach (IdeaInvoice::whereIn('id', $ids)->get() as $inv) {
                        $inv->update(['type' => $target] + (in_array($inv->type, ['quotation', 'tender'], true) ? ['proposal_status' => 'converted'] : []));
                        $inv->recalculatePayments();
                        $inv->syncStock();
                        IdeaAccountingEntry::where('invoice_id', $inv->id)->update(['category' => $inv->incomeCategory()]);
                        $updated++;
                    }
                });
                $message = $target === 'invoice'
                    ? "সফলভাবে {$updated} টি ডকুমেন্ট বিল/ইনভয়েস-এ রূপান্তর করা হয়েছে।"
                    : "সফলভাবে {$updated} টি ডকুমেন্ট ডেলিভারি চালান-এ রূপান্তর করা হয়েছে।";
                break;

            default:
                $message = 'অকার্যকর বাল্ক অ্যাকশন।';
                return $request->expectsJson() ? response()->json(['success' => false, 'message' => $message], 400) : back()->with('error', $message);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'count'   => $updated,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Record Quick Payment directly from the Invoice Index Table (AJAX).
     */
    public function quickPayment(Request $request, IdeaInvoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'amount'         => 'required|numeric|min:0.01',
            'payment_date'   => 'required|date',
            'payment_method' => 'required|string|max:50',
            'transaction_ref'=> 'nullable|string|max:100',
            'note'           => 'nullable|string|max:500',
        ]);

        if (!$invoice->acceptsPayments()) {
            return response()->json(['success' => false, 'message' => 'কোটেশন বা দরপত্রে পেমেন্ট জমা নেওয়া যায় না।'], 422);
        }

        $amount = round((float) $validated['amount'], 2);

        $result = DB::transaction(function () use ($invoice, $validated, $amount) {
            $locked = IdeaInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->payments()->count() === 0 && (float) $locked->paid_amount > 0) {
                IdeaInvoicePayment::record($locked, [
                    'payment_date'   => $locked->invoice_date,
                    'amount'         => (float) $locked->paid_amount,
                    'payment_method' => $locked->payment_method ?: 'cash',
                    'note'           => 'অগ্রিম জমা (Advance Payment)',
                ], $locked->created_by);
            }

            $remaining = $locked->remainingDue();
            if ($amount > $remaining + 0.004) {
                return ['error' => 'জমার পরিমাণ (৳' . number_format($amount, 2) . ') বকেয়ার (৳' . number_format($remaining, 2) . ') চেয়ে বেশি হতে পারে না।'];
            }

            $payment = IdeaInvoicePayment::record($locked, [
                'payment_date'    => $validated['payment_date'],
                'amount'          => $amount,
                'payment_method'  => $validated['payment_method'],
                'transaction_ref' => $validated['transaction_ref'] ?? null,
                'note'            => $validated['note'] ?? 'Quick payment',
            ], IdeaInvoicePayment::actorId());

            $locked->recalculatePayments();

            return ['invoice' => $locked->fresh(), 'payment' => $payment];
        });

        if (isset($result['error'])) {
            return response()->json(['success' => false, 'message' => $result['error']], 422);
        }

        $invoice = $result['invoice'];

        return response()->json([
            'success'        => true,
            'message'        => "বিল #{$invoice->invoice_no}-এ ৳" . number_format($amount, 2) . " পেমেন্ট জমা নেওয়া হয়েছে।",
            'paid_amount'    => (float) $invoice->paid_amount,
            'due_amount'     => (float) $invoice->due_amount,
            'grand_total'    => (float) $invoice->grand_total,
            'payment_status' => $invoice->payment_status,
            'payment_no'     => $result['payment']->payment_no,
        ]);
    }

    /**
     * Universal Quick Pay Handler across Invoices, Seller Bills, and Online Orders.
     */
    public function quickPayUniversal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type'    => 'required|in:invoice,bill,order',
            'target_id'      => 'required|integer',
            'amount'         => 'required|numeric|min:0.01|max:9999999999',
            'payment_date'   => 'required|date',
            'payment_method' => 'required|string|max:50',
            'transaction_ref'=> 'nullable|string|max:100',
            'note'           => 'nullable|string|max:500',
        ]);

        $amount = (float) $validated['amount'];
        $type = $validated['target_type'];
        $id = $validated['target_id'];
        $userId = auth()->id() ?: null;

        if ($type === 'invoice') {
            $invoice = IdeaInvoice::findOrFail($id);
            return $this->quickPayment($request, $invoice);
        }

        if ($type === 'bill') {
            $bill = Bill::findOrFail($id);
            // the bill's own lines of money are the record; a second entry in the books would count it twice
            try {
                $got = BillMoney::receive($bill, ['amount' => $amount, 'method' => $validated['payment_method'], 'paid_on' => $validated['payment_date'],
                    'note' => mb_substr(trim((($validated['transaction_ref'] ?? null) ? 'TrxID ' . $validated['transaction_ref'] . ' · ' : '') . ($validated['note'] ?? '')), 0, 255) ?: null], ' · হিসাবের পাতা থেকে');
            } catch (ValidationException $e) {
                return response()->json(['success' => false, 'message' => \Illuminate\Support\Arr::first(\Illuminate\Support\Arr::flatten($e->errors()))], 422);
            }
            $bill->refresh();
            AdminDashboardService::forgetMoney();

            return response()->json([
                'success'        => $got > 0,
                'message'        => $got > 0 ? "সেলার বিল #{$bill->bill_no}-এ ৳" . number_format($got, 2) . ' জমা হয়েছে।' : 'এই বিলে কিছু বাকি নেই।',
                'paid_amount'    => (float) $bill->paid_amount,
                'due_amount'     => (float) $bill->due_amount,
                'payment_status' => $bill->payment_status,
            ], $got > 0 ? 200 : 422);
        }

        if ($type === 'order') {
            $order = Order::findOrFail($id);

            // An order that already became an invoice is settled through that invoice.
            $linked = \App\Support\OrderInvoiceLink::invoiceOf($order);
            if ($linked) {
                return $this->quickPayment($request, $linked);
            }

            [$message, $code] = DB::transaction(function () use ($order, $amount, $validated) {
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! \App\Support\OrderEffects::isLive($order)) {
                    return ['বাতিল, ফেরত বা রিফান্ড হওয়া অর্ডারে টাকা জমা নেওয়া যায় না।', 422];
                }
                if ($amount > $order->amountDue() + 0.004) {
                    return ['জমার পরিমাণ (৳' . number_format($amount, 2) . ') বাকির (৳' . number_format($order->amountDue(), 2) . ') চেয়ে বেশি হতে পারে না।', 422];
                }
                if (($trx = $validated['transaction_ref'] ?? null) && ($other = \App\Support\OrderPayment::trxOwner($trx, $order->id))) {
                    return ["এই TrxID আগেই অর্ডার #{$other->order_number}-এ ব্যবহার হয়েছে।", 422];
                }
                $order->paymentLine = ['paid_on' => \Illuminate\Support\Carbon::parse($validated['payment_date'])->toDateString(), 'method' => $validated['payment_method'],
                    'transaction_id' => $trx, 'note' => $validated['note'] ?? 'হিসাবের পাতা থেকে'];
                if ($trx && ! $order->transaction_id) {
                    $order->transaction_id = $trx;
                }
                \App\Support\OrderPayment::setPaid($order, $order->amountPaid() + $amount)->save();

                return ["অর্ডার #{$order->order_number}-এ ৳" . number_format($amount, 2) . ' জমা হয়েছে।' . ($order->amountDue() > 0 ? ' বাকি ৳' . number_format($order->amountDue(), 2) . '।' : ' পুরো টাকা পরিশোধ।'), 200];
            });
            $order->refresh();

            return response()->json([
                'success'        => $code === 200,
                'message'        => $message,
                'paid_amount'    => $order->amountPaid(),
                'due_amount'     => $order->amountDue(),
                'payment_status' => $order->payment_status,
            ], $code);
        }

        return response()->json(['success' => false, 'message' => 'অকার্যকর রিকোয়েস্ট'], 422);
    }

    /**
     * Duplicate an existing invoice into a new draft / document.
     */
    public function duplicateInvoice(Request $request, IdeaInvoice $invoice): RedirectResponse
    {
        $newNo = IdeaInvoice::nextNumber($invoice->type, $invoice->sales_category ?? 'books');

        $cloned = $invoice->replicate([
            'invoice_no',
            'access_token',
            'paid_amount',
            'due_amount',
            'payment_status',
            'emailed_at',
            'email_logs',
            'stock_moves',      // the copy has taken no books yet
            'delivered_on',
        ]);
        // the older dues are asked for on the first paper already
        $cloned->grand_total = round((float) $invoice->grand_total - (float) $invoice->previous_due, 2);
        $cloned->previous_due = 0;
        if ($cloned->reference_no && Order::withTrashed()->where('order_number', $cloned->reference_no)->exists()) {
            $cloned->reference_no = null;     // an order belongs to one bill only
        }
        $cloned->due_date = null;

        $cloned->invoice_no = $newNo;
        $cloned->invoice_date = now();
        $cloned->paid_amount = 0;
        $cloned->due_amount = $cloned->grand_total;
        $cloned->payment_status = 'unpaid';
        $cloned->proposal_status = in_array($cloned->type, ['quotation', 'tender'], true) ? 'draft' : null;
        $cloned->access_token = \Illuminate\Support\Str::random(32);
        $cloned->created_by = IdeaInvoicePayment::actorId();
        $cloned->save();
        $cloned->syncStock();

        return redirect()->route('admin.accounting.invoices.edit', $cloned->id)
            ->with('success', "ডকুমেন্টটি সফলভাবে ক্লোন করা হয়েছে। নতুন নম্বর: #{$cloned->invoice_no}");
    }

    /**
     * Send Instant SMS Notification with Invoice Details & Public Link.
     */
    public function quickSendSms(Request $request, IdeaInvoice $invoice): JsonResponse
    {
        $phone = trim((string)($request->input('phone') ?: $invoice->customer_phone));
        if (empty($phone)) {
            return response()->json(['success' => false, 'message' => 'গ্রাহকের মোবাইল নম্বর পাওয়া যায়নি।'], 422);
        }

        $customerName = trim((string)($invoice->customer_name ?: 'Customer'));
        $publicUrl = $invoice->public_url;
        $grandTotal = number_format((float)$invoice->grand_total, 2);
        $dueAmount = number_format((float)$invoice->due_amount, 2);

        $smsMessage = "Idea Publication: Dear {$customerName}, your invoice #{$invoice->invoice_no} (Total: BDT {$grandTotal}, Due: BDT {$dueAmount}) is ready. View: {$publicUrl}";

        // Ensure length stays compact
        if (strlen($smsMessage) > 160) {
            $smsMessage = "Idea Publication: Invoice #{$invoice->invoice_no} (Total: BDT {$grandTotal}, Due: BDT {$dueAmount}). View: {$publicUrl}";
        }

        try {
            $res = \App\Services\SmsService::send($phone, $smsMessage);
            return response()->json([
                'success' => !empty($res['success']),
                'message' => !empty($res['success']) ? "গ্রাহকের মোবাইলে সফলভাবে SMS পাঠানো হয়েছে।" : ($res['message'] ?? "SMS পাঠাতে ব্যর্থ হয়েছে।"),
                'details' => $res,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'SMS প্রেরণ ত্রুটি: ' . \App\Support\SafeError::text($e)], 500);
        }
    }

    /**
     * Live search books for invoice creation.
     */
    public function searchBooks(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->value();
        if (strlen($q) < 1) {
            return response()->json([]);
        }

        $bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $enDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $normalized = str_replace($bnDigits, $enDigits, $q);
        $words = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_values(array_unique(array_filter(array_merge([$q, $normalized], $words))));

        $books = Book::query()
            ->with(['publisher', 'authorLink', 'authors'])
            ->where(function ($masterQuery) use ($tokens) {
                foreach ($tokens as $token) {
                    $like = '%' . $token . '%';
                    $masterQuery->where(function ($query) use ($like, $token) {
                        $query->where('title', 'like', $like)
                              ->orWhere('subtitle', 'like', $like)
                              ->orWhere('isbn', 'like', $like)
                              ->orWhere('sku', 'like', $like)
                              ->orWhere('author_name', 'like', $like)
                              ->orWhere('translator_name', 'like', $like)
                              ->orWhere('editor_name', 'like', $like)
                              ->orWhereHas('authorLink', fn($a) => $a->where('name', 'like', $like))
                              ->orWhereHas('authors', fn($a) => $a->where('name', 'like', $like));
                    });
                }
            })
            ->limit(25)
            ->get()
            ->map(function ($book) {
                $pbReg = (float)($book->price ?: ($book->hardcover_price ?: 0));
                $pbDisc = (float)($book->discount_price ?: 0);
                $pbSell = ($pbDisc > 0 && $pbDisc < $pbReg) ? $pbDisc : $pbReg;
                $pbDiscPct = ($pbReg > 0 && $pbSell < $pbReg) ? round((($pbReg - $pbSell) / $pbReg) * 100, 1) : 0;

                $hcReg = (float)($book->hardcover_price ?: ($book->price ?: 0));
                $hcDisc = (float)($book->hardcover_discount_price ?: 0);
                $hcSell = ($hcDisc > 0 && $hcDisc < $hcReg) ? $hcDisc : ($pbSell ?: $hcReg);
                $hcDiscPct = ($hcReg > 0 && $hcSell < $hcReg) ? round((($hcReg - $hcSell) / $hcReg) * 100, 1) : 0;

                $hasHardcover = $book->has_hardcover; // binding decides (Book::bindings()), not leftover prices
                $hasPaperback = $book->has_paperback;

                return [
                    'id'                       => $book->id,
                    'title'                    => $book->title,
                    'subtitle'                 => $book->subtitle,
                    'author_name'              => $book->author_name ?? ($book->authorLink->name ?? ''),
                    'cover_type'               => $book->cover_type ?? 'paperback',
                    'has_paperback'            => $hasPaperback,
                    'has_hardcover'            => $hasHardcover,
                    'paperback_price'          => $pbReg,
                    'paperback_discount_price' => $pbDisc,
                    'paperback_selling_price'  => $pbSell,
                    'paperback_discount_pct'   => $pbDiscPct,
                    'hardcover_price'          => $hcReg,
                    'hardcover_discount_price' => $hcDisc,
                    'hardcover_selling_price'  => $hcSell,
                    'hardcover_discount_pct'   => $hcDiscPct,
                    'regular_price'            => $pbReg ?: $hcReg,
                    'selling_price'            => $pbSell ?: $hcSell,
                    'discount_pct'             => $pbDiscPct ?: $hcDiscPct,
                    'stock_quantity'           => (int) ($book->stock_quantity ?? 0),
                    'isbn'                     => $book->isbn,
                    'cover_image'              => $book->cover_url ?: ($book->cover_image ? asset('storage/' . ltrim($book->cover_image, '/')) : null),
                ];
            });

        return response()->json($books);
    }

    /**
     * Quick publish / store new book into Bookshop catalog.
     */
    public function quickStoreBook(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'          => 'required|string|max:255',
            'author_name'    => 'nullable|string|max:255',
            'price'          => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'hardcover_price'=> 'nullable|numeric|min:0',
            'cover_type'     => 'nullable|in:paperback,hardcover,both',
            'stock_quantity' => 'nullable|integer|min:0',
            'isbn'           => 'nullable|string|max:50',
        ]);

        $title = trim($validated['title']);
        $slugBase = Str::slug($title);
        $slug = $slugBase ?: ('book-' . time() . '-' . rand(100, 999));
        $counter = 1;
        while (Book::where('slug', $slug)->exists()) {
            $slug = ($slugBase ?: 'book') . '-' . time() . '-' . $counter++;
        }

        $regPrice = (float) $validated['price'];
        $discPrice = isset($validated['discount_price']) && is_numeric($validated['discount_price']) && (float)$validated['discount_price'] > 0
            ? (float) $validated['discount_price']
            : null;
        $hcPrice = isset($validated['hardcover_price']) && is_numeric($validated['hardcover_price']) && (float)$validated['hardcover_price'] > 0
            ? (float) $validated['hardcover_price']
            : null;

        $coverType = $validated['cover_type'] ?? 'paperback';
        if ($hcPrice > 0 && $regPrice <= 0) {
            $coverType = 'hardcover';
        }

        $stock = isset($validated['stock_quantity']) ? (int)$validated['stock_quantity'] : 50;

        $book = Book::create([
            'title'           => $title,
            'slug'            => $slug,
            'author_name'     => !empty($validated['author_name']) ? trim($validated['author_name']) : null,
            'price'           => $regPrice,
            'discount_price'  => $discPrice,
            'hardcover_price' => $hcPrice,
            'cover_type'      => $coverType,
            'stock_quantity'  => $stock,
            'isbn'            => $validated['isbn'] ?? null,
            'publisher_id'    => $validated['publisher_id'] ?? (\Modules\Publisher\Models\Publisher::where('name', 'LIKE', '%আইডিয়া%')->orWhere('slug', 'ideaprokashon')->value('id') ?: 2),
            'is_active'       => true,
            'format'          => 'printed',
        ]);

        $sellPrice = ($discPrice && $discPrice < $regPrice) ? $discPrice : $regPrice;
        $discPct = ($regPrice > 0 && $sellPrice < $regPrice) ? round((($regPrice - $sellPrice) / $regPrice) * 100, 1) : 0;

        return response()->json([
            'success' => true,
            'message' => "বইটি সফলভাবে বুকশপে যুক্ত করা হয়েছে।",
            'book'    => [
                'id'                       => $book->id,
                'title'                    => $book->title,
                'author_name'              => $book->author_name,
                'cover_type'               => $book->cover_type,
                'regular_price'            => $regPrice,
                'discount_price'           => $discPrice,
                'selling_price'            => $sellPrice,
                'discount_pct'             => $discPct,
                'hardcover_price'          => $hcPrice,
                'stock_quantity'           => $stock,
                'isbn'                     => $book->isbn,
                'cover_image'              => null,
                'has_paperback'            => in_array($coverType, ['paperback', 'both']),
                'has_hardcover'            => in_array($coverType, ['hardcover', 'both']),
            ],
        ]);
    }

    /**
     * Create Bill, Delivery Challan, Quotation or Tender.
     */
    public function createInvoice(Request $request): View
    {
        $books = Book::where('is_active', true)
            ->with(['publisher:id,name', 'category:id,name'])
            ->select('id', 'title', 'subtitle', 'author_name', 'cover_type', 'format', 'price', 'discount_price', 'hardcover_price', 'hardcover_discount_price', 'stock_quantity', 'isbn', 'publisher_id', 'category_id')
            ->orderBy('title')
            ->limit(1000)
            ->get();
        
        $selectedType = $request->query('type', 'invoice');
        if (!in_array($selectedType, ['invoice', 'challan', 'quotation', 'tender'])) {
            $selectedType = 'invoice';
        }

        $salesCategory = $request->query('sales_category', 'books');
        if (!in_array($salesCategory, ['books', 'stationery', 'printing_goods', 'pvc_banner', 'other'])) {
            $salesCategory = 'books';
        }

        $suggestedNo = IdeaInvoice::nextNumber($selectedType, $salesCategory);
        $invoiceSettings = self::getInvoiceSettings();

        return view('admin.accounting.invoices.create', compact('books', 'suggestedNo', 'selectedType', 'salesCategory', 'invoiceSettings'));
    }

    public function nextInvoiceNumber(Request $request): JsonResponse
    {
        $category = $request->input('sales_category') ?? $request->input('category') ?? 'books';
        $request->merge(['sales_category' => $category]);

        $validated = $request->validate([
            'type'           => 'required|in:invoice,challan,quotation,tender',
            'sales_category' => 'nullable|in:books,stationery,printing_goods,pvc_banner,other',
        ]);

        $salesCategory = $validated['sales_category'] ?? 'books';

        return response()->json([
            'invoice_no' => IdeaInvoice::nextNumber($validated['type'], $salesCategory),
        ]);
    }

    /**
     * Live Customer Search for Auto-filling Document & Client Information.
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $q = trim((string)$request->input('q', ''));
        if (mb_strlen($q) < 1) {
            return response()->json([]);
        }

        $results = collect();
        $seenKeys = [];

        // 1. Search in IdeaInvoice history (contains full client details: org, designation, address)
        $invoices = IdeaInvoice::query()
            ->where(function ($query) use ($q) {
                $query->where('customer_name', 'like', "%{$q}%")
                    ->orWhere('customer_phone', 'like', "%{$q}%")
                    ->orWhere('customer_org', 'like', "%{$q}%")
                    ->orWhere('customer_email', 'like', "%{$q}%");
            })
            ->latest('id')
            ->limit(40)
            ->get();

        foreach ($invoices as $inv) {
            $name = trim((string)$inv->customer_name);
            $phone = trim((string)$inv->customer_phone);
            if (empty($name) && empty($phone)) continue;

            $key = mb_strtolower(($phone ?: '') . '_' . ($name ?: ''));
            if (isset($seenKeys[$key])) continue;
            $seenKeys[$key] = true;

            $clientDue = \App\Support\CustomerDues::owedBy($name, $phone);

            $results->push([
                'id'            => 'inv_' . $inv->id,
                'name'          => $inv->customer_name ?? '',
                'designation'   => $inv->customer_designation ?? '',
                'org'           => $inv->customer_org ?? '',
                'phone'         => $inv->customer_phone ?? '',
                'email'         => $inv->customer_email ?? '',
                'address'       => $inv->customer_address ?? '',
                'source'        => 'Invoice History',
                'source_type'   => 'invoice',
                'due_amount'    => $clientDue,
                'due_formatted' => number_format($clientDue, 2),
            ]);
        }

        // 2. Search in Registered Users (users table)
        $users = User::query()
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            })
            ->limit(25)
            ->get();

        foreach ($users as $user) {
            $name = trim((string)$user->name);
            $phone = trim((string)$user->phone);
            if (empty($name) && empty($phone)) continue;

            $key = mb_strtolower(($phone ?: '') . '_' . ($name ?: ''));
            if (isset($seenKeys[$key])) continue;
            $seenKeys[$key] = true;

            $regData = is_array($user->reg_data) ? $user->reg_data : [];
            $org = $regData['organization'] ?? $regData['institution'] ?? $regData['org_name'] ?? $regData['shop_name'] ?? $regData['company_name'] ?? '';
            $designation = $regData['designation'] ?? '';
            $address = $regData['address'] ?? ($user->address ?? '');

            $clientDue = \App\Support\CustomerDues::owedBy($name, $phone);

            $roleLabel = match($user->role) {
                'seller'    => 'রেজিস্টার্ড সেলার (Registered Seller)',
                'publisher' => 'রেজিস্টার্ড প্রকাশক (Publisher)',
                'author'    => 'রেজিস্টার্ড লেখক (Author)',
                'buyer'     => 'রেজিস্টার্ড ক্রেতা (Buyer)',
                default     => 'রেজিস্টার্ড কাস্টমার (Registered User)',
            };

            $results->push([
                'id'            => 'user_' . $user->id,
                'name'          => $user->name ?? '',
                'designation'   => $designation,
                'org'           => $org,
                'phone'         => $user->phone ?? '',
                'email'         => $user->email ?? '',
                'address'       => $address,
                'source'        => $roleLabel,
                'source_type'   => 'user',
                'due_amount'    => $clientDue,
                'due_formatted' => number_format($clientDue, 2),
            ]);
        }

        // 3. Search in Seller Bills (Bill) if model exists
        if (class_exists(\App\Models\Bill::class)) {
            $bills = \App\Models\Bill::query()
                ->whereNotNull('customer_name')
                ->where(function ($query) use ($q) {
                    $query->where('customer_name', 'like', "%{$q}%")
                        ->orWhere('customer_phone', 'like', "%{$q}%");
                })
                ->latest('id')
                ->limit(20)
                ->get();

            foreach ($bills as $bill) {
                $name = trim((string)$bill->customer_name);
                $phone = trim((string)$bill->customer_phone);
                if (empty($name) && empty($phone)) continue;

                $key = mb_strtolower(($phone ?: '') . '_' . ($name ?: ''));
                if (isset($seenKeys[$key])) continue;
                $seenKeys[$key] = true;

                $results->push([
                    'id'            => 'bill_' . $bill->id,
                    'name'          => $bill->customer_name ?? '',
                    'designation'   => '',
                    'org'           => '',
                    'phone'         => $bill->customer_phone ?? '',
                    'email'         => $bill->customer_email ?? '',
                    'address'       => $bill->customer_address ?? '',
                    'source'        => 'Seller Bill',
                    'source_type'   => 'bill',
                    'due_amount'    => 0,
                    'due_formatted' => '0.00',
                ]);
            }
        }

        // Typing letters lists names that START with them first, then the rest — each group A→Z.
        $needle = mb_strtolower($q);
        $sorted = $results->sort(function ($a, $b) use ($needle) {
            $an = mb_strtolower(trim((string) $a['name']));
            $bn = mb_strtolower(trim((string) $b['name']));
            $ap = str_starts_with($an, $needle) ? 0 : 1;
            $bp = str_starts_with($bn, $needle) ? 0 : 1;

            return [$ap, $an] <=> [$bp, $bn];
        });

        return response()->json($sorted->take(20)->values());
    }

    /**
     * Item suggestions for the quotation / invoice forms, per sales category, A→Z.
     * Sources: book catalogue, shop products, printing presets and the lines of earlier documents.
     */
    public function itemSuggest(Request $request): JsonResponse
    {
        $category = $request->input('category', 'books');
        if (!in_array($category, ['books', 'stationery', 'printing_goods', 'other'], true)) {
            $category = 'books';
        }
        $q = trim((string) $request->input('q', ''));
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $needle = mb_strtolower($q);
        $matches = fn (string $title, string $detail = '') => $q === ''
            || str_contains(mb_strtolower($title), $needle)
            || ($detail !== '' && str_contains(mb_strtolower($detail), $needle));

        $rows = collect();

        if ($category === 'books') {
            Book::query()
                ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('author_name', 'like', $like)->orWhere('isbn', 'like', $like)))
                ->orderBy('title')->limit(60)
                ->get(['id', 'title', 'author_name', 'price', 'discount_price'])
                ->each(function ($b) use ($rows) {
                    $regular = (float) $b->price;
                    $price = (float) ($b->discount_price ?: $b->price);
                    $rows->push(['title' => $b->title, 'detail' => (string) $b->author_name, 'price' => $price, 'regular' => $regular,
                        'unit' => 'Copy', 'type' => 'Book (Paperback)', 'book_id' => $b->id, 'source' => 'book']);
                });
        }

        if (in_array($category, ['stationery', 'other'], true) && Schema::hasTable('products')) {
            \App\Models\Product::query()
                ->whereIn('type', $category === 'stationery' ? ['stationery'] : ['electronics', 'appliance', 'grocery'])
                ->when($q !== '', fn ($p) => $p->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('brand', 'like', $like)))
                ->orderBy('title')->limit(60)->get()
                ->each(function ($p) use ($rows, $category) {
                    $rows->push(['title' => $p->title, 'detail' => (string) $p->brand, 'price' => $p->final_price, 'regular' => (float) $p->price,
                        'unit' => 'Pcs', 'type' => $category === 'stationery' ? IdeaInvoiceItemService::TYPE_STATIONERY : IdeaInvoiceItemService::TYPE_PRODUCT, 'source' => 'product']);
                });
        }

        // Lines of earlier documents in this category (latest price wins)
        IdeaInvoice::query()->where('sales_category', $category)->latest('id')->limit(300)->pluck('items')
            ->each(function ($items) use ($rows, $matches) {
                foreach ((array) $items as $it) {
                    $title = trim((string) ($it['title'] ?? ''));
                    if ($title === '' || !$matches($title)) {
                        continue;
                    }
                    $first = trim((string) strtok($title, "\n"));
                    $rows->push(['title' => $first, 'detail' => trim((string) substr($title, strlen($first))), 'price' => (float) ($it['unit_price'] ?? $it['price'] ?? 0),
                        'regular' => (float) ($it['regular_price'] ?? 0), 'unit' => $it['unit'] ?? 'Pcs', 'type' => $it['item_type'] ?? null,
                        'book_id' => $it['book_id'] ?? null, 'source' => 'history']);
                }
            });

        // Ready-made printing / stationery lines
        if (in_array($category, ['stationery', 'printing_goods'], true)) {
            foreach ((IdeaInvoiceItemService::getPresets()[$category === 'stationery' ? 'stationery' : 'printing'] ?? []) as $group) {
                foreach ($group as $p) {
                    if ($matches($p['title'], $p['spec'] ?? '')) {
                        $rows->push(['title' => $p['title'], 'detail' => $p['spec'] ?? '', 'price' => (float) $p['price'], 'regular' => (float) $p['reg'],
                            'unit' => $p['unit'] ?? 'Pcs', 'type' => $p['type'] ?? null, 'source' => 'preset']);
                    }
                }
            }
        }

        $unique = $rows->unique(fn ($r) => mb_strtolower($r['title']))->sort(function ($a, $b) use ($needle) {
            $an = mb_strtolower($a['title']);
            $bn = mb_strtolower($b['title']);

            return [str_starts_with($an, $needle) ? 0 : 1, $an] <=> [str_starts_with($bn, $needle) ? 0 : 1, $bn];
        });

        return response()->json($unique->take(20)->values());
    }

    /**
     * Get Customer Pending Dues & Invoices for Live Lookup in Invoice Creation.
     */
    public function getCustomerDueInfo(Request $request): JsonResponse
    {
        $name = trim((string)$request->input('name', ''));
        $phone = trim((string)$request->input('phone', ''));
        $excludeId = $request->input('exclude_id');

        if (empty($name) && empty($phone)) {
            return response()->json([
                'found' => false,
                'total_due' => 0,
                'total_due_formatted' => '0.00',
                'invoices_count' => 0,
                'invoices' => []
            ]);
        }

        $query = \App\Support\CustomerDues::bills($name, $phone)->where('due_amount', '>', 0);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $dueInvoices = $query->orderBy('invoice_date', 'asc')->get();
        $totalDue = (float) $dueInvoices->sum(fn ($d) => \App\Support\CustomerDues::open($d));

        return response()->json([
            'found'               => $dueInvoices->isNotEmpty(),
            'total_due'           => $totalDue,
            'total_due_formatted' => number_format($totalDue, 2),
            'invoices_count'      => $dueInvoices->count(),
            'invoices'            => $dueInvoices->map(fn($inv) => [
                'id'                   => $inv->id,
                'invoice_no'           => $inv->invoice_no,
                'date'                 => $inv->invoice_date ? $inv->invoice_date->format('d M, Y') : '—',
                'month_year'           => $inv->invoice_date ? $inv->invoice_date->format('F Y') : '—',
                'type'                 => $inv->type_label,
                'grand_total'          => (float)$inv->grand_total,
                'paid_amount'          => (float)$inv->paid_amount,
                'due_amount'           => (float)$inv->due_amount,
                'due_amount_formatted' => number_format($inv->due_amount, 2),
            ]),
        ]);
    }

    /**
     * Shared normalisation + validation for creating / editing a document.
     */
    private function validatedDocument(Request $request, ?IdeaInvoice $existing = null): array
    {
        if ($request->has('items') && is_array($request->items)) {
            $filteredItems = array_values(array_filter($request->items, function ($item) {
                return is_array($item) && !empty(trim((string)($item['title'] ?? '')));
            }));
            foreach ($filteredItems as &$item) {
                if (!isset($item['price']) || $item['price'] === '' || $item['price'] === null) {
                    $item['price'] = 0;
                }
                if (!isset($item['regular_price']) || $item['regular_price'] === '' || $item['regular_price'] === null) {
                    $item['regular_price'] = $item['price'];
                }
                if (!isset($item['discount_percent']) || $item['discount_percent'] === '' || $item['discount_percent'] === null) {
                    $item['discount_percent'] = 0;
                }
                if (!isset($item['quantity']) || $item['quantity'] === '' || $item['quantity'] === null || (float)$item['quantity'] <= 0) {
                    $item['quantity'] = 1;
                }
            }
            unset($item);
            $request->merge(['items' => $filteredItems]);
        }

        if (!$request->filled('payment_method')) {
            $request->merge(['payment_method' => $existing?->payment_method ?: 'Cash']);
        }

        $isProposal = in_array($request->input('type'), ['quotation', 'tender'], true);

        return $request->validate([
            'type'             => 'required|in:invoice,challan,quotation,tender',
            'sales_category'   => 'nullable|in:books,stationery,printing_goods,pvc_banner,other',
            'invoice_no'       => 'required|string|max:50|unique:idea_invoices,invoice_no' . ($existing ? ',' . $existing->id : ''),
            'subject'          => ($isProposal ? 'required' : 'nullable') . '|string|max:255',
            'reference_no'     => 'nullable|string|max:100',
            'customer_name'        => 'required|string|max:255',
            'customer_designation' => 'nullable|string|max:150',
            'customer_org'         => 'nullable|string|max:255',
            'customer_email'       => 'nullable|email|max:255',
            'customer_phone'       => 'nullable|string|max:50',
            'customer_address'     => 'nullable|string|max:255',
            'invoice_date'         => 'required|date',
            'due_date'             => 'nullable|date|after_or_equal:invoice_date',
            'is_preorder'          => 'nullable|boolean',
            'expected_on'          => 'nullable|date|after:2020-01-01|before:2100-01-01',
            'valid_until'          => ($isProposal ? 'required' : 'nullable') . '|date|after_or_equal:invoice_date',
            'discount'             => 'nullable|numeric|min:0',
            'tax'                  => 'nullable|numeric|min:0',
            'tax_mode'             => 'nullable|in:none,exclusive,inclusive,manual',
            'vat_rate'             => 'nullable|numeric|min:0|max:100',
            'tax_rate'             => 'nullable|numeric|min:0|max:100',
            'vat_note'             => 'nullable|string|max:500',
            'previous_due'         => 'nullable|numeric|min:0',
            'paid_amount'          => 'nullable|numeric|min:0',
            'payment_method'       => 'required|string|max:50',
            'notes'                => 'nullable|string|max:1000',
            'terms_conditions'     => 'nullable|string|max:2000',
            'items'                => 'required|array|min:1',
            'items.*.title'            => 'required|string|max:2000',
            'items.*.author_name'      => 'nullable|string|max:1000',
            'items.*.item_type'        => 'nullable|string|max:50',
            'items.*.unit'             => 'nullable|string|max:50',
            'items.*.book_id'          => 'nullable|integer',
            'items.*.calc_data'        => 'nullable',
            'items.*.quantity'         => 'required|numeric|min:0.01',
            'items.*.regular_price'    => 'nullable|numeric|min:0',
            'items.*.discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.price'            => 'nullable|numeric|min:0',
        ], [
            'customer_name.required' => 'গ্রাহক বা প্রতিনিধির নাম লিখুন।',
            'items.required'         => 'কমপক্ষে একটি আইটেম বা বিবরণ যোগ করুন।',
            'items.min'              => 'কমপক্ষে একটি আইটেম বা বিবরণ যোগ করুন।',
            'subject.required'       => 'কোটেশন/দরপত্রের বিষয় (Subject) লিখুন।',
            'valid_until.required'   => 'কোটেশন/দরপত্রের বৈধতার তারিখ দিন।',
            'valid_until.after_or_equal' => 'বৈধতার তারিখ ডকুমেন্টের তারিখের আগে হতে পারবে না।',
            'due_date.after_or_equal'    => 'পরিশোধের শেষ তারিখ ডকুমেন্টের তারিখের আগে হতে পারবে না।',
        ]);
    }

    /** Whether the goods are still to come, and by when. A form without the box leaves it as it was. */
    private static function promise(array $validated, bool $saidNo = false): array
    {
        if (! isset($validated['is_preorder']) || ! \App\Support\PreOrders::ready() || ! in_array($validated['type'], ['invoice', 'challan'], true)) {
            return [];
        }
        $yes = (bool) $validated['is_preorder'];

        // an unticked box is no answer yet, so the sale may still be suggested
        return ['is_preorder' => $yes ?: ($saidNo ? false : null), 'expected_on' => $yes ? ($validated['expected_on'] ?? null) : null];
    }

    /**
     * Totals: previous dues are NOT folded into a new document (each open
     * invoice already carries its own due), so customer balances never double count.
     */
    /** The picked wholesale / library tier, if it exists. */
    private static function tierId(Request $request): ?int
    {
        $id = (int) $request->input('price_tier_id');

        return $id > 0 && \App\Models\PriceTier::whereKey($id)->exists() ? $id : null;
    }

    private function documentTotals(array $validated, string $salesCategory): array
    {
        $itemResult = IdeaInvoiceItemService::processItems($validated['items'], $salesCategory, false);
        $subtotal = round((float) $itemResult['subtotal'], 2);
        $discount = round((float) ($validated['discount'] ?? 0), 2);
        $previousDue = round((float) ($validated['previous_due'] ?? 0), 2);

        if ($discount > $subtotal + 0.004) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'discount' => 'ছাড়ের পরিমাণ সাবটোটালের (৳' . number_format($subtotal, 2) . ') চেয়ে বেশি হতে পারে না।',
            ]);
        }

        $vat = self::vatTax(
            max(0, $subtotal - $discount),
            $validated['tax_mode'] ?? null,
            (float) ($validated['vat_rate'] ?? 0),
            (float) ($validated['tax_rate'] ?? 0),
            (float) ($validated['tax'] ?? 0)
        );

        // Printed VAT note: keep it only when it differs from the automatic text,
        // so an untouched note keeps following the mode and rates.
        $note = trim((string) ($validated['vat_note'] ?? ''));
        $m = $vat['meta'];
        $auto = IdeaInvoice::autoVatNote($m['mode'] ?? 'none', (float) ($m['vat_rate'] ?? 0), (float) ($m['tax_rate'] ?? 0), $vat['total']);
        if ($note !== '' && $note !== $auto) {
            $vat['meta'] = ($m ?? ['mode' => 'none', 'vat_rate' => 0, 'tax_rate' => 0, 'vat_amount' => 0, 'tax_amount' => 0, 'net' => round(max(0, $subtotal - $discount), 2)]) + ['note' => $note];
        }

        return [
            'items'        => $itemResult['items'],
            'subtotal'     => $subtotal,
            'discount'     => $discount,
            'tax'          => $vat['total'],
            'tax_meta'     => $vat['meta'],
            'previous_due' => $previousDue,
            // Included VAT/Tax is already inside the item prices, so only "added" tax raises the total.
            'grand'        => round(max(0, $subtotal - $discount + $vat['added'] + $previousDue), 2),
        ];
    }

    /**
     * VAT / Tax on the taxable base (subtotal − discount).
     *  none      — no VAT/Tax
     *  exclusive — rates are added on top of the base
     *  inclusive — the base already contains VAT/Tax; it is only split out (grand total unchanged)
     *  manual    — a fixed amount added on top (the behaviour of older invoices)
     *
     * @return array{total: float, added: float, meta: array|null}
     */
    public static function vatTax(float $base, ?string $mode, float $vatRate, float $taxRate, float $manualAmount = 0): array
    {
        $vatRate = min(100, max(0, $vatRate));
        $taxRate = min(100, max(0, $taxRate));
        $mode = in_array($mode, ['none', 'exclusive', 'inclusive', 'manual'], true)
            ? $mode
            : ($manualAmount > 0 ? 'manual' : 'none');

        $vat = $tax = 0.0;
        $net = $base;

        if ($mode === 'exclusive') {
            $vat = round($base * $vatRate / 100, 2);
            $tax = round($base * $taxRate / 100, 2);
        } elseif ($mode === 'inclusive') {
            $n = ($vatRate + $taxRate) > 0 ? $base * 100 / (100 + $vatRate + $taxRate) : $base;
            $vat = round($n * $vatRate / 100, 2);
            $tax = round($n * $taxRate / 100, 2);
            $net = round($base - $vat - $tax, 2);
        } elseif ($mode === 'manual') {
            $tax = round(max(0, $manualAmount), 2);
        }

        $total = round($vat + $tax, 2);
        if ($mode === 'none' || ($mode !== 'manual' && $total <= 0 && $vatRate + $taxRate <= 0)) {
            return ['total' => 0.0, 'added' => 0.0, 'meta' => $mode === 'none' ? null : ['mode' => $mode, 'vat_rate' => 0, 'tax_rate' => 0, 'vat_amount' => 0, 'tax_amount' => 0, 'net' => round($base, 2)]];
        }

        return [
            'total' => $total,
            'added' => $mode === 'inclusive' ? 0.0 : $total,
            'meta'  => [
                'mode'       => $mode,
                'vat_rate'   => $mode === 'manual' ? 0 : $vatRate,
                'tax_rate'   => $mode === 'manual' ? 0 : $taxRate,
                'vat_amount' => $vat,
                'tax_amount' => $tax,
                'net'        => round($net, 2),
            ],
        ];
    }

    /**
     * Store Bill / Challan / Quotation / Tender.
     */
    public function storeInvoice(Request $request): RedirectResponse
    {
        if ($request->boolean('auto_number')) {
            $numberInputs = $request->validate([
                'type' => 'required|in:invoice,challan,quotation,tender',
                'sales_category' => 'nullable|in:books,stationery,printing_goods,pvc_banner,other',
            ]);
            $request->merge([
                'invoice_no' => IdeaInvoice::reserveNextNumber(
                    $numberInputs['type'],
                    $numberInputs['sales_category'] ?? 'books'
                ),
            ]);
        }

        $validated = $this->validatedDocument($request);
        $salesCategory = $validated['sales_category'] ?? 'books';
        $totals = $this->documentTotals($validated, $salesCategory);

        $acceptsPayments = in_array($validated['type'], ['invoice', 'challan'], true);
        $paid = $acceptsPayments ? round((float) ($validated['paid_amount'] ?? 0), 2) : 0.0;

        if ($paid > $totals['grand'] + 0.004) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'paid_amount' => 'জমার পরিমাণ মোট বিলের (৳' . number_format($totals['grand'], 2) . ') চেয়ে বেশি হতে পারে না।',
            ]);
        }

        try {
            return DB::transaction(function () use ($validated, $salesCategory, $totals, $paid, $request) {
                $userId = IdeaInvoicePayment::actorId();

                $invoice = IdeaInvoice::create([
                    'invoice_no'           => $validated['invoice_no'],
                    'type'                 => $validated['type'],
                    'proposal_status'      => in_array($validated['type'], ['quotation', 'tender'], true) ? 'draft' : null,
                    'sales_category'       => $salesCategory,
                    'subject'              => $validated['subject'] ?? null,
                    'reference_no'         => $validated['reference_no'] ?? null,
                    'customer_name'        => $validated['customer_name'],
                    'customer_designation' => $validated['customer_designation'] ?? null,
                    'customer_org'         => $validated['customer_org'] ?? null,
                    'customer_email'       => $validated['customer_email'] ?? null,
                    'customer_phone'       => $validated['customer_phone'] ?? null,
                    'customer_address'     => $validated['customer_address'] ?? null,
                    'invoice_date'         => $validated['invoice_date'],
                    'due_date'             => $validated['due_date'] ?? null,
                    'valid_until'          => $validated['valid_until'] ?? null,
                    'items'                => $totals['items'],
                    'subtotal'             => $totals['subtotal'],
                    'discount'             => $totals['discount'],
                    'tax'                  => $totals['tax'],
                    'tax_meta'             => $totals['tax_meta'],
                    'previous_due'         => $totals['previous_due'],
                    'grand_total'          => $totals['grand'],
                    'paid_amount'          => 0,
                    'due_amount'           => round(max(0, $totals['grand'] - $paid), 2),
                    'payment_method'       => $validated['payment_method'],
                    'payment_status'       => 'unpaid',
                    'notes'                => $validated['notes'] ?? null,
                    'terms_conditions'     => $validated['terms_conditions'] ?? null,
                    'created_by'           => $userId,
                ] + self::promise($validated));

                if ($paid > 0) {
                    IdeaInvoicePayment::record($invoice, [
                        'payment_date'    => $invoice->invoice_date,
                        'amount'          => $paid,
                        'payment_method'  => $validated['payment_method'],
                        'transaction_ref' => $request->input('transaction_ref') ?: null,
                        'note'            => $request->input('payment_note') ?: 'অগ্রিম জমা (Advance Payment)',
                    ], $userId);
                }

                $invoice->recalculatePayments();

                // books on a bill / challan leave stock when the switch is on
                $invoice->forceFill(['stock_tracked' => $request->boolean('deduct_stock')])->saveQuietly();
                if (\Illuminate\Support\Facades\Schema::hasColumn('idea_invoices', 'price_tier_id')) {
                    $invoice->forceFill(['price_tier_id' => self::tierId($request)])->saveQuietly();
                }
                $invoice->syncStock();

                return redirect()->route('admin.accounting.invoices.show', $invoice->id)
                    ->with('success', "{$invoice->type_label} #{$invoice->invoice_no} সফলভাবে তৈরি হয়েছে।");
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'ডকুমেন্ট তৈরিতে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /**
     * Show & Print Bill / Challan / Quotation / Tender.
     */
    public function showInvoice(IdeaInvoice $invoice): View
    {
        IdeaInvoice::ensureColumnsExist();
        $invoice->load(['payments.recorder', 'creator']);
        $invoiceSettings = self::getInvoiceSettings();

        // Customer Dues Summary (গ্রাহকের অন্যান্য ও সর্বমোট বকেয়া বিলের হিসাব)
        $custName = trim((string)$invoice->customer_name);
        $custPhone = trim((string)$invoice->customer_phone);

        $otherDueInvoices = collect();
        $allDueInvoices = collect();
        $customerTotalDue = (float)$invoice->due_amount;
        $customerTotalBilled = (float)$invoice->grand_total;
        $customerTotalPaid = (float)$invoice->paid_amount;
        $customerDueCount = ($invoice->due_amount > 0) ? 1 : 0;

        if (!empty($custName) || !empty($custPhone)) {
            // the same person as in the customer ledger: name and number together
            $allCustomerInvoices = \App\Support\CustomerDues::scope(IdeaInvoice::whereIn('type', ['invoice', 'challan']), $custName, $custPhone)
                ->orderBy('invoice_date', 'asc')
                ->get();

            $allDueInvoices = $allCustomerInvoices->where('due_amount', '>', 0)->values();
            $otherDueInvoices = $allCustomerInvoices->where('id', '!=', $invoice->id)->where('due_amount', '>', 0)->values();
            $customerTotalDue = (float) $allCustomerInvoices->sum(fn ($d) => \App\Support\CustomerDues::open($d));
            $customerTotalBilled = (float) $allCustomerInvoices->sum(fn ($d) => (float) $d->grand_total - \App\Support\CustomerDues::carried($d));
            $customerTotalPaid = (float)$allCustomerInvoices->sum('paid_amount');
            $customerDueCount = $allDueInvoices->count();
        }

        return view('admin.accounting.invoices.show', compact(
            'invoice', 'invoiceSettings', 'otherDueInvoices', 'allDueInvoices',
            'customerTotalDue', 'customerTotalBilled', 'customerTotalPaid', 'customerDueCount'
        ));
    }

    /**
     * Edit Bill / Challan / Quotation / Tender.
     */
    public function editInvoice(IdeaInvoice $invoice): View
    {
        IdeaInvoice::ensureColumnsExist();
        $books = Book::where('is_active', true)
            ->with(['publisher:id,name', 'category:id,name'])
            ->select('id', 'title', 'subtitle', 'author_name', 'cover_type', 'format', 'price', 'discount_price', 'hardcover_price', 'hardcover_discount_price', 'stock_quantity', 'isbn', 'publisher_id', 'category_id')
            ->orderBy('title')
            ->limit(1000)
            ->get();
        return view('admin.accounting.invoices.edit', compact('invoice', 'books'));
    }

    /**
     * Update Bill / Challan / Quotation / Tender.
     */
    public function updateInvoice(Request $request, IdeaInvoice $invoice): RedirectResponse
    {
        $validated = $this->validatedDocument($request, $invoice);
        $salesCategory = $validated['sales_category'] ?? $invoice->sales_category ?? 'books';
        $totals = $this->documentTotals($validated, $salesCategory);

        $payments = $invoice->payments()->get();
        $paymentsCount = $payments->count();
        $collected = round((float) $payments->sum('amount'), 2);
        $acceptsPayments = in_array($validated['type'], ['invoice', 'challan'], true);

        if (!$acceptsPayments && $collected > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'type' => 'এই ডকুমেন্টে পেমেন্ট জমা আছে; কোটেশন বা দরপত্রে রূপান্তর করা যাবে না।',
            ]);
        }

        $inputPaid = $acceptsPayments ? round((float) ($validated['paid_amount'] ?? 0), 2) : 0.0;
        // with one payment the form's own box can change it; with more, what was collected stands
        $willHold = $paymentsCount > 1 ? $collected : $inputPaid;
        if ($acceptsPayments && $willHold > (float) $totals['grand'] + 0.004) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'items' => 'এই বিলে ৳' . number_format($willHold, 2) . ' জমা আছে, তাই মোট ৳' . number_format((float) $totals['grand'], 2) . ' করা যাবে না। আগে পেমেন্ট কমান বা মুছুন।',
            ]);
        }
        $held = $paymentsCount === 1 ? round((float) $payments->first()->total_deductions, 2) : 0.0;
        if ($acceptsPayments && $held > 0 && $inputPaid > 0 && $inputPaid < $held) {
            throw \Illuminate\Validation\ValidationException::withMessages(['paid_amount' => 'এই পেমেন্টে ৳' . number_format($held, 2) . ' ভ্যাট/ট্যাক্স কর্তন আছে; জমা তার চেয়ে কম হতে পারে না।']);
        }
        // the stock switch is only on the form; other updates leave tracking as it was
        $deductStock = $request->has('deduct_stock') ? $request->boolean('deduct_stock') : null;
        $tierId = $request->has('price_tier_id') ? self::tierId($request) : false;

        try {
            return DB::transaction(function () use ($validated, $invoice, $salesCategory, $totals, $acceptsPayments, $payments, $paymentsCount, $inputPaid, $collected, $deductStock, $tierId) {
                $invoice->update([
                    'invoice_no'           => $validated['invoice_no'],
                    'type'                 => $validated['type'],
                    'proposal_status'      => in_array($validated['type'], ['quotation', 'tender'], true)
                        ? (in_array($invoice->type, ['quotation', 'tender'], true) ? ($invoice->proposal_status ?: 'draft') : 'draft')
                        : ($invoice->proposal_status === 'converted' ? 'converted' : null),
                    'sales_category'       => $salesCategory,
                    'subject'              => $validated['subject'] ?? null,
                    'reference_no'         => $validated['reference_no'] ?? null,
                    'customer_name'        => $validated['customer_name'],
                    'customer_designation' => $validated['customer_designation'] ?? null,
                    'customer_org'         => $validated['customer_org'] ?? null,
                    'customer_email'       => $validated['customer_email'] ?? null,
                    'customer_phone'       => $validated['customer_phone'] ?? null,
                    'customer_address'     => $validated['customer_address'] ?? null,
                    'invoice_date'         => $validated['invoice_date'],
                    'due_date'             => $validated['due_date'] ?? null,
                    'valid_until'          => $validated['valid_until'] ?? null,
                    'items'                => $totals['items'],
                    'subtotal'             => $totals['subtotal'],
                    'discount'             => $totals['discount'],
                    'tax'                  => $totals['tax'],
                    'tax_meta'             => $totals['tax_meta'],
                    'previous_due'         => $totals['previous_due'],
                    'grand_total'          => $totals['grand'],
                    'payment_method'       => $validated['payment_method'],
                    'notes'                => $validated['notes'] ?? null,
                    'terms_conditions'     => $validated['terms_conditions'] ?? null,
                ] + self::promise($validated, $invoice->is_preorder === false));

                // Synchronize single initial advance payment if modified from edit form
                if ($acceptsPayments) {
                    if ($paymentsCount === 1) {
                        $singlePayment = $payments->first();
                        if ($inputPaid > 0 && abs((float)$singlePayment->amount - $inputPaid) > 0.001) {
                            $net = round($inputPaid - $singlePayment->total_deductions, 2);
                            $singlePayment->update([
                                'amount'         => $inputPaid,
                                'net_amount'     => $net,
                                'payment_method' => $validated['payment_method'],
                            ]);
                            IdeaAccountingEntry::where('voucher_no', $singlePayment->payment_no)->update([
                                'amount'         => $net,
                                'payment_method' => $validated['payment_method'],
                            ]);
                        } elseif ($inputPaid <= 0) {
                            $singlePayment->deleteWithLedger();
                        }
                    } elseif ($paymentsCount === 0 && $inputPaid > 0) {
                        IdeaInvoicePayment::record($invoice, [
                            'payment_date'   => $invoice->invoice_date,
                            'amount'         => $inputPaid,
                            'payment_method' => $validated['payment_method'],
                            'note'           => 'অগ্রিম জমা (Advance Payment)',
                        ], IdeaInvoicePayment::actorId());
                    }
                }

                // Payments already carry their own income entries; only keep labels in step.
                IdeaAccountingEntry::where('invoice_id', $invoice->id)->update([
                    'category'   => $invoice->incomeCategory(),
                    'party_name' => $invoice->customer_name,
                ]);
                IdeaInvoicePayment::where('invoice_id', $invoice->id)->update([
                    'customer_name'  => $invoice->customer_name,
                    'customer_phone' => $invoice->customer_phone,
                ]);

                $invoice->recalculatePayments();

                if ($deductStock !== null) {
                    $invoice->forceFill(['stock_tracked' => $deductStock])->saveQuietly();
                }
                if ($tierId !== false && \Illuminate\Support\Facades\Schema::hasColumn('idea_invoices', 'price_tier_id')) {
                    $invoice->forceFill(['price_tier_id' => $tierId])->saveQuietly();
                }
                $invoice->syncStock();

                return redirect()->route('admin.accounting.invoices.show', $invoice->id)
                    ->with('success', "{$invoice->type_label} #{$invoice->invoice_no} সফলভাবে আপডেট হয়েছে।");
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'ডকুমেন্ট আপডেটে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /**
     * Convert Quotation / Tender into finalized Invoice or Delivery Challan.
     */
    public function convertInvoiceType(IdeaInvoice $invoice, Request $request): RedirectResponse
    {
        if (!in_array($invoice->type, ['quotation', 'tender'], true)) {
            return back()->with('error', 'শুধু কোটেশন বা দরপত্রকে বিল/চালানে রূপান্তর করা যাবে।');
        }

        $targetType = $request->input('target_type', 'invoice');
        if (!in_array($targetType, ['invoice', 'challan'])) {
            $targetType = 'invoice';
        }

        $oldTypeLabel = $invoice->type_label;
        $invoice->update([
            'type' => $targetType,
            'proposal_status' => 'converted',
        ]);
        $invoice->recalculatePayments();
        $invoice->syncStock();
        IdeaAccountingEntry::where('invoice_id', $invoice->id)->update(['category' => $invoice->incomeCategory()]);

        $newTypeLabel = $invoice->type_label;

        return redirect()->route('admin.accounting.invoices.show', $invoice->id)
            ->with('success', "{$oldTypeLabel} সফলভাবে {$newTypeLabel}-এ রূপান্তর করা হয়েছে।");
    }

    public function updateProposalStatus(Request $request, IdeaInvoice $invoice): RedirectResponse
    {
        if (!in_array($invoice->type, ['quotation', 'tender'], true)) {
            return back()->with('error', 'শুধু কোটেশন বা দরপত্রের স্ট্যাটাস পরিবর্তন করা যাবে।');
        }

        $validated = $request->validate([
            'proposal_status' => 'required|in:draft,sent,accepted,rejected',
        ]);

        if ($invoice->effective_proposal_status === 'expired') {
            return back()->with('error', 'মেয়াদোত্তীর্ণ প্রস্তাবনার স্ট্যাটাস আর পরিবর্তন করা যাবে না।');
        }

        $invoice->update(['proposal_status' => $validated['proposal_status']]);

        return back()->with('success', "ডকুমেন্টের স্ট্যাটাস {$invoice->fresh()->proposal_status_label} করা হয়েছে।");
    }

    /**
     * Record a new installment/step payment against an invoice.
     */
    public function storeInvoicePayment(Request $request, IdeaInvoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'payment_date'           => 'required|date',
            'amount'                 => 'required|numeric|min:0.01',
            'net_amount'             => 'nullable|numeric|min:0',
            'vat_deduction_rate'     => 'nullable|numeric|min:0|max:100',
            'vat_deduction_amount'   => 'nullable|numeric|min:0',
            'tax_deduction_rate'     => 'nullable|numeric|min:0|max:100',
            'tax_deduction_amount'   => 'nullable|numeric|min:0',
            'other_deduction_amount' => 'nullable|numeric|min:0',
            'deduction_challan_no'   => 'nullable|string|max:100',
            'deduction_notes'        => 'nullable|string|max:1000',
            'payment_method'         => 'required|string|max:50',
            'transaction_ref'        => 'nullable|string|max:100',
            'note'                   => 'nullable|string|max:500',
            'due_date'               => 'nullable|date', // Optional next payment deadline
        ], [
            'amount.required'       => 'জমার পরিমাণ (টাকা) প্রদান করুন।',
            'amount.min'            => 'জমার পরিমাণ কমপক্ষে ০.০১ টাকা হতে হবে।',
            'payment_date.required' => 'জমার তারিখ প্রদান করুন।',
        ]);

        if (!$invoice->acceptsPayments()) {
            return back()->withInput()->with('error', 'কোটেশন বা দরপত্রে পেমেন্ট জমা নেওয়া যায় না। আগে বিল/চালানে রূপান্তর করুন।');
        }

        $deductions = (float) ($validated['vat_deduction_amount'] ?? 0)
            + (float) ($validated['tax_deduction_amount'] ?? 0)
            + (float) ($validated['other_deduction_amount'] ?? 0);

        $parts = IdeaInvoicePayment::parts($validated);
        $amount = $parts['amount'];

        if ($deductions > $amount + 0.004) {
            return back()->withInput()->with('error', 'কর্তনের মোট পরিমাণ জমার পরিমাণের চেয়ে বেশি হতে পারে না।');
        }

        // Settle across all overdue invoices if FIFO scope is chosen
        if ($request->input('payment_scope_selector') === 'all') {
            $request->merge([
                'customer_name'  => $invoice->customer_name,
                'customer_phone' => $invoice->customer_phone,
            ]);
            return $this->storeCustomerLedgerPayment($request);
        }

        try {
            return DB::transaction(function () use ($invoice, $amount, $validated, $request) {
                $invoice = IdeaInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                // Legacy rows that only carry a paid_amount: materialise it before adding more.
                if ($invoice->payments()->count() === 0 && (float) $invoice->paid_amount > 0) {
                    IdeaInvoicePayment::record($invoice, [
                        'payment_date'   => $invoice->invoice_date,
                        'amount'         => (float) $invoice->paid_amount,
                        'payment_method' => $invoice->payment_method ?: 'cash',
                        'note'           => 'অগ্রিম জমা (Advance Payment)',
                    ], $invoice->created_by);
                }

                $remaining = $invoice->remainingDue();
                if ($amount > $remaining + 0.004) {
                    return back()->withInput()->with('error', 'জমার পরিমাণ (৳' . number_format($amount, 2) . ') বকেয়ার (৳' . number_format($remaining, 2) . ') চেয়ে বেশি হতে পারে না।');
                }

                $payment = IdeaInvoicePayment::record($invoice, [
                    'payment_date'           => $validated['payment_date'],
                    'amount'                 => $amount,
                    'net_amount'             => $validated['net_amount'] ?? null,
                    'vat_deduction_rate'     => $validated['vat_deduction_rate'] ?? 0,
                    'vat_deduction_amount'   => $validated['vat_deduction_amount'] ?? 0,
                    'tax_deduction_rate'     => $validated['tax_deduction_rate'] ?? 0,
                    'tax_deduction_amount'   => $validated['tax_deduction_amount'] ?? 0,
                    'other_deduction_amount' => $validated['other_deduction_amount'] ?? 0,
                    'deduction_challan_no'   => $validated['deduction_challan_no'] ?? null,
                    'deduction_notes'        => $validated['deduction_notes'] ?? null,
                    'payment_method'         => $validated['payment_method'],
                    'transaction_ref'        => $validated['transaction_ref'] ?? null,
                    'note'                   => $validated['note'] ?? null,
                ], IdeaInvoicePayment::actorId());

                if ($request->has('due_date')) {
                    $invoice->due_date = $request->filled('due_date') ? $request->input('due_date') : null;
                }

                $invoice->recalculatePayments();

                $msg = "বিল #{$invoice->invoice_no}-এর বিপরীতে ৳" . number_format($amount, 2) . " টাকা জমা/সমন্বয় রেকর্ড করা হয়েছে (রসিদ #{$payment->payment_no})।";
                if ($payment->has_deductions) {
                    $msg .= " (নিট প্রাপ্তি: ৳" . number_format((float) $payment->net_amount, 2) . ", ভ্যাট/ট্যাক্স কর্তন: ৳" . number_format($payment->total_deductions, 2) . ")";
                }

                return back()->with('success', $msg);
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'কিস্তি জমা রেকর্ডে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /**
     * Update an existing installment payment record and adjust invoice + accounting.
     */
    public function updateInvoicePayment(Request $request, IdeaInvoicePayment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'payment_date'           => 'required|date',
            'amount'                 => 'required|numeric|min:0.01',
            'net_amount'             => 'nullable|numeric|min:0',
            'vat_deduction_rate'     => 'nullable|numeric|min:0|max:100',
            'vat_deduction_amount'   => 'nullable|numeric|min:0',
            'tax_deduction_rate'     => 'nullable|numeric|min:0|max:100',
            'tax_deduction_amount'   => 'nullable|numeric|min:0',
            'other_deduction_amount' => 'nullable|numeric|min:0',
            'deduction_challan_no'   => 'nullable|string|max:100',
            'deduction_notes'        => 'nullable|string|max:1000',
            'payment_method'         => 'required|string|max:50',
            'transaction_ref'        => 'nullable|string|max:100',
            'note'                   => 'nullable|string|max:500',
            'due_date'               => 'nullable|date',
        ], [
            'amount.required'       => 'মোট জমার পরিমাণ প্রদান করুন।',
            'amount.min'            => 'জমার পরিমাণ কমপক্ষে ০.০১ টাকা হতে হবে।',
            'payment_date.required' => 'জমার তারিখ প্রদান করুন।',
        ]);

        $parts = IdeaInvoicePayment::parts($validated);
        if ($parts['error']) {
            return back()->withInput()->with('error', $parts['error']);
        }
        [$amount, $netAmount, $totalDeductions] = [$parts['amount'], $parts['net_amount'], $parts['withheld']];
        $vatRate = (float) ($validated['vat_deduction_rate'] ?? 0);
        $vatAmount = (float) ($validated['vat_deduction_amount'] ?? 0);
        $taxRate = (float) ($validated['tax_deduction_rate'] ?? 0);
        $taxAmount = (float) ($validated['tax_deduction_amount'] ?? 0);
        $otherAmount = (float) ($validated['other_deduction_amount'] ?? 0);

        $challanNo = $validated['deduction_challan_no'] ?? null;
        $deductionNotes = $validated['deduction_notes'] ?? null;
        $paymentDate = $validated['payment_date'];
        $paymentMethod = $validated['payment_method'];
        $trxRef = $validated['transaction_ref'] ?? null;
        $note = $validated['note'] ?? null;

        try {
            return DB::transaction(function () use ($payment, $amount, $netAmount, $vatRate, $vatAmount, $taxRate, $taxAmount, $otherAmount, $challanNo, $deductionNotes, $totalDeductions, $paymentDate, $paymentMethod, $trxRef, $note, $request) {
                $invoice = $payment->invoice;
                $payNo = $payment->payment_no;

                if ($invoice) {
                    $room = round($invoice->remainingDue() + (float) $payment->amount, 2);
                    if ($amount > $room + 0.004) {
                        return back()->withInput()->with('error', 'জমার পরিমাণ (৳' . number_format($amount, 2) . ') অনুমোদিত সীমা (৳' . number_format(max(0, $room), 2) . ') ছাড়িয়ে গেছে।');
                    }
                }

                $payment->update([
                    'payment_date'           => $paymentDate,
                    'amount'                 => $amount,
                    'net_amount'             => $netAmount,
                    'vat_deduction_rate'     => $vatRate,
                    'vat_deduction_amount'   => $vatAmount,
                    'tax_deduction_rate'     => $taxRate,
                    'tax_deduction_amount'   => $taxAmount,
                    'other_deduction_amount' => $otherAmount,
                    'deduction_challan_no'   => $challanNo,
                    'deduction_notes'        => $deductionNotes,
                    'payment_method'         => $paymentMethod,
                    'transaction_ref'        => $trxRef,
                    'note'                   => $note,
                ]);

                if ($invoice) {
                    if ($request->has('due_date')) {
                        $invoice->due_date = $request->filled('due_date') ? $request->input('due_date') : null;
                    }
                    $invoice->recalculatePayments();
                }

                // Update linked accounting entry
                if (!empty($payNo)) {
                    $deductionSummaryTxt = '';
                    if ($totalDeductions > 0.001) {
                        $parts = [];
                        if ($netAmount > 0) $parts[] = "নিট প্রাপ্তি: ৳" . number_format($netAmount, 2);
                        if ($vatAmount > 0) $parts[] = "মূসক কর্তন" . ($vatRate > 0 ? " ({$vatRate}%)" : "") . ": ৳" . number_format($vatAmount, 2);
                        if ($taxAmount > 0) $parts[] = "উৎসে কর" . ($taxRate > 0 ? " ({$taxRate}%)" : "") . ": ৳" . number_format($taxAmount, 2);
                        if ($otherAmount > 0) $parts[] = "অন্যান্য কর্তন: ৳" . number_format($otherAmount, 2);
                        $deductionSummaryTxt = " [" . implode(', ', $parts) . ($challanNo ? " | চালান/সনদ: {$challanNo}" : "") . "]";
                    }

                    $invoiceNo = $invoice?->invoice_no ?? '—';

                    IdeaAccountingEntry::where('voucher_no', $payNo)->update([
                        'amount'         => $netAmount,
                        'entry_date'     => $paymentDate,
                        'payment_method' => $paymentMethod,
                        'notes'          => ($note ? "{$note} — " : "") . "বিল #{$invoiceNo} এর কিস্তি/জমা রসিদ #{$payNo}{$deductionSummaryTxt}",
                    ]);
                }

                $msg = "জমা রসিদ #{$payNo} (৳" . number_format($amount, 2) . ") সফলভাবে আপডেট করা হয়েছে।";
                return back()->with('success', $msg);
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'পেমেন্ট আপডেট করতে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /**
     * Delete an installment payment record and adjust invoice + accounting.
     */
    public function destroyInvoicePayment(IdeaInvoicePayment $payment): RedirectResponse
    {
        try {
            return DB::transaction(function () use ($payment) {
                $invoice = $payment->invoice;
                $payNo = $payment->payment_no;
                $amount = (float) $payment->amount;

                $payment->deleteWithLedger();   // with its income entry and money receipt

                if ($invoice) {
                    $invoice->recalculatePayments();
                }

                return back()->with('success', "জমা রসিদ #{$payNo} (৳" . number_format($amount, 2) . ") সফলভাবে মুছে ফেলা হয়েছে।");
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'পেমেন্ট রেকর্ড মুছতে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /**
     * Printable Money Receipt (টাকা প্রাপ্তি রসিদ) for installment payment.
     */
    public function invoicePaymentReceipt(IdeaInvoicePayment $payment): View
    {
        $invoice = $payment->invoice;
        $invoiceSettings = self::getInvoiceSettings();
        return view('admin.accounting.invoices.receipt', compact('payment', 'invoice', 'invoiceSettings'));
    }

    /**
     * Customer & Party Running Ledger & Statement (গ্রাহক খতিয়ান ও রানিং স্টেটমেন্ট).
     */
    public function customerLedger(Request $request): View
    {
        $customerName = $request->string('customer_name')->trim()->value();
        $customerPhone = $request->string('customer_phone')->trim()->value();
        $customerKey = $request->string('customer')->value(); // e.g. "Name___Phone"
        $dateFrom = self::day($request->input('date_from'));
        $dateTo = self::day($request->input('date_to'));
        $hasDue = $request->boolean('has_due');
        $search = $request->string('search')->trim()->value();

        if (!empty($customerKey)) {
            $parts = explode('___', $customerKey);
            $customerName = $parts[0] ?? $customerName;
            $customerPhone = $parts[1] ?? $customerPhone;
        }

        $allSummaries = $this->buildCustomerLedgersSummary($search, $hasDue, $dateFrom, $dateTo);

        $statement = null;
        $activeCustomer = null;

        if (!empty($customerName) || !empty($customerPhone)) {
            $statement = $this->generateCustomerStatement($customerName, $customerPhone, $dateFrom, $dateTo);
            $activeCustomer = $statement['customer'];
        }

        $paymentMethods = IdeaInvoicePayment::paymentMethods();
        $invoiceSettings = self::getInvoiceSettings();

        return view('admin.accounting.customer_ledger.index', compact(
            'allSummaries', 'statement', 'activeCustomer', 'customerName', 'customerPhone',
            'dateFrom', 'dateTo', 'hasDue', 'search', 'paymentMethods', 'invoiceSettings'
        ));
    }

    /**
     * Direct Customer Payment Collection with FIFO settlement across pending bills or on-account deposit.
     */
    public function storeCustomerLedgerPayment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_name'          => 'required|string|max:255',
            'customer_phone'         => 'nullable|string|max:50',
            'invoice_id'             => 'nullable|integer|exists:idea_invoices,id',
            'payment_date'           => 'required|date',
            'amount'                 => 'required|numeric|min:0.01',
            'net_amount'             => 'nullable|numeric|min:0',
            'vat_deduction_rate'     => 'nullable|numeric|min:0|max:100',
            'vat_deduction_amount'   => 'nullable|numeric|min:0',
            'tax_deduction_rate'     => 'nullable|numeric|min:0|max:100',
            'tax_deduction_amount'   => 'nullable|numeric|min:0',
            'other_deduction_amount' => 'nullable|numeric|min:0',
            'deduction_challan_no'   => 'nullable|string|max:100',
            'deduction_notes'        => 'nullable|string|max:1000',
            'payment_method'         => 'required|string|max:50',
            'transaction_ref'        => 'nullable|string|max:100',
            'note'                   => 'nullable|string|max:500',
            'due_date'               => 'nullable|date', // Optional next payment deadline
        ], [
            'customer_name.required' => 'গ্রাহকের নাম দিন।',
            'amount.required'        => 'জমার পরিমাণ টাকা দিন।',
            'amount.min'             => 'জমার পরিমাণ কমপক্ষে ০.০১ টাকা হতে হবে।',
        ]);

        $parts = IdeaInvoicePayment::parts($validated);
        if ($parts['error']) {
            return back()->withInput()->with('error', $parts['error']);
        }
        $customerName = trim($validated['customer_name']);
        $customerPhone = trim((string) ($validated['customer_phone'] ?? ''));

        try {
            return DB::transaction(function () use ($validated, $parts, $customerName, $customerPhone, $request) {
                $userId = IdeaInvoicePayment::actorId();
                $amount = $parts['amount'];
                // one slice of the money on one bill (or on account), with its share of what was withheld
                $slice = function (float $part, bool $last) use ($validated, $amount, &$left): array {
                    $out = [];
                    foreach (['vat_deduction_amount', 'tax_deduction_amount', 'other_deduction_amount'] as $key) {
                        $share = $last ? $left[$key] : round((float) ($validated[$key] ?? 0) * $part / $amount, 2);
                        $out[$key] = $share;
                        $left[$key] = round($left[$key] - $share, 2);
                    }

                    return $out + [
                        'payment_date'         => $validated['payment_date'],
                        'amount'               => $part,
                        'vat_deduction_rate'   => $validated['vat_deduction_rate'] ?? 0,
                        'tax_deduction_rate'   => $validated['tax_deduction_rate'] ?? 0,
                        'deduction_challan_no' => $validated['deduction_challan_no'] ?? null,
                        'deduction_notes'      => $validated['deduction_notes'] ?? null,
                        'payment_method'       => $validated['payment_method'],
                        'transaction_ref'      => $validated['transaction_ref'] ?? null,
                    ];
                };
                $left = array_map('floatval', ['vat_deduction_amount' => $validated['vat_deduction_amount'] ?? 0, 'tax_deduction_amount' => $validated['tax_deduction_amount'] ?? 0, 'other_deduction_amount' => $validated['other_deduction_amount'] ?? 0]);
                $settle = function (IdeaInvoice $invoice, float $part, bool $last, ?string $note) use ($slice, $userId, $request) {
                    $this->materialiseAdvance($invoice, $userId);
                    $payment = IdeaInvoicePayment::record($invoice, $slice($part, $last) + ['note' => $note], $userId);
                    if ($request->has('due_date')) {
                        $invoice->due_date = $request->filled('due_date') ? $request->input('due_date') : null;
                    }
                    $invoice->recalculatePayments();

                    return $payment;
                };
                $taka = fn (float $v) => '৳' . number_format($v, 2);
                $note = $validated['note'] ?? null;

                // 1. One chosen bill: never more than it still owes
                if (! empty($validated['invoice_id'])) {
                    $invoice = IdeaInvoice::whereKey((int) $validated['invoice_id'])->lockForUpdate()->firstOrFail();
                    if (! $invoice->acceptsPayments()) {
                        return back()->withInput()->with('error', 'কোটেশন বা দরপত্রে টাকা জমা নেওয়া যায় না।');
                    }
                    $due = $invoice->remainingDue();
                    if ($amount > $due + 0.004) {
                        return back()->withInput()->with('error', 'জমার পরিমাণ (' . $taka($amount) . ') এই বিলের বাকির (' . $taka($due) . ') চেয়ে বেশি হতে পারে না। বাড়তি টাকা অগ্রিম রাখতে বিল না বেছে জমা দিন।');
                    }
                    $payment = $settle($invoice, $amount, true, $note);
                    $msg = "বিল #{$invoice->invoice_no} ({$customerName})-এ " . $taka($amount) . " জমা হয়েছে (রসিদ #{$payment->payment_no})।";
                    if ($parts['withheld'] > 0) {
                        $msg .= ' হাতে পাওয়া ' . $taka($parts['net_amount']) . ', ভ্যাট/ট্যাক্স কর্তন ' . $taka($parts['withheld']) . '।';
                    }

                    return back()->with('success', $msg);
                }

                // 2. On account: the oldest bills of this very customer first (name and phone both, not one or the other)
                $bills = fn (bool $anyPhone) => \App\Support\CustomerDues::scope(IdeaInvoice::whereIn('type', ['invoice', 'challan']), $customerName, $customerPhone, $anyPhone)
                    ->whereIn('payment_status', ['unpaid', 'partial'])->where('due_amount', '>', 0)
                    ->orderBy('invoice_date')->orderBy('id')->lockForUpdate()->get();
                $dueBills = $bills(false);
                if ($customerPhone === '' && $dueBills->isEmpty()) {
                    $named = $bills(true);
                    $numbers = $named->map(fn ($d) => \App\Support\CustomerDues::key($d->customer_name, $d->customer_phone))->unique();
                    if ($numbers->count() > 1) {
                        return back()->withInput()->with('error', "“{$customerName}” নামে একাধিক গ্রাহক আছেন। কোন জনের টাকা তা বুঝতে মোবাইল নম্বরও দিন।");
                    }
                    $dueBills = $named;
                }
                $rest = $amount;
                $done = [];
                foreach ($dueBills as $bill) {
                    $bill->refresh();   // the bill before may have settled part of this one
                    $part = round(min($rest, (float) $bill->due_amount), 2);
                    if ($part <= 0) {
                        continue;
                    }
                    $rest = round($rest - $part, 2);
                    $settle($bill, $part, $rest <= 0, $note ? "{$note} [চলতি খাতা থেকে]" : 'চলতি খাতা থেকে জমা');
                    $done[] = "#{$bill->invoice_no} (" . $taka($part) . ')';
                    if ($rest <= 0) {
                        break;
                    }
                }
                if ($rest > 0) {
                    // more than the dues: kept as an advance of this customer
                    $holder = new IdeaInvoice(['customer_name' => $customerName, 'customer_phone' => $customerPhone, 'type' => 'invoice', 'sales_category' => 'books']);
                    IdeaInvoicePayment::record($holder, $slice($rest, true) + ['note' => $note ? "{$note} [অগ্রিম]" : 'চলতি খাতায় অগ্রিম জমা'], $userId);
                }

                return back()->with('success', "{$customerName}-এর খাতায় " . $taka($amount) . ' জমা হয়েছে।' . ($done ? ' বিল: ' . implode(', ', $done) . '।' : '')
                    . ($rest > 0 ? ' বাকির চেয়ে বেশি ' . $taka($rest) . ' অগ্রিম হিসেবে রাখা হলো।' : ''));
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'টাকা জমা করা যায়নি। আবার চেষ্টা করুন।');
        }
    }

    /** Older bills carry a paid amount without a payment line: write that line before adding another. */
    private function materialiseAdvance(IdeaInvoice $invoice, ?int $userId): void
    {
        if ((float) $invoice->paid_amount > 0 && ! $invoice->payments()->exists()) {
            IdeaInvoicePayment::record($invoice, [
                'payment_date'   => $invoice->invoice_date,
                'amount'         => (float) $invoice->paid_amount,
                'payment_method' => $invoice->payment_method ?: 'cash',
                'note'           => 'অগ্রিম জমা (Advance Payment)',
            ], $invoice->created_by ?: $userId);
        }
    }

    /**
     * Helper to build master customer summaries with total billed, paid, balance, overdue count and aging.
     */
    /**
     * Every word of the search must appear in the customer's name, phone, organisation, address,
     * email or one of their invoice numbers. Bangla / English digits and the two ways of writing
     * some Bangla letters match each other; a phone matches with or without +88, spaces or dashes.
     */
    public static function ledgerCustomerMatches(array $c, string $search): bool
    {
        $words = \App\Support\BanglaText::words($search);
        // a phone typed with spaces / dashes / +88 is one number, not several words
        $folded = \App\Support\BanglaText::fold($search);
        if (preg_match('/^[\d\s+\-().]+$/', $folded)) $words = [preg_replace('/[^\d+]/', '', $folded)];
        if (!$words) return true;
        $hay = \App\Support\BanglaText::fold(implode(' ', [
            $c['name'] ?? '', $c['phone'] ?? '', $c['org'] ?? '', $c['address'] ?? '', $c['email'] ?? '',
            implode(' ', $c['invoice_nos'] ?? []),
        ]));
        $phone = preg_replace('/^(?:00)?88/', '', preg_replace('/\D+/', '', \App\Support\BanglaText::fold($c['phone'] ?? '')));

        foreach ($words as $w) {
            if (str_contains($hay, $w)) continue;
            $digits = preg_replace('/^(?:\+|00)?88/', '', preg_replace('/[^\d+]+/', '', $w));
            if (strlen(preg_replace('/\D/', '', $digits)) >= 3 && $phone !== '' && str_contains($phone, preg_replace('/\D/', '', $digits))) continue;
            return false;
        }

        return true;
    }

    public function buildCustomerLedgersSummary(?string $search = null, bool $hasDueOnly = false, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $invoices = IdeaInvoice::whereIn('type', ['invoice', 'challan'])
            ->when($dateFrom, fn($q) => $q->whereDate('invoice_date', '>=', $dateFrom))
            ->when($dateTo, fn($q) => $q->whereDate('invoice_date', '<=', $dateTo))
            ->get();

        $this->ensureTaxVatDeductionsSchema();
        $standalonePayments = Schema::hasTable('idea_invoice_payments')
            ? IdeaInvoicePayment::whereNull('invoice_id')
                ->when($dateFrom, fn ($q) => $q->whereDate('payment_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('payment_date', '<=', $dateTo))->get()
            : collect();

        $customers = [];
        $today = \Carbon\Carbon::today();
        // one line per customer: the same name and number, however the number was typed
        $open = function (?string $name, ?string $phone, $paper = null) use (&$customers): ?string {
            $name = trim((string) $name);
            $phone = trim((string) $phone);
            if ($name === '' && $phone === '') {
                return null;
            }
            $key = \App\Support\CustomerDues::key($name, $phone);
            $customers[$key] ??= [
                'key'              => $name . '___' . ($phone ?: 'no_phone'),
                'name'             => $name ?: 'গ্রাহক',
                'phone'            => $phone ?: '—',
                'org'              => $paper?->customer_org ?: '—',
                'address'          => $paper?->customer_address ?: '—',
                'designation'      => $paper?->customer_designation ?: '—',
                'email'            => $paper?->customer_email ?: '—',
                'total_billed'     => 0.0,
                'total_paid'       => 0.0,
                'current_due'      => 0.0,
                'advance'          => 0.0,
                'invoice_count'    => 0,
                'invoice_nos'      => [],
                'overdue_count'    => 0,
                'last_transaction' => null,
                'next_due_date'    => null,
                // by age of the bill: 0-30, 31-60, 61-90 and more than 90 days
                'aging'            => ['current' => 0.0, 'days_30' => 0.0, 'days_60' => 0.0, 'days_90p' => 0.0],
            ];

            return $key;
        };

        foreach ($invoices as $inv) {
            if (! ($key = $open($inv->customer_name, $inv->customer_phone, $inv))) {
                continue;
            }
            $row = &$customers[$key];
            if ($inv->customer_org && $row['org'] === '—') $row['org'] = $inv->customer_org;
            if ($inv->customer_address && $row['address'] === '—') $row['address'] = $inv->customer_address;

            $invDue = \App\Support\CustomerDues::open($inv);
            $row['total_billed'] += (float) $inv->grand_total - \App\Support\CustomerDues::carried($inv);
            $row['total_paid'] += (float) $inv->paid_amount;
            $row['current_due'] += $invDue;
            $row['invoice_count'] += 1;
            if ($inv->invoice_no) $row['invoice_nos'][] = (string) $inv->invoice_no;
            if ($inv->is_overdue && $invDue > 0) $row['overdue_count'] += 1;
            if (!$row['last_transaction'] || $inv->invoice_date > $row['last_transaction']) $row['last_transaction'] = $inv->invoice_date;
            if ($inv->due_date && $invDue > 0 && (!$row['next_due_date'] || $inv->due_date < $row['next_due_date'])) $row['next_due_date'] = $inv->due_date;
            if ($invDue > 0) {
                $from = $inv->invoice_date ?: $inv->created_at;
                $row['aging'][self::ageBucket($from ? (int) $from->copy()->startOfDay()->diffInDays($today) : 0)] += $invDue;
            }
            unset($row);
        }

        // Money on account: it covers the oldest dues first, the rest is an advance
        foreach ($standalonePayments as $pay) {
            if (! ($key = $open($pay->customer_name, $pay->customer_phone))) {
                continue;
            }
            $row = &$customers[$key];
            $row['total_paid'] += (float) $pay->amount;
            $left = (float) $pay->amount;
            foreach (['days_90p', 'days_60', 'days_30', 'current'] as $bucket) {
                $use = min($left, $row['aging'][$bucket]);
                $row['aging'][$bucket] = round($row['aging'][$bucket] - $use, 2);
                $left -= $use;
            }
            $covered = min((float) $pay->amount, $row['current_due']);
            $row['current_due'] = round($row['current_due'] - $covered, 2);
            $row['advance'] = round($row['advance'] + (float) $pay->amount - $covered, 2);
            if (!$row['last_transaction'] || $pay->payment_date > $row['last_transaction']) $row['last_transaction'] = $pay->payment_date;
            unset($row);
        }

        // Filter search term
        if (!empty($search)) {
            $customers = array_filter($customers, fn ($c) => self::ledgerCustomerMatches($c, $search));
        }

        // Filter has_due only
        if ($hasDueOnly) {
            $customers = array_filter($customers, fn($c) => $c['current_due'] > 0);
        }

        // Sort by highest current due balance
        uasort($customers, fn($a, $b) => $b['current_due'] <=> $a['current_due']);

        return array_values($customers);
    }

    /** Which column of the aging table a bill of so many days belongs to. */
    public static function ageBucket(int $days): string
    {
        return match (true) {
            $days <= 30 => 'current',
            $days <= 60 => 'days_30',
            $days <= 90 => 'days_60',
            default     => 'days_90p',
        };
    }

    /**
     * Helper to generate detailed chronological running ledger statement for a customer.
     */
    public function generateCustomerStatement(?string $customerName, ?string $customerPhone, ?string $dateFrom, ?string $dateTo): array
    {
        // the same rule as the list and the payment form: name and number together, any number when none was given
        $mine = fn ($q) => trim((string) $customerName) === '' ? $q->whereIn('customer_phone', \App\Support\CustomerDues::phones($customerPhone) ?: ['—'])
            : \App\Support\CustomerDues::scope($q, $customerName, $customerPhone, $customerPhone !== 'no_phone');
        $invoicesQuery = $mine(IdeaInvoice::whereIn('type', ['invoice', 'challan'])->with(['payments.recorder', 'creator']));

        $allInvoices = $invoicesQuery->get();
        $invoiceIds = $allInvoices->pluck('id')->all();

        $paymentsQuery = IdeaInvoicePayment::with(['invoice', 'recorder'])
            ->where(fn ($q) => $q->whereIn('invoice_id', $invoiceIds)
                ->orWhere(fn ($w) => $mine($w->whereNull('invoice_id'))));

        $allPayments = $paymentsQuery->get();
        $latestInvoice = $allInvoices->sortByDesc('id')->first();

        $customerInfo = [
            'name'        => $customerName ?: ($latestInvoice?->customer_name ?? 'গ্রাহক'),
            'phone'       => $customerPhone ?: ($latestInvoice?->customer_phone ?? '—'),
            'org'         => $latestInvoice?->customer_org ?? '—',
            'designation' => $latestInvoice?->customer_designation ?? '—',
            'address'     => $latestInvoice?->customer_address ?? '—',
            'email'       => $latestInvoice?->customer_email ?? '—',
        ];

        // Combine into unified chronological ledger entries
        $entries = [];

        foreach ($allInvoices as $inv) {
            $itemsSummary = collect($inv->items ?? [])->pluck('title')->filter()->take(3)->implode(', ');
            $desc = "বিল/চালান #{$inv->invoice_no}";
            if ($itemsSummary) {
                $desc .= " ({$itemsSummary})";
            }
            if (($carried = \App\Support\CustomerDues::carried($inv)) > 0) {
                $desc .= ' · বিলে লেখা আগের বাকি ৳' . number_format($carried, 2) . ' আগের বিলেই ধরা আছে';
            }

            $entries[] = [
                'date'        => $inv->invoice_date ? $inv->invoice_date->format('Y-m-d') : $inv->created_at->format('Y-m-d'),
                'sort_time'   => $inv->invoice_date ? $inv->invoice_date->timestamp : $inv->created_at->timestamp,
                'type'        => 'invoice',
                'type_label'  => $inv->type_label,
                'ref_no'      => $inv->invoice_no,
                'invoice_id'  => $inv->id,
                'due_date'    => $inv->due_date ? $inv->due_date->format('d M, Y') : null,
                'is_overdue'  => $inv->is_overdue,
                'description' => $desc,
                'debit'       => round((float) $inv->grand_total - $carried, 2), // this bill's own goods
                'credit'      => 0.0,
                'notes'       => $inv->notes,
                'creator'     => $inv->creator?->name ?? 'Admin',
            ];

            // If this invoice has legacy paid_amount > 0 and no IdeaInvoicePayment rows linked to it yet:
            $hasLinkedPayments = $allPayments->where('invoice_id', $inv->id)->count() > 0;
            if (!$hasLinkedPayments && (float)$inv->paid_amount > 0) {
                $entries[] = [
                    'date'        => $inv->invoice_date ? $inv->invoice_date->format('Y-m-d') : $inv->created_at->format('Y-m-d'),
                    'sort_time'   => ($inv->invoice_date ? $inv->invoice_date->timestamp : $inv->created_at->timestamp) + 1,
                    'type'        => 'payment',
                    'type_label'  => 'অগ্রিম জমা (Advance)',
                    'ref_no'      => $inv->invoice_no . '-ADV',
                    'payment_id'  => null,
                    'invoice_id'  => $inv->id,
                    'due_date'    => null,
                    'is_overdue'  => false,
                    'description' => "বিল #{$inv->invoice_no} এর প্রারম্ভিক/অগ্রিম জমা",
                    'debit'       => 0.0,
                    'credit'      => (float) $inv->paid_amount,
                    'notes'       => $inv->payment_method ? "পদ্ধতি: {$inv->payment_method}" : 'অগ্রিম জমা',
                    'creator'     => $inv->creator?->name ?? 'Admin',
                ];
            }
        }

        foreach ($allPayments as $pay) {
            $desc = "জমা / কিস্তি পরিশোধ (রসিদ #{$pay->payment_no})";
            if ($pay->invoice) {
                $desc .= " — বিল #{$pay->invoice->invoice_no}";
            }
            if ($pay->transaction_ref) {
                $desc .= " (Trx: {$pay->transaction_ref})";
            }

            $entries[] = [
                'date'        => $pay->payment_date ? $pay->payment_date->format('Y-m-d') : $pay->created_at->format('Y-m-d'),
                'sort_time'   => ($pay->payment_date ? $pay->payment_date->timestamp : $pay->created_at->timestamp) + 1, // payments sort right after invoice on same day
                'type'        => 'payment',
                'type_label'  => 'কিস্তি / জমা (Payment)',
                'ref_no'      => $pay->payment_no,
                'payment_id'  => $pay->id,
                'invoice_id'  => $pay->invoice_id,
                'due_date'    => null,
                'is_overdue'  => false,
                'description' => $desc,
                'debit'       => 0.0,
                'credit'      => (float) $pay->amount, // Paid Amount
                'notes'       => $pay->note,
                'creator'     => $pay->recorder?->name ?? 'Admin',
            ];
        }

        // Sort chronologically
        usort($entries, function ($a, $b) {
            if ($a['date'] === $b['date']) {
                return $a['sort_time'] <=> $b['sort_time'];
            }
            return strcmp($a['date'], $b['date']);
        });

        // Compute running balance
        $runningBalance = 0.0;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($entries as &$item) {
            $runningBalance += ($item['debit'] - $item['credit']);
            $item['balance'] = $runningBalance;
            $totalDebit += $item['debit'];
            $totalCredit += $item['credit'];
        }
        unset($item);

        // Date range filtering for view if requested
        $filteredEntries = $entries;
        $openingBalance = 0.0;

        if ($dateFrom || $dateTo) {
            $openingBalance = 0.0;
            $filtered = [];

            foreach ($entries as $item) {
                if ($dateFrom && $item['date'] < $dateFrom) {
                    $openingBalance += ($item['debit'] - $item['credit']);
                    continue;
                }
                if ($dateTo && $item['date'] > $dateTo) {
                    continue;
                }
                $filtered[] = $item;
            }
            $filteredEntries = $filtered;
        }
        // the figures at the foot belong to the lines shown; the balance starts from what was owed before them
        $balanceNow = round($totalDebit - $totalCredit, 2);
        $totalDebit = round(array_sum(array_column($filteredEntries, 'debit')), 2);
        $totalCredit = round(array_sum(array_column($filteredEntries, 'credit')), 2);
        $closing = round($openingBalance + $totalDebit - $totalCredit, 2);

        return [
            'customer'        => $customerInfo,
            'entries'         => $filteredEntries,
            'total_debit'     => $totalDebit,
            'total_credit'    => $totalCredit,
            'net_due'         => max(0, $closing),
            'advance'         => max(0, -$closing),
            'balance_now'     => max(0, $balanceNow),
            'opening_balance' => $openingBalance,
            'invoice_count'   => $allInvoices->count(),
            'payment_count'   => $allPayments->count(),
            'due_invoices'    => $allInvoices->where('due_amount', '>', 0)->values(),
        ];
    }


    /**
     * Update Memo / Invoice Header Business Settings.
     */
    public function updateSettings(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'business_name'                  => 'required|string|max:255',
            'tagline'                        => 'nullable|string|max:255',
            'address'                        => 'nullable|string|max:255',
            'phone'                          => 'nullable|string|max:100',
            'email'                          => 'nullable|string|max:100',
            'terms_and_conditions'           => 'nullable|string',
            'challan_recipient_name_size'    => 'nullable|string|max:10',
            'challan_recipient_phone_size'   => 'nullable|string|max:10',
            'challan_recipient_address_size' => 'nullable|string|max:10',
            'challan_recipient_desig_size'   => 'nullable|string|max:10',
            'challan_recipient_org_size'     => 'nullable|string|max:10',
            'qr_code_size'                   => 'nullable|string|max:10',
            'default_creator_designation'    => 'nullable|string|max:150',
            'default_creator_name'           => 'nullable|string|max:150',
            'whatsapp_message_template'      => 'nullable|string|max:1000',
            'email_greeting_salutation'      => 'nullable|string|max:150',
            'email_intro_text'               => 'nullable|string|max:500',
            'quotation_default_validity_days'=> 'nullable|integer|min:1|max:365',
            'quotation_default_subject'      => 'nullable|string|max:255',
            'quotation_default_notes'        => 'nullable|string|max:1000',
            'quotation_default_terms'        => 'nullable|string|max:2000',
            'quotation_title_bn'             => 'nullable|string|max:150',
            'tender_title_bn'                => 'nullable|string|max:150',
            'invoice_title_bn'               => 'nullable|string|max:150',
            'challan_title_bn'               => 'nullable|string|max:150',
            'digit_language'                 => 'nullable|string|in:bn,en',
            'default_vat_rate'               => 'nullable|numeric|min:0|max:100',
            'default_tax_rate'               => 'nullable|numeric|min:0|max:100',
            'vat_presets'                    => 'nullable|string|max:100',
            'tax_presets'                    => 'nullable|string|max:100',
            'logo_base64'                    => 'nullable|string',
            'logo_file'                      => 'nullable|image|max:5120',
            'logo_url'                       => 'nullable|string|max:255',
            'payment_qr_file'                => 'nullable|image|max:5120',
            'mfs_qr_file'                    => 'nullable|image|max:5120',
            'bank_qr_file'                   => 'nullable|image|max:5120',
            'mfs_qr_note'                    => 'nullable|string|max:100',
            'bank_qr_note'                   => 'nullable|string|max:100',
            'remove_mfs_qr'                  => 'nullable',
            'remove_bank_qr'                 => 'nullable',
            'payment_qr_base64'              => 'nullable|string',
            'payment_qr_url'                 => 'nullable|string|max:255',
            'payment_qr_note'                => 'nullable|string|max:100',
            'bank_name'                      => 'nullable|string|max:150',
            'bank_account_name'              => 'nullable|string|max:150',
            'bank_account_no'                => 'nullable|string|max:100',
            'bank_branch'                    => 'nullable|string|max:150',
            'bank_routing_no'                => 'nullable|string|max:50',
            'receipt_primary_color'          => 'nullable|string|max:50',
            'receipt_stamp_color'            => 'nullable|string|max:50',
            'receipt_logo_height'            => 'nullable|string|max:20',
            'receipt_logo_width'             => 'nullable|string|max:20',
            'receipt_stamp_size'             => 'nullable|string|max:20',
            'receipt_stamp_rotation'         => 'nullable|string|max:20',
            'receipt_stamp_top'              => 'nullable|string|max:20',
            'receipt_stamp_right'            => 'nullable|string|max:20',
            'receipt_font_scale'             => 'nullable|string|max:20',
            'remove_payment_qr'              => 'nullable',
        ]);

        try {
            $settings = self::getInvoiceSettings();
            $settings['business_name'] = $validated['business_name'];
            $settings['tagline'] = $validated['tagline'] ?? '';
            $settings['address'] = $validated['address'] ?? '';
            $settings['phone'] = $validated['phone'] ?? '';
            $settings['email'] = $validated['email'] ?? '';
            $settings['terms_and_conditions'] = $validated['terms_and_conditions'] ?? '';
            // System settings > Invoice shows these under the sender_* names
            $settings['sender_name'] = $settings['business_name'];
            $settings['sender_address'] = $settings['address'];
            $settings['sender_phone'] = $settings['phone'];
            $settings['sender_email'] = $settings['email'];
            $settings['challan_recipient_name_size'] = $validated['challan_recipient_name_size'] ?? '13px';
            $settings['challan_recipient_phone_size'] = $validated['challan_recipient_phone_size'] ?? '12px';
            $settings['challan_recipient_address_size'] = $validated['challan_recipient_address_size'] ?? '11.5px';
            $settings['challan_recipient_desig_size'] = $validated['challan_recipient_desig_size'] ?? '11.5px';
            $settings['challan_recipient_org_size'] = $validated['challan_recipient_org_size'] ?? '12px';
            $settings['qr_code_size'] = $validated['qr_code_size'] ?? '60px';
            $settings['default_creator_designation'] = $validated['default_creator_designation'] ?? '';
            $settings['default_creator_name'] = $validated['default_creator_name'] ?? '';
            $settings['whatsapp_message_template'] = $validated['whatsapp_message_template'] ?? '';
            $settings['email_greeting_salutation'] = $validated['email_greeting_salutation'] ?? 'সম্মানিত গ্রাহক';
            $settings['email_intro_text'] = $validated['email_intro_text'] ?? '';
            $settings['quotation_default_validity_days'] = $validated['quotation_default_validity_days'] ?? '30';
            $settings['quotation_default_subject'] = $validated['quotation_default_subject'] ?? '';
            $settings['quotation_default_notes'] = $validated['quotation_default_notes'] ?? '';
            $settings['quotation_default_terms'] = $validated['quotation_default_terms'] ?? '';
            $settings['quotation_title_bn'] = $validated['quotation_title_bn'] ?? 'Quotation';
            $settings['tender_title_bn'] = $validated['tender_title_bn'] ?? 'Tender';
            $settings['invoice_title_bn'] = $validated['invoice_title_bn'] ?? 'Invoice';
            $settings['challan_title_bn'] = $validated['challan_title_bn'] ?? 'Challan';
            $settings['digit_language'] = $validated['digit_language'] ?? 'bn';
            $settings['default_vat_rate'] = $validated['default_vat_rate'] ?? '7.5';
            $settings['default_tax_rate'] = $validated['default_tax_rate'] ?? '5.0';
            $settings['vat_presets'] = $validated['vat_presets'] ?? '0, 5, 7.5, 10, 15';
            $settings['tax_presets'] = $validated['tax_presets'] ?? '0, 2, 3, 5, 7, 10';
            $settings['receipt_primary_color'] = $validated['receipt_primary_color'] ?? ($settings['receipt_primary_color'] ?? '#059669');
            $settings['receipt_stamp_color'] = $validated['receipt_stamp_color'] ?? ($settings['receipt_stamp_color'] ?? '#6b21a8');
            $settings['receipt_logo_height'] = $validated['receipt_logo_height'] ?? ($settings['receipt_logo_height'] ?? '58px');
            $settings['receipt_logo_width'] = $validated['receipt_logo_width'] ?? ($settings['receipt_logo_width'] ?? '155px');
            $settings['receipt_stamp_size'] = $validated['receipt_stamp_size'] ?? ($settings['receipt_stamp_size'] ?? '135px');
            $settings['receipt_stamp_rotation'] = $validated['receipt_stamp_rotation'] ?? ($settings['receipt_stamp_rotation'] ?? '-10');
            $settings['receipt_stamp_top'] = $validated['receipt_stamp_top'] ?? ($settings['receipt_stamp_top'] ?? '-30px');
            $settings['receipt_stamp_right'] = $validated['receipt_stamp_right'] ?? ($settings['receipt_stamp_right'] ?? '25px');
            $settings['receipt_font_scale'] = $validated['receipt_font_scale'] ?? ($settings['receipt_font_scale'] ?? '1');

            // Handle 2:1 cropped base64 image
            if (!empty($validated['logo_base64']) && str_starts_with($validated['logo_base64'], 'data:image/')) {
                $base64 = $validated['logo_base64'];
                if (preg_match('/^data:image\/(\w+);base64,/', $base64, $type)) {
                    $base64Data = substr($base64, strpos($base64, ',') + 1);
                    $decoded = base64_decode($base64Data);
                    if ($decoded !== false) {
                        $ext = \App\Services\ImageOptimizerService::extensionOf($decoded);
                        $filename = 'invoice_logo_' . time() . '.' . $ext;

                        // Primary target: public/images/settings
                        $targetDir = public_path('images/settings');
                        if (!is_dir($targetDir)) {
                            (!is_dir($targetDir) ? mkdir($targetDir, 0755, true) : true);
                        }
                        (is_writable(dirname($targetDir . '/' . $filename)) ? file_put_contents($targetDir . '/' . $filename, $decoded) : false);

                        // Backup target: storage/app/public/settings
                        $storageDir = storage_path('app/public/settings');
                        if (!is_dir($storageDir)) {
                            (!is_dir($storageDir) ? mkdir($storageDir, 0755, true) : true);
                        }
                        (is_writable(dirname($storageDir . '/' . $filename)) ? file_put_contents($storageDir . '/' . $filename, $decoded) : false);

                        // Never save a logo path whose file was not written (a read-only folder used to fail silently
                        // and the old logo kept showing while the page said "saved").
                        if (is_file($targetDir . '/' . $filename)) {
                            $settings['logo'] = 'images/settings/' . $filename;
                        } elseif (is_file($storageDir . '/' . $filename) && is_dir(public_path('storage'))) {
                            $settings['logo'] = 'storage/settings/' . $filename;
                        } else {
                            throw new \RuntimeException('Logo file could not be written. Make public/images/settings writable and try again.');
                        }
                    }
                }
            } elseif ($request->hasFile('logo_file')) {
                $file = $request->file('logo_file');
                $ext = \App\Services\ImageOptimizerService::extensionOf((string) file_get_contents($file->getRealPath()));
                $filename = 'invoice_logo_' . time() . '.' . $ext;
                
                $targetDir = public_path('images/settings');
                if (!is_dir($targetDir)) {
                    (!is_dir($targetDir) ? mkdir($targetDir, 0755, true) : true);
                }
                $file->move($targetDir, $filename);
                $settings['logo'] = 'images/settings/' . $filename;
            } elseif (!empty($validated['logo_url'])) {
                $settings['logo'] = $validated['logo_url'];
            }

                                    // Handle Banking Details
            $settings['bank_name'] = $request->input('bank_name') ?? ($settings['bank_name'] ?? '');
            $settings['bank_account_name'] = $request->input('bank_account_name') ?? ($settings['bank_account_name'] ?? '');
            $settings['bank_account_no'] = $request->input('bank_account_no') ?? ($settings['bank_account_no'] ?? '');
            $settings['bank_branch'] = $request->input('bank_branch') ?? ($settings['bank_branch'] ?? '');
            $settings['bank_routing_no'] = $request->input('bank_routing_no') ?? ($settings['bank_routing_no'] ?? '');

                        // Handle MFS QR (bKash / Nagad / Rocket)
            if ($request->has('mfs_qr_note')) {
                $settings['mfs_qr_note'] = $request->input('mfs_qr_note') ?: 'bKash / Nagad / Rocket';
            }
            if ($request->filled('remove_mfs_qr') && $request->input('remove_mfs_qr') == '1') {
                unset($settings['mfs_qr_image']);
            } elseif ($request->hasFile('mfs_qr_file')) {
                $file = $request->file('mfs_qr_file');
                $ext = \App\Services\ImageOptimizerService::extensionOf((string) file_get_contents($file->getRealPath()));
                $filename = 'mfs_qr_' . time() . '.' . $ext;
                $targetDir = public_path('images/settings');
                if (!is_dir($targetDir)) { (!is_dir($targetDir) ? mkdir($targetDir, 0755, true) : true); }
                $file->move($targetDir, $filename);
                $settings['mfs_qr_image'] = 'images/settings/' . $filename;
            }

            // Handle Bank QR (Bank Payment)
            if ($request->has('bank_qr_note')) {
                $settings['bank_qr_note'] = $request->input('bank_qr_note') ?: 'Bank Payment';
            }
            if ($request->filled('remove_bank_qr') && $request->input('remove_bank_qr') == '1') {
                unset($settings['bank_qr_image']);
            } elseif ($request->hasFile('bank_qr_file')) {
                $file = $request->file('bank_qr_file');
                $ext = \App\Services\ImageOptimizerService::extensionOf((string) file_get_contents($file->getRealPath()));
                $filename = 'bank_qr_' . time() . '.' . $ext;
                $targetDir = public_path('images/settings');
                if (!is_dir($targetDir)) { (!is_dir($targetDir) ? mkdir($targetDir, 0755, true) : true); }
                $file->move($targetDir, $filename);
                $settings['bank_qr_image'] = 'images/settings/' . $filename;
            }

            // Handle Payment QR (Bangla QR / bKash / Nagad / Bank)
            if ($request->has('payment_qr_note')) {
                $settings['payment_qr_note'] = $request->input('payment_qr_note') ?: 'বিকাশ / নগদ / রকেট';
            }

            if ($request->filled('remove_payment_qr') && $request->input('remove_payment_qr') == '1') {
                unset($settings['payment_qr_image']);
            } elseif ($request->hasFile('payment_qr_file')) {
                $file = $request->file('payment_qr_file');
                $ext = \App\Services\ImageOptimizerService::extensionOf((string) file_get_contents($file->getRealPath()));
                $filename = 'payment_qr_' . time() . '.' . $ext;

                $targetDir = public_path('images/settings');
                if (!is_dir($targetDir)) {
                    (!is_dir($targetDir) ? mkdir($targetDir, 0755, true) : true);
                }
                $file->move($targetDir, $filename);
                $settings['payment_qr_image'] = 'images/settings/' . $filename;
            } elseif (!empty($request->input('payment_qr_base64')) && str_starts_with($request->input('payment_qr_base64'), 'data:image/')) {
                $base64 = $request->input('payment_qr_base64');
                if (preg_match('/^data:image\/(\w+);base64,/', $base64, $type)) {
                    $base64Data = substr($base64, strpos($base64, ',') + 1);
                    $decoded = base64_decode($base64Data);
                    if ($decoded !== false) {
                        $ext = \App\Services\ImageOptimizerService::extensionOf($decoded);
                        $filename = 'payment_qr_' . time() . '.' . $ext;

                        $targetDir = public_path('images/settings');
                        if (!is_dir($targetDir)) {
                            (!is_dir($targetDir) ? mkdir($targetDir, 0755, true) : true);
                        }
                        (is_writable(dirname($targetDir . '/' . $filename)) ? file_put_contents($targetDir . '/' . $filename, $decoded) : false);
                        $settings['payment_qr_image'] = 'images/settings/' . $filename;
                    }
                }
            } elseif (!empty($request->input('payment_qr_url'))) {
                $settings['payment_qr_image'] = $request->input('payment_qr_url');
            }

            $userId = auth()->id() ?: null;
            if ($userId && !\Illuminate\Support\Facades\DB::table('users')->where('id', $userId)->exists()) {
                $userId = null;
            }

            // company_* / office_* are read-only aliases of business_name / tagline / address / phone / email: never stored
            unset($settings['company_name'], $settings['company_tagline'], $settings['office_address'], $settings['office_phone'], $settings['office_email']);

            \Illuminate\Support\Facades\DB::table('admin_dashboard_settings')->updateOrInsert(
                ['key' => 'invoice_settings'],
                [
                    'value'      => json_encode($settings, JSON_UNESCAPED_UNICODE),
                    'updated_by' => $userId,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            \App\Support\SiteSetting::clearCache();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'কাস্টমার বার্তা ও সেটিংস সফলভাবে সংরক্ষিত ও কার্যকর করা হয়েছে!',
                    'settings' => $settings,
                ]);
            }

            return back()->with('success', 'বিল ও চালানের ডিজাইন, ফন্ট সাইজ এবং অফিশিয়াল তথ্য সফলভাবে আপডেট করা হয়েছে।');
        } catch (\Throwable $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'তথ্য সংরক্ষণে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e)
                ], 500);
            }
            return back()->with('error', 'তথ্য সংরক্ষণে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /**
     * Ensure required tables and columns for Tax & VAT deductions exist (auto-migration & healing).
     */
    public function ensureTaxVatDeductionsSchema(): void
    {
        try {
            // Check if idea_invoice_payments table exists
            if (!Schema::hasTable('idea_invoice_payments')) {
                \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            }

            // If table still doesn't exist, create it directly
            if (!Schema::hasTable('idea_invoice_payments')) {
                Schema::create('idea_invoice_payments', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('invoice_id')->nullable()->constrained('idea_invoices')->cascadeOnDelete();
                    $table->string('customer_name', 255)->nullable();
                    $table->string('customer_phone', 50)->nullable();
                    $table->string('payment_no', 50)->unique();
                    $table->date('payment_date');
                    $table->decimal('amount', 12, 2)->default(0.00);
                    $table->decimal('net_amount', 12, 2)->default(0.00)->nullable();
                    $table->decimal('vat_deduction_rate', 5, 2)->default(0)->nullable();
                    $table->decimal('vat_deduction_amount', 12, 2)->default(0)->nullable();
                    $table->decimal('tax_deduction_rate', 5, 2)->default(0)->nullable();
                    $table->decimal('tax_deduction_amount', 12, 2)->default(0)->nullable();
                    $table->decimal('other_deduction_amount', 12, 2)->default(0)->nullable();
                    $table->string('deduction_challan_no', 100)->nullable();
                    $table->text('deduction_notes')->nullable();
                    $table->string('payment_method', 50)->default('cash');
                    $table->string('transaction_ref', 100)->nullable();
                    $table->text('note')->nullable();
                    $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                    $table->timestamps();
                    $table->softDeletes();
                });
            }

            // If table exists, check if tax/vat deduction columns exist
            if (Schema::hasTable('idea_invoice_payments') && !Schema::hasColumn('idea_invoice_payments', 'vat_deduction_amount')) {
                \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);

                if (!Schema::hasColumn('idea_invoice_payments', 'vat_deduction_amount')) {
                    Schema::table('idea_invoice_payments', function (Blueprint $table) {
                        if (!Schema::hasColumn('idea_invoice_payments', 'net_amount')) {
                            $table->decimal('net_amount', 12, 2)->default(0)->nullable()->after('amount');
                        }
                        if (!Schema::hasColumn('idea_invoice_payments', 'vat_deduction_rate')) {
                            $table->decimal('vat_deduction_rate', 5, 2)->default(0)->nullable()->after('net_amount');
                        }
                        if (!Schema::hasColumn('idea_invoice_payments', 'vat_deduction_amount')) {
                            $table->decimal('vat_deduction_amount', 12, 2)->default(0)->nullable()->after('vat_deduction_rate');
                        }
                        if (!Schema::hasColumn('idea_invoice_payments', 'tax_deduction_rate')) {
                            $table->decimal('tax_deduction_rate', 5, 2)->default(0)->nullable()->after('vat_deduction_amount');
                        }
                        if (!Schema::hasColumn('idea_invoice_payments', 'tax_deduction_amount')) {
                            $table->decimal('tax_deduction_amount', 12, 2)->default(0)->nullable()->after('tax_deduction_rate');
                        }
                        if (!Schema::hasColumn('idea_invoice_payments', 'other_deduction_amount')) {
                            $table->decimal('other_deduction_amount', 12, 2)->default(0)->nullable()->after('tax_deduction_amount');
                        }
                        if (!Schema::hasColumn('idea_invoice_payments', 'deduction_challan_no')) {
                            $table->string('deduction_challan_no', 100)->nullable()->after('other_deduction_amount');
                        }
                        if (!Schema::hasColumn('idea_invoice_payments', 'deduction_notes')) {
                            $table->text('deduction_notes')->nullable()->after('deduction_challan_no');
                        }
                    });
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ensureTaxVatDeductionsSchema warning: ' . $e->getMessage());
        }
    }

    /**
     * Get Invoice / Memo Header Business Settings.
     */
    public static function getInvoiceSettings(): array
    {
        $default = [
            'business_name'                  => \App\Support\SiteSetting::name(),
            'tagline'                        => \App\Support\SiteSetting::tagline(),
            'address'                        => \App\Support\SiteSetting::contactAddress() ?: 'Central Road, Rangpur 5400',
            'phone'                          => \App\Support\SiteSetting::helplinePhone() ?: '01726976982',
            'whatsapp'                       => \App\Support\SiteSetting::whatsappNumber() ?: '01726976982',
            'email'                          => \App\Support\SiteSetting::helplineEmail() ?: 'ideapbd@gmail.com',
            'logo'                           => '/images/logo.png',
            'challan_recipient_name_size'    => '13px',
            'challan_recipient_phone_size'   => '12px',
            'challan_recipient_address_size' => '11.5px',
            'challan_recipient_desig_size'   => '11.5px',
            'challan_recipient_org_size'     => '12px',
            'qr_code_size'                   => '60px',
            'default_creator_designation'    => '',
            'default_creator_name'           => '',
            'whatsapp_message_template'      => '{business_name} থেকে আপনার {doc_type} (#{invoice_no}) প্রস্তুত করা হয়েছে। সরাসরি দেখতে ভিজিট করুন: {invoice_url}',
            'email_greeting_salutation'      => 'সম্মানিত গ্রাহক',
            'email_intro_text'               => '',
            'quotation_default_validity_days'=> '30',
            'quotation_default_subject'      => 'বই প্রকাশনা, মুদ্রণ ও সরবরাহ প্রসঙ্গে',
            'quotation_default_notes'        => '১. ভ্যাট যুক্ত করা হয়নি। ২. কোটেশনের মেয়াদ ৩০ দিন পর্যন্ত কার্যকর থাকবে।',
            'quotation_default_terms'        => "১. কার্যাদেশ পাওয়ার পর নির্ধারিত সময়ের মধ্যে ডেলিভারি প্রদান করা হবে।\n২. কাজের পরিধি ও স্পেসিফিকেশন পরিবর্তন হলে দর সমন্বয়যোগ্য।",
            'quotation_title_bn'             => 'Quotation',
            'tender_title_bn'                => 'Tender',
            'invoice_title_bn'               => 'Invoice',
            'challan_title_bn'               => 'Challan',
            'digit_language'                 => 'bn',
            'default_vat_rate'               => '7.5',
            'default_tax_rate'               => '5.0',
            'vat_presets'                    => '0, 5, 7.5, 10, 15',
            'tax_presets'                    => '0, 2, 3, 5, 7, 10',
            'receipt_primary_color'          => '#059669',
            'receipt_stamp_color'            => '#6b21a8',
            'receipt_logo_height'            => '58px',
            'receipt_logo_width'             => '155px',
            'receipt_stamp_size'             => '135px',
            'receipt_stamp_rotation'         => '-10',
            'receipt_stamp_top'              => '-30px',
            'receipt_stamp_right'            => '25px',
            'receipt_font_scale'             => '1',
        ];

        try {
            $stored = \App\Support\SiteSetting::get('invoice_settings', []);
            if (is_string($stored)) {
                $decoded = json_decode($stored, true);
                if (is_array($decoded)) {
                    $stored = $decoded;
                } elseif (is_string($decoded)) {
                    $second = json_decode($decoded, true);
                    if (is_array($second)) {
                        $stored = $second;
                    }
                }
            }

            if (!is_array($stored)) {
                $stored = [];
            }

            return self::withHeaderAliases(array_merge($default, $stored));
        } catch (\Throwable $e) {
            return self::withHeaderAliases($default);
        }
    }

    /**
     * The seller bill pages and receipts read the header as company_name / company_tagline / office_address /
     * office_phone / office_email, while the settings form saves business_name / tagline / address / phone / email.
     * Both spellings now carry the same saved value, so an edit shows on every bill.
     */
    private static function withHeaderAliases(array $s): array
    {
        foreach (['company_name' => 'business_name', 'company_tagline' => 'tagline', 'office_address' => 'address', 'office_phone' => 'phone', 'office_whatsapp' => 'whatsapp', 'office_email' => 'email'] as $alias => $saved) {
            // always follows the saved value, so an old copy of the alias kept in the database can never go stale
            $s[$alias] = $s[$saved] ?? ($s[$alias] ?? '');
        }

        return $s;
    }

    /**
     * Public / Client View for Invoice & Challan via shared link / QR.
     */
    public function publicShow(string $token): View
    {
        // Only the long random link token opens a document: invoice numbers and ids can be guessed one by one.
        abort_if(strlen($token) < 20, 404);
        $invoice = IdeaInvoice::where('access_token', $token)->firstOrFail();

        $invoiceSettings = self::getInvoiceSettings();

        return view('invoices.public-show', compact('invoice', 'invoiceSettings'));
    }

    /** Link-preview image (og:image) for the public document link shared on WhatsApp / Messenger. */
    public function publicOgImage(string $token)
    {
        abort_if(strlen($token) < 20, 404);
        $invoice = IdeaInvoice::where('access_token', $token)->firstOrFail();

        try {
            $file = \App\Services\InvoiceOgImage::path($invoice);
        } catch (\Throwable $e) {
            report($e);
            $fallback = public_path('images/logo.png');
            abort_unless(is_file($fallback), 404);

            return response()->file($fallback, ['Cache-Control' => 'public, max-age=600']);
        }

        return response()->file($file, [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }

    /**
     * Send Invoice & Delivery Challan to Customer Email (Single or Multiple Recipients).
     */
    public function sendInvoiceEmail(Request $request, IdeaInvoice $invoice): RedirectResponse
    {
        @set_time_limit(180);
        @ini_set('max_execution_time', '180');

        $rawEmails = $request->input('email') ?? $request->input('emails');
        
        $emailList = [];
        if (is_array($rawEmails)) {
            $emailList = $rawEmails;
        } elseif (is_string($rawEmails)) {
            $emailList = preg_split('/[\s,;]+/', trim($rawEmails), -1, PREG_SPLIT_NO_EMPTY);
        }

        $validEmails = [];
        $invalidEmails = [];
        foreach ($emailList as $em) {
            $emClean = trim($em);
            if (filter_var($emClean, FILTER_VALIDATE_EMAIL)) {
                $validEmails[] = strtolower($emClean);
            } elseif (!empty($emClean)) {
                $invalidEmails[] = $emClean;
            }
        }
        $validEmails = array_values(array_unique($validEmails));

        if (empty($validEmails)) {
            return back()->with('error', 'অনুগ্রহ করে অন্তত একটি সঠিক ইমেইল ঠিকানা লিখুন।')->withInput();
        }

        if (!empty($invalidEmails)) {
            return back()->with('error', 'নিচের ইমেইল ঠিকানাগুলো সঠিক ফরম্যাটে নেই: ' . implode(', ', $invalidEmails))->withInput();
        }

        try {
            IdeaInvoice::ensureColumnsExist();

            if (empty($invoice->customer_email) || $invoice->customer_email === 'customer@example.com') {
                $invoice->customer_email = $validEmails[0];
            }
            if (empty($invoice->access_token)) {
                $invoice->access_token = Str::random(32);
            }
            $invoice->emailed_at = now();

            $customMsg = $request->input('custom_message') ? trim($request->input('custom_message')) : null;
            $senderEmail = config('mail.from.address') ?: 'ad@ideaabd.com';
            $sentLogs = $invoice->email_logs ?? [];
            if (!is_array($sentLogs)) {
                $sentLogs = [];
            }

            $successRecipients = [];
            $failedRecipients = [];

            $settings = self::getInvoiceSettings();
            $pdfData = null;
            try {
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('emails.invoice-pdf', [
                    'invoice' => $invoice,
                    'invoiceSettings' => $settings,
                ])->setPaper('a4', 'portrait');
                $pdfData = $pdf->output();
            } catch (\Throwable $pdfEx) {
                Log::warning("Pre-rendering invoice PDF failed: " . $pdfEx->getMessage());
            }

            // Apply dynamic runtime SMTP config from SiteSetting / DB
            \App\Services\EmailService::applyRuntimeSmtpConfig();

            // Send individual direct emails to all valid recipients
            foreach ($validEmails as $singleRecipient) {
                try {
                    Mail::to($singleRecipient)->send(new CustomerInvoiceMail(
                        $invoice,
                        $customMsg,
                        $settings,
                        $pdfData
                    ));
                    $successRecipients[] = $singleRecipient;
                } catch (\Throwable $sendEx) {
                    Log::error("Failed sending invoice email to {$singleRecipient}: " . \App\Support\SafeError::text($sendEx));
                    $failedRecipients[] = $singleRecipient . " (" . \App\Support\SafeError::text($sendEx) . ")";
                }
            }

            // Append to Email Logs
            $newLogEntry = [
                'id'             => Str::uuid()->toString(),
                'sent_at'        => now()->toDateTimeString(),
                'sender'         => $senderEmail,
                'recipients'     => $successRecipients,
                'failed'         => $failedRecipients,
                'total_sent'     => count($successRecipients),
                'custom_message' => $customMsg,
                'sent_by'        => auth()->user()?->name ?? 'Admin',
                'status'         => empty($failedRecipients) ? 'success' : (empty($successRecipients) ? 'failed' : 'partial'),
            ];

            array_unshift($sentLogs, $newLogEntry);
            $invoice->email_logs = array_slice($sentLogs, 0, 50); // Keep latest 50 logs
            $invoice->save();

            if (empty($successRecipients)) {
                $errDetail = implode(', ', $failedRecipients);
                return back()->with('error', "ইমেইল পাঠাতে ব্যর্থ হয়েছে: {$errDetail}");
            }

            $count = count($successRecipients);
            $recipientsList = implode(', ', $successRecipients);
            $successMsg = ($count > 1)
                ? "মেইল সেন্ড রিপোর্ট: মোট {$count}টি ঠিকানায় ({$recipientsList}) সফলভাবে বিল ও চালানের ডিজিটাল লিংক পাঠানো হয়েছে।"
                : "মেইল সেন্ড রিপোর্ট: গ্রাহকের ইমেইল ({$successRecipients[0]}) এ সফলভাবে বিল ও চালানের ডিজিটাল লিংক পাঠানো হয়েছে।";

            if (!empty($failedRecipients)) {
                $successMsg .= " [ব্যর্থ: " . implode(', ', $failedRecipients) . "]";
            }

            return back()->with('success', $successMsg);
        } catch (\Throwable $e) {
            Log::error("Invoice email failed for #{$invoice->invoice_no}: " . $e->getMessage());
            return back()->with('error', 'ইমেইল পাঠাতে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    /**
     * Delete Bill / Challan / Quotation / Tender.
     */
        /**
     * Delete an Email Dispatch Log entry.
     */
    public function deleteEmailLog(Request $request, IdeaInvoice $invoice, string $logId): RedirectResponse|JsonResponse
    {
        try {
            $logs = $invoice->email_logs ?? [];
            if (!is_array($logs)) {
                $logs = [];
            }

            $filteredLogs = array_values(array_filter($logs, function ($entry) use ($logId) {
                return ($entry['id'] ?? '') !== $logId;
            }));

            $invoice->email_logs = $filteredLogs;
            $invoice->save();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'ইমেইল লগ সফলভাবে মুছে ফেলা হয়েছে।'
                ]);
            }

            return back()->with('success', 'ইমেইল লগ সফলভাবে মুছে ফেলা হয়েছে।');
        } catch (\Throwable $e) {
            Log::error("Failed deleting email log {$logId} for invoice #{$invoice->id}: " . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'লগ মুছতে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e)
                ], 500);
            }
            return back()->with('error', 'লগ মুছতে সমস্যা হয়েছে: ' . \App\Support\SafeError::text($e));
        }
    }

    public function destroyInvoice(IdeaInvoice $invoice): RedirectResponse
    {
        $isQuotation = ($invoice->type === 'quotation');
        DB::transaction(fn () => $invoice->deleteWithLedger());

        $targetUrl = $isQuotation
            ? route('admin.accounting.index', ['stream' => 'invoices', 'type' => 'quotation'])
            : route('admin.accounting.invoices.index');

        return redirect($targetUrl)
            ->with('success', 'ডকুমেন্টটি এবং এর পেমেন্ট ও আয়ের এন্ট্রি সফলভাবে মুছে ফেলা হয়েছে।');
    }

    /**
     * Comprehensive Financial & Profit/Loss Reports (Daily, Weekly, Monthly, Yearly).
     */
    public function reports(Request $request): View
    {
        $period = $request->string('period')->value() ?: 'monthly'; // daily, weekly, monthly, yearly, custom
        $year = (int) self::number($request->input('year'), (float) date('Y'));
        $month = (int) self::number($request->input('month'), (float) date('n'));
        $year = $year >= 2000 && $year <= 2100 ? $year : (int) date('Y');
        $month = $month >= 1 && $month <= 12 ? $month : (int) date('n');
        $dateFrom = self::day($request->input('date_from'));
        $dateTo = self::day($request->input('date_to'));
        $dateNotice = null;
        if ($period === 'custom') {
            if (($request->filled('date_from') && ! $dateFrom) || ($request->filled('date_to') && ! $dateTo)) {
                $dateNotice = 'তারিখটি ঠিক নয়, তাই ওই ঘরটি বাদ দিয়ে দেখানো হচ্ছে।';
            }
            if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
                [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
                $dateNotice = 'শুরুর তারিখ শেষের পরে ছিল, উল্টে নেওয়া হয়েছে।';
            }
        }

        // Resolve Date Range based on period
        $now = Carbon::now();
        switch ($period) {
            case 'daily':
                $startDate = $now->copy()->startOfDay();
                $endDate = $now->copy()->endOfDay();
                $periodLabel = 'Today (' . $now->format('d M, Y') . ')';
                break;
            case 'weekly':
                $startDate = $now->copy()->startOfWeek();
                $endDate = $now->copy()->endOfWeek();
                $periodLabel = 'Week (' . $startDate->format('d M') . ' - ' . $endDate->format('d M') . ')';
                break;
            case 'yearly':
                $startDate = Carbon::createFromDate($year, 1, 1)->startOfDay();
                $endDate = Carbon::createFromDate($year, 12, 31)->endOfDay();
                $periodLabel = 'Year ' . $year;
                break;
            case 'custom':
                $startDate = $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : ($dateTo ? Carbon::parse($dateTo)->startOfMonth() : $now->copy()->startOfMonth());
                $endDate = $dateTo ? Carbon::parse($dateTo)->endOfDay() : ($startDate > $now ? $startDate->copy()->endOfMonth()->endOfDay() : $now->copy()->endOfDay());
                $periodLabel = 'Custom';
                break;
            case 'monthly':
            default:
                $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
                $endDate = $startDate->copy()->endOfMonth()->endOfDay();
                $periodLabel = $startDate->format('F Y');
                break;
        }

        // Every book the shop keeps, day by day (App\Support\CashFigures: the accounting page reads the same)
        $from = $startDate->toDateString();
        $to = $endDate->toDateString();
        $cash = CashFigures::daily($from, $to);
        $unread = array_values(CashFigures::$failed);
        $sum = CashFigures::totals($cash);
        $totalIncome = $sum['in'];
        $totalExpense = $sum['out'];

        $entriesQuery = CashFigures::ownEntries(IdeaAccountingEntry::query())->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to);
        $expenses = fn () => (clone $entriesQuery)->where('type', 'expense');
        $prodCategories = IdeaAccountingEntry::productionCategories();
        $payrollCategories = IdeaAccountingEntry::payrollCategories();
        $grouped = fn ($q) => $q->select('category', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))->groupBy('category')->orderByDesc('total')->get();

        $sellerPaid = (float) ($sum['out_by']['sellers'] ?? 0);
        $sellerCosts = (float) ($sum['out_by']['seller_costs'] ?? 0);

        // Money paid to suppliers: books bought to sell and raw materials are production cost, the rest is running cost
        $suppliers = \App\Support\SchemaCache::has('publisher_payments')
            ? DB::table('publisher_payments as p')->leftJoin('publisher_purchases as b', 'b.id', '=', 'p.purchase_id')
                ->whereDate('p.payment_date', '>=', $from)->whereDate('p.payment_date', '<=', $to)
                ->selectRaw("CASE WHEN b.purchase_category IN ('raw_materials') THEN 'raw' WHEN b.purchase_category IN ('other') THEN 'other' ELSE 'goods' END as kind, SUBSTR(p.payment_date, 1, 10) as day, SUM(p.amount) as total, COUNT(*) as count")
                ->groupByRaw("CASE WHEN b.purchase_category IN ('raw_materials') THEN 'raw' WHEN b.purchase_category IN ('other') THEN 'other' ELSE 'goods' END, SUBSTR(p.payment_date, 1, 10)")->get()
            : collect();
        $supplierLine = fn (string $kind, string $label) => ($rows = $suppliers->where('kind', $kind))->isEmpty() ? null
            : (object) ['category' => $label, 'total' => (float) $rows->sum('total'), 'count' => (int) $rows->sum('count')];

        $productionBreakdown = $grouped($expenses()->whereIn('category', $prodCategories))
            ->concat(array_filter([$supplierLine('raw', 'কাঁচামাল সরবরাহকারীকে পরিশোধ'), $supplierLine('goods', 'বই ও পণ্য কেনার বিল পরিশোধ')]))
            ->sortByDesc('total')->values();
        $productionCost = (float) $productionBreakdown->sum('total');
        $payrollCost = (float) $expenses()->whereIn('category', $payrollCategories)->sum('amount') + $sellerPaid;
        $otherExpense = round($totalExpense - $productionCost - $payrollCost, 2);
        $sellerRows = fn (string $kind) => ! SellerLedger::ready() ? 0 : ($kind === 'payout'
            ? SellerPayout::live()->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->count()
            : SellerEntry::approved()->outOfOffice()->where('kind', $kind)->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->count());
        $operatingBreakdown = $grouped($expenses()->where(fn ($q) => $q->whereNull('category')->orWhereNotIn('category', $prodCategories)))
            ->concat(array_filter([$supplierLine('other', 'অন্যান্য সরবরাহকারীকে পরিশোধ'),
                $sellerPaid > 0 ? (object) ['category' => CashFigures::LABELS['sellers'], 'total' => $sellerPaid, 'count' => $sellerRows('payout') + $sellerRows('advance')] : null,
                $sellerCosts > 0 ? (object) ['category' => CashFigures::LABELS['seller_costs'], 'total' => $sellerCosts, 'count' => $sellerRows('expense')] : null]))->sortByDesc('total')->values();

        // Sales of books and goods: the shop's own channels, and the entries filed under book or wholesale sales
        $incomeSources = collect($sum['in_by'])->filter(fn ($v) => abs($v) > 0.004)
            ->mapWithKeys(fn ($v, $k) => [CashFigures::LABELS[$k] ?? $k => $v])->all();
        $bookSalesIncome = (float) (clone $entriesQuery)->where('type', 'income')
            ->where(fn ($q) => $q->where('category', 'like', '%বই বিক্রয়%')->orWhere('category', 'like', '%পাইকারি%')->orWhere('category', 'like', '%Book Sales%'))
            ->sum('amount') + ($sum['in_by']['orders'] ?? 0) + ($sum['in_by']['pos'] ?? 0) + ($sum['in_by']['bills'] ?? 0);

        $grossProfit = $totalIncome - $productionCost;
        $netProfit = $totalIncome - $totalExpense;
        $netProfitMargin = $totalIncome > 0 ? round(($netProfit / $totalIncome) * 100, 2) : 0;

        // The chart covers the whole chosen period: days, or months when there are more than 62 days
        $prodDays = $expenses()->whereIn('category', $prodCategories)->selectRaw('SUBSTR(entry_date, 1, 10) as day, SUM(amount) as total')
            ->groupByRaw('SUBSTR(entry_date, 1, 10)')->pluck('total', 'day')->map(fn ($v) => (float) $v)->all();
        foreach ($suppliers->whereIn('kind', ['raw', 'goods']) as $r) {
            $prodDays[$r->day] = ($prodDays[$r->day] ?? 0) + (float) $r->total;
        }
        $trendDataset = [];
        $byMonth = $period === 'yearly' || $startDate->copy()->startOfDay()->diffInDays($endDate->copy()->startOfDay()) > 62;
        for ($at = $startDate->copy()->startOfDay(); $at <= $endDate; $byMonth ? $at->startOfMonth()->addMonth() : $at->addDay()) {
            $a = $at->toDateString();
            $b = $byMonth ? min($at->copy()->endOfMonth()->toDateString(), $to) : $a;
            $part = CashFigures::totals($cash, $a, $b);
            $trendDataset[] = [
                'label'      => $byMonth ? $at->format($period === 'yearly' ? 'M' : 'M y') : $at->format($period === 'monthly' ? 'j' : ($period === 'weekly' ? 'D (d M)' : 'd M')),
                'income'     => $part['in'],
                'expense'    => $part['out'],
                'production' => round(array_sum(array_filter($prodDays, fn ($d) => $d >= $a && $d <= $b, ARRAY_FILTER_USE_KEY)), 2),
                'profit'     => round($part['in'] - $part['out'], 2),
            ];
        }

        // Detailed Transactions within the period
        $transactions = (clone $entriesQuery)
            ->with('creator')
            ->orderBy('entry_date', 'asc')
            ->orderBy('id', 'asc')
            ->get()->toBase()->concat(self::sellerOutEntries($from, $to))->sortBy(fn ($e) => (string) $e->entry_date?->toDateString())->values();

        $invoiceSettings = self::getInvoiceSettings();

        return view('admin.accounting.reports.index', compact(
            'period', 'year', 'month', 'dateFrom', 'dateTo', 'periodLabel',
            'startDate', 'endDate', 'totalIncome', 'totalExpense', 'productionCost',
            'productionBreakdown', 'payrollCost', 'otherExpense', 'operatingBreakdown',
            'bookSalesIncome', 'grossProfit', 'netProfit', 'netProfitMargin',
            'trendDataset', 'transactions', 'invoiceSettings', 'incomeSources', 'unread', 'dateNotice'
        ));
    }

    /**
     * Employee Directory & Staff Management.
     */
    public function employees(Request $request): View
    {
        $search = $request->input('search');
        $department = $request->input('department');
        $employmentType = $request->input('employment_type');
        $status = $request->input('status');

        $query = IdeaEmployee::query()
            ->withCount('salaryPayments')
            ->withSum('salaryPayments', 'net_paid')
            ->when($department, function ($q, $dept) {
                $q->where(function ($sub) use ($dept) {
                    $sub->where('department', 'like', '%' . $dept . '%')
                        ->orWhere('designation', 'like', '%' . $dept . '%')
                        ->orWhere('skill_category', 'like', '%' . $dept . '%');
                });
            })
            ->when($employmentType, fn($q) => $q->where('employment_type', $employmentType))
            ->when($status, fn($q) => $q->where('status', $status))
            ->when($search, function ($q, $term) {
                $like = '%' . $term . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('name', 'like', $like)
                      ->orWhere('phone', 'like', $like)
                      ->orWhere('designation', 'like', $like)
                      ->orWhere('skill_category', 'like', $like);
                });
            })
            ->latest('id');

        $employees = $query->paginate(20)->withQueryString();
        $departments = IdeaEmployee::departments();
        $employmentTypes = IdeaEmployee::employmentTypes();
        $rateTypes = IdeaEmployee::rateTypes();
        $skillCategories = IdeaEmployee::skillCategories();

        $totalEmployees = IdeaEmployee::count();
        $activeEmployees = IdeaEmployee::where('status', 'active')->count();
        $monthlyPayroll = (float) IdeaEmployee::where('status', 'active')->where(function($q) {
            $q->where('employment_type', 'monthly')->orWhereNull('employment_type');
        })->sum('basic_salary');
        $pieceRateCount = IdeaEmployee::where('status', 'active')->where('employment_type', 'contract_piece')->count();
        $dailyWageCount = IdeaEmployee::where('status', 'active')->where('employment_type', 'daily')->count();

        return view('admin.accounting.employees.index', compact(
            'employees', 'departments', 'employmentTypes', 'rateTypes', 'skillCategories',
            'search', 'department', 'employmentType', 'status',
            'totalEmployees', 'activeEmployees', 'monthlyPayroll', 'pieceRateCount', 'dailyWageCount'
        ));
    }

    /**
     * Store a new employee.
     */
    public function storeEmployee(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'designation'       => 'required|string|max:255',
            'department'        => 'required|string|max:255',
            'employment_type'   => 'required|string|max:40',
            'skill_category'    => 'nullable|string|max:100',
            'phone'             => 'nullable|string|max:30',
            'email'             => 'nullable|email|max:255',
            'basic_salary'      => 'required|numeric|min:0',
            'salary_rate_type'  => 'required|string|max:40',
            'rate_unit_name'    => 'nullable|string|max:60',
            'payment_schedule'  => 'nullable|string|max:40',
            'joining_date'      => 'nullable|date',
            'status'            => 'required|in:active,inactive,on_leave',
            'address'           => 'nullable|string|max:500',
            'nid_passport'      => 'nullable|string|max:100',
            'emergency_contact' => 'nullable|string|max:100',
            'notes'             => 'nullable|string|max:1000',
        ]);

        IdeaEmployee::create($validated);

        return back()->with('success', 'নতুন কর্মচারী / কারিগরের তথ্য সফলভাবে যুক্ত করা হয়েছে।');
    }

    /**
     * Update employee details.
     */
    public function updateEmployee(Request $request, $id): RedirectResponse
    {
        $employee = IdeaEmployee::findOrFail($id);

        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'designation'       => 'required|string|max:255',
            'department'        => 'required|string|max:255',
            'employment_type'   => 'required|string|max:40',
            'skill_category'    => 'nullable|string|max:100',
            'phone'             => 'nullable|string|max:30',
            'email'             => 'nullable|email|max:255',
            'basic_salary'      => 'required|numeric|min:0',
            'salary_rate_type'  => 'required|string|max:40',
            'rate_unit_name'    => 'nullable|string|max:60',
            'payment_schedule'  => 'nullable|string|max:40',
            'joining_date'      => 'nullable|date',
            'status'            => 'required|in:active,inactive,on_leave',
            'address'           => 'nullable|string|max:500',
            'nid_passport'      => 'nullable|string|max:100',
            'emergency_contact' => 'nullable|string|max:100',
            'notes'             => 'nullable|string|max:1000',
        ]);

        $employee->update($validated);

        return back()->with('success', 'কর্মচারী / কারিগরের তথ্য সফলভাবে আপডেট করা হয়েছে।');
    }

    /**
     * Delete employee record.
     */
    public function destroyEmployee($id): RedirectResponse
    {
        $employee = IdeaEmployee::findOrFail($id);
        // the books must be able to say who was paid: someone with entries is set inactive instead
        if ($employee->salaryPayments()->exists() || $employee->workLogs()->exists()) {
            $employee->update(['status' => 'inactive']);

            return back()->with('error', "{$employee->name}-এর বেতন বা কাজের হিসাব আছে, তাই মোছা হয়নি; নিষ্ক্রিয় করা হয়েছে।");
        }
        $employee->delete();

        return back()->with('success', 'কর্মচারী সফলভাবে মুছে ফেলা হয়েছে।');
    }

    /**
     * Quick toggle employee status via AJAX.
     */
    public function quickStatusEmployee(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'id'     => 'required|exists:idea_employees,id',
            'status' => 'required|in:active,inactive,on_leave',
        ]);

        $employee = IdeaEmployee::findOrFail($validated['id']);
        $employee->status = $validated['status'];
        $employee->save();

        return response()->json([
            'success' => true,
            'message' => 'Staff status updated to ' . ucfirst($employee->status),
            'status'  => $employee->status,
            'status_badge' => match($employee->status) {
                'active'   => '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5">Active</span>',
                'on_leave' => '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-0.5">On Leave</span>',
                default    => '<span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5">Inactive</span>',
            }
        ]);
    }

    /**
     * Get quick details of employee for modal preview.
     */
    public function quickDetailsEmployee($id): \Illuminate\Http\JsonResponse
    {
        $employee = IdeaEmployee::with(['workLogs' => fn($q) => $q->latest('log_date')->limit(5)])->findOrFail($id);
        $totalEarned = (float) $employee->totalWorkEarned();
        $totalPaid = (float) $employee->totalWorkPaid();
        $balanceDue = $totalEarned - $totalPaid;

        return response()->json([
            'success' => true,
            'employee' => $employee,
            'total_earned' => $totalEarned,
            'total_paid' => $totalPaid,
            'balance_due' => $balanceDue,
            'formatted_rate' => $employee->formatted_rate,
            'category_cfg' => $employee->getRoleConfig(),
        ]);
    }

    /**
     * Universal Dynamic Staff & Artisan Work Log & Cash Ledger (যেকোনো স্টাফের কাজের খতিয়ান ও টাকা তোলার হিসাব).
     */
    public function employeeLedger($id, Request $request): View
    {
        $employee = IdeaEmployee::with(['workLogs' => fn($q) => $q->latest('log_date')->latest('id')])->findOrFail($id);
        
        $perPage = $request->string('per_page')->value() ?: 25;
        $dateFrom = self::day($request->input('date_from'));
        $dateTo = self::day($request->input('date_to'));
        $bookFilter = $request->string('book_title')->trim()->value() ?: $request->string('search')->trim()->value();
        $entryTypeFilter = $request->string('entry_type')->value();

        $query = $employee->workLogs()->latest('log_date')->latest('id');
        if ($dateFrom) {
            $query->whereDate('log_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('log_date', '<=', $dateTo);
        }
        if ($bookFilter) {
            $query->where(function ($q) use ($bookFilter) {
                $q->where('book_title', 'like', '%' . $bookFilter . '%')
                  ->orWhere('notes', 'like', '%' . $bookFilter . '%')
                  ->orWhere('voucher_no', 'like', '%' . $bookFilter . '%');
            });
        }
        if ($entryTypeFilter && in_array($entryTypeFilter, ['work', 'payment'])) {
            $query->where('entry_type', $entryTypeFilter);
        }

        $workLogs = ($perPage === 'all' || $request->has('print'))
            ? $query->paginate(500)
            : $query->paginate(max(5, min(200, (int) $perPage)))->withQueryString();

        $totalEarned = (float) $employee->totalWorkEarned();
        $salaryRows = $employee->salaryPayments()->reorder()->latest('payment_date')->latest('id')->get();
        $salaryPaid = (float) $salaryRows->sum('net_paid');
        $totalPaid = (float) $employee->totalWorkPaid();
        $balanceDue = $totalEarned - $totalPaid;
        $totalWorkQuantity = (float) $employee->workLogs()->where('entry_type', 'work')->sum('quantity');

        // Chronological running balances
        $chronologicalLogs = $employee->workLogs()->orderBy('log_date', 'asc')->orderBy('id', 'asc')->get();
        $runningBalanceMap = [];
        $runningBal = 0;
        foreach ($chronologicalLogs as $clog) {
            if ($clog->entry_type === 'work') {
                $runningBal += (float) $clog->earned_amount;
            } else {
                $runningBal -= (float) $clog->paid_amount;
            }
            $runningBalanceMap[$clog->id] = $runningBal;
        }

        // Attach running balance to paginated logs
        foreach ($workLogs as $log) {
            $log->running_balance = $runningBalanceMap[$log->id] ?? 0;
        }

        // All Work Logs for Summaries
        $allWorkLogs = $employee->workLogs()->where('entry_type', 'work')->get();
        $bookSummaries = collect();
        $taskSummaries = collect();

        $roleCat = $employee->getRoleCategory();

        if ($roleCat === 'artisan') {
            // Multi-day Book Production Aggregation for Press / Binders
            $bookSummaries = $allWorkLogs
                ->filter(fn($l) => !empty($l->book_title))
                ->groupBy('book_title')
                ->map(function ($logs, $bookTitle) {
                    $maxPrinted = (float) $logs->max('printed_quantity');
                    $maxReceived = (float) ($logs->max('received_quantity') ?: $maxPrinted);
                    $totalDelivered = (float) $logs->sum('delivered_quantity');
                    if ($totalDelivered == 0) {
                        $totalDelivered = (float) $logs->sum('quantity');
                    }
                    $totalWastage = (float) $logs->sum('wastage_quantity');
                    $totalEarned = (float) $logs->sum('earned_amount');
                    $firstPrintDate = $logs->whereNotNull('print_date')->sortBy('print_date')->first()?->print_date;
                    $lastLogDate = $logs->sortByDesc('log_date')->first()?->log_date;
                    $daysCount = $logs->pluck('log_date')->map(fn($d) => $d ? $d->format('Y-m-d') : '')->unique()->filter()->count();
                    $incomplete = max(0, $maxReceived - ($totalDelivered + $totalWastage));
                    $progress = $maxReceived > 0 ? min(100, round(($totalDelivered / $maxReceived) * 100, 1)) : 100;
                    $lastUnitRate = (float) ($logs->sortByDesc('id')->first()?->unit_rate ?: 0);

                    return [
                        'book_title'      => $bookTitle,
                        'print_date'      => $firstPrintDate ? $firstPrintDate->format('Y-m-d') : null,
                        'last_log_date'   => $lastLogDate ? $lastLogDate->format('d M, Y') : null,
                        'days_count'      => $daysCount,
                        'entries_count'   => $logs->count(),
                        'printed_qty'     => $maxPrinted,
                        'received_qty'    => $maxReceived,
                        'total_delivered' => $totalDelivered,
                        'total_wastage'   => $totalWastage,
                        'incomplete_qty'  => $incomplete,
                        'total_earned'    => $totalEarned,
                        'progress'        => $progress,
                        'unit_rate'       => $lastUnitRate,
                        'status'          => $incomplete <= 0 ? 'completed' : 'in_progress',
                    ];
                })->values();
        } else {
            // Task-wise Aggregation for Computer Operator, Proofreader, Peon, Marketing, Designer, etc.
            $taskSummaries = $allWorkLogs
                ->groupBy(function ($l) {
                    return !empty($l->book_title) ? $l->book_title : 'সাধারণ কাজ ও দায়িত্ব (General Tasks)';
                })
                ->map(function ($logs, $taskTitle) {
                    $totalQty = (float) $logs->sum('quantity');
                    $totalEarned = (float) $logs->sum('earned_amount');
                    $lastLogDate = $logs->sortByDesc('log_date')->first()?->log_date;
                    $unitName = $logs->sortByDesc('id')->first()?->unit_name ?: 'Unit';
                    $lastRate = (float) ($logs->sortByDesc('id')->first()?->unit_rate ?: 0);

                    return [
                        'task_title'    => $taskTitle,
                        'total_qty'     => $totalQty,
                        'unit_name'     => $unitName,
                        'total_earned'  => $totalEarned,
                        'entries_count' => $logs->count(),
                        'last_log_date' => $lastLogDate ? $lastLogDate->format('d M, Y') : null,
                        'unit_rate'     => $lastRate,
                    ];
                })->values();
        }

        // All active employees for quick-switcher
        $allEmployees = IdeaEmployee::orderBy('name')->get(['id', 'name', 'designation', 'department', 'salary_rate_type']);

        $invoiceSettings = self::getInvoiceSettings();
        $roleConfig = $employee->getRoleConfig();

        return view('admin.accounting.employees.ledger', compact(
            'employee', 'workLogs', 'totalEarned', 'totalPaid', 'balanceDue', 'totalWorkQuantity',
            'bookSummaries', 'taskSummaries', 'allEmployees', 'invoiceSettings', 'roleConfig', 'salaryRows', 'salaryPaid'
        ));
    }

    /**
     * Store Work Entry or Cash Withdrawal for any staff member.
     */
    public function storeWorkLog($id, Request $request): RedirectResponse
    {
        $employee = IdeaEmployee::findOrFail($id);

        $validated = $request->validate([
            'entry_type'          => 'required|in:work,payment',
            'log_date'            => 'required|date',
            'print_date'          => 'nullable|date',
            'book_title'          => 'nullable|string|max:255',
            'printed_quantity'    => 'nullable|numeric|min:0',
            'received_quantity'   => 'nullable|numeric|min:0',
            'delivered_quantity'  => 'nullable|numeric|min:0',
            'incomplete_quantity' => 'nullable|numeric|min:0',
            'wastage_quantity'    => 'nullable|numeric|min:0',
            'quantity'            => 'nullable|numeric|min:0',
            'unit_rate'           => 'nullable|numeric|min:0',
            'unit_name'           => 'nullable|string|max:50',
            'earned_amount'       => 'nullable|numeric|min:0|max:99999999',
            'paid_amount'         => 'nullable|numeric|min:0|max:99999999',
            'payment_method'      => 'nullable|string|max:50',
            'expense_category'    => 'nullable|string|max:255',
            'notes'               => 'nullable|string|max:1000',
        ]);

        $entryType = $validated['entry_type'];
        $bookTitle = trim($validated['book_title'] ?? '');
        $printedQty = (float) ($validated['printed_quantity'] ?? 0);
        $receivedQty = (float) ($validated['received_quantity'] ?? 0);
        $deliveredQty = (float) ($validated['delivered_quantity'] ?? 0);
        $wastageQty = (float) ($validated['wastage_quantity'] ?? 0);

        // 5. Total Binding (Auto) = 2. Received for Binding + 3. Delivered to Godown
        $totalBinding = (float) ($validated['quantity'] ?? ($receivedQty + $deliveredQty));
        if ($totalBinding <= 0 && ($receivedQty > 0 || $deliveredQty > 0)) {
            $totalBinding = $receivedQty + $deliveredQty;
        }

        // 4. Incomplete (Auto) = 1. Total Printed - (2. Received for Binding + 3. Delivered to Godown + Wastage)
        $incompleteQty = isset($validated['incomplete_quantity']) && $validated['incomplete_quantity'] !== null && $validated['incomplete_quantity'] !== ''
            ? (float) $validated['incomplete_quantity']
            : ($printedQty > 0 ? max(0, $printedQty - ($totalBinding + $wastageQty)) : 0);

        // Billable quantity is 5. Total Binding
        $qty = $totalBinding > 0 ? $totalBinding : ($deliveredQty > 0 ? $deliveredQty : 0);
        $rate = (float) ($validated['unit_rate'] ?? 0);
        $earned = (float) ($validated['earned_amount'] ?? 0);
        $paid = (float) ($validated['paid_amount'] ?? 0);

        if ($entryType === 'work') {
            if ($earned <= 0 && $qty > 0 && $rate > 0) {
                $earned = $qty * $rate;
            }
            $paid = 0;
        } else {
            $earned = 0;
            if ($paid <= 0) {
                return back()->withInput()->with('error', 'কত টাকা দিলেন তা লিখুন।');
            }
            // more than he has earned is an advance: it has to be said, not slip through
            $balance = $employee->currentWorkBalance();
            if ($paid > $balance + 0.004 && ! $request->boolean('allow_advance')) {
                return back()->withInput()->with('error', "{$employee->name}-এর পাওনা ৳" . number_format(max(0, $balance), 2) . ', দিচ্ছেন ৳' . number_format($paid, 2) . '। বাড়তি টাকা অগ্রিম হলে “অগ্রিম দিচ্ছি” ঘরে টিক দিন।');
            }
        }

        $voucherNo = 'LOG-' . date('Ymd', strtotime($validated['log_date'])) . '-' . random_int(100000, 999999);
        $accountingEntryId = null;

        // If it's a cash withdrawal or payment, automatically record in IdeaAccountingEntry
        if ($entryType === 'payment' && $paid > 0) {
            $paymentMethod = $validated['payment_method'] ?? 'cash';
            $accEntry = IdeaAccountingEntry::create([
                'entry_no'       => IdeaAccountingEntry::generateEntryNo('EXP'),
                'type'           => 'expense',
                'category'       => 'চুক্তিভিত্তিক ও বাইন্ডিং মজুরি (Piece-rate Wages)',
                'title'          => "Artisan Payout / Wage Draw: {$employee->name} ({$employee->designation})",
                'amount'         => $paid,
                'entry_date'     => $validated['log_date'],
                'voucher_no'     => $voucherNo,
                'payment_method' => $paymentMethod,
                'party_name'     => $employee->name,
                'notes'          => "Artisan Cash Withdrawal: ৳{$paid}. " . ($validated['notes'] ?? ''),
                'created_by'     => auth()->id(),
            ]);
            $accountingEntryId = $accEntry->id;
        }

        IdeaEmployeeWorkLog::create([
            'employee_id'         => $employee->id,
            'entry_type'          => $entryType,
            'log_date'            => $validated['log_date'],
            'print_date'          => $validated['print_date'] ?? null,
            'book_title'          => $validated['book_title'] ?? null,
            'printed_quantity'    => $printedQty,
            'received_quantity'   => $receivedQty,
            'delivered_quantity'  => $deliveredQty,
            'incomplete_quantity' => $incompleteQty,
            'wastage_quantity'    => $wastageQty,
            'quantity'            => $qty,
            'unit_rate'           => $rate,
            'unit_name'           => $validated['unit_name'] ?? ($employee->rate_unit_name ?: 'Book'),
            'earned_amount'       => $earned,
            'paid_amount'         => $paid,
            'payment_method'      => $validated['payment_method'] ?? 'cash',
            'voucher_no'          => $voucherNo,
            'accounting_entry_id' => $accountingEntryId,
            'notes'               => $validated['notes'] ?? null,
            'created_by'          => auth()->id(),
        ]);

        $msg = $entryType === 'work' 
            ? "কাজের হিসাব লেখা হয়েছে। জমা {$deliveredQty}, বাকি {$incompleteQty}, মজুরি ৳" . number_format($earned, 2) . '।'
            : '৳' . number_format($paid, 2) . ' দেওয়ার হিসাব লেখা হয়েছে, খরচের খাতাতেও উঠেছে।';

        return back()->with('success', $msg);
    }

    /**
     * Delete a work log entry.
     */
    public function destroyWorkLog($workLogId): RedirectResponse
    {
        $log = IdeaEmployeeWorkLog::findOrFail($workLogId);
        if ($log->accounting_entry_id) {
            IdeaAccountingEntry::where('id', $log->accounting_entry_id)->delete();
        }
        $log->delete();

        return back()->with('success', 'এন্ট্রি সফলভাবে মুছে ফেলা হয়েছে।');
    }

    /**
     * Salary Payments & Disbursement Ledger.
     */
    /** Printable wage slip for one salary payment (linked from the salary list). */
    public function salarySlip(int|string $salary): View
    {
        $salary = IdeaSalaryPayment::with('employee')->findOrFail($salary);
        $invoiceSettings = self::getInvoiceSettings();

        return view('admin.accounting.salary.slip', compact('salary', 'invoiceSettings'));
    }

    public function salaryDisbursements(Request $request): View
    {
        $search = $request->string('search')->trim()->value();
        $month = self::month($request->input('month')) ?? date('Y-m');
        $employeeId = (int) $request->string('employee_id')->value() ?: null;

        $query = IdeaSalaryPayment::with('employee', 'accountingEntry', 'creator')
            // a search looks in the chosen month as well
            ->where('salary_month', $month)
            ->when($employeeId, fn($q) => $q->where('employee_id', $employeeId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(fn ($w) => $w->where('slip_no', 'like', $like)->orWhere('work_details', 'like', $like)
                    ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $like)
                        ->orWhere('designation', 'like', $like)->orWhere('skill_category', 'like', $like)));
            })
            ->latest('payment_date')
            ->latest('id');

        $payments = $query->paginate(20)->withQueryString();
        $employees = IdeaEmployee::where('status', 'active')->orderBy('name')->get();

        $totalPaidInMonth = (float) IdeaSalaryPayment::where('salary_month', $month)->sum('net_paid');
        $totalPaidAllTime = (float) IdeaSalaryPayment::sum('net_paid');
        // who already got something for this month: the form warns before a second payment
        $paidByEmployee = IdeaSalaryPayment::where('salary_month', $month)->selectRaw('employee_id, SUM(net_paid) as total')->groupBy('employee_id')->pluck('total', 'employee_id');

        return view('admin.accounting.salary.index', compact(
            'payments', 'employees', 'search', 'month', 'employeeId',
            'totalPaidInMonth', 'totalPaidAllTime', 'paidByEmployee'
        ));
    }

    /** 'Y-m' or null when it is not a month. */
    private static function month(mixed $value): ?string
    {
        $v = is_string($value) ? \App\Support\BanglaText::fold($value) : '';

        return preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $v) ? $v : null;
    }

    private function salaryRules(Request $request): array
    {
        $request->merge(['salary_month' => self::month($request->input('salary_month'))]);

        return $request->validate([
            'employee_id'      => 'required|integer|exists:idea_employees,id',
            'salary_month'     => 'required|string',
            'payment_date'     => 'required|date',
            'work_details'     => 'nullable|string|max:1000',
            'job_quantity'     => 'nullable|numeric|min:0|max:9999999',
            'rate_per_unit'    => 'nullable|numeric|min:0|max:9999999',
            'rate_unit_name'   => 'nullable|string|max:60',
            'basic_amount'     => 'required|numeric|min:0|max:99999999',
            'bonus_amount'     => 'nullable|numeric|min:0|max:99999999',
            'overtime_amount'  => 'nullable|numeric|min:0|max:99999999',
            'deduction_amount' => 'nullable|numeric|min:0|max:99999999',
            'payment_method'   => 'required|string|max:50',
            'trx_reference'    => 'nullable|string|max:100',
            'notes'            => 'nullable|string|max:1000',
        ], [
            'employee_id.required'  => 'কর্মী বাছুন।',
            'salary_month.required' => 'কোন মাসের বেতন তা বাছুন।',
            'basic_amount.required' => 'মূল বেতন লিখুন।',
            'basic_amount.max'      => 'টাকার অঙ্কটি অনেক বড়।',
        ]);
    }

    /** What the salary row and its expense entry hold, from the form. */
    private function salaryFigures(array $v, IdeaEmployee $employee): array
    {
        $basic = (float) $v['basic_amount'];
        $bonus = (float) ($v['bonus_amount'] ?? 0);
        $overtime = (float) ($v['overtime_amount'] ?? 0);
        $deduction = (float) ($v['deduction_amount'] ?? 0);
        $net = round($basic + $bonus + $overtime - $deduction, 2);
        if ($net <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['deduction_amount' => 'কর্তনের পর হাতে দেওয়ার মতো টাকা থাকে না। কর্তন কমান বা বেতনের অঙ্ক দেখুন।']);
        }
        $month = Carbon::createFromFormat('!Y-m', $v['salary_month'])->format('F Y');
        $category = match ($employee->employment_type) {
            'contract_piece'   => 'চুক্তিভিত্তিক ও বাইন্ডিং মজুরি (Piece-rate Wages)',
            'daily', 'weekly'  => 'দৈনিক/সাপ্তাহিক মজুরি (Wages & Labour)',
            'contract_project' => 'চুক্তিভিত্তিক প্রজেক্ট ফি (Contract Project Fee)',
            default            => 'কর্মচারী মূল বেতন (Staff Basic Salary)',
        };
        $parts = "মূল মজুরি/বেতন: ৳{$basic}";
        if (! empty($v['job_quantity']) && ! empty($v['rate_per_unit'])) {
            $parts .= " ({$v['job_quantity']} " . ($v['rate_unit_name'] ?? '') . " @ ৳{$v['rate_per_unit']})";
        }
        $parts .= ", বোনাস: ৳{$bonus}, ওভারটাইম: ৳{$overtime}, কর্তন: ৳{$deduction}. " . ($v['notes'] ?? '');

        return ['month' => $month, 'net' => $net, 'row' => [
            'salary_month'     => $v['salary_month'],
            'employment_type'  => $employee->employment_type,
            'payment_date'     => $v['payment_date'],
            'work_details'     => $v['work_details'] ?? null,
            'job_quantity'     => $v['job_quantity'] ?? null,
            'rate_per_unit'    => $v['rate_per_unit'] ?? null,
            'rate_unit_name'   => $v['rate_unit_name'] ?? null,
            'basic_amount'     => $basic,
            'bonus_amount'     => $bonus,
            'overtime_amount'  => $overtime,
            'deduction_amount' => $deduction,
            'net_paid'         => $net,
            'payment_method'   => $v['payment_method'],
            'trx_reference'    => $v['trx_reference'] ?? null,
            'notes'            => $v['notes'] ?? null,
        ], 'entry' => [
            'type'           => 'expense',
            'category'       => $category,
            'title'          => mb_substr("বেতন/মজুরি প্রদান: {$employee->name} ({$employee->designation}) — {$month}" . (! empty($v['work_details']) ? " [{$v['work_details']}]" : ''), 0, 255),
            'amount'         => $net,
            'entry_date'     => $v['payment_date'],
            'payment_method' => $v['payment_method'],
            'party_name'     => $employee->name,
            'notes'          => trim($parts),
        ]];
    }

    /**
     * Store Salary Payment & Automatically Create Accounting Expense Entry.
     */
    public function storeSalaryPayment(Request $request): RedirectResponse
    {
        $validated = $this->salaryRules($request);

        return DB::transaction(function () use ($validated, $request) {
            $employee = IdeaEmployee::whereKey($validated['employee_id'])->lockForUpdate()->firstOrFail();
            $figures = $this->salaryFigures($validated, $employee);
            $before = IdeaSalaryPayment::where('employee_id', $employee->id)->where('salary_month', $validated['salary_month']);
            // piece and daily workers are paid many times a month; the others once, unless it is confirmed
            $once = in_array($employee->employment_type ?: 'monthly', ['monthly', 'part_time', 'contract_project'], true);
            if ($once && ! $request->boolean('confirm_again') && ($had = (float) $before->sum('net_paid')) > 0) {
                return back()->withInput()->with('salary_again', true)
                    ->with('error', "{$employee->name}-কে {$figures['month']} মাসের বেতন আগেই ৳" . number_format($had, 2) . ' দেওয়া হয়েছে। আবার দিতে চাইলে ফর্মের “একই মাসে আবার দিচ্ছি” ঘরে টিক দিন।');
            }
            // the same person may be on the sellers' list too: one month is not paid twice by mistake
            if (! $request->boolean('confirm_again') && ($had = \App\Support\SellerPayments::payAsSeller($employee, $validated['salary_month'])) > 0) {
                return back()->withInput()->with('salary_again', true)
                    ->with('error', "{$employee->name}-কে সেলার হিসেবে {$figures['month']} মাসে আগেই ৳" . number_format($had, 2) . ' দেওয়া হয়েছে। দুবার হচ্ছে না নিশ্চিত হলে “একই মাসে আবার দিচ্ছি” ঘরে টিক দিন।');
            }
            do {
                $slipNo = 'PAY-' . str_replace('-', '', $validated['salary_month']) . '-' . random_int(100000, 999999);
            } while (IdeaSalaryPayment::where('slip_no', $slipNo)->exists());

            $entry = IdeaAccountingEntry::create($figures['entry'] + [
                'entry_no'   => IdeaAccountingEntry::generateEntryNo('EXP'),
                'voucher_no' => $slipNo,
                'created_by' => IdeaInvoicePayment::actorId(),
            ]);
            IdeaSalaryPayment::create($figures['row'] + [
                'employee_id'         => $employee->id,
                'slip_no'             => $slipNo,
                'accounting_entry_id' => $entry->id,
                'created_by'          => IdeaInvoicePayment::actorId(),
            ]);

            return back()->with('success', "{$employee->name}-এর {$figures['month']} মাসের ৳" . number_format($figures['net'], 2) . ' দেওয়ার হিসাব লেখা হয়েছে।');
        });
    }

    /** Correct a salary payment; its expense entry changes with it. */
    public function updateSalaryPayment(Request $request, int|string $salary): RedirectResponse
    {
        $salary = IdeaSalaryPayment::with('employee')->findOrFail($salary);
        $request->merge(['employee_id' => $salary->employee_id]);
        $validated = $this->salaryRules($request);
        $figures = $this->salaryFigures($validated, $salary->employee);
        DB::transaction(function () use ($salary, $figures) {
            $salary->update($figures['row']);
            if ($salary->accounting_entry_id) {
                IdeaAccountingEntry::whereKey($salary->accounting_entry_id)->first()?->update($figures['entry']);
            }
        });

        return back()->with('success', "স্লিপ {$salary->slip_no} সংশোধন হয়েছে, খরচের খাতাও বদলেছে।");
    }

    /** Delete a salary payment with its expense entry. */
    public function destroySalaryPayment(int|string $salary): RedirectResponse
    {
        $salary = IdeaSalaryPayment::findOrFail($salary);
        DB::transaction(function () use ($salary) {
            if ($salary->accounting_entry_id) {
                IdeaAccountingEntry::whereKey($salary->accounting_entry_id)->delete();
            }
            $salary->delete();
        });

        return back()->with('success', "স্লিপ {$salary->slip_no} মুছে ফেলা হয়েছে, খরচের খাতা থেকেও বাদ গেছে।");
    }

    /**
     * Check if an invoice item qualifies as a Book in Bookshop inventory (/admin/books).
     * Non-book items (printing, stationery / educational materials, general products, services, etc.)
     * must never be registered as books.
     */
    public static function isBookItem(?string $itemType, string $salesCategory = 'books'): bool
    {
        return IdeaInvoiceItemService::isBookItem($itemType, $salesCategory);
    }
}
