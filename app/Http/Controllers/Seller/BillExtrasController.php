<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\SubAdmin\BillingController;
use App\Models\Bill;
use App\Models\BillLog;
use App\Models\Coupon;
use App\Models\SellerDraft;
use App\Models\SellerNotice;
use App\Services\SmsService;
use App\Support\Bn;
use App\Support\BookSearch;
use App\Support\SellerAsk;
use App\Support\SellerCommission;
use App\Support\SellerCustomers;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use App\Support\SellerRules;
use App\Support\SellerSms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Book\Models\Book;
use Modules\Book\Models\Category;

/** Around a bill: the quick page for a phone, drafts, one press from quotation to bill, exchange, and sending it to the customer. */
class BillExtrasController extends BillingController
{
    use PicksSeller;

    /** All books of the shop with today's price: to look through, and to put on a bill with one press. */
    public function books(Request $request)
    {
        $seller = $this->seller($request);
        $q = mb_substr($request->string('q')->trim()->value(), 0, 100);
        $category = $request->integer('category');
        $books = Book::query()->with('authors')->where('is_active', true)->when($category, fn ($w) => $w->where('category_id', $category));
        if ($q !== '') {
            BookSearch::search($books, $q);
            BookSearch::byRelevance($books, $q);
        } else {
            BookSearch::alphabetical($books, 'title');
        }

        return view('seller.books', ['seller' => $seller, 'q' => $q, 'category' => $category,
            'books'      => $books->orderBy('books.id')->paginate(30)->withQueryString(),
            'mine'       => collect(SellerLedger::stock($seller->id))->map(fn ($r) => $r['remaining']),
            'categories' => Category::whereIn('id', Book::where('is_active', true)->whereNotNull('category_id')->distinct()->pluck('category_id'))->orderBy('name')->pluck('name', 'id')]);
    }

    /** Selling on a phone, with or without internet. */
    public function quick(Request $request)
    {
        $seller = $this->seller($request);

        return view('seller.quick', ['seller' => $seller, 'maxDiscount' => SellerMoney::maxDiscount($seller->id)]);
    }

    /** A page kept on the phone has an old form key: it asks for a new one before it sends its bills. */
    public function token(Request $request): JsonResponse
    {
        return response()->json(['token' => csrf_token(), 'user' => $request->user()->id]);
    }

    /** Titles and prices for selling without internet. No cost price, no stock history. */
    public function offlineBooks(): JsonResponse
    {
        $books = Book::query()->where('is_active', true)->tap(fn ($q) => BookSearch::alphabetical($q, 'title'))->limit(5000)
            ->get(['id', 'title', 'author_name', 'isbn', 'sku', 'price', 'discount_price', 'hardcover_price', 'hardcover_discount_price', 'cover_type'])
            ->map(function ($b) {
                $hard = $b->cover_type === 'hardcover' && (float) $b->hardcover_price > 0;
                $list = (float) ($hard ? $b->hardcover_price : ($b->price ?: $b->hardcover_price ?: 0));
                $offer = (float) ($hard ? $b->hardcover_discount_price : $b->discount_price);

                return ['i' => $b->id, 't' => $b->title, 'a' => (string) $b->author_name, 'c' => array_values(array_filter([preg_replace('/\W/', '', (string) $b->isbn), (string) $b->sku])),
                    'p' => $list, 'd' => $offer > 0 && $offer < $list ? round(($list - $offer) / $list * 100, 2) : 0];
            })->filter(fn ($b) => $b['p'] > 0)->values();

        return response()->json($books);
    }

