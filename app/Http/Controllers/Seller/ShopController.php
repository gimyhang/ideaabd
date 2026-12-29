<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\CartController;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\SellerLinkHit;
use App\Models\SellerRequest;
use App\Services\OrderAlertService;
use App\Support\Bn;
use App\Support\CartQuote;
use App\Support\SellerAsk;
use App\Support\SellerCustomers;
use App\Support\SellerMoney;
use App\Support\SellerRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Book\Models\Book;

/** The seller's side of the website: their shop page, links, posters, coupons and online orders. */
class ShopController extends Controller
{
    use PicksSeller;

    public const ORDER_STATUS = \App\Support\OrderPayment::STATUS_WORDS;

    public function index(Request $request)
    {
        $seller = $this->seller($request);
        SellerRules::need($request->user(), 'online');
        $since = today()->subDays(29)->toDateString();
        $hits = SellerLinkHit::where('seller_id', $seller->id)->where('day', '>=', $since);
        $orders = Order::where('seller_id', $seller->id);
        $shop = (array) SellerRules::get($seller->id, 'shop');
        $status = array_key_exists((string) $request->query('status'), self::ORDER_STATUS) ? $request->query('status') : null;

        return view('seller.shop', ['seller' => $seller, 'shop' => $shop, 'code' => SellerMoney::maySell($seller) ? SellerMoney::code($seller) : null,
            'visits' => (int) (clone $hits)->sum('hits'), 'bought' => (clone $orders)->where('created_at', '>=', $since)->whereNotIn('status', ['cancelled', 'returned'])->count(),
            'byBook' => (clone $hits)->where('book_id', '>', 0)->toBase()->selectRaw('book_id, SUM(hits) AS hits')->groupBy('book_id')->orderByDesc('hits')->limit(10)->pluck('hits', 'book_id'),
            'picked' => Book::where('is_active', true)->whereIn('id', $shop['books'] ?? [0])->get(['id', 'title', 'slug', 'price', 'discount_price', 'cover_image']),
            'orders' => (clone $orders)->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(20)->withQueryString(), 'status' => $status,
            'coupons' => Coupon::where('seller_id', $seller->id)->latest('id')->limit(20)->get(), 'maxCoupon' => SellerMoney::maxDiscount($seller->id),
            'asks' => SellerRequest::where('user_id', $seller->id)->where('type', 'coupon')->latest('id')->limit(10)->get()]);
    }

    public function save(Request $request)
    {
        $seller = $this->seller($request);
        SellerRules::need($request->user(), 'online');
        $data = $request->validate(['title' => 'nullable|string|max:100', 'about' => 'nullable|string|max:600', 'show_phone' => 'nullable|boolean', 'books' => 'nullable|array|max:40', 'books.*' => 'integer']);
        SellerRules::set($seller->id, ['shop' => ['title' => $data['title'] ?? null, 'about' => $data['about'] ?? null, 'show_phone' => $request->boolean('show_phone'),
            'books' => Book::where('is_active', true)->whereIn('id', $data['books'] ?? [0])->pluck('id')->all()]]);

        return back()->with('success', 'আপনার দোকানের পাতা সংরক্ষণ হলো।');
    }

    /** A sheet to print: the shop's name, a QR of the link, and a book when one is chosen. */
    public function poster(Request $request)
    {
        $seller = $this->seller($request);
        abort_unless(SellerMoney::maySell($seller), 404);
        $book = $request->integer('book') ? Book::where('is_active', true)->find($request->integer('book')) : null;
        $link = route('seller.link', ['code' => SellerMoney::code($seller)] + ($book ? ['book' => $book->id] : []));

        return view('seller.print.poster', ['seller' => $seller, 'shop' => (array) SellerRules::get($seller->id, 'shop'), 'book' => $book, 'link' => $link,
            'qr' => \App\Services\BarcodeService::generateQrCodeSvg($link, 320)]);
    }

    public function coupon(Request $request)
    {
        $seller = $this->seller($request);
        SellerRules::need($request->user(), 'coupons');
        $max = SellerMoney::maxDiscount($seller->id);
        $request->merge(['code' => Coupon::clean($request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9]{4,20}$/', Rule::unique('coupons', 'code')], 'percent' => "required|numeric|min:1|max:{$max}",
            'min_order' => 'nullable|numeric|min:0|max:999999', 'usage_limit' => 'required|integer|min:1|max:10000', 'ends_on' => 'required|date|after_or_equal:today|before:' . today()->addYear()->toDateString(),
        ], ['code.regex' => 'কোডে ৪ থেকে ২০টি ইংরেজি অক্ষর ও সংখ্যা দিন।', 'code.unique' => 'এই কোড আগেই আছে।', 'percent.max' => 'আপনি সর্বোচ্চ ' . Bn::num($max, 1) . '% ছাড়ের কুপন চাইতে পারেন।']);
        DB::transaction(function () use ($seller, $data) {
            $coupon = Coupon::create(['code' => $data['code'], 'type' => 'percent', 'value' => $data['percent'], 'min_order' => $data['min_order'] ?? 0, 'usage_limit' => $data['usage_limit'], 'per_customer' => 1,
                'ends_at' => \Illuminate\Support\Carbon::parse($data['ends_on'])->endOfDay(), 'applies_to' => 'book', 'is_active' => false, 'note' => 'সেলার: ' . $seller->name, 'seller_id' => $seller->id]);
            SellerAsk::open($seller, 'coupon', ['coupon_id' => $coupon->id] + array_intersect_key($data, ['code' => 1, 'percent' => 1, 'ends_on' => 1]));
        });

        return back()->with('success', "কুপন {$data['code']} অনুমোদনের জন্য পাঠানো হলো।");
    }

