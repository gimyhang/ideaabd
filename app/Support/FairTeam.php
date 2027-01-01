<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PosPosting;
use App\Models\PosSale;
use Modules\Inventory\Models\Location;

/**
 * The sales target of a book-fair stall: what everybody there sells together, from the first day of the fair to the last.
 * It counts every bill of the stall that was not cancelled, the office's own too. Commission stays on each seller's own sales.
 */
final class FairTeam
{
    public static function ready(): bool
    {
        return FairStall::ready() && SchemaCache::hasColumn('locations', 'team_target');
    }

    /** False until the update that lets two stalls share one target has run. */
    public static function shares(): bool
    {
        return self::ready() && SchemaCache::hasColumn('locations', 'team_with');
    }

    /** The stall whose target this one works for: itself, or the one it was joined to. */
    public static function lead(Location $stall): Location
    {
        return self::shares() && $stall->team_with ? (Location::find($stall->team_with) ?? $stall) : $stall;
    }

    /** Every stall that works for this one's target. @return int[] */
    private static function places(int $lead): array
    {
        return array_merge([$lead], self::shares() ? Location::where('team_with', $lead)->pluck('id')->all() : []);
    }

    /**
     * How far the stall is. Null without a target or without the days of the fair. $signed: a seller whose letter names a smaller
     * target is measured by that one.
     *
     * @return array{place:int, name:string, target:float, sales:float, reached:?string, from:string, to:string, progress:int, left:float}|null
     */
    public static function of(Location $stall, float $signed = 0.0): ?array
    {
        if (!self::ready()) {
            return null;
        }
        $stall = self::lead($stall);
        $target = (float) $stall->team_target;
        $target = $signed > 0 && ($target <= 0 || $signed < $target) ? $signed : $target;
        if ($target <= 0 || !$stall->open_from || !$stall->open_to) {
            return null;
        }
        [$from, $to] = [substr((string) $stall->open_from, 0, 10), substr((string) $stall->open_to, 0, 10)];
        $sales = 0.0;
        $reached = null;
        foreach (self::sales($stall->id, $from, $to)->toBase()->selectRaw('DATE(created_at) AS d, SUM(total) AS total')->groupBy('d')->orderBy('d')->get() as $day) {
            $sales = round($sales + (float) $day->total, 2);
            if ($reached === null && $sales >= $target) {
                $reached = (string) $day->d;
            }
        }

        return ['place' => $stall->id, 'name' => implode(' ও ', Location::whereIn('id', self::places($stall->id))->orderBy('id')->pluck('name')->all()), 'target' => $target, 'sales' => $sales, 'reached' => $sales >= $target ? $reached : null,
            'from' => $from, 'to' => $to, 'progress' => (int) max(0, min(100, floor($sales / $target * 100))), 'left' => max(0.0, round($target - $sales, 2))];
    }

    /**
     * The targets a seller shares, earliest first. "since" and "until" are the days they stand there within the fair.
     *
     * @return array<int, array>
     */
    public static function ofSeller(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        $postings = PosPosting::where('user_id', $userId)->with('stall')->orderBy('from_on')->get()->filter(fn ($p) => $p->stall);
        if ($postings->isEmpty()) {
            return [];
        }
        $letter = \App\Models\AppointmentLetter::ready() ? \App\Models\AppointmentLetter::where('user_id', $userId)->first()?->inForce()?->data : null;
        $signed = (float) ($letter['team_target'] ?? 0);
        foreach ($postings->groupBy('location_id') as $rows) {
            if (!($team = self::of($rows->first()->stall, $signed))) {
                continue;
            }
            foreach ($rows as $row) {
                [$since, $until] = [max($team['from'], $row->from_on->toDateString()), min($team['to'], $row->to_on->toDateString())];
                if ($since <= $until) {
                    $out[] = $team + ['since' => $since, 'until' => $until];
                }
            }
        }
        usort($out, fn ($a, $b) => $a['since'] <=> $b['since']);

        return $out;
    }

    /* ---------------- news ---------------- */

