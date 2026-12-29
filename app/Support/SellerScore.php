<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\SellerBadge;
use App\Models\SellerCollection;
use App\Models\SellerContest;
use App\Models\SellerGoal;
use App\Models\User;
use Illuminate\Support\Carbon;

/** How the sellers stand: goals, ranking, contests. */
final class SellerScore
{
    public static function sales(int $sellerId, string $from, string $to): float
    {
        return (float) Bill::sales()->where('seller_id', $sellerId)->dated($from, $to)->sum('total');
    }

    /** Copies sold per book over some days. @return array<int, array{title:string, qty:int, money:float}> book id (or title) => … */
    public static function books($bills): array
    {
        $out = [];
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
                ? (float) (self::books(Bill::sales()->where('seller_id', $userId)->dated($from->toDateString(), $to->toDateString()))[$g->book_id]['qty'] ?? 0)
                : self::sales($userId, $from->toDateString(), $to->toDateString());
            $out[] = ['goal' => $g, 'done' => $done, 'percent' => $g->target > 0 ? (int) min(100, floor($done / $g->target * 100)) : 0];
        }

        return $out;
    }

    /** Active sellers by the sales of a month, best first. @return array<int, array{id:int, name:string, sales:float}> */
    public static function ranking(string $month): array
    {
        $sums = Bill::sales()->inMonth($month)->toBase()->selectRaw('seller_id, SUM(total) AS total')->groupBy('seller_id')->pluck('total', 'seller_id');

        return User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'sales' => (float) ($sums[$u->id] ?? 0)])->sortByDesc('sales')->values()->all();
    }

    /** @return array<int, array{id:int, name:string, score:float}> */
    public static function contest(SellerContest $c): array
    {
        [$from, $to] = [$c->from_on->toDateString(), $c->to_on->toDateString()];
        $score = match (true) {
            $c->metric === 'collected' => SellerCollection::payments()->between($from, $to)->toBase()->selectRaw('seller_id, SUM(amount) AS total')->groupBy('seller_id')->pluck('total', 'seller_id')->all(),
            $c->metric === 'sales' && !$c->book_id => Bill::sales()->dated($from, $to)->toBase()->selectRaw('seller_id, SUM(total) AS total')->groupBy('seller_id')->pluck('total', 'seller_id')->all(),
            default => null,
        };

        return User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->get(['id', 'name'])->map(function ($u) use ($c, $score, $from, $to) {
            if ($score === null) {
                $rows = collect(self::books(Bill::sales()->where('seller_id', $u->id)->dated($from, $to)))->when($c->book_id, fn ($r) => $r->where('id', $c->book_id));
                $mine = (float) $rows->sum($c->metric === 'copies' ? 'qty' : 'money');
            }

            return ['id' => $u->id, 'name' => $u->name, 'score' => $mine ?? (float) ($score[$u->id] ?? 0)];
        })->sortByDesc('score')->values()->all();
    }

    /** Where this month will end if it goes on as it has. Null in the first two days. */
    public static function forecast(int $userId): ?float
    {
        $day = now()->day;
        if ($day < 3) {
            return null;
        }

        return round(self::sales($userId, now()->startOfMonth()->toDateString(), today()->toDateString()) / $day * now()->daysInMonth);
    }

    /** Ends the races that are over and names the best seller of last month. Run once a day; doing it twice changes nothing. */
    public static function honours(): void
    {
        foreach (SellerContest::whereNull('closed_at')->where('to_on', '<', today()->toDateString())->get() as $c) {
            $top = self::contest($c)[0] ?? null;
            $won = $top && $top['score'] > 0 ? $top : null;
            if (SellerContest::whereKey($c->id)->whereNull('closed_at')->update(['closed_at' => now(), 'winner_id' => $won['id'] ?? null]) && $won) {
                SellerBadge::create(['user_id' => $won['id'], 'kind' => 'contest', 'title' => 'বিজয়ী: ' . $c->title, 'period' => $c->to_on->format('Y-m'), 'reason' => $c->prize]);
                \App\Models\SellerNotice::tell($won['id'], "অভিনন্দন! “{$c->title}” প্রতিযোগিতায় আপনি জিতেছেন।", '/seller/goals');
            }
        }
        $month = now()->subMonthNoOverflow()->format('Y-m');
        $top = self::ranking($month)[0] ?? null;
        if ($top && $top['sales'] > 0 && !SellerBadge::where('kind', 'month_best')->where('period', $month)->exists()) {
            SellerBadge::create(['user_id' => $top['id'], 'kind' => 'month_best', 'title' => 'মাসের সেরা সেলার', 'period' => $month, 'reason' => 'বিক্রি ৳' . Bn::num($top['sales'])]);
            \App\Models\SellerNotice::tell($top['id'], 'অভিনন্দন! আপনি গত মাসের সেরা সেলার।', '/seller/goals');
        }
    }
}
