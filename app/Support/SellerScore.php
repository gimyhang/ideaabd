<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\PosSale;
use App\Models\SellerBadge;
use App\Models\SellerCollection;
use App\Models\SellerContest;
use App\Models\SellerGoal;
use App\Models\User;
use Illuminate\Support\Carbon;

/** How the sellers stand: goals, ranking, contests. Their own bills and their sales at the counter both count. */
final class SellerScore
{
    public static function sales(int $sellerId, string $from, string $to): float
    {
        return (float) Bill::sales()->where('seller_id', $sellerId)->dated($from, $to)->sum('total')
            + (float) PosSale::ofSellers($sellerId, $from, $to)->sum('total')
            + (float) self::orders($from, $to)->where('seller_id', $sellerId)->sum('amount');
    }

    /** Online orders that came through a seller's link and were delivered and paid. */
    private static function orders(string $from, string $to)
    {
        return SellerCollection::where('kind', 'order')->between($from, $to);
    }

    /**
     * This month, a row for each day with a sale: the money, the month's sum up to that day and the commission of the day.
     * While the target decides whether there is a commission at all, that is what the day would bring.
     *
     * @return array{today: float, total: float, days: list<array{date: string, sales: float, running: float, commission: float}>}
     */
    public static function daily(int $sellerId, ?\App\Models\SellerPayPlan $plan = null): array
    {
        [$from, $to] = [now()->startOfMonth()->toDateString(), now()->toDateString()];
        $days = [];
        foreach ([[Bill::sales()->where('seller_id', $sellerId)->dated($from, $to), 'bill_date', 'total'], [PosSale::ofSellers($sellerId, $from, $to), 'created_at', 'total'],
            [self::orders($from, $to)->where('seller_id', $sellerId), 'paid_on', 'amount']] as [$query, $column, $money]) {
            foreach ($query->toBase()->selectRaw("DATE({$column}) AS d, SUM({$money}) AS total")->groupBy('d')->get() as $row) {
                $days[(string) $row->d]['sales'] = ($days[(string) $row->d]['sales'] ?? 0.0) + (float) $row->total;
            }
        }
        foreach ($plan?->hasCommission() ? $plan->monthLines(now()->format('Y-m')) : [] as $line) {
            if ($line['confirmed']) {
                // money of an earlier bill counted this month stands on the first day
                $d = max($from, Carbon::parse($line['date'])->toDateString());
                $days[$d]['commission'] = ($days[$d]['commission'] ?? 0.0) + $line['value'];
            }
        }
        ksort($days);
        $running = 0.0;
        $out = [];
        foreach ($days as $d => $row) {
            $running += $row['sales'] ?? 0.0;
            $out[] = ['date' => $d, 'sales' => round($row['sales'] ?? 0.0, 2), 'running' => round($running, 2), 'commission' => round($row['commission'] ?? 0.0, 2)];
        }

        return ['today' => round($days[$to]['sales'] ?? 0.0, 2), 'total' => round($running, 2), 'days' => $out];
    }

    /** Sales of everybody over some days. @return array<int, float> seller id => money */
    private static function salesOfAll(string $from, string $to): array
    {
        $sums = Bill::sales()->dated($from, $to)->whereNotNull('seller_id')->toBase()->selectRaw('seller_id, SUM(total) AS total')->groupBy('seller_id')->pluck('total', 'seller_id')->all();
        foreach (PosTerminal::sellersReady() ? PosSale::ofSellers(null, $from, $to)->toBase()->selectRaw('seller_id, SUM(total) AS total')->groupBy('seller_id')->pluck('total', 'seller_id') : [] as $id => $total) {
            $sums[$id] = (float) ($sums[$id] ?? 0) + (float) $total;
        }

        foreach (self::orders($from, $to)->toBase()->selectRaw('seller_id, SUM(amount) AS total')->groupBy('seller_id')->pluck('total', 'seller_id') as $id => $total) {
            $sums[$id] = (float) ($sums[$id] ?? 0) + (float) $total;
        }

        return $sums;
    }

