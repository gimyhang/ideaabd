<?php

namespace App\Support;

use App\Models\PublisherPayment;
use App\Models\PublisherPurchase;
use App\Models\PublisherPurchaseItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Publisher\Models\Publisher;

/**
 * What the shop owes its suppliers. The list, one supplier's account, the payment form and the export all read their
 * figures here, so they always agree:
 *     opening + bills of the period − payments of the period = balance
 *     balance above zero = due, below zero = advance
 *
 * A supplier is a publisher (pub_7), a name on the bills (vendor_ABC Press; capitals and spaces do not matter),
 * or "none" for bills without a name. A payment on a bill belongs to the supplier of that bill.
 */
class SupplierLedger
{
    public const NONE = 'none';

    public const AGES = ['current' => '০–৩০ দিন', 'days_30' => '৩১–৬০ দিন', 'days_60' => '৬১–৯০ দিন', 'days_90p' => '৯০ দিনের বেশি'];

    public const TYPES = ['books' => 'বই', 'raw_materials' => 'কাগজ ও ছাপা', 'stationery' => 'স্টেশনারি', 'electronics' => 'ইলেকট্রনিকস', 'appliance' => 'গৃহস্থালি', 'grocery' => 'গ্রোসারি', 'other' => 'অন্যান্য'];

    private const NAME_SQL = "COALESCE(NULLIF(vendor_name, ''), supplier_name)";

    // ── who ────────────────────────────────────────────────────────────────

    /** One spelling for "ABC Press", "abc  press " and the like. */
    public static function norm(?string $name): string
    {
        $name = preg_replace(['/[\x{200B}-\x{200F}\x{FEFF}]/u', '/\s+/u'], ['', ' '], (string) $name) ?? (string) $name;
        if (class_exists(\Normalizer::class)) {
            $name = \Normalizer::normalize($name) ?: $name;
        }

        return mb_strtolower(trim($name));
    }

    /** The supplier behind a key of the address, or null when there is no such supplier. */
    public static function resolve(string $key): ?array
    {
        if (in_array($key, [self::NONE, 'vendor_', 'vendor_Unknown'], true)) {
            return ['key' => self::NONE, 'type' => 'vendor', 'pub_id' => null, 'vendor' => null, 'name' => 'নাম লেখা নেই', 'names' => []];
        }
        if (preg_match('/^pub_(\d+)$/', $key, $m)) {
            return self::publisher(Publisher::withTrashed()->find((int) $m[1]));
        }

        return str_starts_with($key, 'vendor_') ? self::byName(substr($key, 7)) : null;
    }

    /** By name: a supplier of its own first, else the publisher of that name. */
    public static function byName(?string $name): ?array
    {
        $norm = self::norm($name);
        if ($norm === '') {
            return null;
        }
        if ($names = self::spellings($norm)) {
            return ['key' => 'vendor_' . $names[0], 'type' => 'vendor', 'pub_id' => null, 'vendor' => $names[0], 'name' => $names[0], 'names' => $names];
        }

        return self::publisher(Publisher::where('name', trim((string) $name))->first());
    }

    private static function publisher(?Publisher $p): ?array
    {
        return $p ? ['key' => 'pub_' . $p->id, 'type' => 'publisher', 'pub_id' => (int) $p->id, 'vendor' => $p->name, 'name' => $p->name, 'names' => [$p->name],
            'phone' => $p->phone, 'address' => $p->address] : null;
    }

    /** Supplier names on bills and payments that are not a publisher's. */
    public static function vendorNames(): array
    {
        $seen = [];
        foreach (self::rawNames() as $name) {
            $seen[self::norm($name)] ??= trim($name);
        }
        unset($seen['']);
        sort($seen);

        return $seen;
    }

    private static function rawNames(): Collection
    {
        return PublisherPurchase::whereNull('publisher_id')->selectRaw(self::NAME_SQL . ' as n')->distinct()->pluck('n')
            ->merge(PublisherPayment::whereNull('publisher_id')->distinct()->pluck('vendor_name'))->filter()->unique()->values();
    }

    private static function spellings(string $norm): array
    {
        return self::rawNames()->filter(fn ($n) => self::norm($n) === $norm)->values()->all();
    }

