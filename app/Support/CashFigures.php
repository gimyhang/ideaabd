<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Bill;
use App\Models\IdeaAccountingEntry;
use App\Models\IdeaInvoice;
use App\Models\Order;
use App\Models\PosSale;
use App\Models\PublisherPayment;
use App\Models\SellerCollection;
use App\Models\SellerEntry;
use App\Models\SellerPayout;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Money that really came in and went out, day by day, from every book the shop keeps. The accounting page and the
 * profit report both read it, so they always show the same figures.
 *
 *  in:  income entries (invoice payments are among them), online orders without an invoice, counter sales, and the money of
 *       seller bills once the office has it. What a seller still holds is not the shop's cash yet: see withSellers().
 *  out: expense entries, money paid to suppliers, sellers' salary, commission and advances, and what sellers spent from the
 *       sales cash. An expense from a seller's own pocket is paid back with their salary, so it is counted there.
 *
 * Paying a seller bill from the accounting page used to leave an income entry as well; those old entries are left out.
 */
final class CashFigures
{
    public const SELLER_BILL = 'সেলার বিক্রয় বিল';

    public const LABELS = [
        'entries' => 'হিসাবের খাতা', 'orders' => 'অনলাইন অর্ডার', 'pos' => 'কাউন্টার বিক্রি', 'bills' => 'সেলার বিল', 'suppliers' => 'সরবরাহকারীকে পরিশোধ',
        'sellers' => 'সেলারদের বেতন, কমিশন ও অগ্রিম', 'seller_costs' => 'বিক্রির টাকা থেকে সেলারদের খরচ',
    ];

    /** Sources that could not be read in this request, for a notice on the page. @var array<string,string> */
    public static array $failed = [];

    /**
     * @return array{in: array<string, array<string, float>>, out: array<string, array<string, float>>} source => day => taka
     */
    public static function daily(?string $from = null, ?string $to = null): array
    {
        self::$failed = [];
        $in = $out = [];

        if (SchemaCache::has('idea_accounting_entries')) {
            $entries = fn (string $type) => self::group('entries', fn () => self::ownEntries(IdeaAccountingEntry::where('type', $type)),
                'entry_date', 'amount', $from, $to);
            $in['entries'] = $entries('income');
            $out['entries'] = $entries('expense');
        }
        if (SchemaCache::has('orders')) {
            $in['orders'] = self::orders($from, $to);
        }
        if (SchemaCache::has('pos_sales')) {
            $in['pos'] = self::group('pos', fn () => PosSale::where('status', '!=', 'voided'), 'created_at', 'paid_cash + paid_online', $from, $to);
        }
        if (SchemaCache::has('bills')) {
            $in['bills'] = self::bills($from, $to);
        }
        if (SellerLedger::ready()) {
            $out['sellers'] = self::add(
                self::group('sellers', fn () => SellerPayout::live(), 'paid_on', 'amount', $from, $to),
                self::group('sellers', fn () => SellerEntry::approved()->where('kind', 'advance'), 'entry_date', 'amount', $from, $to));
            $out['seller_costs'] = self::group('seller_costs', fn () => SellerEntry::approved()->where('kind', 'expense')->where('source', 'sales'), 'entry_date', 'amount', $from, $to);
        }
        if (SchemaCache::has('publisher_payments')) {
            $out['suppliers'] = self::group('suppliers', fn () => PublisherPayment::query(), 'payment_date', 'amount', $from, $to);
        }

        return ['in' => $in, 'out' => $out];
    }

    /** Entries of the books, without the second copy of a seller bill's payment. */
    public static function ownEntries($query)
    {
        return $query->where(fn ($q) => $q->whereNull('category')->orWhere('category', '!=', self::SELLER_BILL)->orWhere('type', '!=', 'income'));
    }

    /** People whose collections wait for the office. What an administrator or a worker of the office takes in is there already. */
    public static function sellerIds()
    {
        return User::withTrashed()->where(fn ($q) => $q->where('role', User::ROLE_SELLER)
            ->orWhere(fn ($w) => $w->where('reg_type', 'seller')->whereNotIn('role', [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN, User::ROLE_SUB_ADMIN])))->select('id');
    }

