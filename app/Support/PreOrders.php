<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Bill;
use App\Models\IdeaInvoice;
use App\Models\Order;
use App\Models\PosSale;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Book\Models\Book;

/**
 * Everybody who ordered before the goods had come, from the places a sale is written: online orders, the office's
 * own bills, the sellers' bills and the counter. An order and the bill made from it are one pre-order.
 *
 * Money on goods not yet handed over is an advance: it has come in, but the shop still owes the goods for it.
 */
final class PreOrders
{
    public const SOURCES = ['order' => Order::class, 'invoice' => IdeaInvoice::class, 'bill' => Bill::class, 'pos' => PosSale::class];

    public const SOURCE_WORDS = ['order' => 'অনলাইন অর্ডার', 'invoice' => 'অফিসের বিল', 'bill' => 'সেলার বিল', 'pos' => 'কাউন্টার'];

    /** state => the word on the page */
    public const STATES = ['late' => 'দেরি হয়েছে', 'noday' => 'তারিখ দেওয়া নেই', 'waiting' => 'অপেক্ষায়', 'sent' => 'পাঠানো হয়েছে', 'delivered' => 'ডেলিভারি হয়েছে', 'cancelled' => 'বাতিল'];

    /** the tabs of the page */
    public const TABS = ['open' => 'ডেলিভারি বাকি', 'late' => 'দেরি হয়েছে', 'noday' => 'তারিখ নেই', 'advance' => 'অগ্রিম দিয়েছেন', 'unpaid' => 'কিছু দেননি',
        'owed' => 'বই পেয়েছেন, টাকা বাকি', 'delivered' => 'ডেলিভারি হয়েছে', 'refund' => 'টাকা ফেরত দিতে হবে', 'all' => 'সব'];

    private const WORDS = '/প্রি\s*-?\s*অর্ডার|pre\s*-?\s*order/iu';

    /** A paid parcel that has waited this long without going out is worth a look. */
    private const SLOW_DAYS = 7;

    public static function ready(): bool
    {
        return SchemaCache::hasColumn('orders', 'is_preorder');
    }

    /** A new order takes the mark and the promised day from what is in it. */
    public static function stamp(Order $order): void
    {
        if (!self::ready() || $order->is_preorder !== null) {
            return;
        }
        $lines = $order->lineItems();
        $of = fn (string $type) => array_values(array_filter(array_map(fn ($l) => $l['type'] === $type ? $l['id'] : null, $lines)));
        $days = Book::withoutGlobalScopes()->whereIn('id', $of('book') ?: [0])->where('stock_status', 'pre_order')->get()->map(fn ($b) => self::releaseDay($b))
            ->concat(Product::whereIn('id', $of('product') ?: [0])->where('stock_status', 'pre_order')->get()->map(fn ($p) => $p->arrivalDay(now())));
        if ($days->isEmpty() && !collect($lines)->contains(fn ($l) => !empty($l['arrives']))) {
            return;
        }
        $order->is_preorder = true;
        // the parcel goes when its last piece is here
        $order->expected_on ??= $days->filter()->max();
    }

    /** The day a book still to come was promised for. */
    public static function releaseDay(Book $book): ?string
    {
        $day = $book->getAttribute('pre_order_release_date');

        return $day ? Carbon::parse($day)->toDateString() : null;
    }

    public static function find(string $key): ?Model
    {
        [$source, $id] = array_pad(explode('-', $key, 2), 2, '');
        $class = self::SOURCES[$source] ?? null;
        if ($class === PosSale::class) {
            return FairStall::ready() && ctype_digit($id) ? PosSale::where('is_preorder', true)->find((int) $id) : null;
        }
        $model = $class && ctype_digit($id) ? $class::find((int) $id) : null;
        // the bill of an online order: the order is the one that is kept
        if ($model instanceof IdeaInvoice && $model->reference_no && $order = Order::where('order_number', $model->reference_no)->first()) {
            return $order;
        }

        return $model instanceof IdeaInvoice && !in_array($model->type, ['invoice', 'challan'], true) || $model instanceof Bill && !$model->isSale() ? null : $model;
    }