    /** Suppliers for the payment form: key => name. */
    public static function choices(): array
    {
        $out = [];
        foreach (self::vendorNames() as $n) {
            $out['vendor_' . $n] = $n;
        }
        $taken = array_flip(array_map([self::class, 'norm'], $out));
        foreach (Publisher::orderBy('name')->pluck('name', 'id') as $id => $n) {
            $out['pub_' . $id] = isset($taken[self::norm($n)]) ? $n . ' (প্রকাশনী)' : $n;
        }
        asort($out);

        return $out;
    }

    /** Limits a query on bills to one supplier. */
    public static function billsOf($query, array $party)
    {
        if ($party['pub_id']) {
            return $query->where('publisher_id', $party['pub_id']);
        }
        $query->whereNull('publisher_id');

        return $party['key'] === self::NONE
            ? $query->whereRaw('(' . self::NAME_SQL . " IS NULL OR " . self::NAME_SQL . " = '')")
            : $query->whereIn(DB::raw(self::NAME_SQL), $party['names'] ?: [$party['vendor']]);
    }

    /** Limits a query on payments to those written on this supplier's own name. */
    public static function paymentsOf($query, array $party)
    {
        if ($party['pub_id']) {
            return $query->where('publisher_id', $party['pub_id']);
        }
        $query->whereNull('publisher_id');

        return $party['key'] === self::NONE
            ? $query->where(fn ($q) => $q->whereNull('vendor_name')->orWhere('vendor_name', ''))
            : $query->whereIn('vendor_name', $party['names'] ?: [$party['vendor']]);
    }

    /** Limits a query on payments to the money this supplier got: on its bills, or without a bill. */
    public static function paidTo($query, array $party)
    {
        return $query->where(fn ($w) => $w->whereIn('purchase_id', self::billsOf(PublisherPurchase::query(), $party)->select('id'))
            ->orWhere(fn ($own) => self::paymentsOf($own->whereDoesntHave('purchase'), $party)));
    }

    // ── figures ────────────────────────────────────────────────────────────

    /** Bills and payments, grouped by supplier. */
    private static function load(?array $party = null): array
    {
        $cols = ['id', 'purchase_no', 'publisher_memo_no', 'purchase_category', 'publisher_id', DB::raw(self::NAME_SQL . ' as party'), 'vendor_phone', 'vendor_address', 'purchase_date', 'due_date', 'grand_total', 'paid_amount', 'created_at'];
        $q = PublisherPurchase::query();
        $bills = ($party ? self::billsOf($q, $party) : $q)->orderBy('purchase_date')->orderBy('id')->toBase()->get($cols)->keyBy('id');

        $pcols = ['id', 'purchase_id', 'publisher_id', 'vendor_name', 'payment_no', 'payment_date', 'amount', 'payment_method', 'transaction_ref', 'note', 'recorded_by', 'created_at'];
        if (self::upgraded()) {
            array_push($pcols, 'batch_no', 'attachment');
        }
        $pays = PublisherPayment::query()->toBase();
        if ($party) {
            $ids = PublisherPurchase::query();
            $pays->where(fn ($w) => $w->whereIn('purchase_id', self::billsOf($ids, $party)->toBase()->select('id'))
                ->orWhere(fn ($own) => self::paymentsOf($own, $party)));
        }
        $pays = $pays->orderBy('payment_date')->orderBy('id')->get($pcols);

        // Written on this name, but for a bill of somebody else: it counts there
        $elsewhere = [];
        if ($party && ($other = $pays->pluck('purchase_id')->filter()->unique()->reject(fn ($id) => isset($bills[$id])))->isNotEmpty()) {
            $elsewhere = array_flip(PublisherPurchase::whereIn('id', $other->all())->pluck('id')->all());
        }

        $groups = [];
        $keyOf = fn ($pub, $name) => $pub ? 'pub_' . $pub : (($n = self::norm($name)) === '' ? self::NONE : 'v:' . $n);
        foreach ($bills as $b) {
            $b->key = $keyOf($b->publisher_id, $b->party);
            $b->date = substr((string) ($b->purchase_date ?: $b->created_at), 0, 10);
            $b->due_on = $b->due_date ? substr((string) $b->due_date, 0, 10) : null;
            $b->total = round((float) $b->grand_total, 2);
            $groups[$b->key]['bills'][] = $b;
        }
        foreach ($pays as $p) {
            if ($p->purchase_id && isset($elsewhere[$p->purchase_id])) {
                continue;
            }
            $bill = $bills[$p->purchase_id] ?? null;
            $p->bill = $bill;
            $p->date = substr((string) ($p->payment_date ?: $p->created_at), 0, 10);
            $p->sum = round((float) $p->amount, 2);
            $groups[$bill ? $bill->key : $keyOf($p->publisher_id, $p->vendor_name)]['pays'][] = $p;
        }

        return $groups;
    }

