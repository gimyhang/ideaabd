<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\SellerAttendance;
use App\Models\SellerEntry;
use App\Models\SellerMonthClose;
use App\Models\SellerPayout;
use App\Models\SellerPayPlan;
use App\Models\SellerStockEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\Book\Models\Book;

/** Income and expense of the sales representatives. */
class SellerLedger
{
    /** Figures that add up over months, in the order of the report. */
    public const SUMS = ['sales', 'collected', 'due', 'cost', 'uncosted', 'expense', 'handover', 'salary', 'commission', 'bonus', 'earned',
        'advance', 'deduction', 'reimburse', 'paid', 'payable', 'profit'];

    /** False until the database update has run, so the older seller pages keep working in between. */
    public static function ready(): bool
    {
        return Schema::hasTable('seller_entries') && Schema::hasTable('seller_month_closes');
    }

    public static function closed(string $month): ?SellerMonthClose
    {
        return self::ready() ? SellerMonthClose::where('month', $month)->first() : null;
    }

    /** What changes a month's payable besides salary and commission. @return array{advance: float, deduction: float, reimburse: float} */
    public static function adjustments(int $userId, string $month): array
    {
        $out = ['advance' => 0.0, 'deduction' => 0.0, 'reimburse' => 0.0];
        if (!self::ready()) {
            return $out;
        }
        $rows = SellerEntry::approved()->where('user_id', $userId)->where('month', $month)->get(['kind', 'source', 'amount']);
        foreach ($rows as $row) {
            if ($row->kind === 'advance' || $row->kind === 'deduction') {
                $out[$row->kind] += $row->amount;
            } elseif ($row->kind === 'expense' && $row->source === 'own') {
                $out['reimburse'] += $row->amount;
            }
        }

        return array_map(fn ($v) => round($v, 2), $out);
    }

    /** One representative, one month. A closed month comes from its snapshot; only payments can still move. */
    public static function month(int $userId, string $month): array
    {
        $kept = self::closed($month)?->snapshot[$userId]['figures'] ?? null;
        // JSON gives whole numbers back as integers
        $f = $kept ? array_map('floatval', $kept) : self::compute($userId, $month);
        $f['paid'] = (float) SellerPayout::live()->where('user_id', $userId)->where('month', $month)->sum('amount');
        $f['payable'] = round($f['earned'] + $f['reimburse'] - $f['advance'] - $f['deduction'] - $f['paid'], 2);
        // an advance is money paid early, not a cost of its own
        $f['profit'] = round($f['sales'] - $f['cost'] - $f['expense'] - ($f['earned'] - $f['deduction']), 2);

        return $f;
    }

