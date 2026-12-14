<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Consignment;
use App\Models\ConsignmentEvent;
use App\Models\ConsignmentItem;
use App\Models\IdeaInvoice;
use App\Models\IdeaInvoicePayment;
use App\Support\BanglaText;
use App\Support\BookStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Book\Models\Book;

/**
 * Consignment (কনসাইনমেন্ট): books left with a shop that pays only for what it sells.
 *  send   → copies leave our stock and sit "with the shop"
 *  sold   → the shop reports sales: an invoice for those copies at list price less commission
 *           (so the amount shows in the customer ledger and can be collected like any bill)
 *  return → unsold copies come back into stock
 */
class ConsignmentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', 'open');

        $list = Consignment::query()->with('items')
            ->when(in_array($status, ['open', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->latest('sent_date')->latest('id')
            ->get()
            ->filter(function (Consignment $c) use ($search) {
                if ($search === '') return true;
                $hay = BanglaText::fold($c->consignment_no . ' ' . $c->party_name . ' ' . $c->party_phone . ' ' . $c->items->pluck('title')->implode(' '));
                foreach (BanglaText::words($search) as $w) {
                    if (! str_contains($hay, $w)) return false;
                }
                return true;
            })->values();

        $open = Consignment::with('items')->where('status', 'open')->get();
        $totals = [
            'parties'    => $open->pluck('party_name')->unique()->count(),
            'left'       => $open->sum(fn ($c) => $c->summary()['left']),
            'left_value' => $open->sum(fn ($c) => $c->summary()['left_value']),
        ];

        return view('admin.consignments.index', compact('list', 'search', 'status', 'totals'));
    }

    public function create(): View
    {
        $parties = Consignment::query()->select('party_name', 'party_phone', 'party_address', 'commission_percent')
            ->latest('id')->get()->unique('party_name')->take(50)->values();

        return view('admin.consignments.create', compact('parties'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'party_name'          => 'required|string|max:150',
            'party_phone'         => 'nullable|string|max:40',
            'party_address'       => 'nullable|string|max:255',
            'sent_date'           => 'required|date',
            'commission_percent'  => 'required|numeric|min:0|max:90',
            'note'                => 'nullable|string|max:1000',
            'items'               => 'required|array|min:1|max:300',
            'items.*.book_id'     => 'nullable|integer',
            'items.*.title'       => 'required|string|max:255',
            'items.*.unit_price'  => 'required|numeric|min:0|max:1000000',
            'items.*.qty'         => 'required|integer|min:1|max:100000',
        ], [
            'party_name.required' => 'দোকান / প্রতিষ্ঠানের নাম দিন।',
            'items.required'      => 'অন্তত একটি বই যোগ করুন।',
            'items.min'           => 'অন্তত একটি বই যোগ করুন।',
        ]);

        $c = DB::transaction(function () use ($data) {
            $c = Consignment::create([
                'consignment_no'     => Consignment::nextNumber(),
                'party_name'         => trim($data['party_name']),
                'party_phone'        => $data['party_phone'] ?? null,
                'party_address'      => $data['party_address'] ?? null,
                'sent_date'          => $data['sent_date'],
                'commission_percent' => (float) $data['commission_percent'],
                'note'               => $data['note'] ?? null,
                'status'             => 'open',
                'created_by'         => auth()->id(),
            ]);

            // the same book twice in the list is one line
            $lines = [];
            foreach ($data['items'] as $row) {
                $bookId = ! empty($row['book_id']) && Book::whereKey($row['book_id'])->exists() ? (int) $row['book_id'] : null;
                $key = $bookId ? 'b' . $bookId : 't' . mb_strtolower(trim($row['title']));
                if (isset($lines[$key])) { $lines[$key]['qty'] += (int) $row['qty']; continue; }
                $lines[$key] = ['book_id' => $bookId, 'title' => trim($row['title']), 'unit_price' => round((float) $row['unit_price'], 2), 'qty' => (int) $row['qty']];
            }

            $log = [];
            foreach ($lines as $l) {
                $item = $c->items()->create(['book_id' => $l['book_id'], 'title' => $l['title'], 'unit_price' => $l['unit_price'], 'qty_sent' => $l['qty']]);
                if ($l['book_id']) {
                    BookStock::move($l['book_id'], -$l['qty'], 'consignment_out', 'Consignment', $c->id, "কনসাইনমেন্ট {$c->consignment_no} → {$c->party_name}");
                }
                $log[] = ['item_id' => $item->id, 'title' => $l['title'], 'qty' => $l['qty'], 'price' => $l['unit_price']];
            }
            $this->event($c, 'sent', $data['sent_date'], $log, collect($log)->sum(fn ($l) => $l['qty'] * $l['price']));

            return $c;
        });

        return redirect()->route('admin.consignments.show', $c)->with('success', "কনসাইনমেন্ট {$c->consignment_no} তৈরি হয়েছে, স্টক থেকে বই কমেছে।");
    }

    public function show(Consignment $consignment): View
    {
        $consignment->load(['items', 'events.invoice']);

        return view('admin.consignments.show', ['c' => $consignment, 's' => $consignment->summary()]);
    }

    /** The shop reports what it sold: bill it (list price less commission). */
    public function sold(Request $request, Consignment $consignment): RedirectResponse
    {
        $data = $this->lines($request, $consignment, 'sold');

        $invoice = DB::transaction(function () use ($consignment, $data) {
            $items = [];
            $log = [];
            $total = 0.0;
            foreach ($data['lines'] as [$item, $qty]) {
                $net = $consignment->netPrice((float) $item->unit_price);
                $items[] = [
                    'title' => $item->title, 'author_name' => '', 'item_type' => 'Book (Paperback)', 'unit' => 'Copy',
                    'book_id' => $item->book_id, 'quantity' => $qty, 'regular_price' => (float) $item->unit_price,
                    'discount_percent' => (float) $consignment->commission_percent, 'price' => $net, 'subtotal' => round($net * $qty, 2),
                ];
                $total += round($net * $qty, 2);
                $item->increment('qty_sold', $qty);
                $log[] = ['item_id' => $item->id, 'title' => $item->title, 'qty' => $qty, 'price' => $net];
            }
            $total = round($total, 2);

            $invoice = IdeaInvoice::create([
                'invoice_no'       => IdeaInvoice::nextNumber('invoice', 'books'),
                'type'             => 'invoice',
                'sales_category'   => 'books',
                'subject'          => "কনসাইনমেন্ট {$consignment->consignment_no}: বিক্রির হিসাব",
                'reference_no'     => $consignment->consignment_no,
                'customer_name'    => $consignment->party_name,
                'customer_phone'   => $consignment->party_phone,
                'customer_address' => $consignment->party_address,
                'invoice_date'     => $data['date'],
                'items'            => $items,
                'subtotal'         => $total,
                'discount'         => 0,
                'tax'              => 0,
                'grand_total'      => $total,
                'paid_amount'      => 0,
                'due_amount'       => $total,
                'payment_method'   => $data['method'] ?: 'cash',
                'payment_status'   => 'unpaid',
                'notes'            => "কমিশন {$consignment->commission_percent}% বাদে। " . ($data['note'] ?? ''),
                'created_by'       => IdeaInvoicePayment::actorId(),
            ]);
            if ($data['paid'] > 0) {
                IdeaInvoicePayment::record($invoice, [
                    'payment_date' => $data['date'], 'amount' => min($data['paid'], $total),
                    'payment_method' => $data['method'] ?: 'cash', 'note' => 'কনসাইনমেন্ট বিক্রির টাকা',
                ], IdeaInvoicePayment::actorId());
            }
            $invoice->recalculatePayments();

            $this->event($consignment, 'sold', $data['date'], $log, $total, $invoice->id, $data['note']);
            $this->closeIfDone($consignment);

            return $invoice;
        });

        return redirect()->route('admin.consignments.show', $consignment)
            ->with('success', "বিক্রির বিল #{$invoice->invoice_no} তৈরি হয়েছে (৳" . number_format((float) $invoice->grand_total, 2) . ').');
    }

    /** Unsold copies come back into stock. */
    public function returned(Request $request, Consignment $consignment): RedirectResponse
    {
        $data = $this->lines($request, $consignment, 'returned');

        DB::transaction(function () use ($consignment, $data) {
            $log = [];
            foreach ($data['lines'] as [$item, $qty]) {
                $item->increment('qty_returned', $qty);
                if ($item->book_id) {
                    BookStock::move((int) $item->book_id, $qty, 'consignment_return', 'Consignment', $consignment->id, "কনসাইনমেন্ট {$consignment->consignment_no} থেকে ফেরত");
                }
                $log[] = ['item_id' => $item->id, 'title' => $item->title, 'qty' => $qty, 'price' => (float) $item->unit_price];
            }
            $this->event($consignment, 'returned', $data['date'], $log, collect($log)->sum(fn ($l) => $l['qty'] * $l['price']), null, $data['note']);
            $this->closeIfDone($consignment);
        });

        return redirect()->route('admin.consignments.show', $consignment)->with('success', 'ফেরত বই স্টকে যোগ হয়েছে।');
    }

    /** Close by hand (e.g. the shop lost copies — write them off as sold first) or open again. */
    public function toggle(Consignment $consignment): RedirectResponse
    {
        $consignment->update(['status' => $consignment->status === 'open' ? 'closed' : 'open']);

        return back()->with('success', $consignment->status === 'open' ? 'আবার খোলা হলো।' : 'কনসাইনমেন্ট বন্ধ হলো।');
    }

    /** qty[item_id] => n, checked against copies still with the shop. */
    private function lines(Request $request, Consignment $c, string $type): array
    {
        $data = $request->validate([
            'date'   => 'required|date',
            'qty'    => 'required|array',
            'qty.*'  => 'nullable|integer|min:0|max:100000',
            'paid'   => 'nullable|numeric|min:0',
            'method' => 'nullable|string|max:40',
            'note'   => 'nullable|string|max:255',
        ]);
        $items = $c->items()->get()->keyBy('id');
        $lines = [];
        foreach ($data['qty'] as $id => $qty) {
            $qty = (int) $qty;
            if ($qty <= 0) continue;
            $item = $items->get((int) $id);
            if (! $item) continue;
            if ($qty > $item->left()) {
                throw ValidationException::withMessages(['qty' => "‘{$item->title}’ দোকানে আছে মাত্র {$item->left()} কপি।"]);
            }
            $lines[] = [$item, $qty];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['qty' => $type === 'sold' ? 'কয় কপি বিক্রি হয়েছে লিখুন।' : 'কয় কপি ফেরত এসেছে লিখুন।']);
        }

        return ['lines' => $lines, 'date' => $data['date'], 'paid' => round((float) ($data['paid'] ?? 0), 2), 'method' => $data['method'] ?? null, 'note' => $data['note'] ?? null];
    }

    private function event(Consignment $c, string $type, string $date, array $lines, float $amount, ?int $invoiceId = null, ?string $note = null): void
    {
        ConsignmentEvent::create([
            'consignment_id' => $c->id, 'type' => $type, 'event_date' => $date, 'lines' => $lines,
            'amount' => round($amount, 2), 'invoice_id' => $invoiceId, 'note' => $note, 'created_by' => auth()->id(),
        ]);
    }

    private function closeIfDone(Consignment $c): void
    {
        if ($c->items()->get()->every(fn (ConsignmentItem $i) => $i->left() === 0)) {
            $c->update(['status' => 'closed']);
        }
    }
}
