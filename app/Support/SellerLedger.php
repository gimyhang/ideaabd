<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Order;
use App\Models\SellerAttendance;
use App\Models\SellerCollection;
use App\Models\SellerEntry;
use App\Models\SellerMonthClose;
use App\Models\SellerPayout;
use App\Models\SellerPayPlan;
use App\Models\SellerStockEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\Book\Models\Book;

/** Income and expense of the sales representatives. */
class SellerLedger
{
    /** Figures that add up over months, in the order of the report. */
    public const SUMS = ['sales', 'online', 'pos', 'collected', 'due', 'cost', 'uncosted', 'expense', 'handover', 'salary', 'commission', 'bonus', 'earned',
        'advance', 'deduction', 'reimburse', 'paid', 'payable', 'profit'];

    public const NO_ADJUSTMENTS = ['advance' => 0.0, 'deduction' => 0.0, 'reimburse' => 0.0];

    /** False until the database update has run, so the older seller pages keep working in between. */
    public static function ready(): bool
    {
        return SchemaCache::has('seller_entries') && SchemaCache::has('seller_month_closes') && SellerMoney::ready();
    }

    public static function closed(string $month): ?SellerMonthClose
    {
        return self::ready() ? SellerMonthClose::where('month', $month)->first() : null;
    }

    /** What changes a month's payable besides salary and commission. @return array<string, array{advance: float, deduction: float, reimburse: float}> by Y-m */
    public static function adjustmentsByMonth(int $userId): array
    {
        $out = [];
        if (!self::ready()) {
            return $out;
        }
        $rows = SellerEntry::approved()->where('user_id', $userId)
            ->where(fn ($q) => $q->whereIn('kind', ['advance', 'deduction'])->orWhere(fn ($e) => $e->where('kind', 'expense')->where('source', 'own')))
            ->toBase()->selectRaw('month, kind, SUM(amount) AS total')->groupBy('month', 'kind')->get();
        foreach ($rows as $row) {
            $out[$row->month] ??= self::NO_ADJUSTMENTS;
            $out[$row->month][$row->kind === 'expense' ? 'reimburse' : $row->kind] = round((float) $row->total, 2);
        }

        return $out;
    }

    /** One representative, one month. */
    public static function month(int $userId, string $month): array
    {
        return self::months($userId, [$month])[$month];
    }

    /** One representative, several months. A closed month comes from its snapshot; only payments can still move. */
    public static function months(int $userId, array $months): array
    {
        $history = SellerPayPlan::history($userId);
        $closes = SellerMonthClose::whereIn('month', $months)->get()->keyBy('month');
        $paid = SellerPayout::live()->where('user_id', $userId)->whereIn('month', $months)->selectRaw('month, SUM(amount) AS paid')->groupBy('month')->pluck('paid', 'month');
        $adjust = self::adjustmentsByMonth($userId);

        $out = [];
        foreach ($months as $month) {
            $kept = $closes->get($month)?->snapshot[$userId]['figures'] ?? null;
            // older than the history goes: worked out on its own
            $pay = $history[$month] ?? ($kept ? null : SellerPayPlan::forMonth($userId, $month)?->monthSummary($month));
            // JSON gives whole numbers back as integers
            $f = $kept ? array_map('floatval', $kept) + ['online' => 0.0, 'pos' => 0.0] : self::compute($userId, $month, $pay) + ($adjust[$month] ?? self::NO_ADJUSTMENTS);
            $f['paid'] = (float) ($paid[$month] ?? 0);
            $f['carry'] = (float) ($pay['carry'] ?? 0);
            $f['payable'] = $history[$month]['due'] ?? round($f['earned'] + $f['reimburse'] - $f['advance'] - $f['deduction'] - $f['paid'], 2);
            // an advance is money paid early, not a cost of its own
            $f['profit'] = round($f['sales'] + $f['online'] + $f['pos'] - $f['cost'] - $f['expense'] - ($f['earned'] - $f['deduction']), 2);
            $out[$month] = $f;
        }

        return $out;
    }