    private static function compute(int $userId, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month);
        $bills = Bill::sales()->where('seller_id', $userId)->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]);
        $sums = (clone $bills)->toBase()->selectRaw('COALESCE(SUM(total), 0) AS sales, COALESCE(SUM(paid_amount), 0) AS collected, COALESCE(SUM(due_amount), 0) AS due')->first();

        $sold = [];
        (clone $bills)->select(['id', 'items'])->chunkById(500, function ($chunk) use (&$sold) {
            foreach ($chunk as $bill) {
                foreach ((array) $bill->items as $item) {
                    $id = (int) ($item['book_id'] ?? 0);
                    $sold[$id] = ($sold[$id] ?? 0) + max(0, (int) ($item['quantity'] ?? $item['qty'] ?? 1));
                }
            }
        });
        $costs = Book::withoutGlobalScopes()->whereIn('id', array_keys($sold) ?: [0])->pluck('cost_price', 'id');
        $cost = 0.0;
        $uncosted = 0;
        foreach ($sold as $id => $qty) {
            if ($id && (float) ($costs[$id] ?? 0) > 0) {
                $cost += $qty * (float) $costs[$id];
            } else {
                $uncosted += $qty;
            }
        }

        $entries = SellerEntry::approved()->where('user_id', $userId)->where('month', $month)->whereIn('kind', ['expense', 'handover'])->get(['kind', 'amount']);
        $pay = SellerPayPlan::forMonth($userId, $month)?->monthSummary($month);

        return [
            'sales'      => (float) $sums->sales,
            'collected'  => (float) $sums->collected,
            'due'        => (float) $sums->due,
            'cost'       => round($cost, 2),
            'uncosted'   => $uncosted,
            'expense'    => round((float) $entries->where('kind', 'expense')->sum('amount'), 2),
            'handover'   => round((float) $entries->where('kind', 'handover')->sum('amount'), 2),
            'salary'     => (float) ($pay['salary'] ?? 0),
            'commission' => (float) ($pay['commission'] ?? 0),
            'bonus'      => (float) ($pay['bonus'] ?? 0),
            'earned'     => (float) ($pay['total'] ?? 0),
        ] + self::adjustments($userId, $month);
    }

    /**
     * Sales cash the representative should still be holding at the end of a day: cash collected on their invoices,
     * less what the office has received and what they spent from it. bKash, Nagad and card payments are not cash in hand.
     */
    public static function cashInHand(int $userId, ?Carbon $until = null): float
    {
        $until = ($until ?? now())->copy()->endOfDay();
        $cash = (float) Bill::sales()->where('seller_id', $userId)->where('created_at', '<=', $until)
            ->where(fn ($q) => $q->where('payment_method', 'cash')->orWhereNull('payment_method'))->sum('paid_amount');
        $out = (float) SellerEntry::approved()->where('user_id', $userId)->whereDate('entry_date', '<=', $until->toDateString())
            ->where(fn ($q) => $q->where('kind', 'handover')->orWhere(fn ($e) => $e->where('kind', 'expense')->where('source', 'sales')))->sum('amount');

        return round($cash - $out, 2);
    }

    /** Books in the representative's care. Sales are counted from the day the book was first issued to them. */
    public static function stock(int $userId): array
    {
        $rows = [];
        foreach (SellerStockEntry::live()->where('user_id', $userId)->orderBy('entry_date')->orderBy('id')->get() as $e) {
            $rows[$e->book_id] ??= ['title' => $e->title, 'since' => $e->entry_date, 'issue' => 0, 'return' => 0, 'lost' => 0, 'sold' => 0];
            $rows[$e->book_id][$e->type] += $e->quantity;
        }
        if (!$rows) {
            return [];
        }
        $from = collect($rows)->min(fn ($r) => $r['since']);
        Bill::sales()->where('seller_id', $userId)->where('created_at', '>=', $from)->select(['id', 'items', 'created_at'])
            ->chunkById(500, function ($chunk) use (&$rows) {
                foreach ($chunk as $bill) {
                    foreach ((array) $bill->items as $item) {
                        $id = (int) ($item['book_id'] ?? 0);
                        if (isset($rows[$id]) && $bill->created_at->gte($rows[$id]['since'])) {
                            $rows[$id]['sold'] += max(0, (int) ($item['quantity'] ?? $item['qty'] ?? 1));
                        }
                    }
                }
            });

        // below zero: more was sold or returned than was ever issued
        return array_map(fn ($r) => $r + ['remaining' => $r['issue'] - $r['sold'] - $r['return'] - $r['lost']], $rows);
    }

    /** Attendance of a month and what the absent days would cost of the salary. Only a suggestion. */
    public static function attendance(int $userId, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month);
        $days = SellerAttendance::where('user_id', $userId)->whereBetween('date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString() . ' 23:59:59'])
            ->orderByDesc('date')->get();
        $count = fn (string $s) => $days->where('status', $s)->count();
        $plan = SellerPayPlan::forMonth($userId, $month);
        $salary = $plan?->hasSalary() ? (float) $plan->monthly_salary : 0.0;

        return ['days' => $days, 'present' => $count('present'), 'late' => $count('late'), 'absent' => $count('absent'),
            'suggested' => round($salary / $start->daysInMonth * $count('absent'), 2)];
    }

    /** Everyone who is, or has been, selling. */
    public static function sellers()
    {
        return User::where('role', User::ROLE_SELLER)
            ->orWhereIn('id', SellerEntry::query()->select('user_id'))
            ->orWhereIn('id', SellerPayPlan::query()->select('user_id'))
            ->orderBy('name')->get();
    }
}