    /** Every pre-order, the ones to be dealt with first. @return Collection<int, object> */
    public static function rows(): Collection
    {
        if (!self::ready()) {
            return collect();
        }
        $orders = Order::where('is_preorder', true)->get();
        $rank = ['late' => 0, 'noday' => 1, 'waiting' => 2, 'sent' => 3, 'delivered' => 4, 'cancelled' => 5];

        return $orders->map(fn ($o) => self::row('order', $o))
            ->concat(self::notOrders(IdeaInvoice::whereIn('type', ['invoice', 'challan']))->where('is_preorder', true)->get()->map(fn ($i) => self::row('invoice', $i)))
            ->concat(Bill::once()->where('is_preorder', true)->with('seller')->get()->map(fn ($b) => self::row('bill', $b)))
            ->concat(FairStall::ready() ? PosSale::where('is_preorder', true)->with('seller')->get()->map(fn ($s) => self::row('pos', $s)) : [])
            ->sort(fn ($a, $b) => [$rank[$a->state], $a->expected ?? '9999', $a->date] <=> [$rank[$b->state], $b->expected ?? '9999', $b->date])->values();
    }

    /** Bills that are not the bill of an online order. */
    private static function notOrders($query)
    {
        return $query->where(fn ($q) => $q->whereNull('reference_no')->orWhere('reference_no', '')
            ->orWhereNotIn('reference_no', Order::whereNotNull('order_number')->select('order_number')));
    }

    public static function row(string $source, Order|IdeaInvoice|Bill|PosSale $m): object
    {
        $pos = $source === 'pos';
        $order = $source === 'order';
        $dead = ($order && !OrderEffects::isLive($m)) || ($pos && $m->isVoided());
        $total = (float) match ($source) { 'order' => $m->total_amount, 'invoice' => $m->grand_total, 'bill', 'pos' => $m->total };
        $paid = $order ? $m->amountPaid() : ($pos ? ($dead ? 0.0 : $total) : (float) $m->paid_amount);   // the counter takes the whole price at once
        $expected = $m->expected_on ? Carbon::parse($m->expected_on)->toDateString() : null;
        $gone = $m->delivered_on || ($order && $m->status === 'delivered');
        $day = match ($source) { 'order', 'pos' => $m->created_at, 'invoice' => $m->invoice_date, 'bill' => $m->bill_date };
        $lines = self::lines($m);

        return (object) [
            'key' => "{$source}-{$m->id}", 'source' => $source, 'id' => $m->id,
            'no' => (string) match ($source) { 'order' => $m->order_number ?: $m->id, 'invoice' => $m->invoice_no, 'bill' => $m->bill_no, 'pos' => $m->receipt_no },
            'date' => $day ? Carbon::parse($day)->toDateString() : '', 'name' => (string) $m->customer_name, 'phone' => (string) $m->customer_phone,
            'address' => (string) $m->customer_address, 'seller' => $source === 'bill' || $pos ? $m->seller?->name : null,
            'lines' => $lines, 'copies' => array_sum(array_column($lines, 'qty')), 'total' => $total, 'paid' => $paid,
            'due' => $dead ? 0.0 : ($order ? $m->amountDue() : max(0.0, (float) $m->due_amount)),
            'expected' => $expected, 'delivered' => $m->delivered_on ? Carbon::parse($m->delivered_on)->toDateString() : null,
            'late_days' => !$gone && !$dead && $expected && $expected < today()->toDateString() ? (int) Carbon::parse($expected)->diffInDays(today()) : 0,
            'state' => match (true) {
                $dead                                 => 'cancelled',
                $gone                                 => 'delivered',
                $order && $m->status === 'shipped'    => 'sent',
                !$expected                            => 'noday',
                $expected < today()->toDateString()   => 'late',
                default                               => 'waiting',
            },
            'url' => match ($source) { 'order' => route('admin.ecommerce-orders.show', $m->id), 'invoice' => route('admin.accounting.invoices.show', $m->id), 'bill' => route('subadmin.bills.show', $m->id), 'pos' => route('admin.pos.receipt', $m->id) },
        ];
    }