    /** Best sellers of the bills together with the counter's. @param list<array{id: ?int, title: string, qty: int, amount: float}> $books */
    public static function withCounter(array $books, $counter): array
    {
        $out = [];
        foreach ($books as $b) {
            $out[$b['id'] ? 'b' . $b['id'] : 't' . mb_strtolower($b['title'])] = $b;
        }
        foreach ($counter->toBase()->select('items_json')->cursor() as $row) {
            foreach ((array) json_decode((string) $row->items_json, true) as $i) {
                $title = trim((string) ($i['title'] ?? 'বই'));
                $key = !empty($i['id']) ? 'b' . $i['id'] : 't' . mb_strtolower($title);
                $out[$key] ??= ['id' => (int) ($i['id'] ?? 0) ?: null, 'title' => $title, 'qty' => 0, 'amount' => 0.0];
                $out[$key]['qty'] += (int) ($i['quantity'] ?? 1);
                $out[$key]['amount'] += (float) ($i['total'] ?? 0);
            }
        }
        $out = array_filter($out, fn ($b) => $b['qty'] > 0);
        uasort($out, fn ($a, $b) => [$b['qty'], $b['amount']] <=> [$a['qty'], $a['amount']]);

        return array_values($out);
    }

    /** Copies sold per book over some days. @return array<int, array{title:string, qty:int, money:float}> book id (or title) => … */
    public static function books($bills, $counter = null): array
    {
        $out = [];
        foreach ($counter ? $counter->pluck('items_json') : [] as $items) {
            foreach ((array) $items as $i) {
                $title = trim((string) ($i['title'] ?? 'বই'));
                $key = (int) ($i['id'] ?? 0) ?: 't' . mb_strtolower($title);
                $out[$key] ??= ['id' => (int) ($i['id'] ?? 0), 'title' => $title, 'qty' => 0, 'money' => 0.0];
                $out[$key]['qty'] += (int) ($i['quantity'] ?? 1);
                $out[$key]['money'] += (float) ($i['total'] ?? 0);
            }
        }
        (clone $bills)->select(['id', 'items'])->chunkById(500, function ($chunk) use (&$out) {
            foreach ($chunk as $bill) {
                foreach ((array) $bill->items as $i) {
                    $qty = max(0, (int) ($i['qty'] ?? $i['quantity'] ?? 1));
                    $title = trim((string) ($i['title'] ?? 'বই'));
                    $key = (int) ($i['book_id'] ?? 0) ?: 't' . mb_strtolower($title);
                    $out[$key] ??= ['id' => (int) ($i['book_id'] ?? 0), 'title' => $title, 'qty' => 0, 'money' => 0.0];
                    $out[$key]['qty'] += $qty;
                    $out[$key]['money'] += (float) ($i['line_total'] ?? $qty * (float) ($i['price'] ?? 0));
                }
            }
        });

        return $out;
    }

    /** @return array<int, array{goal: SellerGoal, done: float, percent: int}> */
    public static function goals(int $userId): array
    {
        $out = [];
        foreach (SellerGoal::where('user_id', $userId)->latest('id')->get() as $g) {
            [$from, $to] = match ($g->kind) {
                'day'   => [today(), today()],
                'week'  => [today()->startOfWeek(Carbon::SATURDAY), today()->startOfWeek(Carbon::SATURDAY)->addDays(6)],
                default => [$g->from_on ?? $g->created_at, $g->to_on ?? today()],
            };
            $done = $g->kind === 'book'
                ? (float) (self::books(Bill::sales()->where('seller_id', $userId)->dated($from->toDateString(), $to->toDateString()), PosSale::ofSellers($userId, $from->toDateString(), $to->toDateString()))[$g->book_id]['qty'] ?? 0)
                : self::sales($userId, $from->toDateString(), $to->toDateString());
            $out[] = ['goal' => $g, 'done' => $done, 'percent' => $g->target > 0 ? (int) min(100, floor($done / $g->target * 100)) : 0];
        }

        return $out;
    }