    /** One supplier's sums, and every line that makes them. */
    private static function figures(array $group, ?string $from, ?string $to): array
    {
        $bills = $group['bills'] ?? [];
        $pays = $group['pays'] ?? [];

        // Old bills can carry a paid amount with no payment behind it. What another bill was overpaid by explains some.
        $linked = [];
        foreach ($pays as $p) {
            if ($p->bill) {
                $linked[$p->bill->id] = ($linked[$p->bill->id] ?? 0) + $p->sum;
            }
        }
        $extra = array_sum(array_map(fn ($b) => max(0, ($linked[$b->id] ?? 0) - (float) $b->paid_amount), $bills));
        $lines = [];
        foreach ($bills as $b) {
            $lines[] = ['date' => $b->date, 'order' => 0, 'id' => $b->id, 'bill' => $b, 'pay' => null, 'debit' => $b->total, 'credit' => 0.0];
            $gap = round((float) $b->paid_amount - ($linked[$b->id] ?? 0), 2);
            $use = min(max(0, $gap), $extra);
            $extra -= $use;
            if (($gap = round($gap - $use, 2)) > 0) {
                $lines[] = ['date' => $b->date, 'order' => 1, 'id' => $b->id, 'bill' => $b, 'pay' => null, 'debit' => 0.0, 'credit' => $gap];
            }
        }
        foreach ($pays as $p) {
            $lines[] = ['date' => $p->date, 'order' => 1, 'id' => $p->id, 'bill' => $p->bill, 'pay' => $p, 'debit' => 0.0, 'credit' => $p->sum];
        }
        if ($to) {
            $lines = array_filter($lines, fn ($l) => $l['date'] <= $to);
        }
        usort($lines, fn ($a, $b) => [$a['date'], $a['order'], $a['id']] <=> [$b['date'], $b['order'], $b['id']]);

        $opening = $billed = $paid = 0.0;
        $left = [];
        $pool = 0.0;
        foreach ($lines as $l) {
            if ($from && $l['date'] < $from) {
                $opening += $l['debit'] - $l['credit'];
            } else {
                $billed += $l['debit'];
                $paid += $l['credit'];
            }
            if ($l['debit'] > 0) {
                $left[$l['bill']->id] = $l['bill']->total + ($left[$l['bill']->id] ?? 0);
            }
        }
        // Money on a bill goes to that bill; the rest covers the oldest bills first
        foreach ($lines as $l) {
            if ($l['credit'] <= 0) {
                continue;
            }
            $id = $l['bill']->id ?? null;
            $use = $id && isset($left[$id]) ? min($left[$id], $l['credit']) : 0.0;
            if ($use > 0) {
                $left[$id] = round($left[$id] - $use, 2);
            }
            $pool = round($pool + $l['credit'] - $use, 2);
        }
        $today = now()->toDateString();
        $asOf = $to && $to < $today ? $to : $today;
        $aging = array_fill_keys(array_keys(self::AGES), 0.0);
        $open = [];
        $overdue = $overdueSum = 0;
        foreach ($bills as $b) {
            if (! isset($left[$b->id])) {
                continue;
            }
            $use = min($pool, $left[$b->id]);
            $pool = round($pool - $use, 2);
            $left[$b->id] = round($left[$b->id] - $use, 2);
            if ($left[$b->id] <= 0) {
                continue;
            }
            $days = max(0, (int) Carbon::parse($b->date)->diffInDays(Carbon::parse($asOf)));
            $aging[\App\Http\Controllers\Admin\IdeaAccountingController::ageBucket($days)] += $left[$b->id];
            $late = $b->due_on && $b->due_on < $asOf;
            $overdue += $late ? 1 : 0;
            $overdueSum += $late ? $left[$b->id] : 0;
            $open[] = ['id' => $b->id, 'no' => $b->purchase_no, 'date' => $b->date, 'due_on' => $b->due_on, 'late' => (bool) $late, 'left' => $left[$b->id]];
        }
        $balance = round($opening + $billed - $paid, 2);

        return ['lines' => $lines, 'opening' => round($opening, 2), 'billed' => round($billed, 2), 'paid' => round($paid, 2), 'balance' => $balance,
            'due' => max(0.0, $balance), 'advance' => max(0.0, -$balance), 'left' => $left, 'open' => $open, 'aging' => array_map(fn ($v) => round($v, 2), $aging),
            'overdue_count' => $overdue, 'overdue_sum' => round($overdueSum, 2)];
    }