    /** The goods, one row each: delivery fees and wrapping are not goods. @return list<array{id: ?int, type: string, title: string, qty: float}> */
    public static function lines(Order|IdeaInvoice|Bill|PosSale $m): array
    {
        $out = [];
        if ($m instanceof PosSale) {   // a counter bill can hold other books too, handed over at once
            foreach ((array) $m->items_json as $i) {
                if (!empty($i['preorder'])) {
                    $out[] = ['id' => $i['id'] ?? null, 'type' => 'book', 'title' => (string) $i['title'], 'qty' => (float) $i['quantity']];
                }
            }

            return $out;
        }
        if ($m instanceof Order) {
            foreach ($m->lineItems() as $l) {
                if ($l['type'] !== 'ebook') {
                    $out[] = ['id' => $l['id'], 'type' => $l['type'] ?? 'book', 'title' => $l['title'], 'qty' => (float) $l['qty']];
                }
            }

            return $out;
        }
        foreach ((array) $m->items as $i) {
            $title = trim((string) ($i['title'] ?? $i['name'] ?? ''));
            if ($title === '' || in_array(strtolower((string) ($i['item_type'] ?? '')), ['service', 'e-book', 'ebook'], true)) {
                continue;
            }
            $id = (int) ($i['book_id'] ?? 0);
            $out[] = ['id' => $id ?: null, 'type' => $id ? 'book' : 'other', 'title' => $title, 'qty' => (float) ($i['quantity'] ?? $i['qty'] ?? 1)];
        }

        return $out;
    }

    public static function inTab(object $row, string $tab): bool
    {
        $open = in_array($row->state, ['late', 'noday', 'waiting', 'sent'], true);

        return match ($tab) {
            'open'      => $open,
            'advance'   => $open && $row->paid > 0.004,
            'unpaid'    => $open && $row->paid <= 0.004,
            'owed'      => $row->state === 'delivered' && $row->due > 0.004,
            'refund'    => $row->state === 'cancelled' && $row->paid > 0.004,
            'late', 'noday', 'delivered' => $row->state === $tab,
            default     => true,
        };
    }

    /** What the pre-orders do to the accounts. @return array{open:int,late:int,held:float,collect:float,owed:float,refund:float} */
    public static function money(?Collection $rows = null): array
    {
        $rows ??= self::rows();
        $sum = fn (string $tab, string $field) => round((float) $rows->filter(fn ($r) => self::inTab($r, $tab))->sum($field), 2);

        return ['open' => $rows->filter(fn ($r) => self::inTab($r, 'open'))->count(), 'late' => $rows->where('state', 'late')->count(),
            'held' => $sum('open', 'paid'), 'collect' => $sum('open', 'due'), 'owed' => $sum('owed', 'due'), 'refund' => $sum('refund', 'paid')];
    }

    /** Which book how many people wait for. */
    public static function books(Collection $rows): Collection
    {
        $out = [];
        foreach ($rows->filter(fn ($r) => self::inTab($r, 'open')) as $row) {
            foreach ($row->lines as $l) {
                $key = $l['id'] ? "{$l['type']}:{$l['id']}" : 't:' . mb_strtolower($l['title']);
                $out[$key] ??= (object) ['key' => $key, 'title' => $l['title'], 'copies' => 0, 'people' => [], 'stock' => null];
                $out[$key]->copies += $l['qty'];
                $out[$key]->people[$row->key] = true;
            }
        }
        $ids = collect(array_keys($out))->filter(fn ($k) => str_starts_with($k, 'book:'))->map(fn ($k) => (int) substr($k, 5));
        $stock = Book::withoutGlobalScopes()->whereIn('id', $ids->all() ?: [0])->pluck('stock_quantity', 'id');
        foreach ($out as $key => $book) {
            $book->people = count($book->people);
            $book->stock = str_starts_with($key, 'book:') ? (int) ($stock[(int) substr($key, 5)] ?? 0) : null;
        }

        return collect($out)->sortByDesc('copies')->values();
    }

