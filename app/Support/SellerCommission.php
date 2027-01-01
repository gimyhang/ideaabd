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
    /** @var array<int, int> book id => publisher, 0 for the shop's own books */
    private array $publishers = [];
    /** @var array<int, string> id of a line below zero => the closed month its sale was paid in */
    private array $origins = [];
    /** @var array<int, bool> */
    private array $twins = [];
    /** @var array<int, array> targets shared with the others at a fair stall */
    private array $teams = [];
    /** @var array<string, array>|null pay figures of closed months */
    private ?array $kept = null;
    /** @var array<string, float> */
    private array $away = [];

    /** @param array<string, SellerPayPlan> $plans month (Y-m) => plan in force */
    public function __construct(private int $sellerId, private array $plans)
    {
        $this->closed = SellerMoney::closedMonths();
        $this->lines = $this->bills = $this->orders = $this->counter = collect();
        if (!$plans || !SellerMoney::ready()) {
            return;
        }
        $this->teams = FairTeam::ofSeller($sellerId);
        $months = array_keys($plans);
        $this->lines = SellerCollection::where('seller_id', $sellerId)->where('kind', '<>', 'sale_drop')
            ->where(fn ($q) => $q->whereIn('commission_month', $months)->orWhereNull('commission_month'))
            ->orderBy('paid_on')->orderBy('id')->get();
        if ($this->closed) {
            // money given back after its month was closed, whenever that was
            $this->lines = $this->lines->concat(SellerCollection::where('seller_id', $sellerId)->where('kind', '<>', 'sale_drop')->where('amount', '<', 0)->whereNotNull('confirmed_at')->whereNotNull('commission_month')->get())->unique('id')->values();
        }

        $onSales = array_filter($plans, fn ($p) => $p->commission_base === 'sales');
        $columns = ['id', 'bill_no', 'customer_name', 'bill_date', 'total', 'tax', 'due_amount', 'items', 'verified_at', 'verified_total', 'commission_month'];
        $this->bills = Bill::withTrashed()->whereIn('id', $this->lines->pluck('bill_id')->filter()->unique()->values()->all() ?: [0])->get($columns)->keyBy('id');
        if ($onSales) {
            $this->bills = Bill::sales()->where('seller_id', $sellerId)
                ->where(fn ($q) => $q->whereIn('commission_month', array_keys($onSales))->orWhereNull('commission_month'))->get($columns)->keyBy('id')->union($this->bills);
        }
        $this->orders = Order::whereIn('id', $this->lines->pluck('order_id')->filter()->unique()->values()->all() ?: [0])->get()->keyBy('id');
        $this->counter = PosSale::whereIn('id', $this->lines->pluck('pos_sale_id')->filter()->unique()->values()->all() ?: [0])->get()->keyBy('id');

        $this->origins = $this->closed ? $this->origins() : [];
        if (collect($plans)->contains(fn ($p) => !empty($p->rates['categories']) || !empty($p->rates['publishers']))) {
            $ids = $this->bills->flatMap(fn ($b) => array_column((array) $b->items, 'book_id'))
                ->merge($this->orders->flatMap(fn ($o) => array_column($o->lineItems(), 'id')))
                ->merge($this->counter->flatMap(fn ($s) => array_column((array) $s->items_json, 'id')))->filter()->unique()->values();
            foreach ($ids->chunk(500) as $chunk) {
                $this->learn($chunk->all());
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
        // what comes back from a month already closed is settled against that month, and does not make this month's target harder
        $back = array_filter($counted, fn ($l) => $l['origin']);
        $counted = array_filter($counted, fn ($l) => !$l['origin']);
        $own_base = round(array_sum(array_column($counted, 'net')), 2);
        $pending = max(0.0, round(array_sum(array_column($waiting, 'net')), 2));

        $full = $plan->hasCommission() ? $plan->monthly_target : 0.0;
        $share = $full > 0 ? $plan->shareOfMonth($month) : 1.0;
        $target = round($full * $share);   // joined or finished inside the month: the target of those days
        $own = $target > 0 && $own_base >= $target;
        // at a fair the target is everybody's together; the seller's own, once signed for, still counts when it is reached
        $team = $plan->hasCommission() ? FairTeam::inMonth($this->teams, $month) : null;
        $met = $own || ($team && $team['reached']);
        $earns = $plan->hasCommission() && !($plan->target_rule === 'required' && $target > 0 && !$met);
        $percent = $plan->percentFor($own_base);

        $lines = [];
        $commission = $expected = 0.0;
        foreach ([[$counted, true], [$waiting, false]] as [$set, $confirmed]) {
            foreach ($set as $line) {
                $value = $plan->hasCommission() ? $line['net'] * $this->rate($plan, $plan->percentFor($own_base, Carbon::parse($line['date'])->toDateString()), $line['bill'] ?? $line['order'] ?? $line['pos'] ?? null) / 100 : 0.0;
                $confirmed ? $commission += $value : $expected += $value;
                $lines[] = $line + ['confirmed' => $confirmed, 'value' => round($value, 2), 'commission' => round($confirmed && !$earns ? 0.0 : $value, 2)];
            }
        }
        $clawback = 0.0;
        foreach (array_unique(array_column($back, 'origin')) as $origin) {
            $clawback += $this->owedBack($origin, $month, true) - $this->owedBack($origin, $month, false);
        }
        $clawback = round($clawback, 2);
        foreach ($back as $line) {
            $value = round($this->backValue($line), 2);
            $lines[] = $line + ['confirmed' => true, 'value' => $value, 'commission' => $clawback < 0 ? $value : 0.0];
        }
        $held = $earns ? 0.0 : round($commission, 2);   // comes the day the target is reached
        [$released, $shared] = $plan->hasCommission() ? $this->fromTeams($plan, $month) : [0.0, 0.0];
        $commission = round(($earns ? $commission : 0.0) + $released + $clawback, 2);
        // the whole bonus for the whole target; for the target of part of a month, that part of it
        $bonus = $own ? max($own_base >= $full ? $plan->target_bonus : round($plan->target_bonus * $share, 2), $shared) : $shared;
        [$salary, $soFar] = $this->salary($plan, $month);

        return ['lines' => $lines, 'summary' => [
            'base'       => $base,
            'pending'    => $pending,
            'expected'   => round($expected, 2),       // commission the waiting money will bring
            'percent'    => $plan->hasCommission() ? $percent : 0.0,
            'target'     => $target,
            'full_target' => $full,
            'target_base' => $own_base,               // what counts for the target
            'outside'    => $this->outside($plan, $month),   // sold before or after the appointment: no commission
            'clawback'   => $clawback,                // below zero, part of the commission: taken back for sales undone after their month was closed
            'progress'   => $target > 0 ? (int) max(0, min(100, floor($own_base / $target * 100))) : 0,
            'met'        => $met,
            'salary'     => $salary,
            'accrued'    => $soFar,                    // salary for the days gone by
            'commission' => $commission,
            'held'       => $held,
            'released'   => $released,                 // part of the commission: held back in a month closed before the fair's target was reached
            'team_bonus' => $own ? 0.0 : $shared,
            'team_target' => $team['target'] ?? 0.0,
            'team_sales' => $team['sales'] ?? 0.0,
            'team_met'   => $team && $team['reached'] ? 1.0 : 0.0,
            'team_progress' => $team['progress'] ?? 0,
            'bonus'      => $bonus,
            'total'      => round($salary + $commission + $bonus, 2),
        ]];
    }

    private function outside(SellerPayPlan $plan, string $month): float
    {
        return $plan->hasCommission() ? ($this->away[$month] ?? 0.0) : 0.0;
    }

    /** The day the sale behind a line was made, whenever its money came. */
    private function soldOn(array $line): string
    {
        return Carbon::parse($line['bill']?->bill_date ?? $line['order']?->created_at ?? $line['pos']?->created_at ?? $line['date'])->toDateString();
    }

    /** Where money given back was earned: the last closed month its own sale was counted in. @return array<int, string> */
    private function origins(): array
    {
        $below = $this->lines->filter(fn ($r) => $r->amount < 0 && $r->confirmed_at && $r->commission_month);
        if ($below->isEmpty()) {
            return [];
        }
        $source = fn ($r) => match ($r->kind) {
            'pos' => 'p' . ($this->counter->get($r->pos_sale_id)?->exchange_of ?: $r->pos_sale_id),
            'order' => 'o' . $r->order_id,
            default => 'b' . $r->bill_id,
        };
        $earned = [];
        foreach (SellerCollection::where('seller_id', $this->sellerId)->where('amount', '>', 0)->whereIn('kind', ['pos', 'order', 'payment'])->whereIn('commission_month', array_keys($this->closed))->get() as $r) {
            $key = $r->kind === 'pos' ? 'p' . $r->pos_sale_id : $source($r);
            $earned[$key][] = $r->commission_month;
        }
        $kept = $this->keptMonths();
        $out = [];
        foreach ($below as $r) {
            $months = $r->kind === 'sales_back' ? [$this->bills->get($r->bill_id)?->commission_month] : ($earned[$source($r)] ?? []);
            $months = array_filter($months, fn ($m) => $m && $m < $r->commission_month && isset($kept[$m]));
            if (!$months) {
                continue;
            }
            // a return is written twice, as money given back and as a sale undone: the plan of its month says which one counts
            $twin = ($this->planOf(max($months))?->commission_base === 'sales') ? 'payment' : 'sales_back';
            $r->kind === $twin ? $this->twins[$r->id] = true : $out[$r->id] = max($months);
        }

        return $out;
    }

    /** What a closed month was paid too much, now that some of its sales are undone: worked out again as if they had never been made. Zero or below. */
    private function owedBack(string $origin, string $month, bool $withThis): float
    {
        $k = $this->keptMonths()[$origin];
        $plan = $this->planOf($origin);
        $net = $value = 0.0;
        foreach ($this->lines as $r) {
            if (($this->origins[$r->id] ?? null) === $origin && ($r->commission_month < $month || ($withThis && $r->commission_month === $month))) {
                $line = $this->lineOf($r);
                $net -= $line['net'];
                $value -= $this->backValue($line + ['origin' => $origin]);
            }
        }
        if (!$plan || $net <= 0) {
            return 0.0;
        }
        $get = fn (string $key, float $else = 0.0) => (float) ($k[$key] ?? $else);
        $target = $get('target');
        $strict = $plan->target_rule === 'required' && $target > 0;
        $gross = $get('commission') - $get('released') - $get('clawback') + $get('held');
        $bonus = $get('bonus') - $get('team_bonus');
        $paid = ($strict && empty($k['met']) ? 0.0 : $gross) + $bonus;

        $left = $get('target_base', $get('base')) - $net;
        $own = $target > 0 && $left >= $target;
        $was = $get('percent');
        $now = $plan->percentFor($left);
        $gross = ($gross - $value) * (!empty($plan->rates['tiers']) && $was > 0 ? min(1.0, $now / $was) : 1.0);
        if ($bonus > 0) {
            $bonus = !$own ? 0.0 : ($left < $get('full_target', $target) ? min($bonus, round($plan->target_bonus * $plan->shareOfMonth($origin), 2)) : $bonus);
        }
        $right = ($strict && !$own && $get('team_met') <= 0 ? 0.0 : max(0.0, $gross)) + $bonus;

        return min(0.0, round($right - $paid, 2));
    }

    /** The commission once counted on a line given back, at the rate of its own month. */
    private function backValue(array $line): float
    {
        $plan = $this->planOf($line['origin']);

        return $plan?->hasCommission() ? $line['net'] * $this->rate($plan, (float) ($this->keptMonths()[$line['origin']]['percent'] ?? $plan->commission_percent), $line['bill'] ?? $line['order'] ?? $line['pos'] ?? null) / 100 : 0.0;
    }

    /** @var array<string, ?SellerPayPlan> */
    private array $older = [];

    private function planOf(string $month): ?SellerPayPlan
    {
        return $this->plans[$month] ?? ($this->older[$month] ??= SellerPayPlan::forMonth($this->sellerId, $month));
    }

    private function lineOf(SellerCollection $row): array
    {
        $bill = $this->bills->get($row->bill_id);

        return ['date' => $row->paid_on, 'amount' => $row->amount, 'net' => round($row->amount * ($bill?->netShare() ?? 1.0), 2),
            'bill' => $bill, 'order' => $this->orders->get($row->order_id), 'pos' => $this->counter->get($row->pos_sale_id), 'method' => $row->method];
    }

    /** The category and the publisher of books, for the special rates. */
    private function learn(array $ids): void
    {
        foreach (Book::withoutGlobalScopes()->whereIn('id', $ids ?: [0])->get(['id', 'category_id', 'publisher_id']) as $b) {
            $this->categories[$b->id] = $b->category_id;
            $this->publishers[$b->id] = $b->is_idea_prokashon ? 0 : (int) $b->publisher_id;
        }
    }

    /**
     * What a fair's target, reached by everybody together, brings in this month: [commission held back in months closed before, the bonus].
     * Both come once, in the month the target was reached, or in the first open month after it.
     */
    private function fromTeams(SellerPayPlan $plan, string $month): array
    {
        $released = $bonus = 0.0;
        foreach ($this->places() as $team) {
            $pays = $team['reached'] ? substr(max($team['reached'], $team['since']), 0, 7) : null;
            while ($pays && isset($this->closed[$pays])) {
                $pays = Carbon::createFromFormat('!Y-m', $pays)->addMonthNoOverflow()->format('Y-m');
            }
            if ($pays !== $month) {
                continue;
            }
            $held = $given = 0.0;
            $had = false;
            foreach ($this->keptMonths() as $m => $pay) {
                if ($m < substr($team['since'], 0, 7)) {
                    continue;
                }
                $held += $m <= substr($team['until'], 0, 7) ? (float) ($pay['held'] ?? 0) : 0.0;
                $given += (float) ($pay['released'] ?? 0);
                $had = $had || (float) ($pay['team_bonus'] ?? 0) > 0;
            }
            foreach ($this->lines as $r) {
                // a sale undone since brings nothing any more
                $at = $this->origins[$r->id] ?? null;
                if ($at && $at >= substr($team['since'], 0, 7) && $at <= substr($team['until'], 0, 7) && (float) ($this->keptMonths()[$at]['held'] ?? 0) > 0 && $r->commission_month <= $month) {
                    $held += $this->backValue($this->lineOf($r) + ['origin' => $at]);
                }
            }
            $released += max(0.0, $held - $given);
            $bonus = max($bonus, $had || $team['since'] > $team['reached'] ? 0.0 : (float) $plan->target_bonus);
        }

        return [round($released, 2), $bonus];
    }

    /** One entry for each stall, also when the seller stood there twice. */
    private function places(): array
    {
        $out = [];
        foreach ($this->teams as $t) {
            $out[$t['place']] = isset($out[$t['place']]) ? ['until' => max($t['until'], $out[$t['place']]['until'])] + $out[$t['place']] : $t;
        }

        return $out;
    }

    /** @return array<string, array> */
    private function keptMonths(): array
    {
        return $this->kept ??= $this->closed ? \App\Models\SellerMonthClose::whereIn('month', array_keys($this->closed))->get()
            ->mapWithKeys(fn ($c) => [$c->month => $c->snapshot[$this->sellerId]['pay'] ?? null])->filter()->all() : [];
    }

    /** [counted, waiting]: what the commission of the month is on, and what the office has not confirmed yet. */
    private function amounts(SellerPayPlan $plan, string $month): array
    {
        $counted = $waiting = $away = [];
        // waiting money belongs to its own month, or to this one when that is closed
        $home = fn (string $own) => isset($this->closed[$own]) ? now()->format('Y-m') : $own;
        $onSales = $plan->commission_base === 'sales';

        foreach ($this->lines as $row) {
            $isBill = $row->kind === 'payment';
            if (isset($this->twins[$row->id]) || (!isset($this->origins[$row->id]) && $isBill === $onSales && !in_array($row->kind, ['order', 'pos'], true))) {
                continue;   // a plan on sales reads the bills below and sales_back; a plan on collections reads payments
            }
            $at = $row->commission_month ?: $home($row->paid_on->format('Y-m'));
            if ($at !== $month) {
                continue;
            }
            $line = $this->lineOf($row);
            $line['origin'] = $this->origins[$row->id] ?? null;
            $line['why'] = !$row->confirmed_at && $line['pos'] ? SellerMoney::counterWaits($line['pos']) : null;
            if (!$line['origin'] && !$plan->covers($this->soldOn($line))) {
                $away[] = $line;
            } elseif ($row->confirmed_at) {
                $counted[] = $line;
            } else {
                $waiting[] = $line;
            }
        }
        if ($onSales) {
            foreach ($this->bills as $bill) {
                $total = (float) $bill->total;
                // never more than was verified: a bill raised afterwards waits for another look
                $ok = $bill->verified_at ? min($total, (float) $bill->verified_total) : 0.0;
                $line = ['date' => $bill->bill_date, 'bill' => $bill, 'order' => null, 'pos' => null, 'method' => null, 'origin' => null, 'why' => null];
                if (!$plan->covers($this->soldOn($line))) {
                    if ($total > 0 && $bill->bill_date->format('Y-m') === $month) {
                        $away[] = ['net' => $total * $bill->netShare()];
                    }
                    continue;
                }
                if ($ok > 0 && ($bill->commission_month ?: $bill->bill_date->format('Y-m')) === $month) {
                    $counted[] = $line + ['amount' => $ok, 'net' => round($ok * $bill->netShare(), 2)];
                }
                if ($total - $ok > 0.004 && $home($bill->commission_month ?: $bill->bill_date->format('Y-m')) === $month) {
                    $waiting[] = $line + ['amount' => $total - $ok, 'net' => round(($total - $ok) * $bill->netShare(), 2)];
                }
            }
        }

        $this->away[$month] = round(array_sum(array_column($away, 'net')), 2);

        return [$counted, $waiting];
    }

    /** Percent of one bill, order or counter sale: the average of its books' rates, weighted by their price. */
    private function rate(SellerPayPlan $plan, float $percent, Bill|Order|PosSale|null $source): float
    {
        $books = (array) ($plan->rates['books'] ?? []);
        $categories = (array) ($plan->rates['categories'] ?? []);
        $publishers = (array) ($plan->rates['publishers'] ?? []);
        $typed = ($plan->rates['typed'] ?? true) ? $percent : 0.0;   // an item typed in by hand may be left without commission
        if (!$source || (!$books && !$categories && !$publishers && $typed == $percent)) {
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
            $sum += $value * (float) ($id ? ($books[$id] ?? $publishers[$this->publishers[$id] ?? -1] ?? $categories[$this->categories[$id] ?? 0] ?? $percent) : $typed);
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
        $now = $worker->month($month)['summary'];
        $percent = $now['percent'];
        $worker->learn(array_column($items, 0));
        $worth = array_sum(array_column($items, 1));
        $bill = new Bill(['items' => array_map(fn ($i) => ['book_id' => $i[0], 'line_total' => $i[1]], $items)]);

        return ['percent' => $rate = round($worker->rate($plan, $percent, $bill), 2), 'amount' => round($worth * $rate / 100, 2),
            'waits' => $plan->target_rule === 'required' && $now['target'] > 0 && !$now['met']];   // comes only when the target is reached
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