    private static function contact(array $group): array
    {
        $phone = $address = null;
        foreach ($group['bills'] ?? [] as $b) {      // the newest bill that has one wins
            $phone = trim((string) $b->vendor_phone) ?: $phone;
            $address = trim((string) $b->vendor_address) ?: $address;
        }

        return [$phone, $address];
    }

    /**
     * Every supplier with its figures.
     * $f: search, type (of its bills), state (due|overdue|advance|clear), age (bucket), sort (due|name|last|billed|paid), dir, from, to
     */
    public static function summaries(array $f = []): array
    {
        $from = $f['from'] ?? null;
        $to = $f['to'] ?? null;
        $groups = self::load();
        $pubs = Publisher::withTrashed()->whereIn('id', collect(array_keys($groups))->filter(fn ($k) => str_starts_with($k, 'pub_'))->map(fn ($k) => (int) substr($k, 4))->all())
            ->get(['id', 'name', 'phone', 'address'])->keyBy('id');
        $term = self::norm(Bn::latin($f['search'] ?? ''));

        $rows = [];
        foreach ($groups as $gk => $g) {
            $pubId = str_starts_with($gk, 'pub_') ? (int) substr($gk, 4) : null;
            $bills = $g['bills'] ?? [];
            $pays = $g['pays'] ?? [];
            $name = $pubId ? ($pubs[$pubId]->name ?? 'মুছে ফেলা প্রকাশনী')
                : ($gk === self::NONE ? 'নাম লেখা নেই' : trim((string) ($bills ? $bills[0]->party : $pays[0]->vendor_name)));
            [$phone, $address] = self::contact($g);
            $phone = $phone ?: ($pubId ? $pubs[$pubId]->phone ?? null : null);
            $address = $address ?: ($pubId ? $pubs[$pubId]->address ?? null : null);
            $types = array_values(array_unique(array_map(fn ($b) => $b->purchase_category ?: ($pubId ? 'books' : 'raw_materials'), $bills)));
            if (! empty($f['type']) && ! in_array($f['type'], $types, true)) {
                continue;
            }
            if ($term !== '') {
                $text = implode(' ', [$name, $phone, preg_replace('/\D/', '', Bn::latin($phone)), $address,
                    implode(' ', array_map(fn ($b) => $b->purchase_no . ' ' . $b->publisher_memo_no, $bills)),
                    implode(' ', array_map(fn ($p) => $p->payment_no . ' ' . $p->transaction_ref, $pays))]);
                if (! str_contains(self::norm(Bn::latin($text)), $term)) {
                    continue;
                }
            }
            $x = self::figures($g, $from, $to);
            if (! $x['lines'] || ($from && ! $x['billed'] && ! $x['paid'] && ! $x['balance'])) {
                continue;
            }
            $keep = match ($f['state'] ?? '') {
                'due' => $x['due'] > 0, 'overdue' => $x['overdue_count'] > 0, 'advance' => $x['advance'] > 0, 'clear' => $x['balance'] == 0.0, default => true,
            };
            if (! $keep || (! empty($f['age']) && ($x['aging'][$f['age']] ?? 0) <= 0)) {
                continue;
            }
            $rows[] = [
                'key' => $pubId ? $gk : ($gk === self::NONE ? self::NONE : 'vendor_' . $name),
                'party_type' => $pubId ? 'publisher' : 'vendor', 'publisher_id' => $pubId, 'vendor_name' => $gk === self::NONE ? null : $name,
                'name' => $name, 'phone' => $phone ?: '—', 'address' => $address ?: '—', 'category' => $types[0] ?? ($pubId ? 'books' : 'raw_materials'),
                'opening' => $x['opening'], 'total_billed' => $x['billed'], 'total_paid' => $x['paid'], 'current_due' => $x['due'], 'advance' => $x['advance'],
                'invoice_count' => count(array_filter($x['lines'], fn ($l) => $l['debit'] > 0 && (! $from || $l['date'] >= $from))),
                'overdue_count' => $x['overdue_count'], 'overdue_sum' => $x['overdue_sum'],
                'last_transaction' => Carbon::parse(end($x['lines'])['date']), 'aging' => $x['aging'],
            ];
        }

        $by = ['name' => 'name', 'last' => 'last_transaction', 'billed' => 'total_billed', 'paid' => 'total_paid'][$f['sort'] ?? ''] ?? null;
        $dir = ($f['dir'] ?? ($by === 'name' ? 'asc' : 'desc')) === 'asc' ? 1 : -1;
        usort($rows, fn ($a, $b) => ($dir * ($by ? $a[$by] <=> $b[$by] : [$a['current_due'], $a['advance']] <=> [$b['current_due'], $b['advance']])) ?: strcmp($a['name'], $b['name']));

        return $rows;
    }

