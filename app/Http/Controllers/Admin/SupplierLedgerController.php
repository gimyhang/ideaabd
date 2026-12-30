<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublisherPayment;
use App\Models\PublisherPurchase;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\Csv;
use App\Support\SupplierLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Supplier ledger: the list of suppliers, one supplier's account, and the money paid to them. */
class SupplierLedgerController extends Controller
{
    public const PERIODS = ['' => 'সব সময়', 'today' => 'আজ', 'yesterday' => 'গতকাল', 'week' => 'এই সপ্তাহ', 'month' => 'এই মাস', 'last_month' => 'গত মাস',
        'd30' => 'শেষ ৩০ দিন', 'd90' => 'শেষ ৯০ দিন', 'fy' => 'এই অর্থবছর', 'custom' => 'তারিখ বেছে নিন'];

    private const STATES = ['' => 'সবাই', 'due' => 'টাকা বাকি', 'overdue' => 'তারিখ পেরিয়েছে', 'advance' => 'অগ্রিম আছে', 'clear' => 'শোধ'];

    /** These leave a trace at the bank or in the app, so the number is asked for. */
    public const NEEDS_REF = ['bank', 'bkash', 'nagad', 'rocket', 'cheque'];

    public function __construct(private AdminAccessService $access)
    {
    }

    public function index(Request $request): View|RedirectResponse|StreamedResponse
    {
        $f = $this->filters($request);
        $key = $this->str($request, 'party')
            ?: ((int) $this->str($request, 'publisher_id') ? 'pub_' . (int) $this->str($request, 'publisher_id') : ($this->str($request, 'vendor_name') !== '' ? 'vendor_' . $this->str($request, 'vendor_name') : ''));

        $common = [
            'f' => $f, 'periods' => self::PERIODS, 'states' => self::STATES, 'methods' => PublisherPayment::paymentMethods(),
            'needsRef' => self::NEEDS_REF, 'settings' => IdeaAccountingController::getInvoiceSettings(),
            'canPay' => $request->user()->hasPermission('purchases.pay'), 'canDelete' => $request->user()->hasPermission('purchases.delete'),
            'periodText' => self::periodText($f),
        ];

        if ($key !== '') {
            if (! $party = SupplierLedger::resolve($key)) {
                return redirect()->route('admin.purchases.ledger')->with('error', 'এই সরবরাহকারীকে পাওয়া যায়নি।');
            }
            $s = SupplierLedger::statement($party, $f['from'], $f['to']);
            if ($this->str($request, 'export') === 'csv') {
                return $this->statementCsv($s, $common['periodText']);
            }

            return view('admin.purchases.ledger-party', $common + ['s' => $s, 'party' => $s['party'], 'share' => $this->share($s, $f, $common['settings'])]);
        }

        $rows = SupplierLedger::summaries($f);
        if ($this->str($request, 'export') === 'csv') {
            return $this->listCsv($rows, $f);
        }
        $sum = fn (string $k) => round(array_sum(array_column($rows, $k)), 2);
        $totals = ['opening' => $sum('opening'), 'billed' => $sum('total_billed'), 'paid' => $sum('total_paid'), 'due' => $sum('current_due'), 'advance' => $sum('advance'),
            'overdue' => $sum('overdue_sum'), 'overdue_count' => (int) $sum('overdue_count'), 'owed_to' => count(array_filter($rows, fn ($r) => $r['current_due'] > 0)),
            'aging' => array_map(fn ($a) => round(array_sum(array_map(fn ($r) => $r['aging'][$a], $rows)), 2), array_combine(array_keys(SupplierLedger::AGES), array_keys(SupplierLedger::AGES)))];
        $per = $request->boolean('all') ? max(1, count($rows)) : 25;
        $last = max(1, (int) ceil(count($rows) / $per));
        $page = min($last, max(1, (int) $this->str($request, 'page')));
        $list = new LengthAwarePaginator(array_slice($rows, ($page - 1) * $per, $per), count($rows), $per, $page, ['path' => $request->url(), 'query' => $request->except('page')]);

        return view('admin.purchases.ledger', $common + ['rows' => $list, 'totals' => $totals, 'choices' => $common['canPay'] ? SupplierLedger::choices() : []]);
    }

