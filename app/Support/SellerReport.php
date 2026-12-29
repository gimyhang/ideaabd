<?php

namespace App\Support;

use App\Http\Controllers\SubAdmin\BillingController;
use App\Models\Bill;
use App\Models\SellerCollection;
use App\Models\SellerCustomer;
use App\Models\SellerEntry;
use Illuminate\Support\Carbon;

/** The figures behind the seller's report page, the printed month and the e-mailed report. */
final class SellerReport
{
    public const AGES = ['০-৩০ দিন' => [0, 30], '৩১-৬০ দিন' => [31, 60], '৬১-৯০ দিন' => [61, 90], '৯০ দিনের বেশি' => [91, 99999]];

    public static function sums(int $id, string $from, string $to): array
    {
        $s = Bill::sales()->where('seller_id', $id)->dated($from, $to)->toBase()->selectRaw('COUNT(*) AS bills, COALESCE(SUM(total), 0) AS sales, COALESCE(SUM(discount), 0) AS discount, COALESCE(SUM(due_amount), 0) AS due')->first();

        return ['bills' => (int) $s->bills, 'sales' => (float) $s->sales, 'discount' => (float) $s->discount, 'due' => (float) $s->due,
            'collected' => (float) SellerCollection::payments()->where('seller_id', $id)->between($from, $to)->sum('amount'),
            'expense' => (float) SellerEntry::approved()->where('user_id', $id)->where('kind', 'expense')->where('entry_date', '>=', $from)->where('entry_date', '<', Carbon::parse($to)->addDay()->toDateString())->sum('amount')];
    }

    /** One line for each day with a sale or a payment. */
    public static function days(int $id, string $from, string $to): array
    {
        $rows = [];
        foreach (Bill::sales()->where('seller_id', $id)->dated($from, $to)->toBase()->selectRaw('DATE(bill_date) AS d, COUNT(*) AS bills, SUM(total) AS sales, SUM(due_amount) AS due')->groupByRaw('DATE(bill_date)')->get() as $r) {
            $rows[$r->d] = ['bills' => (int) $r->bills, 'sales' => (float) $r->sales, 'due' => (float) $r->due, 'collected' => 0.0];
        }
        foreach (SellerCollection::payments()->where('seller_id', $id)->between($from, $to)->toBase()->selectRaw('DATE(paid_on) AS d, SUM(amount) AS got')->groupByRaw('DATE(paid_on)')->get() as $r) {
            $rows[$r->d] = ['collected' => (float) $r->got] + ($rows[$r->d] ?? ['bills' => 0, 'sales' => 0.0, 'due' => 0.0]);
        }
        krsort($rows);

        return $rows;
    }

    public static function books(int $id, string $from, string $to): array
    {
        $rows = SellerScore::books(Bill::sales()->where('seller_id', $id)->dated($from, $to));
        usort($rows, fn ($a, $b) => [$b['qty'], $b['money']] <=> [$a['qty'], $a['money']]);

        return $rows;
    }

    /** By the area written for the customer, else the district named in the address. */
    public static function areas(int $id, string $from, string $to): array
    {
        $known = SellerCustomer::where('seller_id', $id)->whereNotNull('area')->pluck('area', 'ckey');
        $districts = collect(BangladeshGeo::DIVISIONS)->flatten()->all();
        $rows = [];
        foreach (Bill::sales()->where('seller_id', $id)->dated($from, $to)->toBase()->selectRaw(BillingController::CUSTOMER_KEY . ' AS ckey, customer_address, total, due_amount')->orderBy('id')->cursor() as $b) {
            $area = $known[$b->ckey] ?? null;
            if (!$area && $b->customer_address) {
                foreach ($districts as $d) {
                    if (str_contains((string) $b->customer_address, $d)) {
                        $area = $d;
                        break;
                    }
                }
            }
            $area = $area ?: 'এলাকা লেখা নেই';
            $rows[$area] ??= ['bills' => 0, 'sales' => 0.0, 'due' => 0.0];
            $rows[$area]['bills']++;
            $rows[$area]['sales'] += (float) $b->total;
            $rows[$area]['due'] += (float) $b->due_amount;
        }
        uasort($rows, fn ($a, $b) => $b['sales'] <=> $a['sales']);

        return $rows;
    }

    public static function methods(int $id, string $from, string $to): array
    {
        return SellerCollection::payments()->where('seller_id', $id)->between($from, $to)->toBase()->selectRaw("COALESCE(method, 'cash') AS way, COUNT(*) AS n, SUM(amount) AS total")
            ->groupByRaw("COALESCE(method, 'cash')")->orderByDesc('total')->get()->mapWithKeys(fn ($r) => [$r->way => ['n' => (int) $r->n, 'total' => (float) $r->total]])->all();
    }

    /** What customers owe today, by the age of the bill. */
    public static function ages(int $id): array
    {
        $rows = array_fill_keys(array_keys(self::AGES), ['bills' => 0, 'due' => 0.0]);
        foreach (Bill::sales()->where('seller_id', $id)->where('due_amount', '>', 0)->toBase()->select(['bill_date', 'created_at', 'due_amount'])->get() as $b) {
            $age = (int) abs(Carbon::parse($b->bill_date ?? $b->created_at)->startOfDay()->diffInDays(today()));
            foreach (self::AGES as $label => [$min, $max]) {
                if ($age >= $min && $age <= $max) {
                    $rows[$label]['bills']++;
                    $rows[$label]['due'] += (float) $b->due_amount;
                }
            }
        }

        return $rows;
    }

    /** Twelve months beside the same months a year before. */
    public static function years(int $id): array
    {
        $rows = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->startOfMonth()->subMonths($i);
            $old = $m->copy()->subYear();
            $rows[$m->format('Y-m')] = ['now' => (float) Bill::sales()->where('seller_id', $id)->inMonth($m->format('Y-m'))->sum('total'), 'before' => (float) Bill::sales()->where('seller_id', $id)->inMonth($old->format('Y-m'))->sum('total')];
        }

        return $rows;
    }
}
