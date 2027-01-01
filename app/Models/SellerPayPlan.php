<?php

namespace App\Models;

use App\Support\SellerCommission;
use App\Support\SellerLedger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How a seller is paid from a given month: a monthly salary, a commission on their invoices, or both, optionally with
 * a monthly target. Only the administrator writes it. One row per month it changed, so past months keep their rates.
 */
class SellerPayPlan extends Model
{
    public const PAY_TYPES = ['salary' => 'মাসিক বেতন', 'commission' => 'কমিশন', 'both' => 'বেতন + কমিশন'];
    public const BASES = ['collected' => 'আদায় হওয়া টাকার ওপর', 'sales' => 'মোট বিক্রির ওপর'];
    public const TARGET_RULES = ['bonus' => 'কমিশন সবসময়, টার্গেট পূরণে বোনাস', 'required' => 'টার্গেট পূরণ হলে তবেই কমিশন'];

    /** monthly: that much every month. term: one sum for start_date to end_date together, however many months that is. */
    public const SALARY_MODES = ['monthly' => 'প্রতি মাসে', 'term' => 'পুরো মেয়াদে মোট'];

    /** How far back the history goes. */
    public const HISTORY_MONTHS = 60;

    protected $fillable = [
        'user_id', 'effective_month', 'pay_type', 'monthly_salary', 'commission_percent', 'commission_base',
        'monthly_target', 'target_rule', 'target_bonus', 'note', 'updated_by', 'rates', 'start_date', 'end_date', 'salary_mode', 'daily_allowance', 'letter_code',
    ];

    protected $casts = [
        'monthly_salary'     => 'float',
        'commission_percent' => 'float',
        'monthly_target'     => 'float',
        'target_bonus'       => 'float',
        'rates'              => 'array',   // {books: {id: %}, categories: {id: %}, tiers: [[from, %], …]}
        'start_date'         => 'date',
        'end_date'           => 'date',
        'daily_allowance'    => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The plan in force in a month (Y-m), or null if there was none yet. */
    public static function forMonth(int $userId, string $month): ?self
    {
        return static::where('user_id', $userId)->where('effective_month', '<=', $month)
            ->orderByDesc('effective_month')->first();
    }

    /** False until the database update that lets a salary end has been run. */
    public static function termsReady(): bool
    {
        return \App\Support\SchemaCache::hasColumn('seller_pay_plans', 'salary_mode');
    }

    /** The salary is one sum for the whole term. */
    public function forTerm(): bool
    {
        return $this->salary_mode === 'term' && $this->start_date && $this->end_date;
    }

    /** What one day of a month is worth. */
    public function dayRate(string $month): float
    {
        if (!$this->hasSalary()) {
            return 0.0;
        }

        return $this->monthly_salary / ($this->forTerm() ? (int) $this->start_date->diffInDays($this->end_date) + 1
            : \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->daysInMonth);
    }

    /** "মাসে ৳১২,০০০" or "পুরো মেয়াদে ৳১২,০০০" */
    public function salaryText(): string
    {
        return ($this->forTerm() ? 'পুরো মেয়াদে ৳' : 'মাসে ৳') . \App\Support\Bn::num($this->monthly_salary);
    }

    public function hasSalary(): bool
    {
        return $this->pay_type !== 'commission';
    }

    public function hasCommission(): bool
    {
        return $this->pay_type !== 'salary';
    }

    /**
     * The percent once a month has brought in this much: the highest tier reached, or the plan's own. When the percent was
     * changed in the middle of the month, the days before ($day) keep the earlier one.
     */
    public function percentFor(float $base, ?string $day = null): float
    {
        $percent = $this->commission_percent;
        foreach ($day ? (array) ($this->rates['was'] ?? []) : [] as $old) {
            if ($day <= $old['until']) {
                $percent = (float) $old['percent'];
                break;
            }
        }
        $reached = -1.0;
        foreach ((array) ($this->rates['tiers'] ?? []) as [$from, $rate]) {
            if ($base >= $from && $from > $reached) {
                [$reached, $percent] = [(float) $from, (float) $rate];
            }
        }

        return $percent;
    }

    /** The special rates of a plan about to be saved, with the percent that held before $from when it changes inside the month. */
    public static function keepingOldRate(int $userId, string $month, ?array $rates, float $percent, string $from): ?array
    {
        $old = static::forMonth($userId, $month);
        $was = $old && $old->effective_month === $month ? (array) ($old->rates['was'] ?? []) : [];
        if ($from <= $month . '-01') {
            $was = [];
        } elseif ($old?->hasCommission() && abs($old->commission_percent - $percent) > 0.0001) {
            $until = \Illuminate\Support\Carbon::parse($from)->subDay()->toDateString();
            $was = array_values(array_filter($was, fn ($w) => $w['until'] <= $until));
            if (!$was || end($was)['until'] < $until) {
                $was[] = ['until' => $until, 'percent' => $old->commission_percent];
            }
        }
        unset($rates['was']);

        return $was ? ($rates ?? []) + ['was' => $was] : ($rates ?: null);
    }

    /**
     * The part of a month that was worked, from the joining day to the last day of the appointment: the target and its bonus go by it.
     * A renewal goes on from the plan before, so its first day cuts nothing off.
     */
    public function shareOfMonth(string $month): float
    {
        $start = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month);
        $first = $start->toDateString();
        $last = $start->copy()->endOfMonth()->toDateString();
        $from = $this->firstDay() ? max($first, $this->firstDay()) : $first;
        $to = $this->end_date ? min($last, $this->end_date->toDateString()) : $last;

        return $from > $to ? 1.0 : ((int) \Illuminate\Support\Carbon::parse($from)->diffInDays($to) + 1) / $start->daysInMonth;
    }