    /** What is due to one supplier today, for the payment form. */
    public function party(Request $request): JsonResponse
    {
        if (! $party = SupplierLedger::resolve($this->str($request, 'key'))) {
            return response()->json(['ok' => false], 404);
        }
        $s = SupplierLedger::statement($party);

        return response()->json(['ok' => true, 'key' => $party['key'], 'name' => $party['name'], 'due' => $s['due'], 'advance' => $s['advance'],
            'bills' => array_map(fn ($b) => ['id' => $b['id'], 'no' => $b['no'], 'left' => $b['left'], 'due_on' => $b['due_on'] ? Bn::date($b['due_on']) : null], $s['open'])]);
    }

    /** A payment: for one bill, or to the supplier (oldest bills first). Used by every payment form of the purchase pages. */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $request->merge(['payment_date' => $this->str($request, 'payment_date') ?: null, 'amount' => Bn::latin($this->str($request, 'amount')) ?: null]);
        $data = $request->validate([
            'purchase_id'     => 'nullable|integer|exists:publisher_purchases,id',
            'party'           => 'nullable|string|max:300',
            'party_name'      => 'nullable|string|max:255',
            'publisher_id'    => 'nullable|integer|exists:publishers,id',
            'vendor_name'     => 'nullable|string|max:255',
            'payment_date'    => 'required|date_format:Y-m-d|after:2000-01-01|before_or_equal:today',
            'amount'          => 'required|numeric|min:0.01|max:9999999999',
            'payment_method'  => ['required', Rule::in(array_keys(PublisherPayment::paymentMethods()))],
            'transaction_ref' => ['nullable', 'string', 'max:100', Rule::requiredIf(in_array($request->input('payment_method'), self::NEEDS_REF, true))],
            'note'            => 'nullable|string|max:500',
            'due_date'        => 'nullable|date_format:Y-m-d',
            'submit_key'      => 'nullable|string|max:64',
            'attachment'      => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ], [
            'amount.*'                     => 'কত টাকা দিচ্ছেন, সেটা সংখ্যায় লিখুন।',
            'payment_date.before_or_equal' => 'পরিশোধের তারিখ আজকের পরে হতে পারে না।',
            'payment_date.*'               => 'পরিশোধের সঠিক তারিখ দিন।',
            'payment_method.*'             => 'তালিকা থেকে একটি মাধ্যম বাছুন।',
            'transaction_ref.required'     => 'ব্যাংক, চেক বা মোবাইল পেমেন্টের লেনদেন নম্বর লিখুন।',
            'purchase_id.*'                => 'এই বিলটি পাওয়া যায়নি।',
            'attachment.*'                 => 'রসিদ ছবি বা PDF হতে হবে, ৫ MB-এর কম।',
        ]);

        $bill = ! empty($data['purchase_id']) ? PublisherPurchase::find($data['purchase_id']) : null;
        if (! empty($data['purchase_id']) && ! $bill) {
            return $this->fail($request, 'purchase_id', 'এই বিলটি মুছে ফেলা হয়েছে।');
        }
        $party = $bill ? SupplierLedger::resolve($bill->publisher_id ? 'pub_' . $bill->publisher_id : 'vendor_' . ($bill->vendor_name ?: $bill->supplier_name)) : $this->payee($data);
        if (! $party) {
            $new = trim((string) ($data['vendor_name'] ?? $data['party_name'] ?? ''));
            if ($new === '') {
                return $this->fail($request, 'party_name', 'কাকে টাকা দিচ্ছেন, সেই সরবরাহকারীকে বাছুন।');
            }
            if (! $request->boolean('new_party')) {
                return $this->fail($request, 'party_name', "“{$new}” নামে কোনো সরবরাহকারী নেই। বানান দেখুন, নতুন হলে “নতুন সরবরাহকারী” ঘরে টিক দিন।");
            }
            $party = ['key' => 'vendor_' . $new, 'type' => 'vendor', 'pub_id' => null, 'vendor' => $new, 'name' => $new, 'names' => [$new]];
        }

