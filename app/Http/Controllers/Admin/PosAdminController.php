<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\User;
use App\Services\AdminAccessService;
use App\Support\PosTerminal;
use App\Support\SellerMoney;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Book\Models\Book;
use Modules\Book\Models\Category;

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

    public function index(): View
    {
        $methods = PosTerminal::methods();
        $settings = PosTerminal::settings();
        if ($me = $this->counterSeller()) {   // no discount key past the seller's own limit
            $settings['presets'] = array_values(array_filter($settings['presets'], fn ($p) => $p <= SellerMoney::maxDiscount($me)));
        }

        return view('admin.pos.index', [
            'settings'   => $settings,
            'register'   => PosTerminal::openRegister(),
            'places'     => class_exists(\Modules\Inventory\Models\Location::class)
                ? rescue(fn () => \Modules\Inventory\Models\Location::active()->withSum('inventories as units', 'quantity')->ordered()->get(['id', 'name', 'is_central', 'type']), collect(), false)
                : collect(),
            'today'      => PosTerminal::today($me),
            'sales'      => PosTerminal::recentSales(60, $me),
            'methods'    => $methods,
            'sellers'    => $me ? [] : PosTerminal::sellers(),
            'self'       => $me ? auth()->user()->name : null,
            'limit'      => $me ? SellerMoney::maxDiscount($me) : null,
            'people'     => $this->people(),
            'posConfig'  => [
                'books'    => PosTerminal::books(160),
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

        $customers = User::where(function ($w) use ($q) {
            $w->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%");
        })->select('id', 'name', 'phone')->take(6)->get();

        return response()->json($customers);
    }

    /** Today's figures and sales list (the page polls this so two counters stay in step). */
    public function today(): JsonResponse
    {
        return response()->json(['success' => true] + $this->live());
    }

    /**
     * One sale. Prices and the total come from the database, not from the page; the page's own total
     * is only checked against them.
     */
    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items'            => 'required|array|min:1|max:200',
            'items.*.id'       => 'nullable|integer',
            'items.*.title'    => 'required_without:items.*.id|nullable|string|max:200',
            'items.*.price'    => 'required_without:items.*.id|nullable|numeric|min:0|max:1000000',
            'items.*.qty'      => 'required|integer|min:1|max:999',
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
        ], [
            'items.required'          => 'কার্টে কোনো বই নেই।',
            'items.*.title.required_without' => 'হাতে লেখা আইটেমের নাম দিন।',
            'items.*.price.required_without' => 'হাতে লেখা আইটেমের দাম দিন।',
            'payment_method.required' => 'পেমেন্ট মাধ্যম বাছুন।',
            'payment_method.in'       => 'এই পেমেন্ট মাধ্যম চালু নেই।',
        ]);

        $register = PosTerminal::openRegister();
        if (! $register) {
            return $this->fail('আগে রেজিস্টার খুলুন।');
        }

        try {
            $seller = $this->sellerFor($data['seller_id'] ?? null);
            $settings = PosTerminal::settings();
            // validate() rebuilds the list rule by rule, which can reorder it; the receipt keeps the cashier's order
            ksort($data['items']);
            $stall = $register->stallLocationId();   // a book-fair stall sells from its own shelf
            $sale = DB::transaction(function () use ($data, $register, $settings, $stall, $seller) {
                $lines = [];
                foreach ($data['items'] as $item) {
                    $qty = (int) $item['qty'];

                    // typed in at the counter: a book or anything else the system does not list
                    if (empty($item['id'])) {
                        $price = round((float) $item['price'], 2);
                        $lines[] = [
                            'id' => null, 'manual' => true, 'title' => trim((string) $item['title']),
                            'price' => $price, 'quantity' => $qty, 'total' => round($price * $qty, 2),
                        ];
                        continue;
                    }

                    $book = Book::lockForUpdate()->find($item['id']);
                    if (! $book) {
                        throw new \DomainException('কার্টের একটি বই আর পাওয়া যাচ্ছে না। কার্ট থেকে সরিয়ে আবার চেষ্টা করুন।');
                    }
                    $total = (int) $book->stock_quantity;
                    $stock = $stall ? (int) (\App\Support\BookStock::at($stall, [$book->id])[$book->id] ?? 0) : $total;
                    if ($stock < $qty && ! $settings['sell_without_stock']) {
                        throw new \DomainException("‘{$book->title}’ " . ($stall ? 'স্টলে' : 'স্টকে') . " আছে মাত্র {$stock} কপি।");
                    }
                    // never below zero: copies the system did not know about were sold
                    $book->decrement('stock_quantity', max(0, min($qty, $total)));
                    \App\Support\BookStock::mirror($book->id, -$qty, 'sale_out', 'PosSale', null, 'POS বিক্রি', $stall);

                    $list = PosTerminal::unitPrice($book);
                    $price = $list;
                    if ($settings['edit_price'] && isset($item['price']) && $item['price'] !== '' && is_numeric($item['price'])) {
                        $price = round((float) $item['price'], 2);
                    }
                    $line = [
                        'id' => $book->id, 'title' => $book->title, 'isbn' => $book->isbn, 'sku' => $book->sku,
                        'price' => $price, 'quantity' => $qty, 'total' => round($price * $qty, 2),
                    ];
                    if (abs($price - $list) > 0.001) {
                        $line['list_price'] = $list; // the receipt and the log keep what the shop asks
                    }
                    $line['taken'] = max(0, min($qty, $total));   // copies really taken off the count: a cancelled bill returns these
                    if ($stock < $qty) {
                        $line['uncounted'] = $qty - max(0, $stock);
                    }
                    $lines[] = $line;
                }

                $bill = PosTerminal::bill($lines, (float) ($data['discount_percent'] ?? 0), (float) ($data['discount'] ?? 0));
                $total = $bill['total'];
                if (($me = $this->counterSeller()) && $total + 0.01 < ($least = PosTerminal::sellerFloor($lines, $me))) {
                    throw new \DomainException('আপনার ছাড়ের সীমা ' . \App\Support\Bn::num(SellerMoney::maxDiscount($me)) . '%। এই বিল ৳' . \App\Support\Bn::num(ceil($least)) . '-এর কমে করা যাবে না।');
                }
                $method = $data['payment_method'];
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

                $sale = PosSale::create([
                    'register_id'      => $register->id,
                    'receipt_no'       => PosTerminal::newReceiptNo(),
                    'cashier_id'       => auth()->id(),
                    'customer_name'    => trim((string) ($data['customer_name'] ?? '')) ?: 'Walk-in Customer',
                    'customer_phone'   => trim((string) ($data['customer_phone'] ?? '')) ?: null,
                    'subtotal'         => $bill['subtotal'],
                    'discount'         => $bill['discount'],
                    'discount_percent' => $bill['percent'],
                    'total'            => $total,
                    'paid_cash'        => $paidCash,
                    'paid_online'      => $paidOnline,
                    'tendered_amount'  => $kind === 'cash' ? $tendered : null,
                    'change_amount'    => $kind === 'cash' && $tendered ? round(max(0, $tendered - $total), 2) : 0,
                    'payment_method'   => $method,
                    'trx_id'           => $kind === 'cash' ? null : (trim((string) ($data['trx_id'] ?? '')) ?: null),
                    'items_json'       => $lines,
                    'notes'            => $data['notes'] ?? null,
                    'status'           => 'completed',
                ] + ($seller ? ['seller_id' => $seller] : []));
                SellerMoney::syncPos($sale);

                if ($paidCash > 0) {
                    $register->increment('current_cash', $paidCash);
                }

                return $sale;
            });
        } catch (\DomainException $e) {
            return $this->fail(\App\Support\SafeError::text($e));
        }

        $this->accessService->log('pos_sale', "POS receipt #{$sale->receipt_no} generated (Total: ৳{$sale->total})");

        return response()->json([
            'success'     => true,
            'message'     => "বিল #{$sale->receipt_no} হয়েছে।",
            'sale'        => ['id' => $sale->id, 'receipt_no' => $sale->receipt_no, 'total' => (float) $sale->total, 'change' => (float) $sale->change_amount],
            'receipt_url' => route('admin.pos.receipt', $sale->id),
            'stock'       => $this->stockOf(array_column($sale->items_json, 'id')),
        ] + $this->live());
    }

    /**
     * Bills made while the stall had no internet. A receipt number already on the server is skipped,
     * so pressing sync twice (or a retry after a dropped answer) never records a sale twice.
     */
    public function syncOfflineSales(Request $request): JsonResponse
    {
        $salesList = $request->input('sales', []);
        if (empty($salesList) || ! is_array($salesList)) {
            return $this->fail('সিঙ্ক করার মতো অফলাইন বিল নেই।');
        }

        $register = PosTerminal::openRegister();
        if (! $register) {
            return $this->fail('আগে রেজিস্টার খুলুন, তারপর অফলাইন বিল পাঠান। বিলগুলো এই যন্ত্রে জমা আছে।');
        }
        $settings = PosTerminal::settings();
        $synced = [];
        $skipped = [];
        $failed = [];
        $touched = [];

        foreach ($salesList as $saleData) {
            $receiptNo = is_array($saleData) && is_scalar($saleData['receipt_no'] ?? null) ? mb_substr(trim((string) $saleData['receipt_no']), 0, 50) : '';
            if ($receiptNo === '' || ! is_array($saleData['items'] ?? null)) {
                continue;
            }
            if (PosSale::where('receipt_no', $receiptNo)->exists()) {
                $skipped[] = $receiptNo;
                continue;
            }

            try {
                $stall = $register?->stallLocationId();
                DB::transaction(function () use ($saleData, $receiptNo, $register, &$touched, $stall, $settings) {
                    $lines = [];
                    foreach ($saleData['items'] as $item) {
                        $book = Book::lockForUpdate()->find($item['id'] ?? 0);
                        $qty = max(1, (int) ($item['qty'] ?? $item['quantity'] ?? 1));
                        if ($book) {
                            // the copies are already sold; never take the stock below zero
                            $taken = max(0, min($qty, (int) $book->stock_quantity));
                            $book->decrement('stock_quantity', $taken);
                            \App\Support\BookStock::mirror($book->id, -$qty, 'sale_out', 'PosSale', null, 'POS বিক্রি (অফলাইন) ' . $receiptNo, $stall);
                            $touched[] = $book->id;
                        }
                        // the shop's price, unless the counter may change prices or the item was typed in by hand
                        $list = $book ? PosTerminal::unitPrice($book) : null;
                        $typed = isset($item['price']) && is_numeric($item['price']) ? round(max(0, min(1000000, (float) $item['price'])), 2) : null;
                        $price = $book && ! $settings['edit_price'] ? $list : ($typed ?? $list ?? 0.0);
                        $lines[] = [
                            'id' => $book?->id, 'title' => mb_substr((string) ($book?->title ?? (is_scalar($item['title'] ?? null) ? $item['title'] : 'Book')), 0, 200),
                            'price' => $price, 'quantity' => $qty, 'total' => round($price * $qty, 2),
                        ] + ($book ? ['taken' => $taken] : ['manual' => true]) + ($book && abs($price - $list) > 0.001 ? ['list_price' => $list] : []);
                    }

                    $method = in_array($saleData['payment_method'] ?? 'cash', PosTerminal::acceptedMethods(), true) ? ($saleData['payment_method'] ?? 'cash') : 'cash';
                    // worked out here from the lines; what the device wrote is only kept as a note when it differs
                    $num = fn (string $key) => is_numeric($saleData[$key] ?? null) ? max(0.0, (float) $saleData[$key]) : 0.0;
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
                    try {
                        $soldAt = ! empty($saleData['timestamp']) ? \Carbon\Carbon::parse($saleData['timestamp'])->setTimezone(config('app.timezone')) : now();
                    } catch (\Throwable) {
                        $soldAt = now();
                    }
                    if ($soldAt->isFuture() || $soldAt->lt(now()->subDays(90))) {
                        $soldAt = now();   // the clock of the device is wrong
                    }

                    $sale = new PosSale([
                        'register_id'      => $register?->id,
                        'receipt_no'       => $receiptNo,
                        'cashier_id'       => auth()->id(),
                        'customer_name'    => ($saleData['customer_name'] ?? '') ?: 'Walk-in Customer (Offline)',
                        'customer_phone'   => ($saleData['customer_phone'] ?? '') ?: null,
                        'subtotal'         => $bill['subtotal'],
                        'discount'         => $bill['discount'],
                        'discount_percent' => $bill['percent'],
                        'total'            => $total,
                        'paid_cash'        => $paidCash,
                        'paid_online'      => round($total - $paidCash, 2),
                        'payment_method'   => $method,
                        'trx_id'           => $saleData['trx_id'] ?? null,
                        'items_json'       => $lines,
                        'notes'            => $note,
                        'status'           => 'completed',
                    ] + ($seller ? ['seller_id' => $seller] : []));
                    $sale->created_at = $soldAt;   // the day it was sold, not the day it was sent
                    $sale->save();
                    SellerMoney::syncPos($sale);

                    if ($register && $paidCash > 0) {
                        $register->increment('current_cash', $paidCash);
                    }
                });
                $synced[] = $receiptNo;
            } catch (\Throwable $e) {
                $failed[] = $receiptNo;
                Log::error('Offline POS sync error: ' . $e->getMessage(), ['receipt' => $receiptNo]);
            }
        }

        $this->accessService->log('pos_offline_sync', 'Synced ' . count($synced) . ' offline POS sales to server database');

        return response()->json([
            'success'      => true,
            'message'      => count($synced) . 'টি অফলাইন বিল সিঙ্ক হয়েছে।',
            'synced_count' => count($synced),
            'receipts'     => $synced,
            'done'         => array_merge($synced, $skipped),
            'failed'       => $failed,
            'stock'        => $this->stockOf($touched),
        ] + $this->live());
    }

    public function receipt(int $id): View
    {
        $sale = PosSale::with(['cashier', 'register', 'voidedByUser'])->when($this->counterSeller(), fn ($q, $me) => $q->mine($me))->findOrFail($id);

        return view('admin.pos.receipt', compact('sale'));
    }

    /** Cancels a bill: the copies go back on the shelf and its cash leaves the drawer. */
    public function voidSale(Request $request, int $id): JsonResponse
    {
        $me = $this->counterSeller();
        $sale = PosSale::when($me, fn ($q) => $q->mine($me))->findOrFail($id);
        if ($me && !$sale->created_at->isToday()) {
            return $this->fail('আগের দিনের বিল শুধু অফিস বাতিল করতে পারে।');
        }
        $reason = $request->string('reason')->trim()->value() ?: 'Customer refund / void';
        $ids = [];

        $stall = $sale->register?->stallLocationId();   // copies go back to the shelf they left
        $done = DB::transaction(function () use (&$sale, $reason, &$ids, $stall) {
            $sale = PosSale::with('register')->lockForUpdate()->findOrFail($sale->id);   // two clicks return the copies once
            if ($sale->isVoided()) {
                return false;
            }
            foreach ((array) $sale->items_json as $item) {
                if (! empty($item['id'])) {
                    // only what the sale took: copies the count did not know about must not appear now
                    $back = (int) ($item['taken'] ?? max(0, (int) ($item['quantity'] ?? 1) - (int) ($item['uncounted'] ?? 0)));
                    Book::where('id', $item['id'])->increment('stock_quantity', $back);
                    \App\Support\BookStock::mirror((int) $item['id'], $back, 'adjustment_in', 'PosSale', $sale->id, 'POS বিল বাতিল ' . $sale->receipt_no, $stall);
                    $ids[] = $item['id'];
                }
            }

            if ($sale->register && $sale->paid_cash > 0) {
                $sale->register->decrement('current_cash', min((float) $sale->paid_cash, (float) $sale->register->current_cash));
            }

            $sale->update([
                'status'      => 'voided',
                'voided_by'   => auth()->id(),
                'voided_at'   => now(),
                'void_reason' => mb_substr($reason, 0, 250),
            ]);
            SellerMoney::syncPos($sale);   // nobody earns on it any more

            $this->accessService->log('pos_sale_void', "Bill #{$sale->receipt_no} voided and stock restored. Reason: {$reason}");

            return true;
        });
        if (! $done) {
            return $this->fail('এই বিল আগেই বাতিল হয়েছে।');
        }

        return response()->json([
            'success' => true,
            'message' => "বিল #{$sale->receipt_no} বাতিল হয়েছে, বই স্টকে ফিরেছে।",
            'stock'   => $this->stockOf($ids),
        ] + $this->live());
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

        return response()->json(['success' => true] + $shift);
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
        ], ['closing_cash.required' => 'ড্রয়ারে গুনে পাওয়া টাকা লিখুন।']);

        $register->update([
            'status'       => 'closed',
            'closing_cash' => (float) $data['closing_cash'],
            'closed_by'    => auth()->id(),
            'closed_at'    => now(),
            'notes'        => $data['notes'] ?? null,
        ]);

        $diff = round((float) $data['closing_cash'] - (float) $register->current_cash, 2);
        $this->accessService->log('pos_register_close', "Register '{$register->name}' closed (Cash: ৳{$data['closing_cash']}, difference: {$diff})");

        return response()->json([
            'success'    => true,
            'message'    => 'রেজিস্টার বন্ধ হয়েছে।',
            'difference' => $diff,
            'register'   => null,
        ] + $this->live());
    }

    public function openRegister(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'         => 'required|string|max:150',
            'location'     => 'nullable|string|max:150',
            'location_id'  => 'nullable|integer|exists:locations,id',
            'opening_cash' => 'required|numeric|min:0|max:99999999',
        ], [
            'name.required'         => 'রেজিস্টারের নাম দিন।',
            'opening_cash.required' => 'শুরুর ক্যাশ লিখুন (না থাকলে ০)।',
        ]);

        // the drawer that is open has to be counted first, otherwise its cash is never checked
        if ($open = PosTerminal::openRegister()) {
            return $this->fail("“{$open->name}” রেজিস্টার খোলা আছে। আগে ড্রয়ারের টাকা গুনে সেটি বন্ধ করুন।");
        }

        $register = PosRegister::create([
            'name'         => $data['name'],
            'location'     => $data['location'] ?? null,
            'location_id'  => $data['location_id'] ?? null,
            'opening_cash' => (float) $data['opening_cash'],
            'current_cash' => (float) $data['opening_cash'],
            'opened_by'    => auth()->id(),
            'status'       => 'open',
        ]);

        $this->accessService->log('pos_register_open', "Opened register '{$register->name}' (Opening: ৳{$register->opening_cash})");

        return response()->json([
            'success'  => true,
            'message'  => 'রেজিস্টার খোলা হয়েছে।',
            'register' => ['name' => $register->name, 'location' => $register->location, 'stall' => $register->stallLocationId() ? $register->stockPlace?->name : null],
        ] + $this->live());
    }

    /** Counter settings: selling without counted stock, changing a price, the discount buttons. */
    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sell_without_stock' => 'required|boolean',
            'edit_price'         => 'required|boolean',
            'presets'            => 'nullable|string|max:100',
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
            'rows'  => view('admin.pos.partials.sales-rows', ['sales' => PosTerminal::recentSales(60, $me), 'sellers' => $me ? [] : PosTerminal::sellers()])->render(),
            'people' => view('admin.pos.partials.sellers', ['people' => $this->people(), 'links' => auth()->user()->isAdmin()])->render(),
        ];
    }

    /** id => copies left, for the cards on the page. */
    private function stockOf(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if (! $ids) {
            return [];
        }
        $stall = PosTerminal::openRegister()?->stallLocationId();
        if ($stall) {
            $here = \App\Support\BookStock::at($stall, $ids);

            return collect($ids)->mapWithKeys(fn ($id) => [$id => $here[$id] ?? 0])->all();
        }

        return Book::whereIn('id', $ids)->pluck('stock_quantity', 'id')->map(fn ($v) => (int) $v)->all();
    }

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
