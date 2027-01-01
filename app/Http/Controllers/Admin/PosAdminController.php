<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotice;
use App\Models\PosDevice;
use App\Models\PosPosting;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\SellerRequest;
use App\Models\User;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\FairStall;
use App\Support\PosCounter;
use App\Support\PosTerminal;
use App\Support\SellerAsk;
use App\Support\SellerMoney;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Book\Models\Book;
use Modules\Book\Models\Category;
use Modules\Inventory\Models\Location;

/**
 * Stall POS. The page (admin/pos/index) keeps the catalogue in the browser so search and barcode scans
 * work offline; every sale, void and register change answers with today's figures and the refreshed
 * sales list, so the page never reloads.
 */
class PosAdminController extends Controller
{
    public function __construct(
        protected AdminAccessService $accessService
    ) {}

    /** A bill waiting on a device is taken this many days back; the administrator may send older ones. */
    private const OFFLINE_DAYS = 7;

    public function index(): View
    {
        if (FairStall::homeless(auth()->user())) {
            $me = auth()->user();
            AdminNotice::tell('posting', $me->name . ' কাউন্টার খুলতে চেয়েছেন, কিন্তু কোনো স্টলে বসানো নেই।', FairStall::link(), 'homeless:' . $me->id . ':' . today()->toDateString());

            return view('admin.pos.no-stall', ['next' => FairStall::next((int) $me->id)]);
        }
        $register = PosTerminal::openRegister();
        $mine = FairStall::mine();
        $methods = PosTerminal::methods();
        $settings = PosTerminal::settings();
        if ($me = $this->counterSeller()) {   // no discount key past the seller's own limit
            $settings['presets'] = array_values(array_filter($settings['presets'], fn ($p) => $p <= SellerMoney::maxDiscount($me)));
        }

        return view('admin.pos.index', [
            'settings'   => $settings,
            'register'   => $register,
            'mine'       => $mine,
            'places'     => $mine ? collect() : rescue(fn () => Location::active()->withSum('inventories as units', 'quantity')->ordered()->get(['id', 'name', 'is_central', 'type']), collect(), false),
            'today'      => PosTerminal::today($me),
            'bills'      => $this->billsView(today()->toDateString()),
            'counter'    => $this->registerCard($register),
            'methods'    => $methods,
            'sellers'    => $me ? [] : PosTerminal::sellers(),
            'self'       => $me ? auth()->user()->name : null,
            'limit'      => $me ? SellerMoney::maxDiscount($me) : null,
            'people'     => $this->people(),
            'goal'       => $this->goal(),
            'posConfig'  => [
                'books'    => PosTerminal::books(160),
                'user'     => ['id' => auth()->id(), 'name' => auth()->user()->name],
                'strict'   => $this->strict(),
                'stall'    => (bool) ($register?->stallLocationId() ?? $mine),
                'day'      => today()->toDateString(),
                'register' => $register?->id,
                'ready'    => FairStall::ready(),
                'methods'  => $methods,
                'settings' => $settings,
                'cats'     => Category::orderBy('name')->pluck('name', 'id'),
                'routes'  => [
                    'catalog'  => route('admin.pos.offline-catalog'),
                    'search'   => route('admin.pos.search'),
                    'customer' => route('admin.pos.customers.search'),
                    'checkout' => route('admin.pos.checkout'),
                    'sync'     => route('admin.pos.offline-sync'),
                    'today'    => route('admin.pos.today'),
                    'shift'    => route('admin.pos.shift-report'),
                    'open'     => route('admin.pos.register.open'),
                    'close'    => route('admin.pos.register.close'),
                    'settings' => route('admin.pos.settings'),
                    'seller'   => route('admin.pos.seller', ['id' => '__ID__']),
                    'void'     => route('admin.pos.void', ['id' => '__ID__']),
                    'receipt'  => route('admin.pos.receipt', ['id' => '__ID__']),
                    'bills'    => route('admin.pos.bills'),
                    'beat'     => route('admin.pos.beat'),
                    'use'      => route('admin.pos.register.use'),
                    'exchange' => route('admin.pos.exchange', ['id' => '__ID__']),
                    'deliver'  => route('admin.pos.deliver', ['id' => '__ID__']),
                ],
            ],
        ]);
    }

    /** Every in-stock book, for the browser's copy of the catalogue. */
    public function offlineCatalog(): JsonResponse
    {
        $books = PosTerminal::books();

        return response()->json(['success' => true, 'books' => $books, 'count' => $books->count()]);
    }