        // The same form sent twice (double click, back button) is one payment
        $key = $data['submit_key'] ?? null;
        $done = SupplierLedger::saved($key) ?: ($key ? null : $this->justSaved($party, $bill, $data));
        if ($done) {
            return $this->already($request, $done);
        }

        $amount = round((float) $data['amount'], 2);
        if ($bill) {
            $due = round(max(0, (float) $bill->grand_total - (float) $bill->payments()->sum('amount')), 2);
            if ($amount > $due) {
                $msg = 'এই বিলে বাকি ' . Bn::tk($due) . ', এর বেশি দেওয়া যাবে না।';

                return $request->expectsJson() ? response()->json(['success' => false, 'message' => $msg], 422) : back()->withInput()->with('error', $msg)->with('pay_again', true);
            }
        } else {
            $due = SupplierLedger::statement($party)['due'];
            if ($amount > $due && ! $request->boolean('allow_advance')) {
                return $this->fail($request, 'allow_advance', 'বাকি ' . Bn::tk($due) . '। এর বেশি ' . Bn::tk($amount - $due) . ' অগ্রিম হবে। ঠিক থাকলে “বাড়তি টাকা অগ্রিম” ঘরে টিক দিন।');
            }
        }

        $file = $request->file('attachment')?->store('supplier-receipts', 'local');
        try {
            $rows = SupplierLedger::pay($party, ['amount' => $amount, 'date' => $data['payment_date'], 'method' => $data['payment_method'], 'ref' => $data['transaction_ref'] ?? null,
                'note' => $data['note'] ?? null, 'due_date' => $data['due_date'] ?? null, 'submit_key' => $key, 'attachment' => $file ?: null], $bill);
        } catch (\Throwable $e) {
            if ($file) {
                Storage::disk('local')->delete($file);
            }
            if ($e instanceof UniqueConstraintViolationException && ($done = SupplierLedger::saved($key))) {
                return $this->already($request, $done);
            }
            throw $e;
        }

        $first = $rows->first();
        $advance = round((float) $rows->whereNull('purchase_id')->sum('amount'), 2);
        $this->access->log('supplier_payment', "{$party['name']}: ৳{$amount} পরিশোধ ({$first->payment_no})", PublisherPayment::class, $first->id);
        $msg = "{$party['name']}: " . Bn::tk($amount) . ' পরিশোধ লেখা হয়েছে।' . ($advance > 0 ? ' এর মধ্যে ' . Bn::tk($advance) . ' অগ্রিম।' : '');
        if ($request->expectsJson()) {
            $bill?->refresh();

            return response()->json(['success' => true, 'message' => $msg, 'voucher' => route('admin.purchases.payments.voucher', $first->id)] + ($bill ? [
                'purchase_id' => $bill->id, 'purchase_no' => $bill->purchase_no, 'paid_amount' => (float) $bill->paid_amount, 'due_amount' => (float) $bill->due_amount, 'payment_status' => $bill->payment_status,
            ] : []));
        }