    public static function has(object $row, string $bookKey): bool
    {
        return collect($row->lines)->contains(fn ($l) => ($l['id'] ? "{$l['type']}:{$l['id']}" : 't:' . mb_strtolower($l['title'])) === $bookKey);
    }

    /**
     * Sales nobody has marked that look like pre-orders, with the reason. Only suggested: the administrator says yes or no.
     *
     * @return Collection<int, object>
     */
    public static function suggestions(int $limit = 200): Collection
    {
        if (!self::ready()) {
            return collect();
        }
        $dated = SchemaCache::hasColumn('books', 'pre_order_release_date');
        $books = Book::withoutGlobalScopes()->where(fn ($q) => $q->where('stock_status', 'pre_order')->when($dated, fn ($w) => $w->orWhereNotNull('pre_order_release_date')))
            ->get()->keyBy('id');
        $found = collect();
        $look = function (string $source, $models) use (&$found, $books) {
            foreach ($models as $m) {
                $row = self::row($source, $m);
                if ($row->state === 'cancelled') {
                    continue;
                }
                $day = null;
                $why = null;
                foreach ($row->lines as $l) {
                    $book = $l['type'] === 'book' && $l['id'] ? $books->get($l['id']) : null;
                    $release = $book ? self::releaseDay($book) : null;
                    if ($book && ($release ? $row->date < $release : $book->stock_status === 'pre_order')) {
                        $why = "“{$l['title']}” প্রি-অর্ডারের বই";
                        $day = max((string) $day, (string) $release) ?: null;
                    }
                }
                $notes = $source === 'order' ? [$m->admin_notes] : [$m->subject, $m->notes];
                if (!$why && preg_match(self::WORDS, implode(' ', array_filter($notes)) . ' ' . implode(' ', array_column($row->lines, 'title')))) {
                    $why = 'লেখায় “প্রি-অর্ডার” আছে';
                }
                $waited = (int) Carbon::parse($row->date ?: today())->diffInDays(today());
                if (!$why && $source === 'order' && $row->lines && $row->paid > 0.004 && $row->state !== 'delivered' && $m->status !== 'shipped' && $waited >= self::SLOW_DAYS) {
                    $why = 'টাকা দিয়েছেন, ' . Bn::num($waited) . ' দিনেও পাঠানো হয়নি';
                }
                if ($why) {
                    $found->push((object) ((array) $row + ['why' => $why, 'day' => $day]));
                }
            }
        };
        $look('order', Order::counted()->whereNull('is_preorder')->latest('id')->limit(2000)->get());
        $look('invoice', self::notOrders(IdeaInvoice::whereIn('type', ['invoice', 'challan']))->whereNull('is_preorder')->latest('id')->limit(1000)->get());
        $look('bill', Bill::once()->whereNull('is_preorder')->with('seller')->latest('id')->limit(1000)->get());

        return $found->sortByDesc('date')->take($limit)->values();
    }

    /** "প্রি-অর্ডার · আসবে ৫ জানুয়ারি ২০২৭", for a line in a list; null when it is none. */
    public static function tag(?Model $m): ?string
    {
        if (!$m || !$m->getAttribute('is_preorder')) {
            return null;
        }

        return 'প্রি-অর্ডার' . ($m->delivered_on || $m->getAttribute('status') === 'delivered' ? ' · ডেলিভারি হয়েছে' : ($m->expected_on ? ' · দেওয়ার তারিখ ' . Bn::date($m->expected_on) : ''));
    }
}