    /** The day commission starts: that of joining, when no plan came before this one. */
    public function firstDay(): ?string
    {
        return $this->start_date && !($this->renewed ??= static::where('user_id', $this->user_id)->where('effective_month', '<', $this->effective_month)->exists()) ? $this->start_date->toDateString() : null;
    }

    private ?bool $renewed = null;

    /** Was the seller appointed on that day? What is sold before or after brings no commission. */
    public function covers(string $day): bool
    {
        return (!$this->end_date || $day <= $this->end_date->toDateString()) && (!$this->firstDay() || $day >= $this->firstDay());
    }

    /**
     * One calendar month (default: this one). Commission counts money the office has confirmed (App\Support\SellerMoney);
     * "pending" still waits. Challans and quotations are not sales, and VAT earns nothing.
     */
    public function monthSummary(?string $month = null): array
    {
        $month ??= now()->format('Y-m');

        return self::kept(SellerLedger::closed($month)?->snapshot[$this->user_id]['pay'] ?? null)
            ?? (new SellerCommission($this->user_id, [$month => $this]))->month($month)['summary'];
    }

    /** What stands behind a month's commission, line by line. */
    public function monthLines(string $month): array
    {
        return (new SellerCommission($this->user_id, [$month => $this]))->month($month)['lines'];
    }

    /** A closed month keeps the figures it was closed with, whatever is edited afterwards. */
    private static function kept(?array $pay): ?array
    {
        if (!$pay) {
            return null;
        }
        $pay = ['met' => (bool) $pay['met'], 'progress' => (int) $pay['progress']] + array_map('floatval', $pay);

        return $pay + ['released' => 0.0, 'team_bonus' => 0.0, 'team_target' => 0.0, 'team_sales' => 0.0, 'team_met' => 0.0, 'team_progress' => 0.0, 'clawback' => 0.0, 'outside' => 0.0, 'full_target' => $pay['target'], 'target_base' => $pay['base'], 'held' => 0.0, 'expected' => 0.0, 'percent' => 0.0, 'accrued' => $pay['salary']];
    }

    /**
     * Month by month, newest first: what was earned under the plan of that month, what was paid, what is left. Paid too
     * much in one month comes off the next ("carry", zero or below).
     *
     * @return array<string, array> keyed by Y-m
     */
    public static function history(int $userId): array
    {
        $plans = static::where('user_id', $userId)->orderByDesc('effective_month')->get();
        if ($plans->isEmpty()) {
            return [];
        }
        $months = [];
        $first = $plans->last()->effective_month;
        for ($i = 0, $date = now()->startOfMonth(); $i < self::HISTORY_MONTHS && $date->format('Y-m') >= $first; $i++, $date->subMonthNoOverflow()) {
            $month = $date->format('Y-m');
            $months[$month] = $plans->first(fn ($p) => $p->effective_month <= $month);
        }
        $paid = SellerPayout::live()->where('user_id', $userId)
            ->selectRaw('month, SUM(amount) AS paid')->groupBy('month')->pluck('paid', 'month');
        $adjust = SellerLedger::adjustmentsByMonth($userId);
        $kept = SellerLedger::ready() ? SellerMonthClose::whereIn('month', array_keys($months))->get()
            ->mapWithKeys(fn ($c) => [$c->month => self::kept($c->snapshot[$userId]['pay'] ?? null)])->filter()->all() : [];
        $live = new SellerCommission($userId, array_diff_key($months, $kept));

        $rows = [];
        $carry = 0.0;
        foreach (array_reverse($months) as $month => $plan) {
            $summary = $kept[$month] ?? $live->month($month)['summary'];
            $change = $adjust[$month] ?? SellerLedger::NO_ADJUSTMENTS;
            $given = (float) ($paid[$month] ?? 0);
            $net = $change['reimburse'] - $change['advance'] - $change['deduction'];
            $due = round($summary['total'] + $net - $given + $carry, 2);
            $rows[$month] = $summary + $change + ['plan' => $plan, 'paid' => $given, 'net' => $net, 'carry' => $carry, 'due' => $due, 'closed' => isset($kept[$month]),
                // what is due for the days gone by: the salary of the days still to come is not owed yet
                'due_now' => round($due - $summary['salary'] + $summary['accrued'], 2)];
            $carry = 0.0;
            if ($due < 0 && $month !== now()->format('Y-m')) {
                $carry = $due;
                $rows[$month]['due'] = $rows[$month]['due_now'] = 0.0;
            }
        }

        return array_reverse($rows, true);
    }
}