        return back()->with('success', $msg)->with('paid_voucher', $first->id);
    }

    public function voucher(PublisherPayment $payment): View
    {
        $payment->load(['purchase.publisher', 'recorder', 'publisher']);
        $rows = SupplierLedger::voucherRows($payment);
        $payment->setRelation('purchase', $rows->count() === 1 ? $payment->purchase : null);
        $party = SupplierLedger::resolve($payment->publisher_id ? 'pub_' . $payment->publisher_id : 'vendor_' . ($payment->vendor_name ?: ($rows->first()->purchase?->party_name)));
        $contact = $party ? SupplierLedger::statement($party)['party'] : [];

        return view('admin.purchases.voucher', [
            'payment' => $payment, 'rows' => $rows, 'total' => round((float) $rows->sum('amount'), 2), 'voucherNo' => $payment->batch_no ?: $payment->payment_no,
            'partyKey' => $party['key'] ?? null, 'settings' => IdeaAccountingController::getInvoiceSettings(),
            'partyName' => $party['name'] ?? $payment->party_name, 'partyPhone' => $contact['phone'] ?? null ?: '—', 'partyAddress' => $contact['address'] ?? null ?: '—',
        ]);
    }

    /** The receipt kept with a payment. Private storage: only through this page's permission. */
    public function receipt(PublisherPayment $payment): StreamedResponse
    {
        abort_unless($payment->attachment && Storage::disk('local')->exists($payment->attachment), 404);

        return Storage::disk('local')->response($payment->attachment, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function destroy(Request $request, PublisherPayment $payment): RedirectResponse
    {
        $reason = trim($this->str($request, 'reason'));
        if (mb_strlen($reason) < 3) {
            return back()->with('error', 'কেন মুছছেন, সেটা লিখুন। পরিশোধটি মোছা হয়নি।');
        }
        $no = $payment->batch_no ?: $payment->payment_no;
        $total = SupplierLedger::void($payment, $reason);
        $this->access->log('supplier_payment_void', "ভাউচার {$no} (৳{$total}) মোছা হয়েছে। কারণ: {$reason}");

        return back()->with('success', "ভাউচার {$no} (" . Bn::tk($total) . ') মোছা হয়েছে, বাকির হিসাব ঠিক হয়েছে।');
    }

    /** Correct a name; if the new name is another supplier's, the two accounts become one. */
    public function rename(Request $request): RedirectResponse
    {
        $data = $request->validate(['party' => 'required|string|max:300', 'name' => 'required|string|min:2|max:255'], ['name.*' => 'সঠিক নাম লিখুন।']);
        $party = SupplierLedger::resolve($data['party']);
        if (! $party || $party['pub_id']) {
            return back()->with('error', 'এই নাম এখান থেকে বদলানো যায় না। প্রকাশনীর নাম প্রকাশক পাতায় বদলান।');
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $data['name']));
        $same = SupplierLedger::norm($name) === SupplierLedger::norm($party['name']);
        $other = $same ? null : SupplierLedger::byName($name);
        if ($other && $other['type'] === 'publisher') {
            return back()->with('error', 'এই নামে একটি প্রকাশনী আছে। অন্য নাম দিন।');
        }
        if ($other && ! $request->boolean('merge')) {
            return back()->withInput()->with('error', "“{$other['name']}” নামে আরেকজন আছে। দুজনের হিসাব এক করতে চাইলে “হিসাব এক করুন” ঘরে টিক দিন।");
        }
        SupplierLedger::rename($party, $other['name'] ?? $name);
        $this->access->log('supplier_rename', "সরবরাহকারী “{$party['name']}” → “" . ($other['name'] ?? $name) . '”' . ($other ? ' (দুই হিসাব এক)' : ''));

        return redirect()->route('admin.purchases.ledger', ['party' => 'vendor_' . ($other['name'] ?? $name)])->with('success', $other ? 'দুই হিসাব এক হয়েছে।' : 'নাম বদলেছে।');
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /** A text of the address; anything else (search[]=…) is empty. */
    private function str(Request $request, string $key): string
    {
        $v = $request->input($key);

        return is_scalar($v) ? trim((string) $v) : '';
    }

    private function filters(Request $request): array
    {
        $pick = fn (string $k, array $of) => array_key_exists($v = $this->str($request, $k), $of) ? $v : '';
        $day = fn (string $k) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v = $this->str($request, $k), $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;

        $period = $pick('period', self::PERIODS);
        [$from, $to] = SupplierLedger::period($period) ?? [$day('date_from'), $day('date_to')];
        if ($period === '' && ($from || $to)) {
            $period = 'custom';
        }
        $turned = $from && $to && $from > $to;
        if ($turned) {
            [$from, $to] = [$to, $from];
        }

        return [
            'search' => mb_substr($this->str($request, 'search'), 0, 100), 'type' => $pick('type', SupplierLedger::TYPES) ?: $pick('category', SupplierLedger::TYPES),
            'state' => $pick('state', self::STATES) ?: ($request->boolean('has_due') ? 'due' : ''), 'age' => $pick('age', SupplierLedger::AGES),
            'sort' => $pick('sort', ['due' => 1, 'name' => 1, 'last' => 1, 'billed' => 1, 'paid' => 1]), 'dir' => $pick('dir', ['asc' => 1, 'desc' => 1]) ?: null,
            'period' => $period, 'from' => $from, 'to' => $to, 'turned' => $turned,
        ];
    }

    public static function periodText(array $f): string
    {
        return match (true) {
            ! $f['from'] && ! $f['to']  => 'শুরু থেকে আজ পর্যন্ত',
            $f['from'] === $f['to']     => Bn::date($f['from']),
            ! $f['from']                => 'শুরু থেকে ' . Bn::date($f['to']) . ' পর্যন্ত',
            ! $f['to']                  => Bn::date($f['from']) . ' থেকে আজ পর্যন্ত',
            default                     => Bn::date($f['from']) . ' থেকে ' . Bn::date($f['to']),
        };
    }

    private function payee(array $data): ?array
    {
        return match (true) {
            ! empty($data['party'])        => SupplierLedger::resolve($data['party']),
            ! empty($data['publisher_id']) => SupplierLedger::resolve('pub_' . $data['publisher_id']),
            default                        => SupplierLedger::byName($data['vendor_name'] ?? $data['party_name'] ?? null),
        };
    }

    /** The other payment forms send no key: the very same payment by the same person within 20 seconds is a second click. */
    private function justSaved(array $party, ?PublisherPurchase $bill, array $data): ?PublisherPayment
    {
        $q = PublisherPayment::where('recorded_by', auth()->id())->where('created_at', '>=', now()->subSeconds(20))->whereDate('payment_date', $data['payment_date'])
            ->where('payment_method', $data['payment_method'])->where(fn ($q) => ($ref = $data['transaction_ref'] ?? null) ? $q->where('transaction_ref', $ref) : $q->whereNull('transaction_ref'));
        $q = $bill ? $q->where('purchase_id', $bill->id) : SupplierLedger::paymentsOf($q, $party);

        return $q->get()->groupBy(fn ($p) => $p->batch_no ?: $p->payment_no)->first(fn ($g) => abs((float) $g->sum('amount') - (float) $data['amount']) < 0.005)?->first();
    }

    private function already(Request $request, PublisherPayment $done): RedirectResponse|JsonResponse
    {
        $msg = 'এই পরিশোধ আগেই লেখা হয়েছে, দ্বিতীয়বার যোগ হয়নি।';

        return $request->expectsJson() ? response()->json(['success' => false, 'message' => $msg], 422) : back()->with('error', $msg)->with('paid_voucher', $done->id);
    }

    private function fail(Request $request, string $field, string $msg): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['success' => false, 'message' => $msg, 'errors' => [$field => [$msg]]], 422)
            : back()->withInput()->withErrors([$field => $msg]);
    }

    /** Text for WhatsApp and for copying. */
    private function share(array $s, array $f, array $settings): array
    {
        $p = $s['party'];
        $biz = $settings['business_name'] ?? 'আইডিয়া প্রকাশন';
        $rest = $s['advance'] > 0 ? 'অগ্রিম: ' . Bn::tk($s['advance']) : 'বাকি: ' . Bn::tk($s['due']);
        $lines = ["{$p['name']}", 'হিসাব: ' . self::periodText($f)];
        if ($s['opening'] != 0.0) {
            $lines[] = 'আগের জের: ' . Bn::tk($s['opening']);
        }
        array_push($lines, 'বিল: ' . Bn::tk($s['billed']), 'পরিশোধ: ' . Bn::tk($s['paid']), ($f['to'] && $f['to'] < now()->toDateString() ? Bn::date($f['to']) . ' তারিখে ' : '') . $rest);
        $text = implode("\n", $lines);

        return ['text' => $text, 'phone' => $mobile = SupplierLedger::mobile($p['phone'] ?? null),
            'url' => 'https://wa.me/' . $mobile . '?text=' . rawurlencode("আসসালামু আলাইকুম।\n{$text}\n\n{$biz}")];
    }

    // ── CSV: plain numbers that Excel can add up ───────────────────────────

    private function listCsv(array $rows, array $f): StreamedResponse
    {
        $n = fn ($v) => number_format((float) $v, 2, '.', '');
        $out = array_map(fn ($r) => [Csv::cell($r['name']), $r['party_type'] === 'publisher' ? 'প্রকাশনী' : 'প্রেস ও অন্যান্য', Csv::phone($r['phone']), Csv::cell($r['address'] === '—' ? '' : $r['address']),
            $r['invoice_count'], $n($r['opening']), $n($r['total_billed']), $n($r['total_paid']), $n($r['current_due']), $n($r['advance']), ...array_map($n, array_values($r['aging'])), $r['last_transaction']->format('Y-m-d')], $rows);
        $sum = fn (string $k) => $n(array_sum(array_column($rows, $k)));
        $out[] = ['মোট', '', '', '', (int) array_sum(array_column($rows, 'invoice_count')), $sum('opening'), $sum('total_billed'), $sum('total_paid'), $sum('current_due'), $sum('advance'),
            ...array_map(fn ($a) => $n(array_sum(array_map(fn ($r) => $r['aging'][$a], $rows))), array_keys(SupplierLedger::AGES)), ''];

        return Csv::download('suppliers' . ($f['from'] ? '-' . $f['from'] : '') . ($f['to'] ? '-to-' . $f['to'] : ''),
            ['সরবরাহকারী', 'ধরন', 'মোবাইল', 'ঠিকানা', 'বিল সংখ্যা', 'আগের জের', 'বিল', 'পরিশোধ', 'বাকি', 'অগ্রিম', ...array_values(SupplierLedger::AGES), 'শেষ লেনদেন'], $out);
    }

    private function statementCsv(array $s, string $period): StreamedResponse
    {
        $n = fn ($v) => number_format((float) $v, 2, '.', '');
        $out = [];
        if ($s['opening'] != 0.0) {
            $out[] = ['', 'আগের জের', '', '', '', '', '', $n($s['opening'])];
        }
        foreach ($s['entries'] as $e) {
            $out[] = [$e['date'], $e['type'] === 'bill' ? 'বিল' : 'পরিশোধ', Csv::cell($e['no']), Csv::cell($e['type'] === 'bill' ? $e['items'] : implode(', ', $e['bills'])),
                Csv::cell(trim(($e['method'] ?? '') . ' ' . ($e['ref'] ?? ''))), $e['debit'] > 0 ? $n($e['debit']) : '', $e['credit'] > 0 ? $n($e['credit']) : '', $n($e['balance'])];
        }
        $out[] = ['', 'মোট', '', Csv::cell($period), '', $n($s['billed']), $n($s['paid']), $n($s['balance'])];
        $name = trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $s['party']['name']), '-') ?: 'supplier';

        return Csv::download($name . '-khatiyan', ['তারিখ', 'লেনদেন', 'নম্বর', 'বিবরণ', 'মাধ্যম', 'বিল', 'পরিশোধ', 'জের'], $out);
    }
}