    /** What the bill on the screen would earn, what the customer already owes, and whether the coupon is good. Saves nothing. */
    public function estimate(Request $request): JsonResponse
    {
        $seller = $request->user()->isAdmin() && !$request->integer('seller_id') ? $request->user() : $this->seller($request);
        $data = $request->validate(['items' => 'nullable|array|max:300', 'items.*.book_id' => 'nullable|integer', 'items.*.line_total' => 'required|numeric|min:0',
            'goods' => 'nullable|numeric|min:0', 'phone' => 'nullable|string|max:20', 'name' => 'nullable|string|max:255', 'coupon' => 'nullable|string|max:50']);
        $items = $data['items'] ?? [];
        $sum = array_sum(array_column($items, 'line_total'));
        $goods = (float) ($data['goods'] ?? $sum);
        $phone = SellerCustomers::phone($data['phone'] ?? null);
        $key = SellerCustomers::key($phone, $data['name'] ?? null);
        $code = Coupon::clean($data['coupon'] ?? '');
        $share = $sum > 0 ? $goods / $sum : 1;
        $limit = $key !== '' ? SellerCustomers::limit($seller->id, $key) : null;
        $last = $key !== '' ? SellerCustomers::bills($seller->id, $key)->latest('id')->first(['customer_name', 'customer_org', 'customer_address']) : null;

        return response()->json([
            'commission' => $items ? SellerCommission::estimate($seller->id, array_map(fn ($i) => [(int) ($i['book_id'] ?? 0), $i['line_total'] * $share], $items)) : null,
            'customer'   => $last ? ['name' => $last->customer_name, 'org' => $last->customer_org, 'address' => $last->customer_address, 'due' => SellerCustomers::due($seller->id, $key), 'limit' => $limit] : null,
            'points'     => $key !== '' ? SellerCustomers::points($seller->id, $key) : null,
            'coupon'     => $code !== '' ? array_intersect_key(self::couponFor($code, $items, $goods, $phone, $seller->id), ['ok' => 1, 'message' => 1, 'discount' => 1]) : null,
        ]);
    }

    /* ---------------- drafts and discount permission ---------------- */

    public function saveDraft(Request $request)
    {
        $seller = $request->user()->isAdmin() && !$request->integer('seller_id') ? $request->user() : $this->seller($request);
        $draft = $this->keep($request, $seller->id);

        return redirect()->route('subadmin.bills.create', ['draft' => $draft->id] + $this->of($request))->with('success', 'খসড়া রাখা হলো। পরে “নতুন বিল” পাতা থেকে আবার খুলতে পারবেন।');
    }

    private function keep(Request $request, int $sellerId): SellerDraft
    {
        $fields = ['type', 'subject', 'reference_no', 'customer_name', 'customer_org', 'customer_designation', 'customer_phone', 'customer_email', 'customer_address',
            'items', 'special_discount_type', 'special_discount_value', 'tax', 'paid_amount', 'payment_method', 'payment_status', 'notes', 'terms_conditions', 'coupon_code'];
        $data = $request->validate(['type' => 'nullable|in:invoice,challan,quotation', 'items' => 'nullable|array|max:300', 'items.*' => 'array', 'items.*.*' => 'nullable|string|max:500']
            + array_fill_keys(array_diff($fields, ['type', 'items']), 'nullable|string|max:2000'));
        $data['items'] = array_values(array_filter($data['items'] ?? [], fn ($i) => trim((string) ($i['title'] ?? '')) !== '')) ?: [[]];
        if (SellerDraft::where('seller_id', $sellerId)->count() >= 50) {
            throw ValidationException::withMessages(['items' => '৫০টির বেশি খসড়া রাখা যায় না। পুরোনোগুলো মুছুন।']);
        }
        if ($request->filled('draft_id')) {
            SellerDraft::where('seller_id', $sellerId)->whereKey($request->integer('draft_id'))->delete();
        }

        return SellerDraft::create(['seller_id' => $sellerId, 'data' => $data,
            'title' => mb_substr(trim(($data['customer_name'] ?? '') . ' · ' . ($data['items'][0]['title'] ?? ''), ' ·') ?: 'খসড়া', 0, 191)]);
    }