    /** Active sellers by the sales of a month, best first. @return array<int, array{id:int, name:string, sales:float}> */
    public static function ranking(string $month): array
    {
        $sums = self::salesOfAll($month . '-01', Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString());

        return User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'sales' => (float) ($sums[$u->id] ?? 0)])->sortByDesc('sales')->values()->all();
    }

    /** @return array<int, array{id:int, name:string, score:float}> */
    public static function contest(SellerContest $c): array
    {
        [$from, $to] = [$c->from_on->toDateString(), $c->to_on->toDateString()];
        $score = match (true) {
            $c->metric === 'collected' => SellerCollection::whereIn('kind', ['payment', 'pos'])->between($from, $to)->toBase()->selectRaw('seller_id, SUM(amount) AS total')->groupBy('seller_id')->pluck('total', 'seller_id')->all(),
            $c->metric === 'sales' && !$c->book_id => self::salesOfAll($from, $to),
            default => null,
        };

        return User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->get(['id', 'name'])->map(function ($u) use ($c, $score, $from, $to) {
            if ($score === null) {
                $rows = collect(self::books(Bill::sales()->where('seller_id', $u->id)->dated($from, $to), PosSale::ofSellers($u->id, $from, $to)))->when($c->book_id, fn ($r) => $r->where('id', $c->book_id));
                $mine = (float) $rows->sum($c->metric === 'copies' ? 'qty' : 'money');
            }

            return ['id' => $u->id, 'name' => $u->name, 'score' => $mine ?? (float) ($score[$u->id] ?? 0)];
        })->sortByDesc('score')->values()->all();
    }

    /** The first and the last day of this month the seller works: from joining to the end of the appointment. @return array{0: string, 1: string} */
    public static function working(int $userId): array
    {
        $plan = \App\Models\SellerPayPlan::forMonth($userId, now()->format('Y-m'));
        [$first, $last] = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];
        $from = max($first, $plan?->firstDay() ?? $first);
        $to = min($last, $plan?->end_date?->toDateString() ?? $last);

        return $from <= $to ? [$from, $to] : [$first, $last];
    }

    /** Bills made without a connection can still come for so many days: the races are decided after that. */
    private const LATE_BILLS = 7;

    /** Where this month will end if it goes on as it has. Null in the first two days. */
    public static function forecast(int $userId): ?float
    {
        [$from, $to] = self::working($userId);
        $gone = $from <= today()->toDateString() ? (int) Carbon::parse($from)->diffInDays(min($to, today()->toDateString())) + 1 : 0;
        if ($gone < 3) {
            return null;
        }
        $all = (int) Carbon::parse($from)->diffInDays($to) + 1;

        return round(self::sales($userId, $from, today()->toDateString()) / $gone * $all);
    }

    /** Ends the races that are over and names the best seller of last month. Run once a day; doing it twice changes nothing. */
    public static function honours(): void
    {
        foreach (SellerContest::whereNull('closed_at')->where('to_on', '<', today()->subDays(self::LATE_BILLS)->toDateString())->get() as $c) {
            $top = self::contest($c)[0] ?? null;
            $won = $top && $top['score'] > 0 ? $top : null;
            if (SellerContest::whereKey($c->id)->whereNull('closed_at')->update(['closed_at' => now(), 'winner_id' => $won['id'] ?? null]) && $won) {
                SellerBadge::create(['user_id' => $won['id'], 'kind' => 'contest', 'title' => 'বিজয়ী: ' . $c->title, 'period' => $c->to_on->format('Y-m'), 'reason' => $c->prize]);
                \App\Models\SellerNotice::tell($won['id'], "অভিনন্দন! “{$c->title}” প্রতিযোগিতায় আপনি জিতেছেন।", '/seller/goals');
            }
        }
        if (now()->day <= self::LATE_BILLS) {
            return;
        }
        $month = now()->subMonthNoOverflow()->format('Y-m');
        $top = self::ranking($month)[0] ?? null;
        if ($top && $top['sales'] > 0 && !SellerBadge::where('kind', 'month_best')->where('period', $month)->exists()) {
            SellerBadge::create(['user_id' => $top['id'], 'kind' => 'month_best', 'title' => 'মাসের সেরা সেলার', 'period' => $month, 'reason' => 'বিক্রি ৳' . Bn::num($top['sales'])]);
            \App\Models\SellerNotice::tell($top['id'], 'অভিনন্দন! আপনি গত মাসের সেরা সেলার।', '/seller/goals');
        }
    }
}
