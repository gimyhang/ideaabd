<?php

namespace App\Http\Controllers\SubAdmin;

use App\Http\Controllers\Admin\IdeaAccountingController;
use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\BillLog;
use App\Models\BillReturn;
use App\Models\SellerCollection;
use App\Models\SellerNotice;
use App\Models\User;
use App\Support\Bn;
use App\Support\ContactInbox;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Book\Models\Book;

class BillingController extends Controller
{
    /** Everyone whose bills can be made or seen here. */
    private const SELLER_ROLES = [User::ROLE_ADMIN, User::ROLE_SUB_ADMIN, User::ROLE_SELLER];

    /** The bills this person may see, narrowed by the filters in the address. */
    private function filtered(Request $request)
    {
        $isAdmin = auth()->user()->isAdmin();
        $value = fn (string $key) => is_string($request->input($key)) ? trim($request->input($key)) : '';
        $day = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value($key)) ? $value($key) : null;
        $status = $value('payment_status');
        $search = Bn::latin($value('search'));

        $range = match ($value('date_preset')) {
            'today'      => [today(), today()],
            'yesterday'  => [today()->subDay(), today()->subDay()],
            'this_week'  => [now()->startOfWeek(), now()->endOfWeek()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            default      => null,
        };

        return Bill::query()
            ->with('seller:id,name')
            ->when(! $isAdmin, fn ($q) => $q->where('seller_id', auth()->id()))
            ->when($isAdmin && $value('seller_id') !== '', fn ($q) => $q->where('seller_id', (int) $value('seller_id')))
            ->when($value('type') === 'invoice', fn ($q) => $q->sales())
            ->when(in_array($value('type'), ['challan', 'quotation'], true), fn ($q) => $q->where('type', $value('type')))
            // "due": anything still owed, part-paid bills too
            ->when($status === 'due', fn ($q) => $q->sales()->where('due_amount', '>', 0))
            ->when(in_array($status, ['paid', 'unpaid', 'partial'], true), fn ($q) => $q->sales()->where('payment_status', $status))
            ->when($value('payment_method') !== '', fn ($q) => $q->where('payment_method', $value('payment_method')))
            ->when($range, fn ($q) => $q->dated($range[0]->toDateString(), $range[1]->toDateString()))
            ->when($day('from_date'), fn ($q, $d) => $q->where('bill_date', '>=', $d))
            ->when($day('to_date'), fn ($q, $d) => $q->where('bill_date', '<', Carbon::parse($d)->addDay()->toDateString()))
            ->when($search !== '', function ($q) use ($search, $value) {
                $q->where(function ($w) use ($search, $value) {
                    foreach (['bill_no', 'customer_name', 'customer_org', 'customer_phone', 'customer_email', 'reference_no', 'subject'] as $column) {
                        $w->orWhere($column, 'like', '%' . $value('search') . '%')->orWhere($column, 'like', '%' . $search . '%');
                    }
                });
            })
            ->orderByDesc('bill_date')->orderByDesc('id');
    }

    public function index(Request $request)
    {
        $this->needReady();
        $isAdmin = auth()->user()->isAdmin();
        $sellerId = $request->integer('seller_id') ?: null;
        $type = $request->input('type');
        $bills = $this->filtered($request)->withCount(['collections as confirmed_count' => fn ($q) => $q->whereNotNull('confirmed_at')])
            ->paginate(20)->withQueryString();

        $mine = Bill::query()
            ->when(! $isAdmin, fn ($q) => $q->where('seller_id', auth()->id()))
            ->when($isAdmin && $sellerId, fn ($q) => $q->where('seller_id', $sellerId));
        $sales = (clone $mine)->sales()->toBase()->selectRaw("COUNT(*) AS invoices,
            COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN payment_status = 'unpaid' THEN 1 ELSE 0 END), 0) AS unpaid,
            COALESCE(SUM(CASE WHEN payment_status = 'partial' THEN 1 ELSE 0 END), 0) AS part_paid,
            COALESCE(SUM(CASE WHEN due_amount > 0 THEN 1 ELSE 0 END), 0) AS owing,
            COALESCE(SUM(paid_amount), 0) AS revenue, COALESCE(SUM(due_amount), 0) AS due, COALESCE(SUM(total), 0) AS grand_total")->first();

        // paid, partial and unpaid count invoices only: a challan or a quotation is not paid
        $stats = [
            'total'       => (clone $mine)->count(),
            'invoices'    => (int) $sales->invoices,
            'challans'    => (clone $mine)->where('type', 'challan')->count(),
            'paid'        => (int) $sales->paid,
            'unpaid'      => (int) $sales->unpaid,
            'partial'     => (int) $sales->part_paid,
            'owing'       => (int) $sales->owing,
            'revenue'     => (float) $sales->revenue,
            'due'         => (float) $sales->due,
            'grand_total' => (float) $sales->grand_total,
        ];

        $sellers = $isAdmin ? User::whereIn('role', self::SELLER_ROLES)->orderBy('name')->pluck('name', 'id')->all() : [];
        $invoiceSettings = IdeaAccountingController::getInvoiceSettings();