    /**
     * The search box when the page's own copy of the catalogue is not enough (a book added after the
     * page opened, or the catalogue still loading). Same matching as the shop: PosTerminal::search().
     */
    public function searchBooks(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $filter = $request->boolean('only_idea') ? 'own' : (string) $request->input('filter', '');
        if ($filter === '' && ($cat = $request->input('category_id')) && $cat !== 'all') {
            $filter = 'cat:' . (int) $cat;
        }

        return response()->json(PosTerminal::search($q, $filter ?: null));
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        if (mb_strlen($q) < 3) {
            return response()->json([]);
        }

        // a seller finds only the customers they have sold to themselves
        if ($this->counterSeller()) {
            $digits = Bn::latin($q);

            return response()->json(FairStall::visible(PosSale::query())->whereNotNull('customer_phone')->where('customer_phone', 'like', '%' . addcslashes($digits, '%_\\') . '%')->latest('id')->limit(40)
                ->get(['id', 'customer_name', 'customer_phone'])->filter(fn ($s) => $s->customer())->unique('customer_phone')->take(6)
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->customer(), 'phone' => $s->customer_phone])->values());
        }

        $customers = User::where(function ($w) use ($q) {
            $w->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%");
        })->select('id', 'name', 'phone')->take(6)->get();

        return response()->json($customers);
    }

    /** Today's figures and sales list (the page polls this so two counters stay in step). */
    public function today(): JsonResponse
    {
        return response()->json(['success' => true, 'token' => csrf_token()] + $this->live());
    }

    /** The bills of a day, or of every day, as many as are asked for; $q looks in all of them. */
    public function bills(Request $request): JsonResponse
    {
        $data = $request->validate(['day' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:80', 'take' => 'nullable|integer|min:1|max:5000']);

        return response()->json(['success' => true] + $this->billsView($data['day'] ?? null, (string) ($data['q'] ?? ''), (int) ($data['take'] ?? 60)));
    }

    /**
     * A device at the counter says it is there and how many bills still wait on it, so the office knows of them.
     * Answers like today(): the page asks once a minute.
     */
    public function beat(Request $request): JsonResponse
    {
        $data = $request->validate(['device' => 'required|string|max:40|alpha_dash', 'queues' => 'nullable|array|max:20', 'queues.*.user_id' => 'required|integer', 'queues.*.count' => 'required|integer|min:0|max:100000',
            'queues.*.amount' => 'nullable|numeric|min:0|max:99999999', 'queues.*.oldest' => 'nullable|date']);
        if (FairStall::ready()) {
            $register = PosTerminal::openRegister();
            $queues = collect($data['queues'] ?? [])->keyBy('user_id');
            $me = (int) auth()->id();
            PosDevice::updateOrCreate(['device' => $data['device'], 'user_id' => $me], ['register_id' => $register?->id, 'seen_at' => now()] + $this->queueOf($queues->get($me)));
            // somebody else's bills left on the same device: only for people who have worked on it
            foreach (PosDevice::where('device', $data['device'])->where('user_id', '<>', $me)->get() as $other) {
                $other->update($this->queueOf($queues->get($other->user_id)));
            }
            foreach (PosDevice::with('user:id,name')->where('device', $data['device'])->where('unsent', '>', 0)->where('oldest_at', '<', now()->subMinutes(10))->get() as $late) {
                AdminNotice::tell('unsent', ($late->user?->name ?? 'একজন') . '-এর ' . Bn::num($late->unsent) . 'টি বিল (৳' . Bn::num($late->amount) . ') যন্ত্রে জমা আছে, সার্ভারে আসেনি।',
                    FairStall::link($register?->location_id), 'unsent:' . $data['device'] . ':' . $late->user_id . ':' . today()->toDateString());
            }
        }

        return $this->today();
    }

    private function queueOf(?array $q): array
    {
        $n = (int) ($q['count'] ?? 0);
        $oldest = $n && !empty($q['oldest']) ? rescue(fn () => \Carbon\Carbon::parse($q['oldest'])->setTimezone(config('app.timezone')), null, false) : null;

        return ['unsent' => $n, 'amount' => $n ? (float) ($q['amount'] ?? 0) : 0, 'oldest_at' => $oldest];
    }

    /**
     * One sale. Prices and the total come from the database, not from the page; the page's own total
     * is only checked against them. With 'exchange' books of an older bill come back in the same step.
     */
    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items'            => 'required_without:exchange|nullable|array|max:200',
            'items.*.id'       => 'nullable|integer',
            'items.*.title'    => 'required_without:items.*.id|nullable|string|max:200',
            'items.*.price'    => 'required_without:items.*.id|nullable|numeric|min:0|max:1000000',
            'items.*.qty'      => 'required|integer|min:1|max:' . PosCounter::MAX_QTY,
            'items.*.preorder' => 'nullable|boolean',
            'discount'         => 'nullable|numeric|min:0',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'payment_method'   => ['required', Rule::in(array_keys(PosTerminal::methods()))],
            'paid_cash'        => 'nullable|numeric|min:0',
            'tendered_amount'  => 'nullable|numeric|min:0',
            'trx_id'           => 'nullable|string|max:100',
            'customer_name'    => 'nullable|string|max:150',
            'customer_phone'   => 'nullable|string|max:50',
            'notes'            => 'nullable|string|max:500',
            'seller_id'        => 'nullable|integer',
            'client_uid'       => 'nullable|string|max:64|alpha_dash',
            'user_id'          => 'nullable|integer',
            'expected_on'      => 'nullable|date|after_or_equal:today',
            'exchange'                => 'nullable|array',
            'exchange.sale_id'        => 'required_with:exchange|integer',
            'exchange.returns'        => 'required_with:exchange|array|max:200',
            'exchange.returns.*.i'    => 'required|integer|min:0',
            'exchange.returns.*.qty'  => 'required|integer|min:1',
        ], [
            'items.required_without'  => 'কার্টে কোনো বই নেই।',
            'items.*.title.required_without' => 'হাতে লেখা আইটেমের নাম দিন।',
            'items.*.price.required_without' => 'হাতে লেখা আইটেমের দাম দিন।',
            'items.*.qty.*'           => 'এক বই ১ থেকে ' . Bn::num(PosCounter::MAX_QTY) . ' কপি পর্যন্ত নেওয়া যায়।',
            'payment_method.required' => 'পেমেন্ট মাধ্যম বাছুন।',
            'payment_method.in'       => 'এই পেমেন্ট মাধ্যম চালু নেই।',
            'expected_on.*'           => 'বই দেওয়ার তারিখ আজ বা তার পরের হতে হবে।',
        ]);
        if (! empty($data['user_id']) && (int) $data['user_id'] !== (int) auth()->id()) {
            return $this->fail('এই পাতা আরেকজনের নামে খোলা। পাতাটি রিলোড করুন।', 409);
        }
        $ready = FairStall::ready();
        $uid = $ready ? ($data['client_uid'] ?? null) : null;
        // the answer to this bill was lost on the way: it is given again, the bill is not written again
        if ($uid && $done = PosSale::where('client_uid', $uid)->first()) {
            return $this->sold($done, true);
        }
        if (empty($data['items']) && empty($data['exchange'])) {
            return $this->fail('কার্টে কোনো বই নেই।');
        }

        $register = PosTerminal::openRegister();
        if (! $register) {
            return $this->fail('আগে রেজিস্টার খুলুন।');
        }

        try {
            $seller = $this->sellerFor($data['seller_id'] ?? null);
            // validate() rebuilds the list rule by rule, which can reorder it; the receipt keeps the cashier's order
            $items = $data['items'] ?? [];
            ksort($items);
            $ctx = ['settings' => PosTerminal::settings(), 'stall' => $register->stallLocationId(), 'strict' => $this->strict(), 'offline' => false];
            $sale = DB::transaction(function () use ($data, $items, $register, $ctx, $seller, $uid, $ready) {
                $back = [];
                $of = null;
                if (! empty($data['exchange']) && $ready) {
                    $of = FairStall::visible(PosSale::with('register'))->whereKey($data['exchange']['sale_id'])->lockForUpdate()->first() ?? throw new \DomainException('বদলের আগের বিলটি পাওয়া যায়নি।');
                    $back = PosCounter::takeReturns($of, $data['exchange']['returns']);
                }
                $lines = array_map(fn ($item) => PosCounter::line($item, $ctx), array_values($items));

                $bill = PosTerminal::bill($lines, (float) ($data['discount_percent'] ?? 0), (float) ($data['discount'] ?? 0));
                if (($me = $this->counterSeller()) && $bill['total'] + 0.01 < ($least = PosTerminal::sellerFloor($lines, $me))) {
                    throw new \DomainException('আপনার ছাড়ের সীমা ' . Bn::num(SellerMoney::maxDiscount($me)) . '%। এই বিল ৳' . Bn::num(ceil($least)) . '-এর কমে করা যাবে না।');
                }
                $credit = round(-array_sum(array_column($back, 'total')), 2);
                $total = round($bill['total'] - $credit, 2);
                if ($me && $total < 0) {
                    throw new \DomainException('ফেরত বইয়ের দাম ৳' . Bn::num($credit) . '। নতুন বই এর কম দামের হলে টাকা ফেরত শুধু অফিস দিতে পারে।');
                }

                $preorder = $ready && in_array(true, array_column($lines, 'preorder'), true);
                $phone = trim((string) ($data['customer_phone'] ?? ''));
                if ($preorder && (trim((string) ($data['customer_name'] ?? '')) === '' || strlen(preg_replace('/\D/', '', Bn::latin($phone))) < 11)) {
                    throw new \DomainException('প্রি-অর্ডারে গ্রাহকের নাম ও ফোন নম্বর দিন।');
                }

                $method = $total < 0 ? 'cash' : $data['payment_method'];
                $kind = PosTerminal::methods()[$method]['kind'];
                $paidCash = match ($kind) {
                    'cash'  => $total,
                    'split' => round(min($total, (float) ($data['paid_cash'] ?? 0)), 2),
                    default => 0.0,
                };
                $paidOnline = round($total - $paidCash, 2);

                $tendered = isset($data['tendered_amount']) && $data['tendered_amount'] !== '' ? (float) $data['tendered_amount'] : null;
                if ($kind === 'cash' && $tendered !== null && $tendered > 0 && $tendered + 0.001 < $total) {
                    throw new \DomainException('গ্রাহকের দেওয়া টাকা বিলের চেয়ে কম।');
                }
                if ($kind === 'split' && ($paidCash <= 0 || $paidOnline <= 0)) {
                    throw new \DomainException('ভাগে দিলে ক্যাশ ও অনলাইন দুই অংশই লিখুন।');
                }
                $drawer = PosRegister::lockForUpdate()->find($register->id);
                if (! $drawer?->isOpen()) {
                    throw new \DomainException('রেজিস্টার এইমাত্র বন্ধ হয়েছে। আবার খুলে বিল করুন।');
                }
                if ($paidCash < 0 && (float) $drawer->current_cash + $paidCash < 0) {
                    throw new \DomainException('ড্রয়ারে ফেরত দেওয়ার মতো এত ক্যাশ নেই।');
                }

                $sale = PosSale::create([
                    'register_id'      => $register->id,
                    'receipt_no'       => PosTerminal::newReceiptNo(),
                    'cashier_id'       => auth()->id(),
                    'customer_name'    => trim((string) ($data['customer_name'] ?? '')) ?: 'Walk-in Customer',
                    'customer_phone'   => $phone ?: null,
                    'subtotal'         => round($bill['subtotal'] - $credit, 2),
                    'discount'         => $bill['discount'],
                    'discount_percent' => $bill['percent'],
                    'total'            => $total,
                    'paid_cash'        => $paidCash,
                    'paid_online'      => $paidOnline,
                    'tendered_amount'  => $kind === 'cash' ? $tendered : null,
                    'change_amount'    => $kind === 'cash' && $tendered ? round(max(0, $tendered - $total), 2) : 0,
                    'payment_method'   => $method,
                    'trx_id'           => $kind === 'cash' ? null : (trim((string) ($data['trx_id'] ?? '')) ?: null),
                    'items_json'       => array_merge($lines, $back),
                    'notes'            => trim((string) ($data['notes'] ?? '')) ?: null,
                    'status'           => 'completed',
                ] + ($seller ? ['seller_id' => $seller] : []) + ($uid ? ['client_uid' => $uid] : []) + ($of ? ['exchange_of' => $of->id] : [])
                    + ($preorder ? ['is_preorder' => true, 'expected_on' => $data['expected_on'] ?? null] : []));
                SellerMoney::syncPos($sale);

                if ($paidCash != 0) {
                    $drawer->update(['current_cash' => round((float) $drawer->current_cash + $paidCash, 2)]);
                }

                return $sale;
            });
        } catch (\DomainException $e) {
            return $this->fail(\App\Support\SafeError::text($e));
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // the same bill arrived twice at the same moment: the other one was written
            if ($uid && $done = PosSale::where('client_uid', $uid)->first()) {
                return $this->sold($done, true);
            }
            throw $e;
        }

        $this->accessService->log('pos_sale', "POS receipt #{$sale->receipt_no} generated (Total: ৳{$sale->total})");
        PosCounter::watchDiscount($sale, auth()->user());

        return $this->sold($sale, false);
    }

    /** The answer to a finished bill; $again: it had been written before. */
    private function sold(PosSale $sale, bool $again): JsonResponse
    {
        if ($again && (int) $sale->cashier_id !== (int) auth()->id()) {
            return $this->fail('এই বিলটি আগেই আরেকজনের নামে উঠেছে। পাতাটি রিলোড করুন।', 409);
        }

        return response()->json([
            'success'     => true,
            'again'       => $again,
            'message'     => $again ? "বিল #{$sale->receipt_no} আগেই উঠেছে, দুবার লেখা হয়নি।" : "বিল #{$sale->receipt_no} হয়েছে।",
            'sale'        => ['id' => $sale->id, 'receipt_no' => $sale->receipt_no, 'total' => (float) $sale->total, 'change' => (float) $sale->change_amount],
            'receipt_url' => route('admin.pos.receipt', $sale->id),
            'stock'       => $this->stockOf(array_column((array) $sale->items_json, 'id')),
        ] + $this->live());
    }

    /**
     * Bills made while the stall had no internet. A bill already on the server (by its device number or its receipt number)
     * is skipped, so a retry after a dropped answer never records it twice. Each bill is taken only from the person who made it,
     * and goes to the register it was made at, also when that has been closed meanwhile.
     */
    public function syncOfflineSales(Request $request): JsonResponse
    {
        $salesList = $request->input('sales', []);
        if (empty($salesList) || ! is_array($salesList)) {
            return $this->fail('সিঙ্ক করার মতো অফলাইন বিল নেই।');
        }
        $ready = FairStall::ready();
        $settings = PosTerminal::settings();
        $current = PosTerminal::openRegister();
        $synced = $skipped = $failed = $touched = $refused = $waiting = [];
        $money = 0.0;

        foreach (array_slice($salesList, 0, 500) as $saleData) {
            $receiptNo = is_array($saleData) && is_scalar($saleData['receipt_no'] ?? null) ? mb_substr(trim((string) $saleData['receipt_no']), 0, 50) : '';
            if ($receiptNo === '' || ! is_array($saleData['items'] ?? null) || ! $saleData['items']) {
                continue;
            }
            if (! empty($saleData['user_id']) && (int) $saleData['user_id'] !== (int) auth()->id()) {
                $waiting[] = $receiptNo;   // somebody else's: goes when they sign in themselves
                continue;
            }
            $uid = $ready && is_string($saleData['client_uid'] ?? null) && preg_match('/^[\w-]{8,64}$/', $saleData['client_uid']) ? $saleData['client_uid'] : null;
            if (PosSale::where('receipt_no', $receiptNo)->when($uid, fn ($q) => $q->orWhere('client_uid', $uid))->exists()) {
                $skipped[] = $receiptNo;
                continue;
            }
            $soldAt = $this->soldAt($saleData['timestamp'] ?? null);
            if (! $soldAt) {
                $refused[] = ['receipt' => $receiptNo, 'why' => 'বিলের তারিখ ' . Bn::num(self::OFFLINE_DAYS) . ' দিনের বেশি পুরোনো'];
                $this->tellRefused($saleData, $receiptNo);
                continue;
            }
            $register = $this->registerOf($saleData['register_id'] ?? null, $soldAt) ?? $current;
            if (! $register) {
                $waiting[] = $receiptNo;
                continue;
            }

            try {
                DB::transaction(function () use ($saleData, $receiptNo, $uid, $ready, $register, $soldAt, $settings, &$touched, &$money) {
                    $ctx = ['settings' => $settings, 'stall' => $register->stallLocationId(), 'strict' => false, 'offline' => true, 'note' => 'POS বিক্রি (অফলাইন) ' . $receiptNo];
                    $lines = array_map(fn ($item) => PosCounter::line(is_array($item) ? $item : [], $ctx), array_values(array_slice($saleData['items'], 0, 200)));
                    $touched = array_merge($touched, array_filter(array_column($lines, 'id')));

                    $method = in_array($saleData['payment_method'] ?? 'cash', PosTerminal::acceptedMethods(), true) ? ($saleData['payment_method'] ?? 'cash') : 'cash';
                    // worked out here from the lines; what the device wrote is only kept as a note when it differs
                    $num = fn (string $key) => is_numeric($saleData[$key] ?? null) ? max(0.0, (float) $saleData[$key]) : 0.0;
                    $text = fn (string $key, int $max) => is_scalar($saleData[$key] ?? null) ? (mb_substr(trim((string) $saleData[$key]), 0, $max) ?: null) : null;
                    $bill = PosTerminal::bill($lines, $num('discount_percent'), $num('discount'));
                    $total = $bill['total'];
                    $kind = PosTerminal::methods()[$method]['kind'] ?? ($method === 'cash' ? 'cash' : ($num('paid_cash') > 0 ? 'split' : 'online'));
                    $paidCash = match ($kind) {
                        'cash'  => $total,
                        'split' => round(min($total, $num('paid_cash')), 2),
                        default => 0.0,
                    };
                    $note = 'অফলাইন বিল, পাঠানো ' . now()->format('d/m/Y h:i A');
                    try {
                        $seller = $this->sellerFor($saleData['seller_id'] ?? null);
                    } catch (\DomainException) {
                        $seller = null;   // the sale is made: it stays, without the seller
                        $note .= ' · সেলার বসানো যায়নি, অ্যাকাউন্ট চালু নেই';
                    }
                    if (($me = $this->counterSeller()) && $total + 0.01 < PosTerminal::sellerFloor($lines, $me)) {
                        $note .= ' · সেলারের ছাড়ের সীমার চেয়ে কম দামে বিক্রি';   // already sold: kept, and the office can see it
                    }
                    if (abs($num('total') - $total) > 0.01) {
                        $note .= ' · যন্ত্রে মোট লেখা ছিল ৳' . number_format($num('total'), 2);
                    }
                    if (! $register->isOpen()) {
                        $note .= ' · রেজিস্টার বন্ধের পরে এসেছে';
                    }
                    $preorder = $ready && in_array(true, array_column($lines, 'preorder'), true);
                    $expected = $preorder ? rescue(fn () => \Carbon\Carbon::parse($saleData['expected_on'] ?? '')->toDateString(), null, false) : null;

                    $sale = new PosSale([
                        'register_id'      => $register->id,
                        'receipt_no'       => $receiptNo,
                        'cashier_id'       => auth()->id(),
                        'customer_name'    => $text('customer_name', 150) ?? 'Walk-in Customer (Offline)',
                        'customer_phone'   => $text('customer_phone', 50),
                        'subtotal'         => $bill['subtotal'],
                        'discount'         => $bill['discount'],
                        'discount_percent' => $bill['percent'],
                        'total'            => $total,
                        'paid_cash'        => $paidCash,
                        'paid_online'      => round($total - $paidCash, 2),
                        'payment_method'   => $method,
                        'trx_id'           => $text('trx_id', 100),
                        'items_json'       => $lines,
                        'notes'            => $text('notes', 500) . PosSale::SYSTEM_NOTE . $note . ']',
                        'status'           => 'completed',
                    ] + ($seller ? ['seller_id' => $seller] : []) + ($uid ? ['client_uid' => $uid] : []) + ($preorder ? ['is_preorder' => true, 'expected_on' => empty($saleData['expected_on']) ? null : $expected] : []));
                    $sale->created_at = $soldAt;   // the day it was sold, not the day it was sent
                    $sale->save();
                    SellerMoney::syncPos($sale);

                    if ($paidCash > 0) {
                        $register->increment('current_cash', $paidCash);
                    }
                    PosCounter::watchDiscount($sale, auth()->user());
                    $money += $total;
                });
                $synced[] = $receiptNo;
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $skipped[] = $receiptNo;   // sent twice at the same moment
            } catch (\Throwable $e) {
                $failed[] = $receiptNo;
                Log::error('Offline POS sync error: ' . $e->getMessage(), ['receipt' => $receiptNo]);
            }
        }

        if ($waiting && ! $synced && ! $skipped && ! $refused && ! $failed) {
            return $this->fail('আগে রেজিস্টার খুলুন, তারপর অফলাইন বিল পাঠান। বিলগুলো এই যন্ত্রে জমা আছে।');
        }
        if ($synced) {
            $this->accessService->log('pos_offline_sync', 'Synced ' . count($synced) . ' offline POS sales to server database');
            if (! auth()->user()->isAdmin()) {
                AdminNotice::tell('unsent', auth()->user()->name . '-এর জমা থাকা ' . Bn::num(count($synced)) . 'টি বিল এসেছে, মোট ৳' . Bn::num($money) . '।', FairStall::link($current?->location_id));
            }
        }

        return response()->json([
            'success'      => true,
            'message'      => count($synced) . 'টি অফলাইন বিল সিঙ্ক হয়েছে।' . ($refused ? ' ' . Bn::num(count($refused)) . 'টি নেওয়া যায়নি।' : ''),
            'synced_count' => count($synced),
            'receipts'     => $synced,
            'done'         => array_merge($synced, $skipped),
            'failed'       => $failed,
            'refused'      => $refused,
            'stock'        => $this->stockOf($touched),
        ] + $this->live());
    }

    /** When a bill of a device was made; null: too long ago to be taken. A clock that runs ahead counts as now. */
    private function soldAt(mixed $at): ?\Carbon\Carbon
    {
        $sold = is_string($at) && $at !== '' ? rescue(fn () => \Carbon\Carbon::parse($at)->setTimezone(config('app.timezone')), null, false) : null;
        if (! $sold || $sold->isFuture()) {
            return now();
        }

        return $sold->lt(now()->subDays(auth()->user()->isAdmin() ? 90 : self::OFFLINE_DAYS)) ? null : $sold;
    }

    /** The register a bill was made at, open or closed since. A seller's: only at a stall they stood at that day. */
    private function registerOf(mixed $id, \Carbon\Carbon $soldAt): ?PosRegister
    {
        $register = is_numeric($id) && FairStall::ready() ? PosRegister::find((int) $id) : null;
        if (! $register || ! ($me = $this->counterSeller())) {
            return $register;
        }

        return $register->location_id && ((int) $register->opened_by === $me || PosPosting::onDay($soldAt)->where('user_id', $me)->where('location_id', $register->location_id)->exists()) ? $register : null;
    }

    /** A bill that could not be taken is told to the administrator with what is on it, so it is not lost. */
    private function tellRefused(array $bill, string $no): void
    {
        $books = implode(', ', array_map(fn ($i) => (is_array($i) && is_scalar($i['title'] ?? null) ? $i['title'] : 'বই') . ' × ' . Bn::num((int) ($i['qty'] ?? 1)), array_slice($bill['items'], 0, 6)));
        AdminNotice::tell('unsent', auth()->user()->name . "-এর পুরোনো বিল {$no} নেওয়া হয়নি। তারিখ " . mb_substr((string) (is_scalar($bill['timestamp'] ?? null) ? $bill['timestamp'] : ''), 0, 10)
            . ', মোট ৳' . Bn::num(is_numeric($bill['total'] ?? null) ? (float) $bill['total'] : 0) . ": {$books}", FairStall::link(), 'refused:' . auth()->id() . ':' . $no);
    }

    public function receipt(int $id): View
    {
        $sale = FairStall::visible(PosSale::with(['cashier', 'register', 'voidedByUser']))->findOrFail($id);

        return view('admin.pos.receipt', compact('sale'));
    }

    /** Cancels a bill. A seller only asks for it: the administrator cancels. */
    public function voidSale(Request $request, int $id): JsonResponse
    {
        $sale = FairStall::visible(PosSale::query())->findOrFail($id);
        $reason = $request->string('reason')->trim()->value();
        if ($this->counterSeller()) {
            return $this->askVoid($sale, $reason);
        }
        try {
            $ids = PosCounter::void($sale->id, $reason ?: 'Customer refund / void');
        } catch (\DomainException $e) {
            return $this->fail(\App\Support\SafeError::text($e));
        }
        if (! auth()->user()->isAdmin()) {
            AdminNotice::tell('void', auth()->user()->name . " বিল {$sale->receipt_no} বাতিল করেছেন (৳" . Bn::num((float) $sale->total) . ')। ' . $reason, route('admin.pos.receipt', $sale->id, false), 'voided:' . $sale->id);
        }

        return response()->json([
            'success' => true,
            'message' => "বিল #{$sale->receipt_no} বাতিল হয়েছে, বই স্টকে ফিরেছে।",
            'stock'   => $this->stockOf($ids),
        ] + $this->live());
    }

    private function askVoid(PosSale $sale, string $reason): JsonResponse
    {
        if (! \App\Support\SellerRules::ready()) {
            return $this->fail('ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।', 503);
        }
        if ($sale->isVoided()) {
            return $this->fail('এই বিল আগেই বাতিল হয়েছে।');
        }
        if (mb_strlen($reason) < 3) {
            return $this->fail('কেন বাতিল করতে চান লিখুন।');
        }
        if (in_array($sale->id, $this->voidAsked(), true)) {
            return $this->fail('এই বিলের আবেদন আগেই গেছে। অ্যাডমিনের উত্তরের অপেক্ষা করুন।');
        }
        try {
            SellerAsk::open(auth()->user(), 'pos_void', ['sale_id' => $sale->id, 'receipt_no' => $sale->receipt_no], (float) $sale->total, mb_substr($reason, 0, 500));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->fail($e->getMessage());
        }
        AdminNotice::tell('void', auth()->user()->name . " বিল {$sale->receipt_no} (৳" . Bn::num((float) $sale->total) . ") বাতিলের আবেদন করেছেন: {$reason}", route('admin.seller-control.index', [], false) . '#asks');

        return response()->json(['success' => true, 'message' => 'আবেদন অ্যাডমিনের কাছে গেছে। অনুমোদন দিলে বিল বাতিল হবে।'] + $this->live());
    }

    /** Ids of the bills whose cancellation has been asked for and not answered. @return int[] */
    private function voidAsked(): array
    {
        return \App\Support\SellerRules::ready()
            ? SellerRequest::where('type', 'pos_void')->where('status', 'open')->get(['data'])->map(fn ($r) => (int) ($r->data['sale_id'] ?? 0))->all() : [];
    }

    /** What of a bill can still be exchanged. */
    public function exchange(int $id): JsonResponse
    {
        abort_unless(FairStall::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $sale = FairStall::visible(PosSale::query())->findOrFail($id);
        $lines = $sale->isVoided() ? [] : PosCounter::exchangeable($sale);

        return $lines ? response()->json(['success' => true, 'id' => $sale->id, 'receipt_no' => $sale->receipt_no, 'lines' => $lines])
            : $this->fail('এই বিলে বদল করার মতো বই নেই।');
    }

    /** The pre-ordered books of a bill are handed over at the counter. */
    public function deliver(int $id): JsonResponse
    {
        $sale = FairStall::visible(PosSale::query())->findOrFail($id);
        try {
            PosCounter::deliver($sale->id, false, PosTerminal::openRegister()?->stallLocationId() ?? FairStall::mine()?->location_id, $this->strict());
        } catch (\DomainException $e) {
            return $this->fail(\App\Support\SafeError::text($e));
        }
        $this->accessService->log('pos_preorder_delivered', "Pre-order #{$sale->receipt_no} handed over");

        return response()->json(['success' => true, 'message' => "{$sale->receipt_no}: বই দেওয়া হলো।", 'stock' => $this->stockOf(array_column((array) $sale->items_json, 'id'))] + $this->live());
    }

    /** Puts a finished bill in a seller's name, or back to the office. The figures of both sellers follow. */
    public function setSeller(Request $request, int $id): JsonResponse
    {
        abort_if($this->selfSeller() !== null, 403, 'সেলার নিজে বিলের সেলার বদলাতে পারেন না।');
        abort_unless(PosTerminal::sellersReady(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $request->validate(['seller_id' => 'nullable|integer']);
        try {
            $seller = $this->sellerFor($request->input('seller_id'));
        } catch (\DomainException $e) {
            return $this->fail(\App\Support\SafeError::text($e));
        }
        $why = DB::transaction(function () use ($id, $seller) {
            $sale = PosSale::lockForUpdate()->findOrFail($id);
            if ($sale->isVoided()) {
                return 'বাতিল বিলে সেলার বসানো যায় না।';
            }
            if (!$sale->created_at->isToday() && !auth()->user()->isAdmin()) {
                return 'আগের দিনের বিলের সেলার শুধু অ্যাডমিন বদলাতে পারেন।';
            }
            $old = $sale->seller?->name ?? 'অফিস';
            $sale->update(['seller_id' => $seller]);
            SellerMoney::syncPos($sale);
            $this->accessService->log('pos_sale_seller', "Bill #{$sale->receipt_no}: {$old} → " . ($sale->fresh()->seller?->name ?? 'অফিস'));

            return null;
        });

        return $why ? $this->fail($why) : response()->json(['success' => true, 'message' => $seller ? 'বিলে সেলারের নাম বসেছে।' : 'বিলটি অফিসের বিক্রি হলো।'] + $this->live());
    }

    /** The open register's shift (Z-report). */
    public function shiftReport(): JsonResponse
    {
        $shift = PosTerminal::shift();
        if ($this->counterSeller()) {
            $shift['sellers'] = [];   // the drawer has to be counted, the other sellers' sales are not theirs to see
        }

        return response()->json(['success' => true, 'unsent' => $this->unsentAt(PosTerminal::openRegister())] + $shift);
    }

    /** Bills of this register still waiting on other people's devices. */
    private function unsentAt(?PosRegister $register): array
    {
        return $register && FairStall::ready()
            ? PosDevice::with('user:id,name')->where('register_id', $register->id)->where('unsent', '>', 0)->where('user_id', '<>', auth()->id())->get()
                ->map(fn ($d) => ['name' => $d->user?->name, 'count' => $d->unsent, 'amount' => $d->amount])->all()
            : [];
    }

    public function closeRegister(Request $request): JsonResponse
    {
        $register = PosTerminal::openRegister();
        if (! $register) {
            return $this->fail('কোনো রেজিস্টার খোলা নেই।');
        }

        $data = $request->validate([
            'closing_cash' => 'required|numeric|min:0|max:99999999',
            'notes'        => 'nullable|string|max:500',
            'register_id'  => 'nullable|integer',
            'unsent'       => 'nullable|integer|min:0|max:100000',
            'unsent_amount' => 'nullable|numeric|min:0|max:99999999',
        ], ['closing_cash.required' => 'ড্রয়ারে গুনে পাওয়া টাকা লিখুন।']);
        if (! empty($data['register_id']) && (int) $data['register_id'] !== $register->id) {
            return $this->fail('এই রেজিস্টার আগেই বন্ধ হয়েছে। পাতাটি রিলোড করুন।', 409);
        }

        $register->update([
            'status'       => 'closed',
            'closing_cash' => (float) $data['closing_cash'],
            'closed_by'    => auth()->id(),
            'closed_at'    => now(),
            'notes'        => $data['notes'] ?? null,
        ]);

        $diff = round((float) $data['closing_cash'] - (float) $register->current_cash, 2);
        $this->accessService->log('pos_register_close', "Register '{$register->name}' closed (Cash: ৳{$data['closing_cash']}, difference: {$diff})");
        $unsent = (int) ($data['unsent'] ?? 0);
        if (! auth()->user()->isAdmin() && ($unsent || $diff != 0.0)) {
            AdminNotice::tell('register', auth()->user()->name . " “{$register->name}” বন্ধ করেছেন।"
                . ($diff != 0.0 ? ' ক্যাশ ৳' . Bn::num(abs($diff)) . ($diff > 0 ? ' বেশি।' : ' কম।') : '')
                . ($unsent ? ' ' . Bn::num($unsent) . 'টি বিল (৳' . Bn::num((float) ($data['unsent_amount'] ?? 0)) . ') যন্ত্রে জমা রেখে।' : ''), FairStall::link($register->location_id), 'closed:' . $register->id);
        }

        return response()->json([
            'success'    => true,
            'message'    => 'রেজিস্টার বন্ধ হয়েছে।',
            'difference' => $diff,
        ] + $this->live());
    }

    public function openRegister(Request $request): JsonResponse
    {
        $mine = FairStall::mine();
        $data = $request->validate([
            'name'         => [$mine ? 'nullable' : 'required', 'string', 'max:150'],
            'location'     => 'nullable|string|max:150',
            'location_id'  => 'nullable|integer|exists:locations,id',
            'opening_cash' => 'required|numeric|min:0|max:99999999',
        ], [
            'name.required'         => 'রেজিস্টারের নাম দিন।',
            'opening_cash.required' => 'শুরুর ক্যাশ লিখুন (না থাকলে ০)।',
        ]);
        if ($mine) {   // a seller's register is that of their stall, whatever was sent
            $data = ['name' => $mine->stall->name, 'location' => $mine->stall->address, 'location_id' => $mine->location_id] + $data;
        }
        FairStall::closeStale();

        $place = ! empty($data['location_id']) ? Location::find($data['location_id']) : null;
        $placeId = $place && ! $place->is_central ? $place->id : null;
        $register = DB::transaction(function () use ($data, $place, $placeId) {
            Location::whereKey($place?->id)->lockForUpdate()->value('id');   // two people at one stall open one register
            // each stall and each counter has its own drawer; an open one has to be counted before it opens again
            $open = PosRegister::with('user:id,name')->where('status', 'open')
                ->when(FairStall::ready(), fn ($q) => $placeId ? $q->where('location_id', $placeId)
                    : $q->where('name', $data['name'])->where(fn ($w) => $w->whereNull('location_id')->orWhereIn('location_id', Location::where('is_central', true)->select('id'))))
                ->latest('id')->first();
            if ($open) {
                return "“{$open->name}” রেজিস্টার খোলা আছে" . ($open->user ? " ({$open->user->name})" : '') . '। আগে ড্রয়ারের টাকা গুনে সেটি বন্ধ করুন।';
            }

            return PosRegister::create([
                'name'         => $data['name'],
                'location'     => $data['location'] ?? null,
                'location_id'  => $data['location_id'] ?? null,
                'opening_cash' => (float) $data['opening_cash'],
                'current_cash' => (float) $data['opening_cash'],
                'opened_by'    => auth()->id(),
                'status'       => 'open',
            ]);
        });
        if (is_string($register)) {
            return $this->fail($register);
        }
        session(['pos_register' => $register->id]);

        $this->accessService->log('pos_register_open', "Opened register '{$register->name}' (Opening: ৳{$register->opening_cash})");
        if (! auth()->user()->isAdmin()) {
            AdminNotice::tell('register', auth()->user()->name . " “{$register->name}” রেজিস্টার খুলেছেন, শুরুর ক্যাশ ৳" . Bn::num((float) $register->opening_cash) . '।', FairStall::link($placeId), 'open:' . $register->id);
        }

        return response()->json([
            'success'  => true,
            'message'  => 'রেজিস্টার খোলা হয়েছে।',
        ] + $this->live());
    }

    /** The office moves to another open register. */
    public function useRegister(Request $request): JsonResponse
    {
        abort_if($this->counterSeller() !== null, 403, 'আপনার রেজিস্টার আপনার স্টলেরটি।');
        $register = PosRegister::where('status', 'open')->find($request->integer('register_id'));
        if (! $register) {
            return $this->fail('রেজিস্টারটি আর খোলা নেই।');
        }
        session(['pos_register' => $register->id]);

        return response()->json(['success' => true, 'message' => "এখন “{$register->name}” থেকে বিল হবে।"] + $this->live());
    }

    /** Counter settings: selling without counted stock, changing a price, the discount buttons. */
    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sell_without_stock' => 'required|boolean',
            'edit_price'         => 'required|boolean',
            'presets'            => 'nullable|string|max:100',
            'alert_discount'     => 'nullable|integer|min:0|max:100',
        ]);

        $settings = PosTerminal::saveSettings($data, auth()->id());
        $this->accessService->log('pos_settings', 'POS settings changed: ' . json_encode($settings));

        return response()->json(['success' => true, 'message' => 'সেটিংস সংরক্ষণ হয়েছে।', 'settings' => $settings]);
    }

    /** The person at the counter, when that is a seller. */
    private function counterSeller(): ?int
    {
        return auth()->user()?->role === User::ROLE_SELLER ? (int) auth()->id() : null;
    }

    /** A seller sells only what lies on their stall; the rest is a pre-order. */
    private function strict(): bool
    {
        return $this->counterSeller() !== null && FairStall::ready();
    }

    /** The same, once the database can hold a seller on a bill: every bill they make is their own. */
    private function selfSeller(): ?int
    {
        return PosTerminal::sellersReady() ? $this->counterSeller() : null;
    }

    /** Whose sale it is; null: the office's. Only an approved, active seller can be given one. */
    private function sellerFor(mixed $wanted): ?int
    {
        $id = $this->selfSeller() ?? (is_numeric($wanted) ? (int) $wanted : 0);
        if ($id < 1 || !PosTerminal::sellersReady()) {
            return null;
        }
        $seller = User::find($id);
        if (!$seller || !SellerMoney::maySell($seller)) {
            throw new \DomainException('এই সেলারের অ্যাকাউন্ট চালু নেই। অন্য সেলার বা “অফিসের বিক্রি” বাছুন।');
        }

        return $id;
    }

    /** The shared target of the stall this counter stands at. */
    private function goal(): ?array
    {
        $place = PosTerminal::openRegister()?->location_id ?? FairStall::mine()?->location_id;
        $stall = $place ? \Modules\Inventory\Models\Location::find($place) : null;

        return $stall && !$stall->is_central ? \App\Support\FairTeam::of($stall) : null;
    }

    /** A seller at the counter sees only their own figures. */
    private function people(): array
    {
        return PosTerminal::sellersToday($this->counterSeller());
    }

    /** Today's figures plus the rendered sales list. */
    private function live(): array
    {
        $me = $this->counterSeller();

        return [
            'today' => PosTerminal::today($me),
            'people' => view('admin.pos.partials.sellers', ['goal' => $this->goal(), 'people' => $this->people(), 'links' => auth()->user()->isAdmin()])->render(),
            'register' => $this->registerCard(PosTerminal::openRegister()),
        ] + $this->billsView(today()->toDateString());
    }

    /** The sales list as the page shows it. @return array{rows: string, rows_shown: int, rows_total: int} */
    private function billsView(?string $day, string $q = '', int $take = 60): array
    {
        $bills = PosTerminal::bills($day, $q, $take);

        return ['rows' => view('admin.pos.partials.sales-rows', ['sales' => $bills['rows'], 'sellers' => $this->counterSeller() ? [] : PosTerminal::sellers(), 'asked' => $this->voidAsked(),
            'dated' => $day !== today()->toDateString(), 'selling' => FairStall::ready()])->render(), 'rows_shown' => $bills['rows']->count(), 'rows_total' => $bills['total']];
    }

    /** The register on the page, and for the office the others that are open. Null: none is open here. */
    private function registerCard(?PosRegister $register): ?array
    {
        if (! $register) {
            return null;
        }
        $others = $this->counterSeller() ? [] : FairStall::openRegisters()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name . ($r->user ? ' · ' . $r->user->name : '')])->all();

        return ['id' => $register->id, 'name' => $register->name, 'location' => $register->location, 'stall' => $register->stallLocationId() ? $register->stockPlace?->name : null,
            'by' => $register->user?->name, 'at' => Bn::text($register->created_at?->format('h:i')), 'others' => count($others) > 1 ? $others : []];
    }

    /** id => copies left, for the cards on the page. */
    private function stockOf(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if (! $ids) {
            return [];
        }
        $stall = PosTerminal::openRegister()?->stallLocationId() ?? FairStall::mine()?->location_id;
        if ($stall) {
            $here = FairStall::shelf($stall, $ids);

            return collect($ids)->mapWithKeys(fn ($id) => [$id => $here[$id] ?? 0])->all();
        }

        return Book::whereIn('id', $ids)->pluck('stock_quantity', 'id')->map(fn ($v) => (int) $v)->all();
    }

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
