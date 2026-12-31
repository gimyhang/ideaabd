<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\IdeaInvoice;
use Illuminate\Support\Collection;

/**
 * A bill may print "previous due" and add it to its total. When that money is still owed on older bills in the books,
 * adding both up counts it twice. This works out, bill by bill, which part of "previous due" is already on older bills.
 *
 *  carried: the part of this bill's total that sits on older bills
 *  open:    what is still owed for this bill's own goods
 *  due:     what the bill shows as owed (its own, and the older dues still open)
 *
 * Money paid on a newer bill beyond its own goods settles the older bills, oldest first.
 */
final class CustomerDues
{
    /** @var array<int, array{carried: float, open: float, due: float}>|null */
    private static ?array $all = null;

    public static function forget(): void
    {
        self::$all = null;
    }

    /** One customer: the same name with the same number; without a number, the papers of that name that have none either. */
    public static function scope($query, ?string $name, ?string $phone, bool $anyPhone = false)
    {
        $name = trim((string) $name);
        $phones = self::phones($phone);
        if (! $phones) {
            return $query->where('customer_name', $name)
                ->when(! $anyPhone, fn ($q) => $q->where(fn ($w) => $w->whereNull('customer_phone')->orWhere('customer_phone', '')->orWhere('customer_phone', '—')));
        }

        return $query->whereIn('customer_phone', $phones)->when($name !== '', fn ($q) => $q->where('customer_name', $name));
    }

    /**
     * Bills of one customer, for a form where the number may be left out: a name alone is enough as long as
     * only one person has it.
     */
    public static function bills(?string $name, ?string $phone)
    {
        $all = fn () => IdeaInvoice::whereIn('type', ['invoice', 'challan']);
        $phones = self::phones($phone);
        $one = ! $phones && self::scope($all(), $name, null, true)->get(['customer_name', 'customer_phone'])
            ->map(fn ($d) => self::key($d->customer_name, $d->customer_phone))->unique()->count() === 1;

        return self::scope($all(), $name, $phone, $one);
    }

    public static function owedBy(?string $name, ?string $phone): float
    {
        return round((float) self::bills($name, $phone)->where('due_amount', '>', 0)->get()->sum(fn ($d) => self::open($d)), 2);
    }

    /** The ways one number may have been typed. */
    public static function phones(?string $phone): array
    {
        $raw = trim((string) $phone);
        if ($raw === '' || $raw === '—' || $raw === 'no_phone') {
            return [];
        }
        $local = ltrim((string) PhoneNormalizer::toLocal($raw), '+');

        return array_values(array_unique(array_filter([$raw, $local, $local !== '' ? '88' . $local : '', $local !== '' ? '+88' . $local : ''])));
    }

    /** Same customer, same key, however the number was typed. */
    public static function key(?string $name, ?string $phone): string
    {
        $phones = self::phones($phone);

        return trim((string) $name) . '___' . ($phones ? ($phones[1] ?? $phones[0]) : 'no_phone');
    }

    /** @return array<int, array{carried: float, open: float, due: float}> only the bills of customers who have a "previous due" */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $names = IdeaInvoice::whereIn('type', ['invoice', 'challan'])->where('previous_due', '>', 0)->distinct()->pluck('customer_name');
        $out = [];
        if ($names->isNotEmpty()) {
            $docs = IdeaInvoice::whereIn('type', ['invoice', 'challan'])->whereIn('customer_name', $names)->with('payments')->get();
            foreach ($docs->groupBy(fn ($d) => self::key($d->customer_name, $d->customer_phone)) as $group) {
                $out += self::work($group);
            }
        }

        return self::$all = $out;
    }

    public static function carried(IdeaInvoice $doc): float
    {
        return self::carriedById($doc->id);
    }

    public static function carriedById(int $id): float
    {
        return (float) (self::all()[$id]['carried'] ?? 0);
    }

    /** What is owed for this bill alone; adding these up never counts a taka twice. */
    public static function open(IdeaInvoice $doc): float
    {
        return isset(self::all()[$doc->id]) ? (float) self::all()[$doc->id]['open'] : (float) $doc->due_amount;
    }

    /** After a payment: the bills of this customer show what is really left. Returns the figure for the given bill, or null when none carries a due. */
    public static function refresh(IdeaInvoice $doc): ?float
    {
        self::forget();
        $docs = self::scope(IdeaInvoice::whereIn('type', ['invoice', 'challan']), $doc->customer_name, $doc->customer_phone)->with('payments')->get();
        if (! $docs->contains(fn ($d) => (float) $d->previous_due > 0)) {
            return null;
        }
        $figures = self::work($docs);
        foreach ($docs as $d) {
            $due = $figures[$d->id]['due'];
            if ($d->id !== $doc->id && abs($due - (float) $d->due_amount) > 0.004) {
                $d->forceFill(['due_amount' => $due, 'payment_status' => self::status((float) $d->grand_total, (float) $d->paid_amount, $due)])->saveQuietly();
            }
        }
        self::forget();

        return $figures[$doc->id]['due'] ?? null;
    }

    public static function status(float $total, float $paid, float $due): string
    {
        return $total > 0 && $due <= 0.004 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
    }

    /** @return array<int, array{carried: float, open: float, due: float}> */
    private static function work(Collection $docs): array
    {
        $docs = $docs->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
        $own = $carried = $open = [];
        foreach ($docs as $i => $doc) {
            $before = 0.0;
            for ($j = 0; $j < $i; $j++) {
                $old = $docs[$j];
                $paid = $old->payments->isEmpty() ? (float) $old->paid_amount
                    : (float) $old->payments->filter(fn ($p) => ! $doc->created_at || ! $p->created_at || $p->created_at <= $doc->created_at)->sum('amount');
                $before += $own[$j] - $paid;
            }
            $carried[$i] = round(min((float) $doc->previous_due, max(0.0, $before)), 2);
            $own[$i] = round((float) $doc->grand_total - $carried[$i], 2);
            $open[$i] = round($own[$i] - ($doc->payments->isEmpty() ? (float) $doc->paid_amount : (float) $doc->payments->sum('amount')), 2);
        }
        foreach ($open as $i => $left) {
            for ($j = 0, $extra = -$left; $extra > 0.004 && $j < $i; $j++) {
                $use = min($extra, max(0.0, $open[$j]));
                $open[$j] = round($open[$j] - $use, 2);
                $extra -= $use;
            }
            $open[$i] = max(0.0, $left);
        }
        $out = [];
        $older = 0.0;
        foreach ($docs as $i => $doc) {
            $out[$doc->id] = ['carried' => $carried[$i], 'open' => $open[$i], 'due' => round($open[$i] + min($carried[$i], $older), 2)];
            $older += $open[$i];
        }

        return $out;
    }
}