        return view('subadmin.billing.index', compact('bills', 'stats', 'sellers', 'isAdmin', 'type', 'invoiceSettings'));
    }

    /** Money received on a bill: how much, how and when. Without an amount, all that is still due. */
    public function quickPay(Request $request, Bill $bill)
    {
        $this->own($bill);
        $data = $request->validate([
            'amount'  => ['nullable', 'numeric', 'min:0.01', 'max:99999999'],
            'method'  => ['nullable', Rule::in(array_keys(SellerCollection::METHODS))],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
            'note'    => ['nullable', 'string', 'max:255'],
        ]);
        $got = $this->receive($bill, $data);

        return $got ? back()->with('success', "Bill #{$bill->bill_no}: ৳" . number_format($got, 2) . ' received.')
            : back()->with('error', "Bill #{$bill->bill_no} has nothing due.");
    }

    /** @return float what was added; zero when nothing was due */
    private function receive(Bill $bill, array $data = []): float
    {
        return DB::transaction(function () use ($bill, $data) {
            $bill = Bill::lockForUpdate()->findOrFail($bill->id);   // two clicks must not record it twice
            if (!$bill->isSale()) {
                throw ValidationException::withMessages(['amount' => "{$bill->type_label} #{$bill->bill_no} is not an invoice, so it takes no payment."]);
            }
            $due = round((float) $bill->total - (float) $bill->paid_amount, 2);
            if ($due <= 0) {
                return 0.0;
            }
            $amount = round((float) ($data['amount'] ?? $due), 2);
            if ($amount > $due) {
                throw ValidationException::withMessages(['amount' => 'Only ৳' . number_format($due, 2) . ' is due.']);
            }
            $day = Carbon::parse($data['paid_on'] ?? now())->startOfDay();
            if ($bill->bill_date && $day->lt($bill->bill_date->copy()->startOfDay())) {
                throw ValidationException::withMessages(['paid_on' => 'The payment cannot be older than the bill.']);
            }
            if (SellerLedger::closed($day->format('Y-m'))) {
                throw ValidationException::withMessages(['paid_on' => 'The accounts of this month are closed.']);
            }
            $method = $data['method'] ?? ($bill->payment_method ?: 'cash');
            $bill->payment = ['method' => $method, 'paid_on' => $day, 'note' => $data['note'] ?? null];
            $paid = round((float) $bill->paid_amount + $amount, 2);
            $bill->update(['paid_amount' => $paid] + self::settled($paid, (float) $bill->total));
            BillLog::add($bill, 'paid', '৳' . number_format($amount, 2) . ' · ' . SellerCollection::METHODS[$method] . ' · ' . $day->format('d M Y'));

            return $amount;
        });
    }

    /** Takes back a payment entered by mistake, while the office has not confirmed it. A seller: on the same day only. */
    public function undoPayment(Bill $bill, SellerCollection $collection)
    {
        $this->own($bill);
        abort_unless($collection->bill_id === $bill->id && $collection->kind === 'payment', 404);
        $error = DB::transaction(function () use ($bill, $collection) {
            $bill = Bill::lockForUpdate()->findOrFail($bill->id);
            $row = SellerCollection::lockForUpdate()->find($collection->id);
            if (!$row || $row->confirmed_at || $row->amount <= 0) {
                return 'The office has confirmed this payment. It cannot be undone.';
            }
            if (SellerLedger::closed($row->paid_on->format('Y-m'))) {
                return 'The accounts of this month are closed.';
            }
            if (!auth()->user()->isAdmin() && !$row->created_at?->isToday()) {
                return 'A payment can be undone on the day it was entered. Ask the admin.';
            }
            $row->delete();
            $paid = max(0.0, round((float) $bill->paid_amount - $row->amount, 2));
            $bill->update(['paid_amount' => $paid] + self::settled($paid, (float) $bill->total));
            BillLog::add($bill, 'undone', '৳' . number_format($row->amount, 2) . ' · ' . $row->method_label);

            return null;
        });

        return $error ? back()->with('error', $error) : back()->with('success', 'The payment was undone.');
    }

    /** Books came back: the bill becomes smaller, the stock grows, and what was overpaid goes back to the customer. */
    public function returnBooks(Request $request, Bill $bill)
    {
        $this->own($bill);
        $data = $request->validate([
            'qty'    => ['required', 'array'],
            'qty.*'  => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $done = DB::transaction(function () use ($bill, $data) {
            $bill = Bill::lockForUpdate()->findOrFail($bill->id);
            $admin = auth()->user()->isAdmin();
            if (!$bill->isSale()) {
                throw ValidationException::withMessages(['qty' => 'Books are returned on an invoice only.']);
            }
            if (!$admin && $lock = $bill->lockedFor(auth()->user())) {
                throw ValidationException::withMessages(['qty' => $lock]);
            }
            $items = (array) $bill->items;
            $back = [];
            $before = $after = $lineDiscount = $subtotal = 0.0;
            foreach ($items as $i => $item) {
                $qty = (int) ($item['qty'] ?? $item['quantity'] ?? 1);
                $net = (float) ($item['line_total'] ?? $qty * (float) ($item['price'] ?? 0));
                $take = (int) ($data['qty'][$i] ?? 0);
                if ($take > $qty) {
                    throw ValidationException::withMessages(['qty' => "\"{$item['title']}\": only {$qty} on this bill."]);
                }
                $before += $net;
                if ($take > 0) {
                    $keep = $qty - $take;
                    $back[] = ['title' => $item['title'] ?? '', 'book_id' => $item['book_id'] ?? null, 'qty' => $take];
                    $item['line_total'] = round($net * $keep / $qty, 2);
                    $item['discount_amount'] = round((float) ($item['discount_amount'] ?? 0) * $keep / $qty, 2);
                    unset($item['quantity']);
                    $item['qty'] = $keep;
                    $item['returned'] = (int) ($item['returned'] ?? 0) + $take;
                    $items[$i] = $item;
                    $net = $item['line_total'];
                }
                $after += $net;
                $lineDiscount += (float) ($items[$i]['discount_amount'] ?? 0);
                $subtotal += (int) ($items[$i]['qty'] ?? $items[$i]['quantity'] ?? 1) * (float) ($item['price'] ?? 0);
            }
            if (!$back) {
                throw ValidationException::withMessages(['qty' => 'Enter how many copies came back.']);
            }
            // the discount on the whole bill, and VAT, shrink with it
            $share = $before > 0 ? $after / $before : 0.0;
            $oldTotal = (float) $bill->total;
            $tax = round((float) $bill->tax * $share, 2);
            $total = min($oldTotal, round(($oldTotal - (float) $bill->tax) * $share + $tax, 2));
            $paid = min((float) $bill->paid_amount, $total);
            $refund = round((float) $bill->paid_amount - $paid, 2);
            if ($refund > 0 && !$admin) {
                // money going out of the seller's hands is the office's decision
                throw ValidationException::withMessages(['qty' => 'The customer has to get ৳' . number_format($refund, 2) . ' back. Ask the admin to enter this return.']);
            }
            $bill->update([
                'items' => $items, 'subtotal' => $subtotal, 'tax' => $tax, 'discount' => max(0.0, round($subtotal + $tax - $total, 2)), 'total' => $total,
                'special_discount_type' => $bill->special_discount_type,
                'special_discount_value' => $bill->special_discount_type === 'fixed' ? round((float) $bill->special_discount_value * $share, 2) : $bill->special_discount_value,
                'paid_amount' => $paid] + self::settled($paid, $total));
            BillReturn::create(['bill_id' => $bill->id, 'seller_id' => $bill->seller_id, 'items' => $back, 'amount' => round($oldTotal - $total, 2), 'refund' => $refund,
                'reason' => $data['reason'], 'returned_on' => now(), 'created_by' => auth()->id()]);
            BillLog::add($bill, 'returned', collect($back)->map(fn ($b) => "{$b['title']} × {$b['qty']}")->implode(', ')
                . ' · bill −৳' . number_format($oldTotal - $total, 2) . ' · refund ৳' . number_format($refund, 2) . ' · ' . $data['reason']);
            SellerNotice::tell($bill->seller_id, "বিল {$bill->bill_no}: বই ফেরত নেওয়া হয়েছে, বিল ৳" . Bn::num($oldTotal - $total, 2) . ' কমেছে।', '/seller/bills/' . $bill->id);

            return $refund;
        });

        return back()->with('success', 'The return was saved.' . ($done > 0 ? ' Give the customer ৳' . number_format($done, 2) . ' back.' : ''));
    }

    private function own(Bill $bill): void
    {
        $this->needReady();
        abort_unless(auth()->user()->isAdmin() || $bill->seller_id === auth()->id(), 403);
    }

    private function needReady(): void
    {
        abort_unless(SellerLedger::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
    }

    /** What is due and the word for it. */
    private static function settled(float $paid, float $total): array
    {
        $due = max(0.0, round($total - $paid, 2));

        return ['due_amount' => $due, 'payment_status' => $due < 0.005 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')];
    }

    /**
     * Thermal Receipt Printer View (58mm / 80mm).
     */
    public function receipt(Bill $bill)
    {
        $this->own($bill);

        $invoiceSettings = IdeaAccountingController::getInvoiceSettings();
        return view('subadmin.billing.receipt', compact('bill', 'invoiceSettings'));
    }

    /**
     * Export bills to CSV with Bengali UTF-8 encoding.
     */
    public function exportCsv(Request $request)
    {
        $this->needReady();
        $bills = $this->filtered($request)->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="seller_bills_' . date('Y-m-d_His') . '.csv"',
        ];

        $callback = function () use ($bills) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, ['Document No', 'Type', 'Date', 'Customer Name', 'Organization', 'Phone', 'Seller', 'Items Count', 'Subtotal', 'Discount', 'Total Amount', 'Paid Amount', 'Due Amount', 'Payment Method', 'Payment Status']);

            // text typed by people must not be read as a formula by a spreadsheet
            $safe = fn ($v) => ContactInbox::csvSafe((string) $v);
            foreach ($bills as $b) {
                fputcsv($file, [
                    $safe($b->bill_no),
                    strtoupper($b->type ?? 'INVOICE'),
                    ($b->bill_date ?? $b->created_at)->format('Y-m-d'),
                    $safe($b->customer_name),
                    $safe($b->customer_org ?? ''),
                    $safe($b->customer_phone ?? ''),
                    $safe($b->seller->name ?? 'N/A'),
                    count($b->items ?? []),
                    $b->subtotal,
                    $b->discount,
                    $b->total,
                    $b->paid_amount,
                    $b->due_amount,
                    $b->isSale() ? strtoupper($b->payment_method ?: 'cash') : '',
                    $b->isSale() ? strtoupper($b->payment_status ?: 'unpaid') : '',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /** The ticked bills: receive all that is due, or delete. Each goes through the same checks as one on its own. */
    public function bulkAction(Request $request)
    {
        $this->needReady();
        $data = $request->validate([
            'bulk_action' => ['required', 'in:mark_paid,delete'],
            'bill_ids'    => ['required', 'array', 'max:200'],
            'bill_ids.*'  => ['integer'],
        ], ['bill_ids.required' => 'No bills selected.']);

        $bills = Bill::whereIn('id', $data['bill_ids'])->when(! auth()->user()->isAdmin(), fn ($q) => $q->where('seller_id', auth()->id()))->get();
        $done = 0;
        $why = [];
        foreach ($bills as $bill) {
            if ($data['bulk_action'] === 'delete') {
                $lock = $this->remove($bill);
            } else {
                try {
                    $lock = $this->receive($bill) > 0 ? null : 'Nothing due.';
                } catch (ValidationException $e) {
                    $lock = $e->validator->errors()->first();
                }
            }
            $lock === null ? $done++ : $why[$lock] = ($why[$lock] ?? 0) + 1;
        }
        $message = "{$done} bill(s) " . ($data['bulk_action'] === 'delete' ? 'deleted.' : 'marked as paid.');
        foreach ($why as $reason => $count) {
            $message .= " {$count} skipped: {$reason}";
        }

        return back()->with($done ? 'success' : 'error', $message);
    }

    /** @return string|null why it was not deleted */
    private function remove(Bill $bill): ?string
    {
        return DB::transaction(function () use ($bill) {
            $bill = Bill::lockForUpdate()->find($bill->id);
            if (!$bill) {
                return 'Already deleted.';
            }
            if ($lock = $bill->lockedFor(auth()->user(), true)) {
                return $lock;
            }
            BillLog::add($bill, 'deleted', $this->brief($bill));
            $bill->delete();

            return null;
        });
    }

    private function brief(Bill $bill): string
    {
        return "{$bill->customer_name} · total ৳" . number_format((float) $bill->total, 2) . ' · paid ৳' . number_format((float) $bill->paid_amount, 2)
            . ' · discount ৳' . number_format((float) $bill->discount, 2) . ' · ' . $bill->bill_date?->format('d M Y');
    }

    public function create(Request $request)
    {
        $this->needReady();
        $type = in_array($request->query('type'), ['challan', 'quotation'], true) ? $request->query('type') : 'invoice';
        $prefix = ['challan' => 'CH', 'quotation' => 'QUO', 'invoice' => 'BILL'][$type];

        return $this->form(null, ['selectedType' => $type, 'suggestedNo' => $prefix . '-' . date('Ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(6))]);
    }

    private function form(?Bill $bill, array $more = [])
    {
        $isAdmin = auth()->user()->isAdmin();

        return view('subadmin.billing.form', $more + [
            'bill'        => $bill,
            'isAdmin'     => $isAdmin,
            'sellers'     => $isAdmin && !$bill ? User::whereIn('role', self::SELLER_ROLES)->orderBy('name')->pluck('name', 'id')->all() : [],
            'maxDiscount' => $isAdmin ? null : SellerMoney::maxDiscount(),
        ]);
    }

    public function store(Request $request)
    {
        $this->needReady();
        // a number typed by hand must not already be on another bill (deleted ones keep theirs too)
        $request->validate(['bill_no' => 'nullable|string|max:60|unique:bills,bill_no'], ['bill_no.unique' => 'This bill number is already used.']);
        $data = $this->validateBill($request);
        $billData = $this->calculateBillTotals($data);
        $this->checkRules($data, $billData);

        // the administrator can write a bill for a seller; a seller only their own
        $sellerId = auth()->id();
        if (auth()->user()->isAdmin() && $request->filled('seller_id')) {
            $sellerId = (int) $request->validate(['seller_id' => [Rule::exists('users', 'id')->whereIn('role', self::SELLER_ROLES)->whereNull('deleted_at')]])['seller_id'];
        }
        $billData += ['seller_id' => $sellerId, 'created_by' => auth()->id()];
        if ($request->filled('bill_no')) {
            $billData['bill_no'] = $request->bill_no;
        }

        $bill = DB::transaction(function () use ($billData) {
            $bill = Bill::create($billData);
            BillLog::add($bill, 'created', $this->brief($bill));

            return $bill;
        });
        SellerNotice::tell($sellerId, "আপনার নামে একটি বিল করা হয়েছে: {$bill->bill_no}।", '/seller/bills/' . $bill->id);
        $change = round((float) ($data['paid_amount'] ?? 0) - (float) $bill->total, 2);

        return redirect()->route('subadmin.bills.show', $bill)
            ->with('success', "{$bill->type_label} #{$bill->bill_no} created." . ($bill->isSale() && $change > 0 ? ' Give ৳' . number_format($change, 2) . ' change back.' : ''));
    }

    public function show(Bill $bill)
    {
        $this->own($bill);
        $bill->load(['collections' => fn ($q) => $q->orderBy('paid_on')->orderBy('id'), 'returns', 'logs' => fn ($q) => $q->with('user:id,name')->latest('id')->limit(50)]);

        return view('subadmin.billing.show', ['bill' => $bill, 'invoiceSettings' => IdeaAccountingController::getInvoiceSettings(),
            'locked' => $bill->lockedFor(auth()->user()), 'noDelete' => $bill->lockedFor(auth()->user(), true)]);
    }

    /** Why the bill cannot be edited, or null. */
    private function editLock(Bill $bill): ?string
    {
        return $bill->lockedFor(auth()->user()) ?? ($bill->returns()->exists() ? 'Books were returned on this bill, so it can no longer be edited.' : null);
    }

    public function edit(Bill $bill)
    {
        $this->own($bill);
        if ($lock = $this->editLock($bill)) {
            return redirect()->route('subadmin.bills.show', $bill)->with('error', $lock);
        }

        return $this->form($bill);
    }

    public function update(Request $request, Bill $bill)
    {
        $this->own($bill);
        $data = $this->validateBill($request);
        // money already received stays as it is: it is changed from the payment list, not from this form
        $received = (float) $bill->paid_amount;
        $billData = $this->calculateBillTotals($received > 0 ? ['paid_amount' => $received] + $data : $data);
        $this->checkRules($data, $billData);

        $error = DB::transaction(function () use ($bill, $billData, $received) {
            $bill = Bill::lockForUpdate()->findOrFail($bill->id);
            if ($lock = $this->editLock($bill)) {
                return $lock;
            }
            if ((float) $bill->paid_amount !== $received) {
                return 'A payment was entered in the meantime. Please open the bill again.';
            }
            if ($received > 0 && $billData['type'] !== 'invoice') {
                return 'Money was received on this bill, so it stays an invoice.';
            }
            if (!auth()->user()->isAdmin() && $received - $billData['total'] > 0.004) {
                return 'The customer has already paid ৳' . number_format($received, 2) . '. Ask the admin to lower the bill below that.';
            }
            if ($received > 0) {
                unset($billData['payment_method']);
            }
            $before = $this->brief($bill);
            $bill->update($billData);
            if ($bill->verified_by && auth()->user()->isAdmin()) {
                $bill->forceFill(['verified_total' => $bill->total])->saveQuietly();   // the one who verifies changed it
            }
            BillLog::add($bill, 'edited', $before . '  →  ' . $this->brief($bill));

            return null;
        });
        if ($error) {
            return back()->withInput()->with('error', $error);
        }

        return redirect()->route('subadmin.bills.show', $bill)->with('success', "{$bill->type_label} #{$bill->bill_no} updated.");
    }

    public function destroy(Bill $bill)
    {
        $this->own($bill);
        if ($lock = $this->remove($bill)) {
            return back()->with('error', $lock);
        }

        return redirect()->route('subadmin.bills.index')->with('success', "Bill #{$bill->bill_no} deleted.");
    }

    public function searchBooks(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->value();
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('ids', '')))));

        if (strlen($q) < 1 && !$ids) {
            return response()->json([]);
        }

        $bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $enDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $normalized = str_replace($bnDigits, $enDigits, $q);
        $words = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_values(array_unique(array_filter(array_merge([$q, $normalized], $words))));

        $books = Book::query()
            ->with(['publisher', 'authorLink', 'authors'])
            ->when($ids, fn ($query) => $query->whereIn('id', array_slice($ids, 0, 200)))
            ->when(!$ids, fn ($query) => $query->where(function ($masterQuery) use ($tokens) {
                foreach ($tokens as $token) {
                    $like = '%' . $token . '%';
                    $masterQuery->where(function ($query) use ($like, $token) {
                        $query->where('title', 'like', $like)
                              ->orWhere('subtitle', 'like', $like)
                              ->orWhere('isbn', 'like', $like)
                              ->orWhere('sku', 'like', $like)
                              ->orWhere('author_name', 'like', $like)
                              ->orWhere('translator_name', 'like', $like)
                              ->orWhere('editor_name', 'like', $like)
                              ->orWhereHas('authorLink', fn($a) => $a->where('name', 'like', $like))
                              ->orWhereHas('authors', fn($a) => $a->where('name', 'like', $like))
                              ->orWhereHas('publisher', fn($p) => $p->where('name', 'like', $like));

                        $lower = mb_strtolower($token);
                        if (str_contains($lower, 'idea') || str_contains($token, 'আইডিয়া') || str_contains($token, 'আইডিয়া')) {
                            $query->orWhereNull('publisher_id');
                        }
                    });
                }
            }))
            ->limit($ids ? 200 : 20)
            ->get(['id', 'title', 'author_name', 'price', 'discount_price', 'hardcover_price', 'hardcover_discount_price', 'stock_quantity', 'cover_type', 'isbn', 'cover_image'])
            ->map(function ($book) {
                // Always today's price of the book's own binding (a hardcover-only book keeps it in the hardcover columns);
                // an offer at or above the MRP is no offer.
                $hc = $book->cover_type === 'hardcover' && (float) $book->hardcover_price > 0;
                $regularPrice = (float) ($hc ? $book->hardcover_price : ($book->price ?: $book->hardcover_price ?: 0));
                $offer = (float) ($hc ? $book->hardcover_discount_price : $book->discount_price);
                $discountPrice = ($offer > 0 && $offer < $regularPrice) ? $offer : null;
                $effectivePrice = $discountPrice ?? $regularPrice;

                $calculatedDiscountPct = ($regularPrice > 0 && $discountPrice !== null && $discountPrice < $regularPrice)
                    ? round((($regularPrice - $discountPrice) / $regularPrice) * 100, 1)
                    : 0;

                return [
                    'id'             => $book->id,
                    'title'          => $book->title,
                    'author_name'    => $book->author_name ?? $book->authors->pluck('name')->first() ?? '',
                    'regular_price'  => $regularPrice,
                    'discount_price' => $discountPrice,
                    'selling_price'  => $effectivePrice,
                    'discount_pct'   => $calculatedDiscountPct,
                    'stock_quantity' => (int) ($book->stock_quantity ?? 0),
                    'cover_type'     => $book->cover_type ?? 'paperback',
                    'isbn'           => $book->isbn,
                    'cover_image'    => $book->cover_image ? asset('storage/' . ltrim($book->cover_image, '/')) : null,
                ];
            });

        return response()->json($books);
    }

    private function validateBill(Request $request): array
    {
        return $request->validate([
            'type'                   => 'nullable|string|in:invoice,challan,quotation',
            'subject'                => 'nullable|string|max:255',
            'reference_no'           => 'nullable|string|max:100',
            'bill_date'              => 'nullable|date|before_or_equal:today',
            'customer_name'          => 'required|string|max:255',
            'customer_org'           => 'nullable|string|max:255',
            'customer_designation'   => 'nullable|string|max:150',
            'customer_phone'         => 'nullable|string|max:20',
            'customer_email'         => 'nullable|email|max:255',
            'customer_address'       => 'nullable|string|max:500',
            'items'                  => 'required|array|min:1|max:300',
            'items.*.book_id'        => 'nullable|integer',
            'items.*.title'          => 'required|string|max:500',
            'items.*.author'         => 'nullable|string|max:255',
            'items.*.qty'            => 'required|integer|min:1|max:100000',
            'items.*.price'          => 'required|numeric|min:0|max:9999999',
            'items.*.discount_pct'   => 'nullable|numeric|min:0|max:100',
            'special_discount_type'  => 'nullable|in:percent,fixed',
            'special_discount_value' => 'nullable|numeric|min:0',
            'discount'               => 'nullable|numeric|min:0',
            'tax'                    => 'nullable|numeric|min:0',
            'paid_amount'            => 'nullable|numeric|min:0',
            'payment_method'         => 'required|in:cash,bkash,nagad,card',
            'payment_status'         => 'required|in:unpaid,paid,partial',
            'notes'                  => 'nullable|string|max:2000',
            'terms_conditions'       => 'nullable|string|max:2000',
        ], ['bill_date.before_or_equal' => 'The bill date cannot be in the future.']);
    }

    /** What a bill may not be: worthless, in a closed month, or sold for less than the administrator allows. */
    private function checkRules(array $data, array $bill): void
    {
        $month = Carbon::parse($bill['bill_date'])->format('Y-m');
        if (SellerLedger::closed($month)) {
            throw ValidationException::withMessages(['bill_date' => 'The accounts of this month are closed.']);
        }
        if ($bill['type'] !== 'invoice') {
            return;
        }
        if ($bill['total'] <= 0) {
            throw ValidationException::withMessages(['items' => 'An invoice cannot be ৳0. For free copies make a challan.']);
        }
        if (auth()->user()->isAdmin()) {
            return;
        }

        $max = SellerMoney::maxDiscount();
        $net = array_sum(array_column($bill['items'], 'line_total'));
        $special = $net > 0 ? 1 - ($bill['total'] - $bill['tax']) / $net : 0.0;   // share taken off the whole bill
        $books = Book::withoutGlobalScopes()->whereIn('id', array_filter(array_column($bill['items'], 'book_id')) ?: [0])
            ->get(['id', 'price', 'discount_price', 'hardcover_price', 'hardcover_discount_price'])->keyBy('id');
        foreach ($bill['items'] as $i => $item) {
            $sold = $item['line_total'] * (1 - $special) / $item['qty'];
            $book = $books->get($item['book_id']);
            $prices = $book ? array_filter([(float) $book->price, (float) $book->hardcover_price]) : [];
            $offers = $book ? array_filter([(float) $book->discount_price, (float) $book->hardcover_discount_price]) : [];
            if ($prices && $item['price'] > max($prices) + 0.01) {
                throw ValidationException::withMessages(["items.{$i}.price" => "\"{$item['title']}\": the printed price is ৳" . number_format(max($prices), 2) . '.']);
            }
            // the shop's own offer is always allowed
            $least = min([($prices ? min($prices) : $item['price']) * (1 - $max / 100), ...$offers]);
            if ($sold < $least - 0.05) {
                throw ValidationException::withMessages(["items.{$i}.price" => "\"{$item['title']}\": the discount may be " . rtrim(rtrim(number_format($max, 2), '0'), '.') . '% at most (not below ৳' . number_format($least, 2) . ' a copy).']);
            }
        }
    }


    private function calculateBillTotals(array $data): array
    {
        $processedItems = [];
        $rawSubtotal = 0.0;
        $itemsDiscountTotal = 0.0;
        $itemsNetTotal = 0.0;

        foreach ($data['items'] as $item) {
            $qty = max(1, (int) $item['qty']);
            $unitPrice = max(0, (float) $item['price']);
            $itemDiscountPct = max(0, min(100, (float) ($item['discount_pct'] ?? 0)));

            $lineRawTotal = $qty * $unitPrice;
            $lineDiscountAmount = round($lineRawTotal * ($itemDiscountPct / 100), 2);
            $lineNetTotal = max(0, $lineRawTotal - $lineDiscountAmount);

            $rawSubtotal += $lineRawTotal;
            $itemsDiscountTotal += $lineDiscountAmount;
            $itemsNetTotal += $lineNetTotal;

            $processedItems[] = [
                'book_id'          => !empty($item['book_id']) ? (int)$item['book_id'] : null,
                'title'            => $item['title'],
                'author'           => $item['author'] ?? null,
                'qty'              => $qty,
                'price'            => $unitPrice,
                'discount_pct'     => $itemDiscountPct,
                'discount_amount'  => $lineDiscountAmount,
                'line_total'       => $lineNetTotal,
            ];
        }

        // Special / Overall Discount on Net Total
        $specialType = $data['special_discount_type'] ?? 'fixed';
        $specialVal = max(0, (float) ($data['special_discount_value'] ?? ($data['discount'] ?? 0)));
        $specialDiscountAmount = 0.0;

        if ($specialType === 'percent') {
            $specialPct = min(100, $specialVal);
            $specialDiscountAmount = round($itemsNetTotal * ($specialPct / 100), 2);
        } else {
            $specialDiscountAmount = min($itemsNetTotal, $specialVal);
        }

        $totalDiscount = $itemsDiscountTotal + $specialDiscountAmount;
        $tax = max(0, (float) ($data['tax'] ?? 0));
        $grandTotal = round(max(0, ($rawSubtotal - $totalDiscount) + $tax), 2);
        $type = $data['type'] ?? 'invoice';

        // Received can never be more than the bill: the rest is change given back. A challan or a quotation takes no money.
        $paid = match (true) {
            $type !== 'invoice'                  => 0.0,
            isset($data['paid_amount'])          => min(round(max(0, (float) $data['paid_amount']), 2), $grandTotal),
            $data['payment_status'] === 'paid'   => $grandTotal,
            default                              => 0.0,
        };
        $phone = preg_replace('/[\s\-()]+/', '', Bn::latin($data['customer_phone'] ?? ''));

        return [
            'type'                   => $type,
            'subject'                => $data['subject'] ?? null,
            'reference_no'           => $data['reference_no'] ?? null,
            'bill_date'              => !empty($data['bill_date']) ? $data['bill_date'] : now()->toDateString(),
            'customer_name'          => $data['customer_name'],
            'customer_org'           => $data['customer_org'] ?? null,
            'customer_designation'   => $data['customer_designation'] ?? null,
            'customer_phone'         => (preg_replace('/^(?:\+?88)(?=01\d{9}$)/', '', $phone)) ?: null,   // one form, so a customer is found again
            'customer_email'         => $data['customer_email'] ?? null,
            'customer_address'       => $data['customer_address'] ?? null,
            'items'                  => $processedItems,
            'subtotal'               => $rawSubtotal,
            'discount'               => $totalDiscount,
            'tax'                    => $tax,
            'total'                  => $grandTotal,
            'special_discount_type'  => $specialType,
            'special_discount_value' => $specialVal,
            'paid_amount'            => $paid,
            'payment_method'         => $data['payment_method'],
            'notes'                  => $data['notes'] ?? null,
            'terms_conditions'       => $data['terms_conditions'] ?? null,
        ] + self::settled($paid, $grandTotal);
    }

    /** Statement of one seller: what was sold and received, how, and the cash still in their hands. */
    public function sellerAccounts(Request $request)
    {
        $this->needReady();
        $request->validate(['seller_id' => 'nullable|integer', 'start_date' => 'nullable|date', 'end_date' => 'nullable|date']);
        $isAdmin = auth()->user()->isAdmin();
        $targetSellerId = $isAdmin && $request->filled('seller_id') ? (int) $request->seller_id : auth()->id();
        $seller = User::find($targetSellerId) ?? auth()->user();
        $targetSellerId = $seller->id;

        $from = $request->filled('start_date') ? Carbon::parse($request->start_date)->toDateString() : '2000-01-01';
        $to = $request->filled('end_date') ? Carbon::parse($request->end_date)->toDateString() : now()->toDateString();
        $bills = Bill::where('seller_id', $targetSellerId)->dated($from, $to);
        $sales = (clone $bills)->sales()->toBase()->selectRaw('COALESCE(SUM(total), 0) AS total, COALESCE(SUM(due_amount), 0) AS due')->first();
        // money by the day it came in and the way it came, not by the bill it belongs to
        $byMethod = SellerCollection::payments()->where('seller_id', $targetSellerId)->between($from, $to)
            ->toBase()->selectRaw("COALESCE(method, 'cash') AS way, SUM(amount) AS total")->groupByRaw("COALESCE(method, 'cash')")->pluck('total', 'way')->map(fn ($v) => (float) $v);

        return view('subadmin.billing.accounts', [
            'seller'          => $seller,
            'targetSellerId'  => $targetSellerId,
            'totalSales'      => (float) $sales->total,
            'unpaidDue'       => (float) $sales->due,
            'paidSales'       => (float) $byMethod->sum(),
            'byMethod'        => $byMethod,
            'cashInHand'      => SellerLedger::cashInHand($targetSellerId),   // the same figure as on the ledger page
            'recentBills'     => (clone $bills)->orderByDesc('bill_date')->orderByDesc('id')->take(25)->get(),
            'allSellers'      => $isAdmin ? User::whereIn('role', self::SELLER_ROLES)->orderBy('name')->get() : collect([$seller]),
            'isAdmin'         => $isAdmin,
            'invoiceSettings' => IdeaAccountingController::getInvoiceSettings(),
        ]);
    }

    /** Who buys: every customer with what they bought and owe. Two people of one name are told apart by their phone. */
    public function customers(Request $request)
    {
        $this->needReady();
        $request->validate(['search' => 'nullable|string|max:100', 'seller_id' => 'nullable|integer', 'phone' => 'nullable|string|max:20', 'name' => 'nullable|string|max:255']);
        $isAdmin = auth()->user()->isAdmin();
        $sellerId = $isAdmin ? ($request->integer('seller_id') ?: null) : auth()->id();
        $bills = Bill::sales()->when($sellerId, fn ($q) => $q->where('seller_id', $sellerId));

        if ($request->filled('phone') || $request->filled('name')) {
            $one = (clone $bills)->when($request->filled('phone'), fn ($q) => $q->where('customer_phone', $request->phone),
                fn ($q) => $q->where('customer_name', $request->name)->where(fn ($w) => $w->whereNull('customer_phone')->orWhere('customer_phone', '')));
            $list = (clone $one)->orderByDesc('bill_date')->orderByDesc('id')->paginate(30)->withQueryString();
            abort_if($list->isEmpty(), 404);

            return view('subadmin.billing.customer', ['bills' => $list, 'latest' => $list->first(), 'isAdmin' => $isAdmin,
                'sums' => (clone $one)->toBase()->selectRaw('COUNT(*) AS bills, SUM(total) AS total, SUM(paid_amount) AS paid, SUM(due_amount) AS due, MIN(bill_date) AS since')->first()]);
        }

        $search = trim((string) $request->input('search'));
        $rows = (clone $bills)->toBase()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('customer_name', 'like', "%{$search}%")->orWhere('customer_org', 'like', "%{$search}%")
                ->orWhere('customer_phone', 'like', '%' . Bn::latin($search) . '%')))
            ->when($request->boolean('due'), fn ($q) => $q->where('due_amount', '>', 0))
            ->selectRaw("MAX(customer_name) AS name, MAX(customer_org) AS org, MAX(COALESCE(customer_phone, '')) AS phone, COUNT(*) AS bills, SUM(total) AS total, SUM(due_amount) AS due, MAX(bill_date) AS last_day")
            ->groupByRaw(self::CUSTOMER_KEY)->orderByDesc('due')->orderByDesc('last_day')->paginate(30)->withQueryString();

        return view('subadmin.billing.customers', ['rows' => $rows, 'search' => $search, 'isAdmin' => $isAdmin, 'sellerId' => $sellerId]);
    }

    /** One customer: their phone, or the name when no phone was given. */
    public const CUSTOMER_KEY = "CASE WHEN COALESCE(customer_phone, '') <> '' THEN customer_phone ELSE COALESCE(customer_name, '') END";
}