    public function destroyDraft(Request $request, SellerDraft $draft)
    {
        abort_unless($request->user()->isAdmin() || $draft->seller_id === $request->user()->id, 404);
        $draft->delete();

        return back()->with('success', 'খসড়া মোছা হলো।');
    }

    /** The bill stays as a draft while the administrator decides. */
    public function askDiscount(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['ask_percent' => 'required|numeric|min:1|max:100', 'ask_reason' => 'required|string|max:500'],
            ['ask_percent.required' => 'কত শতাংশ ছাড় দিতে চান লিখুন।', 'ask_reason.required' => 'কেন বেশি ছাড় দরকার লিখুন।']);
        $draft = $this->keep($request, $seller->id);
        SellerAsk::open($seller, 'discount', ['percent' => (float) $data['ask_percent'], 'customer' => $draft->data['customer_name'] ?? null, 'draft_id' => $draft->id], null, $data['ask_reason']);

        return redirect()->route('subadmin.bills.create', ['draft' => $draft->id] + $this->of($request))->with('success', 'অনুমতি চাওয়া হলো, বিলটি খসড়ায় থাকল। অনুমতি এলে ৩ দিনের মধ্যে একবার ব্যবহার করতে পারবেন।');
    }

    /* ---------------- one bill ---------------- */

    /** A quotation or a delivery note becomes an unpaid invoice of today. */
    public function convert(Bill $bill)
    {
        $this->own($bill);
        if ($bill->isSale()) {
            return back()->with('error', 'এটি আগে থেকেই বিল।');
        }
        $made = DB::transaction(function () use ($bill) {
            Bill::whereKey($bill->id)->lockForUpdate()->first();
            if ($old = Bill::where('source_bill_id', $bill->id)->first()) {
                return $old;
            }
            $data = ['type' => 'invoice', 'payment_status' => 'unpaid', 'paid_amount' => 0, 'reference_no' => $bill->bill_no] + $this->asInput($bill);
            $new = $this->calculateBillTotals($data);
            $this->checkRules($data, $new, (int) $bill->seller_id);
            $made = Bill::create($new + ['seller_id' => $bill->seller_id, 'created_by' => auth()->id(), 'source_bill_id' => $bill->id]);
            BillLog::add($made, 'created', $this->brief($made) . ' · ' . $bill->bill_no);
            if ($this->grant) {
                $this->grant->update(['data' => ['used_bill_id' => $made->id] + (array) $this->grant->data]);
            }

            return $made;
        });

        return redirect()->route('subadmin.bills.show', $made)->with('success', $made->wasRecentlyCreated ? "{$bill->bill_no} থেকে বিল {$made->bill_no} তৈরি হলো।" : "আগেই বিল {$made->bill_no} করা হয়েছে।");
    }

    /** Some copies come back and other books go out, on the same bill. */
    public function exchange(Request $request, Bill $bill)
    {
        $this->own($bill);
        SellerRules::need($request->user(), 'returns');
        $data = $request->validate(['line' => 'required|integer|min:0', 'qty' => 'required|integer|min:1', 'book_id' => 'required|integer', 'new_qty' => 'required|integer|min:1|max:1000', 'reason' => 'nullable|string|max:255'],
            ['book_id.required' => 'নতুন বইটি তালিকা থেকে বেছে নিন।']);
        $book = Book::findOrFail($data['book_id']);
        $text = DB::transaction(function () use ($bill, $data, $book) {
            $bill = Bill::lockForUpdate()->findOrFail($bill->id);
            $fail = fn (string $why) => throw ValidationException::withMessages(['line' => $why]);
            if (!$bill->isSale()) {
                $fail('শুধু বিলের বই বদল করা যায়।');
            }
            if ($lock = $this->editLock($bill)) {
                $fail($lock);
            }
            $input = $this->asInput($bill);
            $line = $input['items'][$data['line']] ?? $fail('বইটি এই বিলে নেই।');
            if ($data['qty'] > $line['qty']) {
                $fail('এই বিলে আছে ' . Bn::num($line['qty']) . ' কপি।');
            }
            $input['items'][$data['line']]['qty'] -= $data['qty'];
            $input['items'] = array_values(array_filter($input['items'], fn ($i) => $i['qty'] > 0));
            $hard = $book->cover_type === 'hardcover' && (float) $book->hardcover_price > 0;
            $input['items'][] = ['book_id' => $book->id, 'title' => $book->title, 'author' => $book->author_name, 'qty' => $data['new_qty'],
                'price' => (float) ($hard ? $book->hardcover_price : ($book->price ?: $book->hardcover_price)), 'discount_pct' => $line['discount_pct']];
            // the coupon or points the bill was given stay on it
            $input['special_discount_type'] = $bill->special_discount_type ?? 'fixed';
            $input['special_discount_value'] = (float) ($bill->special_discount_value ?? $input['special_discount_value']);
            $input += ['type' => 'invoice', 'payment_status' => 'partial', 'paid_amount' => (float) $bill->paid_amount, 'bill_date' => $bill->bill_date->toDateString(), 'reference_no' => $bill->reference_no];
            $new = $this->calculateBillTotals($input);
            $back = round((float) $bill->paid_amount - $new['total'], 2);
            if ($back > 0 && !auth()->user()->isAdmin()) {
                $fail('ক্রেতাকে ৳' . number_format($back, 2) . ' ফেরত দিতে হবে। এই বদলটি অ্যাডমিনকে লিখতে বলুন।');
            }
            $this->checkRules($input, $new, (int) $bill->seller_id, $bill);
            $before = (float) $bill->total;
            unset($new['payment_method']);
            $bill->payment = ['refund' => true, 'note' => 'বই বদল'];
            $bill->update($new);
            $text = "{$line['title']} × {$data['qty']} → {$book->title} × {$data['new_qty']} · ৳" . number_format($before, 2) . ' → ৳' . number_format((float) $bill->total, 2);
            BillLog::add($bill, 'exchanged', $text . (!empty($data['reason']) ? ' · ' . $data['reason'] : ''));
            SellerNotice::tell($bill->seller_id, "বিল {$bill->bill_no}: বই বদল হয়েছে।", '/seller/bills/' . $bill->id);

            return $back > 0 ? ' ক্রেতাকে ৳' . Bn::num($back, 2) . ' ফেরত দিন।' : ($bill->due_amount > 0 ? ' এখন বাকি ৳' . Bn::num($bill->due_amount, 2) . '।' : '');
        });

        return back()->with('success', 'বই বদল লেখা হলো।' . $text);
    }

    /** The bill's link by SMS, from the shop's own number. */
    public function sms(Request $request, Bill $bill)
    {
        $this->own($bill);
        $seller = $bill->seller;
        if (!preg_match('/^01[3-9]\d{8}$/', (string) $bill->customer_phone)) {
            return back()->with('error', 'বিলে ক্রেতার সঠিক ফোন নম্বর নেই।');
        }
        if ($why = SellerSms::refusal($seller)) {
            return back()->with('error', $why);
        }
        $sent = SellerSms::send($seller, [[$bill->customer_phone, \App\Support\SiteSetting::siteName() . ': আপনার বিল ' . $bill->bill_no . ', ৳' . Bn::num($bill->total)
            . ($bill->due_amount > 0 ? ' (বাকি ৳' . Bn::num($bill->due_amount) . ')' : '') . '। দেখুন: ' . $bill->publicUrl()]]);
        if ($sent) {
            BillLog::add($bill, 'shared', 'SMS · ' . $bill->customer_phone);
        }

        return back()->with($sent ? 'success' : 'error', $sent ? 'SMS পাঠানো হলো।' : 'SMS যায়নি। WhatsApp-এ পাঠিয়ে দেখুন।');
    }

    private function of(Request $request): array
    {
        return $request->user()->isAdmin() && $request->integer('seller_id') ? ['seller_id' => $request->integer('seller_id')] : [];
    }
}