    /** After a sale, a cancellation or another target: tells the office and the sellers once when the target is reached, and when it is no longer. */
    public static function tell(?int $locationId): void
    {
        if (!$locationId || !self::shares()) {
            return;
        }
        rescue(function () use ($locationId) {
            $place = Location::find($locationId);
            $team = $place ? self::of($place) : null;
            if (!$team) {
                return;
            }
            $row = Location::whereKey($team['place']);
            $taka = Bn::tk($team['target']);
            if ($team['reached'] && (clone $row)->whereNull('team_told_on')->update(['team_told_on' => today()->toDateString()])) {
                self::news($team, "“{$team['name']}”: সবার মিলে {$taka} টার্গেট পূরণ হয়েছে।", 'অভিনন্দন! সবার মিলে ' . $taka . ' টার্গেট পূরণ হয়েছে। আপনার কমিশন হিসাবে জমা হচ্ছে।');
            } elseif (!$team['reached'] && (clone $row)->whereNotNull('team_told_on')->update(['team_told_on' => null])) {
                $left = Bn::tk($team['left']);
                self::news($team, "“{$team['name']}”: টার্গেট আবার অপূর্ণ, বাকি {$left}।", "বিল বাতিল বা বদলের কারণে সবার মিলে টার্গেট আবার অপূর্ণ। বাকি {$left}।");
            }
        });
    }

    /** The office wrote another target. */
    public static function changed(Location $stall): void
    {
        $team = self::of($stall);
        foreach (self::crew(self::lead($stall)->id) as $id) {
            \App\Models\SellerNotice::tell($id, $team ? 'সবার মিলে টার্গেট এখন ' . Bn::tk($team['target']) . '। বিক্রি হয়েছে ' . Bn::tk($team['sales']) . '।' : 'সবার মিলে টার্গেট তুলে নেওয়া হয়েছে। এখন শুধু আপনার নিজের টার্গেট।', '/seller/dashboard');
        }
        self::tell($stall->id);
    }

    private static function news(array $team, string $office, string $sellers): void
    {
        \App\Models\AdminNotice::tell('target', $office, FairStall::link($team['place']));
        foreach (self::crew($team['place']) as $id) {
            \App\Models\SellerNotice::tell($id, $sellers, '/seller/pay');
        }
    }

    /** Everybody who stands, stood or will stand at these stalls during the fair. @return int[] */
    public static function crew(int $lead): array
    {
        $stall = Location::find($lead);

        return PosPosting::whereIn('location_id', self::places($lead))->when($stall?->open_from, fn ($q) => $q->whereDate('to_on', '>=', $stall->open_from))
            ->when($stall?->open_to, fn ($q) => $q->whereDate('from_on', '<=', $stall->open_to))->distinct()->pluck('user_id')->map('intval')->all();
    }

    /* ---------------- the end of the fair ---------------- */

    /**
     * The account of a whole fair: each person's sales and pay, the drawers, the books.
     *
     * @return array{from:string, to:string, people:array, drawers:array, books:array, months:string[]}|null
     */
    public static function settlement(Location $stall): ?array
    {
        $lead = self::lead($stall);
        if (!$lead->open_from || !$lead->open_to) {
            return null;
        }
        [$from, $to] = [substr((string) $lead->open_from, 0, 10), substr((string) $lead->open_to, 0, 10)];
        $places = self::places($lead->id);
        $blank = ['bills' => 0, 'copies' => 0, 'sales' => 0.0, 'cash' => 0.0, 'online' => 0.0, 'unmatched' => 0.0, 'salary' => 0.0, 'commission' => 0.0, 'held' => 0.0, 'bonus' => 0.0, 'adjust' => 0.0, 'paid' => 0.0, 'due' => 0.0];
        $people = array_fill_keys(self::crew($lead->id), $blank);
        foreach (self::sales($lead->id, $from, $to)->cursor() as $s) {
            $who = (int) $s->seller_id;
            $people[$who] ??= $blank;
            $people[$who]['bills']++;
            $people[$who]['copies'] += (int) array_sum(array_column((array) $s->items_json, 'quantity'));
            $people[$who]['sales'] += (float) $s->total;
            $people[$who]['cash'] += (float) $s->paid_cash;
            $people[$who]['online'] += (float) $s->paid_online;
            $people[$who]['unmatched'] += SellerMoney::onlineChecked() && (float) $s->paid_online > 0 && !$s->online_ok_at ? (float) $s->paid_online : 0.0;
        }
        $months = [];
        for ($m = \Illuminate\Support\Carbon::parse($from)->startOfMonth(); $m->format('Y-m') <= min(substr($to, 0, 7), now()->format('Y-m')); $m->addMonthNoOverflow()) {
            $months[] = $m->format('Y-m');
        }
        $names = \App\Models\User::withTrashed()->whereIn('id', array_keys($people))->pluck('name', 'id');
        foreach ($people as $id => $row) {
            foreach ($id ? array_intersect_key(\App\Models\SellerPayPlan::history($id), array_flip($months)) : [] as $pay) {
                foreach (['salary', 'commission', 'bonus', 'paid', 'due', 'held'] as $key) {
                    $people[$id][$key] += $pay[$key];
                }
                $people[$id]['adjust'] += $pay['net'];
            }
            $people[$id] = ['name' => $id ? ($names[$id] ?? '#' . $id) : 'অফিসের বিক্রি', 'id' => $id] + array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $people[$id]);
        }
        uasort($people, fn ($a, $b) => [(bool) $b['id'], $b['sales']] <=> [(bool) $a['id'], $a['sales']]);