    /** One supplier's account, line by line. */
    public static function statement(array $party, ?string $from = null, ?string $to = null): array
    {
        $group = array_values(self::load($party))[0] ?? [];
        $x = self::figures($group, $from, $to);
        [$phone, $address] = self::contact($group);
        $party['phone'] = $phone ?: ($party['phone'] ?? null);
        $party['address'] = $address ?: ($party['address'] ?? null);

        $items = PublisherPurchaseItem::whereIn('purchase_id', array_map(fn ($b) => $b->id, $group['bills'] ?? []))
            ->orderBy('id')->get(['purchase_id', 'item_name', 'book_title'])->groupBy('purchase_id');
        $people = User::whereIn('id', collect($group['pays'] ?? [])->pluck('recorded_by')->filter()->unique()->all())->pluck('name', 'id');
        $methods = PublisherPayment::paymentMethods();
        $open = array_column($x['open'], null, 'id');

        $entries = [];
        $balance = $x['opening'];
        foreach ($x['lines'] as $l) {
            if ($from && $l['date'] < $from) {
                continue;
            }
            $balance = round($balance + $l['debit'] - $l['credit'], 2);
            $p = $l['pay'];
            $batch = $p ? ($p->batch_no ?? null) : null;
            $at = $batch ? 'b:' . $batch . $l['date'] : count($entries);
            if (isset($entries[$at])) {          // the rest of the same payout
                $entries[$at]['credit'] = round($entries[$at]['credit'] + $l['credit'], 2);
                $entries[$at]['balance'] = $balance;
                $entries[$at]['bills'][] = $l['bill']->purchase_no ?? null;
                continue;
            }
            $names = $l['debit'] > 0 ? ($items[$l['bill']->id] ?? collect())->map(fn ($i) => trim((string) ($i->item_name ?: $i->book_title)))->filter()->values() : collect();
            $entries[$at] = [
                'date' => $l['date'], 'type' => $l['debit'] > 0 || ! $l['credit'] ? 'bill' : 'pay', 'bill_id' => $l['bill']->id ?? null, 'payment_id' => $p->id ?? null,
                'no' => $p ? ($batch ?: $p->payment_no) : $l['bill']->purchase_no, 'bills' => $p ? [$l['bill']->purchase_no ?? null] : [],
                'items' => $names->take(3)->implode(', ') . ($names->count() > 3 ? ' ও আরও ' . Bn::num($names->count() - 3) . 'টি' : ''),
                'method' => $p ? ($methods[$p->payment_method] ?? $p->payment_method) : null, 'ref' => $p->transaction_ref ?? null, 'note' => $p->note ?? null,
                'by' => $p ? ($people[$p->recorded_by] ?? null) : null, 'file' => (bool) ($p->attachment ?? null), 'legacy' => ! $p && $l['credit'] > 0,
                'left' => $l['debit'] > 0 ? ($open[$l['bill']->id]['left'] ?? 0) : 0, 'due_on' => $l['debit'] > 0 ? $l['bill']->due_on : null, 'late' => $open[$l['bill']->id ?? 0]['late'] ?? false,
                'debit' => $l['debit'], 'credit' => $l['credit'], 'balance' => $balance,
            ];
        }
        foreach ($entries as &$e) {
            $e['bills'] = array_values(array_unique(array_filter($e['bills'])));
        }
        unset($e, $x['lines'], $x['left']);

        return ['party' => $party, 'entries' => array_values($entries), 'voids' => self::voids($party)] + $x;
    }