    /** Lines of money on seller bills that are no other book's sale. $office: only what the office has. */
    public static function billLines(bool $office = true)
    {
        return SellerCollection::payments()->whereIn('bill_id', Bill::withTrashed()->once()->select('id'))
            ->when($office, fn ($q) => $q->where(fn ($w) => $w->whereNotNull('confirmed_at')->orWhereNotIn('seller_id', self::sellerIds())))
            ->when(! $office, fn ($q) => $q->whereNull('confirmed_at')->whereIn('seller_id', self::sellerIds()));
    }

    /** Received from customers by sellers, and not yet confirmed by the office. */
    public static function withSellers(?string $from = null, ?string $to = null): float
    {
        return SellerMoney::ready() ? round(array_sum(self::group('bills', fn () => self::billLines(false), 'paid_on', 'amount', $from, $to)), 2) : 0.0;
    }

    /**
     * Every seller's own figures beside the shop's: added up they are the seller part of the main account. Bills that are
     * another book's sale are left out on both sides.
     *
     * @return array<int, array{sales: float, received: float, office: float, waiting: float, paid: float, costs: float}> by seller id
     */
    public static function bySeller(?string $from = null, ?string $to = null, ?int $only = null): array
    {
        $out = [];
        if (! SellerLedger::ready()) {
            return $out;
        }
        $put = function (string $key, $query, string $who, string $day, string $sum) use (&$out, $from, $to, $only) {
            $rows = $query->toBase()->when($only, fn ($q) => $q->where($who, $only))->when($from, fn ($q) => $q->whereDate($day, '>=', $from))->when($to, fn ($q) => $q->whereDate($day, '<=', $to))
                ->selectRaw("{$who} as who, COALESCE(SUM({$sum}), 0) as total")->groupBy($who)->pluck('total', 'who');
            foreach ($rows as $id => $total) {
                $out[(int) $id] ??= ['sales' => 0.0, 'received' => 0.0, 'office' => 0.0, 'waiting' => 0.0, 'paid' => 0.0, 'costs' => 0.0];
                $out[(int) $id][$key] = round($out[(int) $id][$key] + (float) $total, 2);
            }
        };
        $bare = fn () => Bill::once()->whereNotIn('id', SellerCollection::payments()->whereNotNull('bill_id')->select('bill_id'));
        $put('sales', Bill::once(), 'seller_id', 'bill_date', 'total');
        $put('office', self::billLines(), 'seller_id', 'paid_on', 'amount');
        $put('office', $bare(), 'seller_id', 'bill_date', 'paid_amount');
        $put('waiting', self::billLines(false), 'seller_id', 'paid_on', 'amount');
        $put('paid', SellerPayout::live(), 'user_id', 'paid_on', 'amount');
        $put('paid', SellerEntry::approved()->where('kind', 'advance'), 'user_id', 'entry_date', 'amount');
        $put('costs', SellerEntry::approved()->where('kind', 'expense')->where('source', 'sales'), 'user_id', 'entry_date', 'amount');
        foreach ($out as &$row) {
            $row['received'] = round($row['office'] + $row['waiting'], 2);
        }

        return $out;
    }

    /** By the day the money came; a bill without such lines by its own date. */
    private static function bills(?string $from, ?string $to): array
    {
        if (! SellerMoney::ready()) {
            return self::group('bills', fn () => Bill::once(), 'bill_date', 'paid_amount', $from, $to);
        }

        return self::add(
            self::group('bills', fn () => Bill::once()->whereNotIn('id', SellerCollection::payments()->whereNotNull('bill_id')->select('bill_id')), 'bill_date', 'paid_amount', $from, $to),
            self::group('bills', fn () => self::billLines(), 'paid_on', 'amount', $from, $to));
    }

    /** @return array<string, float> */
    private static function add(array $a, array $b): array
    {
        foreach ($b as $day => $sum) {
            $a[$day] = ($a[$day] ?? 0) + $sum;
        }

        return $a;
    }