    /** An order on the website for a customer in front of the seller. The office confirms it like any other. */
    public function order(Request $request, CartController $cart)
    {
        $seller = $this->seller($request);
        SellerRules::need($request->user(), 'online');
        abort_unless(SellerMoney::maySell($seller), 403, 'সেলারের অ্যাকাউন্ট সক্রিয় নয়।');
        $request->merge(['customer_phone' => SellerCustomers::phone($request->input('customer_phone'))]);
        $data = $request->validate([
            'customer_name' => 'required|string|max:255', 'customer_phone' => ['required', 'regex:/^01[3-9]\d{8}$/'], 'customer_address' => 'required|string|max:1000', 'district' => 'required|in:dhaka,dhaka_sub,outside',
            'coupon_code' => 'nullable|string|max:50', 'items' => 'required|array|max:50', 'items.*.book_id' => 'nullable|integer', 'items.*.qty' => 'nullable|integer|min:1|max:99',
        ], ['customer_phone.regex' => 'ক্রেতার সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন।', 'customer_address.required' => 'ডেলিভারির ঠিকানা লিখুন।']);
        $books = Book::whereIn('id', array_filter(array_column($data['items'], 'book_id')) ?: [0])->get()->keyBy('id');
        $items = [];
        foreach ($data['items'] as $i) {
            if (($b = $books->get($i['book_id'] ?? 0)) && !empty($i['qty'])) {
                $items[] = ['type' => 'book', 'id' => $b->id, 'title' => $b->title, 'qty' => (int) $i['qty'], 'price' => CartQuote::bookPrice($b)];
            }
        }
        if (!$items) {
            return back()->withInput()->with('error', 'তালিকা থেকে অন্তত একটি বই বেছে নিন।');
        }
        $made = DB::transaction(function () use ($items, $data, $cart, $seller) {
            Book::whereIn('id', array_column($items, 'id'))->orderBy('id')->lockForUpdate()->pluck('id');
            $quote = CartQuote::make($items, ['area' => $data['district'], 'coupon' => $data['coupon_code'] ?? null, 'phone' => $data['customer_phone']]);
            if ($stop = $quote->problem()) {
                return $stop['message'];
            }
            if ($quote->coupon && !$quote->coupon['ok']) {
                return $quote->coupon['message'];
            }
            $order = $cart->place($quote, $data, 'cod', null, null, false);
            $order->forceFill(['seller_id' => $seller->id, 'points_earned' => 0, 'admin_notes' => trim($order->admin_notes . ' | সেলার ' . $seller->name . ' ক্রেতার হয়ে অর্ডার দিয়েছেন')])->save();

            return $order;
        });
        if (is_string($made)) {
            return back()->withInput()->with('error', $made);
        }
        try {
            OrderAlertService::orderPlaced($made);
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with('success', "অর্ডার #{$made->order_number} দেওয়া হলো, মোট ৳" . Bn::num($made->total_amount) . '। অফিস নিশ্চিত করলে পাঠানো হবে।');
    }

    /** Counts a visitor once a day per link. Called where the link is opened. */
    public static function hit(Request $request, int $sellerId, int $bookId = 0): void
    {
        $seen = 'seller_hit_' . $sellerId . '_' . $bookId . '_' . now()->format('Ymd');
        if (!SellerRules::ready() || $request->session()->has($seen) || preg_match('/bot|crawl|spider|facebookexternalhit|preview|whatsapp/i', (string) $request->userAgent())) {
            return;
        }
        $request->session()->put($seen, 1);
        $key = ['seller_id' => $sellerId, 'day' => today()->toDateString(), 'book_id' => $bookId];
        DB::table('seller_link_hits')->insertOrIgnore($key + ['hits' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('seller_link_hits')->where($key)->increment('hits');
    }

    /** The shop as visitors see it. */
    public function page(Request $request, string $code)
    {
        $seller = SellerMoney::ready() && SellerRules::ready() ? SellerMoney::fromCode($code) : null;
        abort_unless($seller && SellerRules::may($seller, 'online'), 404);
        self::hit($request, $seller->id);
        $shop = (array) SellerRules::get($seller->id, 'shop');
        $books = Book::where('is_active', true)->when(!empty($shop['books']), fn ($q) => $q->whereIn('id', $shop['books']), fn ($q) => $q->latest('id'))->limit(24)->get();

        return response()->view('frontend.pages.seller-shop', ['seller' => $seller, 'shop' => $shop, 'books' => $books, 'code' => $code])
            ->withCookie(cookie('seller_ref', SellerMoney::code($seller), 60 * 24 * 30));
    }
}