    /** Payments that were removed, of one supplier or of all: the last 50. */
    public static function voids(?array $party = null): Collection
    {
        if (! SchemaCache::has('supplier_payment_voids')) {
            return collect();
        }
        $q = DB::table('supplier_payment_voids');
        $rows = ($party ? self::paymentsOf($q, $party) : $q)->orderByDesc('id')->limit(50)->get();
        $people = User::whereIn('id', $rows->pluck('deleted_by')->filter()->unique()->all())->pluck('name', 'id');

        return $rows->each(fn ($r) => $r->who = $people[$r->deleted_by] ?? '—');
    }

    // ── money going out ────────────────────────────────────────────────────

    /** The columns of migration 2026_12_31_000009 are there. */
    public static function upgraded(): bool
    {
        static $yes = false;

        return $yes = $yes ?: \Illuminate\Support\Facades\Schema::hasColumn('publisher_payments', 'submit_key');
    }

    /** Was this form saved already? */
    public static function saved(?string $submitKey): ?PublisherPayment
    {
        return $submitKey && self::upgraded() ? PublisherPayment::where('submit_key', $submitKey)->first() : null;
    }

    /**
     * Pay a supplier: one bill ($bill), or the oldest unpaid bills first; what is left stays as an advance.
     * $d: amount, date, method, ref, note, due_date, submit_key, attachment. Returns the rows written; the first is the voucher.
     *
     * @return Collection<int, PublisherPayment>
     */
    public static function pay(array $party, array $d, ?PublisherPurchase $bill = null): Collection
    {
        return DB::transaction(function () use ($party, $d, $bill) {
            // Locked: two people paying at once would both see the same due
            $bills = self::billsOf(PublisherPurchase::query(), $party)->where('payment_status', '!=', 'paid')
                ->when($bill, fn ($q) => $q->whereKey($bill->id))->orderBy('purchase_date')->orderBy('id')->lockForUpdate()->get();
            $write = function (float $amount, ?PublisherPurchase $b) use ($party, $d, &$rows) {
                $no = PublisherPayment::nextPaymentNo();
                $first = $rows->first();
                $rows->push(PublisherPayment::create([
                    'purchase_id' => $b?->id, 'publisher_id' => $party['pub_id'], 'vendor_name' => $party['key'] === self::NONE ? null : $party['name'],
                    'payment_no' => $no, 'payment_date' => $d['date'], 'amount' => $amount, 'payment_method' => $d['method'],
                    'transaction_ref' => $d['ref'] ?? null, 'note' => $d['note'] ?? null, 'recorded_by' => auth()->id(),
                ] + (self::upgraded() ? ['batch_no' => $first ? $first->batch_no : $no, 'submit_key' => $first ? null : ($d['submit_key'] ?? null), 'attachment' => $d['attachment'] ?? null] : [])));
            };

            $rows = collect();
            $rest = round((float) $d['amount'], 2);
            foreach ($bills as $b) {
                if (! $bill) {
                    $b->useAdvance();          // older money of this supplier first
                }
                $need = round((float) $b->due_amount, 2);
                $use = min($rest, $need);
                if ($use <= 0) {
                    continue;
                }
                $write($use, $b);
                $b->recalculate();
                $rest = round($rest - $use, 2);
            }
            if ($rest > 0) {
                $write($rest, null);
            }
            // The next date belongs to one bill: the oldest that still has money due
            if (! empty($d['due_date']) && ($next = $bills->first(fn ($b) => (float) $b->due_amount > 0))) {
                $next->update(['due_date' => $d['due_date']]);
            }

            return $rows;
        });
    }

    /** SQL of the voucher number: rows of one payout share it. */
    public static function voucherSql(): string
    {
        return self::upgraded() ? "COALESCE(NULLIF(batch_no, ''), payment_no)" : 'payment_no';
    }

    /** All rows of the voucher this payment belongs to. */
    public static function voucherRows(PublisherPayment $payment): Collection
    {
        return self::upgraded() && $payment->batch_no
            ? PublisherPayment::with('purchase')->where('batch_no', $payment->batch_no)->orderBy('id')->get()
            : collect([$payment->loadMissing('purchase')]);
    }