    private static function compute(int $userId, string $month, ?array $pay): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month);
        $days = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
        $bills = Bill::sales()->where('seller_id', $userId)->inMonth($month);
        $sums = (clone $bills)->toBase()->selectRaw('COALESCE(SUM(total), 0) AS sales, COALESCE(SUM(due_amount), 0) AS due')->first();
        $money = SellerCollection::where('seller_id', $userId)->between(...$days)->toBase()->selectRaw('kind, SUM(amount) AS total')->groupBy('kind')->pluck('total', 'kind');

        $sold = [];
        (clone $bills)->select(['id', 'items'])->chunkById(500, function ($chunk) use (&$sold) {
            foreach ($chunk as $bill) {
                foreach ((array) $bill->items as $item) {
                    $id = (int) ($item['book_id'] ?? 0);
                    $sold[$id] = ($sold[$id] ?? 0) + max(0, (int) ($item['quantity'] ?? $item['qty'] ?? 1));
                }
            }
        });
        // copies sold online count with the month's orders
        $orderIds = SellerCollection::where('seller_id', $userId)->where('kind', 'order')->where('amount', '>', 0)->between(...$days)->pluck('order_id');
        foreach (Order::whereIn('id', $orderIds->all() ?: [0])->get() as $order) {
            foreach ($order->lineItems() as $item) {
                if ($item['type'] !== 'ebook') {
                    $sold[(int) $item['id']] = ($sold[(int) $item['id']] ?? 0) + $item['qty'];
                }
            }
        }
        $counter = SellerCollection::where('seller_id', $userId)->where('kind', 'pos')->where('amount', '>', 0)->between(...$days)->pluck('pos_sale_id');
        if (\App\Support\SchemaCache::hasColumn('pos_sales', 'exchange_of')) {
            // an exchange can bring no money and still move copies
            $counter = $counter->merge(\App\Models\PosSale::ofSellers($userId, ...$days)->whereNotNull('exchange_of')->pluck('id'))->unique()->values();
        }
        if ($counter->isNotEmpty()) {
            foreach ($counter->chunk(500) as $chunk) {
                foreach (\App\Models\PosSale::whereIn('id', $chunk)->get() as $sale) {
                    foreach ((array) $sale->items_json as $item) {
                        if (!empty($item['preorder'])) {
                            continue;   // costs nothing until it is handed over
                        }
                        $sold[(int) ($item['id'] ?? 0)] = ($sold[(int) ($item['id'] ?? 0)] ?? 0) + (int) ($item['quantity'] ?? 1);
                    }
                }
            }
        }
        if (\App\Support\SchemaCache::hasColumn('pos_sales', 'delivered_on')) {
            foreach (\App\Models\PosSale::ofSellers($userId)->where('is_preorder', true)->whereNotNull('delivered_on')->where('delivered_on', '>=', $days[0])->where('delivered_on', '<=', $days[1] . ' 23:59:59')->pluck('items_json') as $items) {
                foreach ((array) $items as $item) {
                    if (!empty($item['preorder'])) {
                        $sold[(int) ($item['id'] ?? 0)] = ($sold[(int) ($item['id'] ?? 0)] ?? 0) + (int) ($item['quantity'] ?? 1);
                    }
                }
            }
        }
        // a counter sale of a closed month, undone or moved to somebody else now: its books are not this seller's cost any more
        $undone = SellerCollection::where('seller_id', $userId)->where('kind', 'pos')->where('amount', '<', 0)->between(...$days)->pluck('pos_sale_id');
        foreach (\App\Models\PosSale::whereIn('id', $undone->all() ?: [0])->whereNotIn('id', $counter->all() ?: [0])->get() as $sale) {
            if (!$sale->isVoided() && (int) $sale->seller_id === $userId || $sale->exchange_of) {
                continue;
            }
            foreach ((array) $sale->items_json as $item) {
                if (empty($item['preorder']) || $sale->delivered_on) {
                    $sold[(int) ($item['id'] ?? 0)] = ($sold[(int) ($item['id'] ?? 0)] ?? 0) - (int) ($item['quantity'] ?? 1);
                }
            }
        }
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

        return [
            // a return on a bill of a closed month is taken off here (sale_drop is below zero)
            'sales'      => round((float) $sums->sales + (float) ($money['sale_drop'] ?? 0), 2),
            'online'     => round((float) ($money['order'] ?? 0), 2),
            'pos'        => round((float) ($money['pos'] ?? 0), 2),      // at the shop's counter
            'collected'  => round((float) ($money['payment'] ?? 0), 2),
            'due'        => (float) $sums->due,
            'cost'       => round($cost, 2),
            'uncosted'   => max(0, $uncosted),
            'expense'    => round((float) $entries->where('kind', 'expense')->sum('amount'), 2),
            'handover'   => round((float) $entries->where('kind', 'handover')->sum('amount'), 2),
            'salary'     => (float) ($pay['salary'] ?? 0),
            'commission' => (float) ($pay['commission'] ?? 0),
            'bonus'      => (float) ($pay['bonus'] ?? 0),
            'earned'     => (float) ($pay['total'] ?? 0),
        ];
    }

    /**
     * Sales cash the representative should still be holding at the end of a day: cash collected on their invoices (of everyone, without an id),
     * less what the office has received and what they spent from it. bKash, Nagad and card payments are not cash in hand.
     */
    public static function cashInHand(?int $userId, ?Carbon $until = null): float
    {
        $until = ($until ?? now())->copy()->endOfDay();
        $cash = (float) SellerCollection::payments()->cash()->when($userId, fn ($q) => $q->where('seller_id', $userId))->where('paid_on', '<=', $until)->sum('amount');
        $out = (float) SellerEntry::approved()->when($userId, fn ($q) => $q->where('user_id', $userId))->where('entry_date', '<=', $until)->outOfSalesCash()->sum('amount');

        return round($cash - $out, 2);
    }

    /** Why this expense goes beyond what the seller may spend in a month, or null. */
    public static function overExpense(int $userId, string $month, float $amount): ?string
    {
        $limit = SellerRules::get($userId, 'expense_limit');
        if (!is_numeric($limit)) {
            return null;
        }
        $spent = (float) SellerEntry::where('user_id', $userId)->where('kind', 'expense')->where('month', $month)->whereIn('status', ['pending', 'approved'])->sum('amount');

        return $spent + $amount > (float) $limit + 0.004 ? 'মাসে খরচের সীমা ৳' . Bn::num($limit) . '। এ মাসে লেখা হয়েছে ৳' . Bn::num($spent) . '।' : null;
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
        Bill::sales()->where('seller_id', $userId)->where('bill_date', '>=', $from->toDateString())->select(['id', 'items', 'bill_date'])
            ->chunkById(500, function ($chunk) use (&$rows) {
                foreach ($chunk as $bill) {
                    foreach ((array) $bill->items as $item) {
                        $id = (int) ($item['book_id'] ?? 0);
                        if (isset($rows[$id]) && $bill->bill_date->gte($rows[$id]['since'])) {
                            $rows[$id]['sold'] += max(0, (int) ($item['quantity'] ?? $item['qty'] ?? 1));
                        }
                    }
                }
            });

        // below zero: more was sold or returned than was ever issued
        return array_map(fn ($r) => $r + ['remaining' => $r['issue'] - $r['sold'] - $r['return'] - $r['lost']], $rows);
    }

    /** Attendance of a month, what the absent days cost and what the allowance comes to. Written into the account by the administrator; what is there already is left out. */
    public static function attendance(int $userId, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month);
        $days = SellerAttendance::where('user_id', $userId)->whereBetween('date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString() . ' 23:59:59'])
            ->orderByDesc('date')->get();
        $count = fn (string $s) => $days->where('status', $s)->count();
        $plan = SellerPayPlan::forMonth($userId, $month);
        $written = fn (string $kind, array $where) => (float) SellerEntry::where('user_id', $userId)->where('kind', $kind)->where('month', $month)->where('status', 'approved')->where($where)->sum('amount');

        return ['days' => $days, 'present' => $count('present'), 'late' => $count('late'), 'absent' => $count('absent'),
            'suggested' => max(0.0, round(($plan?->dayRate($month) ?? 0.0) * $count('absent') - $written('deduction', ['category' => 'absent']), 2)),
            'allowance' => max(0.0, round((float) ($plan?->daily_allowance ?? 0) * ($count('present') + $count('late')) - $written('expense', ['note' => self::ALLOWANCE]), 2))];
    }

    /** the note of an allowance line, by which it is known again */
    public const ALLOWANCE = 'নিয়োগপত্রের দৈনিক ভাতা';

    /** Everyone who is, or has been, selling. A deleted account stays while there is money or a plan in its name. */
    public static function sellers()
    {
        return User::withTrashed()->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('role', User::ROLE_SELLER)->whereNull('deleted_at'))
            ->orWhereIn('id', SellerEntry::query()->select('user_id'))
            ->orWhereIn('id', SellerPayPlan::query()->select('user_id'))
            ->orWhereIn('id', SellerPayout::query()->whereNotNull('user_id')->select('user_id'))
            ->orWhere(fn ($w) => $w->whereIn('id', \App\Support\CashFigures::sellerIds())->whereIn('id', Bill::sales()->whereNotNull('seller_id')->select('seller_id'))))
            ->orderBy('name')->get();
    }

    /** Administrators and office workers who wrote bills in their own name: their sales are the shop's, their cash is in the office. */
    public static function officePeople()
    {
        return User::withTrashed()->whereIn('id', Bill::sales()->whereNotNull('seller_id')->select('seller_id'))
            ->whereNotIn('id', self::sellers()->modelKeys())->orderBy('name')->get();
    }
}
