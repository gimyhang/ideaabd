<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Order;
use App\Models\PosSale;
use App\Models\SellerCollection;
use App\Models\SellerPayPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Book\Models\Book;

/**
 * Salary and commission of one seller for any number of months, read with a handful of queries.
 *
 * The rate of a line: the book's own rate, else its category's, else the plan's percent, raised by the highest tier the
 * month has reached. VAT is not part of the base.
 */
class SellerCommission
{
    /** @var array<string, float[]|string|null> */
    private array $closed;
    private Collection $lines;
    private Collection $bills;
    private Collection $orders;
    private Collection $counter;
    private array $categories = [];

    /** @param array<string, SellerPayPlan> $plans month (Y-m) => plan in force */
    public function __construct(private int $sellerId, private array $plans)
    {
        $this->closed = SellerMoney::closedMonths();
        $this->lines = $this->bills = $this->orders = $this->counter = collect();
        if (!$plans || !SellerMoney::ready()) {
            return;
        }
        $months = array_keys($plans);
        $this->lines = SellerCollection::where('seller_id', $sellerId)->where('kind', '<>', 'sale_drop')
            ->where(fn ($q) => $q->whereIn('commission_month', $months)->orWhereNull('commission_month'))
            ->orderBy('paid_on')->orderBy('id')->get();

        $onSales = array_filter($plans, fn ($p) => $p->commission_base === 'sales');
        $columns = ['id', 'bill_no', 'customer_name', 'bill_date', 'total', 'tax', 'due_amount', 'items', 'verified_at', 'verified_total', 'commission_month'];
        $this->bills = Bill::withTrashed()->whereIn('id', $this->lines->pluck('bill_id')->filter()->unique()->values()->all() ?: [0])->get($columns)->keyBy('id');
        if ($onSales) {
            $this->bills = Bill::sales()->where('seller_id', $sellerId)
                ->where(fn ($q) => $q->whereIn('commission_month', array_keys($onSales))->orWhereNull('commission_month'))->get($columns)->keyBy('id')->union($this->bills);
        }
        $this->orders = Order::whereIn('id', $this->lines->pluck('order_id')->filter()->unique()->values()->all() ?: [0])->get()->keyBy('id');
        $this->counter = PosSale::whereIn('id', $this->lines->pluck('pos_sale_id')->filter()->unique()->values()->all() ?: [0])->get()->keyBy('id');

        if (collect($plans)->contains(fn ($p) => !empty($p->rates['categories']))) {
            $ids = $this->bills->flatMap(fn ($b) => array_column((array) $b->items, 'book_id'))
                ->merge($this->orders->flatMap(fn ($o) => array_column($o->lineItems(), 'id')))
                ->merge($this->counter->flatMap(fn ($s) => array_column((array) $s->items_json, 'id')))->filter()->unique()->values();
            foreach ($ids->chunk(500) as $chunk) {
                $this->categories += Book::withoutGlobalScopes()->whereIn('id', $chunk)->pluck('category_id', 'id')->all();
            }
        }
    }

    /**
     * One month. "lines" is every amount behind the figures, with what it earns.
     *
     * @return array{summary: array, lines: array}
     */
    public function month(string $month): array
    {
        $plan = $this->plans[$month];
        [$counted, $waiting] = $this->amounts($plan, $month);
        $base = round(array_sum(array_column($counted, 'net')), 2);
        $pending = max(0.0, round(array_sum(array_column($waiting, 'net')), 2));

        $target = $plan->hasCommission() ? $plan->monthly_target : 0.0;
        $met = $target > 0 && $base >= $target;
        $earns = $plan->hasCommission() && !($plan->target_rule === 'required' && $target > 0 && !$met);
        $percent = $plan->percentFor($base);

        $lines = [];
        $commission = $expected = 0.0;
        foreach ([[$counted, true], [$waiting, false]] as [$set, $confirmed]) {
            foreach ($set as $line) {
                $value = $plan->hasCommission() ? $line['net'] * $this->rate($plan, $percent, $line['bill'] ?? $line['order'] ?? $line['pos'] ?? null) / 100 : 0.0;
                $confirmed ? $commission += $value : $expected += $value;
                $lines[] = $line + ['confirmed' => $confirmed, 'value' => round($value, 2), 'commission' => round($confirmed && !$earns ? 0.0 : $value, 2)];
            }
        }
        $held = $earns ? 0.0 : round($commission, 2);   // comes the day the target is reached
        $commission = $earns ? round($commission, 2) : 0.0;
        $bonus = $met ? $plan->target_bonus : 0.0;
        [$salary, $soFar] = $this->salary($plan, $month);

        return ['lines' => $lines, 'summary' => [
            'base'       => $base,
            'pending'    => $pending,
            'expected'   => round($expected, 2),       // commission the waiting money will bring
            'percent'    => $plan->hasCommission() ? $percent : 0.0,
            'target'     => $target,
            'progress'   => $target > 0 ? (int) max(0, min(100, floor($base / $target * 100))) : 0,
            'met'        => $met,
            'salary'     => $salary,
            'accrued'    => $soFar,                    // salary for the days gone by
            'commission' => $commission,
            'held'       => $held,
            'bonus'      => $bonus,
            'total'      => round($salary + $commission + $bonus, 2),
        ]];
    }

