<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Bill;
use App\Models\IdeaAccountingEntry;
use App\Models\IdeaInvoice;
use App\Models\Order;
use App\Models\PosSale;
use App\Models\PublisherPayment;
use Illuminate\Support\Facades\DB;

/**
 * Money that really came in and went out, day by day, from every book the shop keeps. The accounting page and the
 * profit report both read it, so they always show the same figures.
 *
 *  in:  income entries (invoice payments are among them), online orders without an invoice, counter sales, seller bills
 *  out: expense entries, money paid to suppliers
 *
 * A seller bill paid from the accounting page also leaves an income entry; that one is left out here.
 */
final class CashFigures
{
    public const SELLER_BILL = 'সেলার বিক্রয় বিল';

    public const LABELS = [
        'entries' => 'হিসাবের খাতা', 'orders' => 'অনলাইন অর্ডার', 'pos' => 'কাউন্টার বিক্রি', 'bills' => 'সেলার বিল', 'suppliers' => 'সরবরাহকারীকে পরিশোধ',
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
            $entries = fn (string $type) => self::group('entries', fn () => IdeaAccountingEntry::where('type', $type)
                ->when($type === 'income', fn ($q) => $q->where(fn ($w) => $w->whereNull('category')->orWhere('category', '!=', self::SELLER_BILL))),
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
            $in['bills'] = self::group('bills', fn () => Bill::sales(), 'bill_date', 'paid_amount', $from, $to);
        }
        if (SchemaCache::has('publisher_payments')) {
            $out['suppliers'] = self::group('suppliers', fn () => PublisherPayment::query(), 'payment_date', 'amount', $from, $to);
        }

        return ['in' => $in, 'out' => $out];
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
        foreach ($dated as $day => $sum) {
            $plain[$day] = ($plain[$day] ?? 0) + $sum;
        }

        return $plain;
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