    /** Remove a voucher. What it was, who removed it and why stay in supplier_payment_voids. Returns its total. */
    public static function void(PublisherPayment $payment, ?string $reason): float
    {
        return DB::transaction(function () use ($payment, $reason) {
            $rows = self::voucherRows($payment);
            $total = round((float) $rows->sum('amount'), 2);
            if (SchemaCache::has('supplier_payment_voids')) {
                $bill = $rows->first(fn ($r) => $r->purchase)?->purchase;
                DB::table('supplier_payment_voids')->insert([
                    'payment_no' => $payment->batch_no ?: $payment->payment_no,
                    'publisher_id' => $payment->publisher_id ?: $bill?->publisher_id,
                    'vendor_name' => $payment->vendor_name ?: ($bill?->vendor_name ?: $bill?->supplier_name),
                    'bills' => mb_substr($rows->map(fn ($r) => $r->purchase?->purchase_no)->filter()->unique()->implode(', '), 0, 250) ?: null,
                    'payment_date' => $payment->payment_date?->toDateString(), 'amount' => $total, 'payment_method' => $payment->payment_method,
                    'reason' => $reason ? mb_substr($reason, 0, 250) : null, 'data' => json_encode($rows->map(fn ($r) => $r->attributesToArray())->all(), JSON_UNESCAPED_UNICODE),
                    'deleted_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            foreach ($rows as $r) {
                $r->delete();
            }
            PublisherPurchase::whereIn('id', $rows->pluck('purchase_id')->filter()->unique()->all())->lockForUpdate()->get()->each->recalculate();

            return $total;
        });
    }

    /** A bill is being removed, the money already paid on it is not: it becomes this supplier's advance. Returns how much. */
    public static function keepPayments(PublisherPurchase $bill): float
    {
        $kept = 0.0;
        foreach ($bill->payments()->get() as $p) {
            $p->update(['purchase_id' => null, 'publisher_id' => $p->publisher_id ?: $bill->publisher_id,
                'vendor_name' => $p->vendor_name ?: ($bill->vendor_name ?: $bill->supplier_name),
                'note' => trim($p->note . ' [বিল ' . $bill->purchase_no . ' মোছা হয়েছে, টাকা অগ্রিম]')]);
            $kept += (float) $p->amount;
        }

        return round($kept, 2);
    }

    /** Correct a supplier's name on all of its bills and payments; an existing name joins the two accounts. */
    public static function rename(array $party, string $name): void
    {
        DB::transaction(function () use ($party, $name) {
            self::paymentsOf(PublisherPayment::query(), $party)->update(['vendor_name' => $name]);
            self::billsOf(PublisherPurchase::withTrashed(), $party)->update(['vendor_name' => $name, 'supplier_name' => $name]);
            if (SchemaCache::has('supplier_payment_voids')) {
                self::paymentsOf(DB::table('supplier_payment_voids'), $party)->update(['vendor_name' => $name]);
            }
        });
    }

    // ── small helpers ──────────────────────────────────────────────────────

    /** The first Bangladeshi mobile number in a text, as 8801XXXXXXXXX. */
    public static function mobile(?string $text): ?string
    {
        foreach (preg_split('/[,;\/|\n]+/u', Bn::latin($text)) ?: [] as $part) {
            if (preg_match('/^(?:00)?(?:88)?(01[3-9]\d{8})/', preg_replace('/\D/', '', $part), $m)) {
                return '88' . $m[1];
            }
        }

        return null;
    }

    /** Quick periods of the filter. The fiscal year is 1 July – 30 June, the week starts on Saturday. */
    public static function period(string $period): ?array
    {
        $d = now()->startOfDay();
        $fy = $d->copy()->month(7)->day(1);
        if ($d->month < 7) {
            $fy->subYear();
        }
        [$a, $b] = match ($period) {
            'today'      => [$d, $d],
            'yesterday'  => [$d->copy()->subDay(), $d->copy()->subDay()],
            'week'       => [$d->copy()->startOfWeek(Carbon::SATURDAY), $d],
            'month'      => [$d->copy()->startOfMonth(), $d],
            'last_month' => [$d->copy()->subMonthNoOverflow()->startOfMonth(), $d->copy()->subMonthNoOverflow()->endOfMonth()],
            'd30'        => [$d->copy()->subDays(29), $d],
            'd90'        => [$d->copy()->subDays(89), $d],
            'fy'         => [$fy, $d],
            default      => [null, null],
        };

        return $a ? [$a->toDateString(), $b->toDateString()] : null;
    }
}