    /** [counted, waiting]: what the commission of the month is on, and what the office has not confirmed yet. */
    private function amounts(SellerPayPlan $plan, string $month): array
    {
        $counted = $waiting = [];
        // waiting money belongs to its own month, or to this one when that is closed
        $home = fn (string $own) => isset($this->closed[$own]) ? now()->format('Y-m') : $own;
        $onSales = $plan->commission_base === 'sales';

        foreach ($this->lines as $row) {
            $isBill = $row->kind === 'payment';
            if ($isBill === $onSales && !in_array($row->kind, ['order', 'pos'], true)) {
                continue;   // a plan on sales reads the bills below and sales_back; a plan on collections reads payments
            }
            $at = $row->commission_month ?: $home($row->paid_on->format('Y-m'));
            if ($at !== $month) {
                continue;
            }
            $bill = $this->bills->get($row->bill_id);
            $line = ['date' => $row->paid_on, 'amount' => $row->amount, 'net' => round($row->amount * ($bill?->netShare() ?? 1.0), 2),
                'bill' => $bill, 'order' => $this->orders->get($row->order_id), 'pos' => $this->counter->get($row->pos_sale_id), 'method' => $row->method];
            $row->confirmed_at ? $counted[] = $line : $waiting[] = $line;
        }
        if ($onSales) {
            foreach ($this->bills as $bill) {
                $total = (float) $bill->total;
                // never more than was verified: a bill raised afterwards waits for another look
                $ok = $bill->verified_at ? min($total, (float) $bill->verified_total) : 0.0;
                $line = ['date' => $bill->bill_date, 'bill' => $bill, 'order' => null, 'pos' => null, 'method' => null];
                if ($ok > 0 && ($bill->commission_month ?: $bill->bill_date->format('Y-m')) === $month) {
                    $counted[] = $line + ['amount' => $ok, 'net' => round($ok * $bill->netShare(), 2)];
                }
                if ($total - $ok > 0.004 && $home($bill->commission_month ?: $bill->bill_date->format('Y-m')) === $month) {
                    $waiting[] = $line + ['amount' => $total - $ok, 'net' => round(($total - $ok) * $bill->netShare(), 2)];
                }
            }
        }

        return [$counted, $waiting];
    }

    /** Percent of one bill, order or counter sale: the average of its books' rates, weighted by their price. */
    private function rate(SellerPayPlan $plan, float $percent, Bill|Order|PosSale|null $source): float
    {
        $books = (array) ($plan->rates['books'] ?? []);
        $categories = (array) ($plan->rates['categories'] ?? []);
        if (!$source || (!$books && !$categories)) {
            return $percent;
        }
        $items = $source instanceof PosSale
            ? array_map(fn ($i) => [(int) ($i['id'] ?? 0), (float) ($i['total'] ?? 0)], (array) $source->items_json)
            : ($source instanceof Bill ? array_map(fn ($i) => [(int) ($i['book_id'] ?? 0), (float) ($i['line_total'] ?? ($i['price'] ?? 0) * ($i['qty'] ?? $i['quantity'] ?? 1))], (array) $source->items)
            : array_map(fn ($i) => [(int) $i['id'], (float) $i['price'] * $i['qty']], $source->lineItems()));
        $worth = array_sum(array_column($items, 1));
        if ($worth <= 0) {
            return $percent;
        }
        $sum = 0.0;
        foreach ($items as [$id, $value]) {
            $sum += $value * (float) ($books[$id] ?? $categories[$this->categories[$id] ?? 0] ?? $percent);
        }

        return $sum / $worth;
    }