        $registers = \App\Models\PosRegister::whereIn('location_id', $places)->where('created_at', '>=', $from)->where('created_at', '<', \Illuminate\Support\Carbon::parse($to)->addDay()->toDateString())->get();
        $counted = $registers->whereNotNull('closing_cash');
        $sold = [];
        foreach ($places as $p) {
            foreach (FairStall::sold($p, $from) as $book => $n) {
                $sold[$book] = ($sold[$book] ?? 0) + $n;
            }
        }
        $here = \Modules\Inventory\Models\Inventory::whereIn('location_id', $places)->where('quantity', '>', 0)->selectRaw('book_id, SUM(quantity) AS n')->groupBy('book_id')->pluck('n', 'book_id');

        return ['places' => $places, 'from' => $from, 'to' => $to, 'months' => $months, 'people' => array_values($people),
            'drawers' => ['count' => $registers->count(), 'checked' => $counted->count(), 'open' => $registers->where('status', 'open')->count(), 'uncounted' => $registers->where('status', 'closed')->whereNull('closing_cash')->count(),
                'expected' => round((float) $counted->sum('current_cash'), 2), 'counted' => round((float) $counted->sum('closing_cash'), 2)],
            'books' => ['sold' => array_sum($sold), 'here' => (int) $here->sum(), 'preorders' => self::sales($lead->id, $from, $to)->where('is_preorder', true)->whereNull('delivered_on')->count()]];
    }

    /** Of those, the one that counts in a month (the last, when there are several). */
    public static function inMonth(array $teams, string $month): ?array
    {
        $teams = array_filter($teams, fn ($t) => substr($t['since'], 0, 7) <= $month && substr($t['until'], 0, 7) >= $month);

        return $teams ? end($teams) : null;
    }

    /** What each person brought: seller id => money, 0 for the office. Best first. @return array<int, float> */
    public static function people(array $team): array
    {
        $out = [];
        foreach (self::sales($team['place'], $team['from'], $team['to'])->toBase()->selectRaw('COALESCE(seller_id, 0) AS who, SUM(total) AS total')->groupBy('who')->get() as $row) {
            $out[(int) $row->who] = round((float) $row->total, 2);
        }
        arsort($out);

        return $out;
    }

    /** For a seller's own page: this month's shared target, their own part of it, and what a day needs. */
    public static function forPage(int $userId): ?array
    {
        $team = self::inMonth(self::ofSeller($userId), now()->format('Y-m'));
        if (!$team) {
            return null;
        }
        $days = max($team['from'], today()->toDateString()) <= $team['to'] ? (int) \Illuminate\Support\Carbon::parse(max($team['from'], today()->toDateString()))->diffInDays($team['to']) + 1 : 0;

        $people = self::people($team);
        $rank = array_search($userId, array_keys(array_diff_key($people, [0 => 0])), true);   // the office is not in the race

        return $team + ['own' => (float) ($people[$userId] ?? 0), 'rank' => $rank === false ? null : $rank + 1, 'days' => $days, 'a_day' => $days ? ceil($team['left'] / $days) : 0.0];
    }

    private static function sales(int $place, string $from, string $to)
    {
        return PosSale::query()->whereIn('register_id', \App\Models\PosRegister::query()->select('id')->whereIn('location_id', self::places($place)))->where('status', '<>', 'voided')
            ->where('created_at', '>=', $from)->where('created_at', '<', \Illuminate\Support\Carbon::parse($to)->addDay()->toDateString());
    }
}