    /** @return array{in: float, out: float, in_by: array<string, float>, out_by: array<string, float>} */
    public static function totals(array $daily, ?string $from = null, ?string $to = null): array
    {
        $sum = fn (array $days) => round(array_sum(array_filter($days, fn ($d) => (! $from || $d >= $from) && (! $to || $d <= $to), ARRAY_FILTER_USE_KEY)), 2);
        $inBy = array_map($sum, $daily['in']);
        $outBy = array_map($sum, $daily['out']);

        return ['in' => round(array_sum($inBy), 2), 'out' => round(array_sum($outBy), 2), 'in_by' => $inBy, 'out_by' => $outBy];
    }

    /**
     * What the shop's own invoices and challans sold, day by day. A bill made from an online order is that order's sale,
     * and a due carried over from an older bill was sold there: neither is counted again.
     *
     * @return array<string, array{total: float, count: int}>
     */
    public static function invoiceSales(?string $from = null, ?string $to = null): array
    {
        if (! SchemaCache::has('idea_invoices')) {
            return [];
        }
        $days = [];
        $rows = IdeaInvoice::whereIn('type', ['invoice', 'challan'])
            ->when($from, fn ($q) => $q->whereDate('invoice_date', '>=', $from))->when($to, fn ($q) => $q->whereDate('invoice_date', '<=', $to))
            ->where(fn ($q) => $q->whereNull('reference_no')->orWhereNotIn('reference_no', Order::whereNotNull('order_number')->select('order_number')))
            ->toBase()->get(['id', 'invoice_date', 'grand_total', 'previous_due']);
        foreach ($rows as $row) {
            $own = (float) $row->grand_total;
            if ((float) $row->previous_due > 0) {
                $own -= CustomerDues::carriedById((int) $row->id);
            }
            $day = substr((string) $row->invoice_date, 0, 10);
            $days[$day] = ['total' => round(($days[$day]['total'] ?? 0) + max(0, $own), 2), 'count' => ($days[$day]['count'] ?? 0) + 1];
        }

        return $days;
    }

    /** Order numbers that already have a bill: their money is counted from the bill. */
    public static function billedOrders()
    {
        return IdeaInvoice::whereIn('type', ['invoice', 'challan'])->whereNotNull('reference_no')->where('reference_no', '!=', '')->select('reference_no');
    }

    /** By the day the money came where that was written down, by the day of the order otherwise. */
    private static function orders(?string $from, ?string $to): array
    {
        $base = fn () => Order::counted()->whereNotIn('order_number', self::billedOrders());
        if (! SchemaCache::has('order_payments')) {
            return self::group('orders', $base, 'created_at', Order::paidSql(), $from, $to);
        }
        $plain = self::group('orders', fn () => $base()->whereNotIn('id', DB::table('order_payments')->select('order_id')), 'created_at', Order::paidSql(), $from, $to);
        $dated = self::group('orders', fn () => DB::table('order_payments')->whereIn('order_id', $base()->select('id')), 'paid_on', 'amount', $from, $to);
        return self::add($plain, $dated);
    }

    /** @return array<string, float> */
    private static function group(string $source, callable $query, string $date, string $amount, ?string $from, ?string $to): array
    {
        try {
            $q = $query();
            $q = method_exists($q, 'toBase') ? $q->toBase() : $q;

            return $q->when($from, fn ($x) => $x->whereDate($date, '>=', $from))
                ->when($to, fn ($x) => $x->whereDate($date, '<=', $to))
                ->selectRaw("SUBSTR({$date}, 1, 10) as day, COALESCE(SUM({$amount}), 0) as total")
                ->groupByRaw("SUBSTR({$date}, 1, 10)")
                ->pluck('total', 'day')->mapWithKeys(fn ($v, $k) => [(string) $k => (float) $v])->all();
        } catch (\Throwable $e) {
            report($e);
            self::$failed[$source] = self::LABELS[$source] ?? $source;

            return [];
        }
    }
}
