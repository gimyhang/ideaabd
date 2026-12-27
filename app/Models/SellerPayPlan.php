<?php

namespace App\Models;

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

    /** How far back the history goes. */
    public const HISTORY_MONTHS = 24;

    protected $fillable = [
        'user_id', 'effective_month', 'pay_type', 'monthly_salary', 'commission_percent', 'commission_base',
        'monthly_target', 'target_rule', 'target_bonus', 'note', 'updated_by',
    ];

    protected $casts = [
        'monthly_salary'     => 'float',
        'commission_percent' => 'float',
        'monthly_target'     => 'float',
        'target_bonus'       => 'float',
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

    public function hasSalary(): bool
    {
        return $this->pay_type !== 'commission';
    }

    public function hasCommission(): bool
    {
        return $this->pay_type !== 'salary';
    }

    /**
     * One calendar month (default: this one), from the seller's invoices made in it. Only figures the administrator
     * has verified count; challans and quotations are not sales. "pending" is what still waits to be verified.
     *
     * @return array{base: float, pending: float, target: float, progress: int, met: bool, salary: float, commission: float, bonus: float, total: float}
     */
    public function monthSummary(?string $month = null): array
    {
        // a closed month keeps the figures it was closed with, whatever is edited afterwards
        $kept = \App\Support\SellerLedger::closed($month ?? now()->format('Y-m'))?->snapshot[$this->user_id]['pay'] ?? null;
        if ($kept) {
            return ['met' => (bool) $kept['met'], 'progress' => (int) $kept['progress']] + array_map('floatval', $kept);
        }
        $start = $month ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month) : now()->startOfMonth();
        [$column, $checked] = $this->commission_base === 'sales' ? ['total', 'verified_total'] : ['paid_amount', 'verified_paid'];

        $bills = Bill::sales()->where('seller_id', $this->user_id)
            ->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]);
        // never more than the bill says now: a bill lowered after verification counts the lower figure
        $base = (float) (clone $bills)->whereNotNull('verified_at')
            ->selectRaw("SUM(CASE WHEN {$column} < {$checked} THEN {$column} ELSE {$checked} END) AS v")->value('v');
        $pending = max(0.0, round((float) (clone $bills)->sum($column) - $base, 2));

        $target = $this->hasCommission() ? $this->monthly_target : 0.0;
        $met = $target > 0 && $base >= $target;
        $earns = $this->hasCommission() && !($this->target_rule === 'required' && $target > 0 && !$met);

        $salary = $this->hasSalary() ? $this->monthly_salary : 0.0;
        $commission = $earns ? round($base * $this->commission_percent / 100, 2) : 0.0;
        $bonus = $met ? $this->target_bonus : 0.0;

        return [
            'base'       => $base,
            'pending'    => $pending,
            'target'     => $target,
            'progress'   => $target > 0 ? (int) min(100, floor($base / $target * 100)) : 0,
            'met'        => $met,
            'salary'     => $salary,
            'commission' => $commission,
            'bonus'      => $bonus,
            'total'      => round($salary + $commission + $bonus, 2),
        ];
    }

    /**
     * Month by month, newest first: what was earned under the plan of that month, what was paid, what is left.
     *
     * @return array<string, array> keyed by Y-m
     */
    public static function history(int $userId): array
    {
        $plans = static::where('user_id', $userId)->orderByDesc('effective_month')->get();
        if ($plans->isEmpty()) {
            return [];
        }
        $paid = SellerPayout::live()->where('user_id', $userId)
            ->selectRaw('month, SUM(amount) AS paid')->groupBy('month')->pluck('paid', 'month');

        $rows = [];
        $first = $plans->last()->effective_month;
        for ($i = 0, $date = now()->startOfMonth(); $i < self::HISTORY_MONTHS && $date->format('Y-m') >= $first; $i++, $date->subMonthNoOverflow()) {
            $month = $date->format('Y-m');
            $plan = $plans->first(fn ($p) => $p->effective_month <= $month);
            $summary = $plan->monthSummary($month);
            $given = (float) ($paid[$month] ?? 0);
            $adjust = \App\Support\SellerLedger::adjustments($userId, $month);
            $net = $adjust['reimburse'] - $adjust['advance'] - $adjust['deduction'];
            $rows[$month] = $summary + $adjust + ['plan' => $plan, 'paid' => $given, 'net' => $net, 'due' => round($summary['total'] + $net - $given, 2)];
        }

        return $rows;
    }
}