    /** What a sale of these books would earn now, before it is made. @param array<int, array{0:int,1:float}> $items [book id, money] */
    public static function estimate(int $sellerId, array $items): ?array
    {
        $month = now()->format('Y-m');
        $plan = SellerPayPlan::forMonth($sellerId, $month);
        if (!$plan?->hasCommission()) {
            return null;
        }
        $worker = new self($sellerId, [$month => $plan]);
        $percent = $worker->month($month)['summary']['percent'];
        if (!empty($plan->rates['categories'])) {
            $worker->categories = Book::withoutGlobalScopes()->whereIn('id', array_column($items, 0) ?: [0])->pluck('category_id', 'id')->all();
        }
        $worth = array_sum(array_column($items, 1));
        $bill = new Bill(['items' => array_map(fn ($i) => ['book_id' => $i[0], 'line_total' => $i[1]], $items)]);

        return ['percent' => $rate = round($worker->rate($plan, $percent, $bill), 2), 'amount' => round($worth * $rate / 100, 2)];
    }

    /** What one bill has brought its seller, and what still waits for the office. @return array{earned: float, waiting: float}|null */
    public static function ofBill(Bill $bill): ?array
    {
        if (!$bill->isSale() || !$bill->seller_id || !SellerMoney::ready()) {
            return null;
        }
        $now = now()->format('Y-m');
        $home = fn (string $m) => SellerLedger::closed($m) ? $now : $m;
        $months = $bill->collections()->get()->toBase()->map(fn ($c) => $c->commission_month ?: $home($c->paid_on->format('Y-m')))
            ->push($bill->commission_month ?: $home($bill->bill_date->format('Y-m')))->unique();
        $plans = $months->mapWithKeys(fn ($m) => [$m => SellerPayPlan::forMonth($bill->seller_id, $m)])->filter(fn ($p) => $p?->hasCommission())->all();
        if (!$plans) {
            return null;
        }
        $worker = new self($bill->seller_id, $plans);
        $out = ['earned' => 0.0, 'waiting' => 0.0];
        foreach (array_keys($plans) as $m) {
            foreach ($worker->month($m)['lines'] as $line) {
                if ($line['bill']?->id === $bill->id) {
                    $out[$line['confirmed'] ? 'earned' : 'waiting'] += $line['commission'];
                }
            }
        }

        return $out;
    }

    /** [the month's salary, the part of it for the days gone by]. Only the days from joining to the last day of the appointment count. */
    private function salary(SellerPayPlan $plan, string $month): array
    {
        if (!$plan->hasSalary()) {
            return [0.0, 0.0];
        }
        $start = Carbon::createFromFormat('!Y-m', $month);
        $days = $start->daysInMonth;
        $from = 1;
        if ($plan->start_date && $plan->start_date->format('Y-m') >= $month) {
            $from = $plan->start_date->format('Y-m') === $month ? $plan->start_date->day : $days + 1;
        }
        $last = $days;
        if ($plan->end_date && $plan->end_date->format('Y-m') <= $month) {
            $last = $plan->end_date->format('Y-m') === $month ? $plan->end_date->day : 0;
        }
        $until = min($last, $month === now()->format('Y-m') ? now()->day : ($month < now()->format('Y-m') ? $days : 0));
        if ($plan->forTerm()) {
            // one sum over the whole term: counted from its first day, so the months together make exactly that sum
            $all = (int) $plan->start_date->diffInDays($plan->end_date) + 1;
            $gone = (int) $plan->start_date->diffInDays($start->copy()->day($from), false);
            $sum = fn (int $n) => round($plan->monthly_salary * max(0, min($all, $n)) / $all, 2);
            $pay = fn (int $n) => $n > 0 ? round($sum($gone + $n) - $sum($gone), 2) : 0.0;
        } else {
            $pay = fn (int $n) => round($plan->monthly_salary * max(0, $n) / $days, 2);
        }

        return [$pay($last - $from + 1), $pay($until - $from + 1)];
    }
}
