<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Affiliate;
use App\Models\Order;
use App\Models\SavedCart;
use App\Models\User;
use App\Services\DatabaseUpdater;
use App\Services\OrderAlertService;
use App\Support\Bn;
use App\Support\CartPricing;
use App\Support\CartQuote;
use App\Support\CheckoutLog;
use App\Support\DeliveryArea;
use App\Support\OrderEffects;
use App\Support\PhoneNormalizer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Book;

class CartController extends Controller
{
    /** The cart page: items come from the browser (localStorage), everything else from the shop settings. */
    public function index(): View
    {
        $s = CartPricing::settings();
        $areas = [
            ['value' => 'dhaka',     'fee' => (float) $s['delivery_dhaka'],   'label' => 'ঢাকা সিটি',    'note' => null],
            ['value' => 'dhaka_sub', 'fee' => (float) $s['delivery_sub'],     'label' => 'ঢাকার আশপাশ', 'note' => 'সাভার, গাজীপুর, কেরানীগঞ্জ'],
            ['value' => 'outside',   'fee' => (float) $s['delivery_outside'], 'label' => 'ঢাকার বাইরে', 'note' => null],
        ];

        $methods = CartPricing::payMethods($s);

        // what public/js/cart-page.js needs to show the same total the checkout will charge
        $notice = CartPricing::notice();
        $config = [
            'freeDelivery' => (float) $s['free_delivery_threshold'],
            'giftFee'      => (float) $s['gift_wrap_fee'],
            'offer'        => [
                'enabled' => ! empty($s['threshold_offer_enabled']),
                'amount'  => (float) $s['threshold_offer_amount'],
                'type'    => (string) $s['threshold_offer_type'],
                'value'   => (float) $s['threshold_offer_discount'],
            ],
            'signedIn'     => auth()->check(),
            'oldCoupon'    => (string) old('coupon_code'),
            'couponUrl'    => route('cart.validate-coupon'),
            'pay'          => CartPricing::forBrowser($methods),
        ];

        return view('frontend.pages.cart', [
            'settings'    => $s,
            'areas'       => $areas,
            'methods'     => $methods,
            'firstMethod' => CartPricing::firstMethod($methods),
            'cartConfig'  => $config,
            'notice'      => $notice,
            'slots'       => CartPricing::grocerySlots($s),
            'couponsOn'   => CartPricing::couponsOn($s),
            'points'      => (int) (auth()->user()?->loyalty_points ?? 0),
            'pointsWorth' => round((int) (auth()->user()?->loyalty_points ?? 0) * (float) $s['points_value'], 2),
            'buyerEmail'  => preg_match('/@(buyer|customer)\.ideaabd\.com$/i', (string) auth()->user()?->email) ? '' : auth()->user()?->email,
        ]);
    }

    /** Checks a coupon code for the cart page (the checkout checks it again). */
    public function validateCoupon(Request $request): JsonResponse
    {
        $data = $request->validate([
            'coupon_code' => 'required|string|max:50',
            'subtotal'    => 'required|numeric|min:0',
            'items'       => 'nullable|array|max:200',
            'phone'       => 'nullable|string|max:20',
        ]);

        $s = CartPricing::settings();
        // with the items, a coupon for one kind of goods can be answered too
        $result = ! empty($data['items'])
            ? CartQuote::make($data['items'], ['coupon' => $data['coupon_code'], 'phone' => PhoneNormalizer::toLocal($data['phone'] ?? null)], $request->user())->coupon
            : CartPricing::coupon($data['coupon_code'], (float) $data['subtotal'], $s, [['kind' => 'book', 'id' => 0, 'price' => (float) $data['subtotal'], 'qty' => 1]]);
        if (! $result['ok']) {
            return response()->json(['valid' => false, 'message' => $result['message']], 422);
        }

        return response()->json([
            'valid'           => true,
            'code'            => $result['code'],
            'discount_amount' => $result['discount'],
            'discount_type'   => $result['type'],
            'discount_rate'   => $result['rate'],
            'description'     => $s['coupon_description'],
            'message'         => '৳' . \App\Support\Bn::num($result['discount']) . ' ছাড় যোগ হয়েছে।',
        ]);
    }

    /** The checkout, with a note for the shop whenever somebody could not order (App\Support\CheckoutLog). */
    public function checkout(Request $request): RedirectResponse|JsonResponse
    {
        try {
            try {
                $answer = $this->order($request);
            } catch (\Illuminate\Database\QueryException $e) {
                // a database update that has not run yet must not cost the shop its orders: run it now and try once more
                if (! DatabaseUpdater::isMissingTable($e) || DB::transactionLevel() > 0 || ! DatabaseUpdater::pending()) {
                    throw $e;
                }
                DatabaseUpdater::run('অর্ডার আটকে যাওয়ায়');
                $answer = $this->order($request);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            CheckoutLog::refused($request, implode(' ', \Illuminate\Support\Arr::flatten($e->errors())));
            throw $e;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            CheckoutLog::refused($request, 'সাইটের ভুল: ' . class_basename($e), true);

            return $this->refuse($request, 'সাইটের একটি সমস্যায় অর্ডারটি নেওয়া যায়নি। আপনার নম্বর আমরা পেয়েছি। চাইলে এখনই ' . \App\Support\SiteSetting::helplinePhone() . ' নম্বরে ফোন করে অর্ডার দিন।', status: 500);
        }
        $why = $request->attributes->get('checkout_refused');
        if ($why) {
            CheckoutLog::refused($request, $why);
        }

        return $answer;
    }

    private function order(Request $request): RedirectResponse|JsonResponse
    {
        // Bangla digits (০-৯) and separators typed on a phone keyboard must not break the order
        foreach (['customer_phone', 'payment_phone', 'gift_recipient_phone'] as $phoneField) {
            if (is_string($request->input($phoneField))) {
                $digits = strtr($request->input($phoneField), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
                $digits = preg_replace('/[\s\-().]+/', '', $digits);
                $digits = preg_replace('/^(\+?88)(?=01)/', '', $digits);          // +8801XXXXXXXXX -> 01XXXXXXXXX
                $digits = preg_replace('/^(?=1[3-9]\d{8}$)/', '0', $digits);      // the first 0 left out
                $request->merge([$phoneField => $digits]);
            }
        }

        if (is_string($request->input('transaction_id'))) {
            $request->merge(['transaction_id' => strtoupper(preg_replace('/\s+/', '', $request->input('transaction_id'))) ?: null]);
        }

        // An order of e-books only goes to the buyer's library: no address, no delivery area, no gift wrap.
        $digitalOnly = $this->isDigitalOnly($request->input('cart_items'));

        $validated = $request->validate([
            'customer_name'          => 'required|string|max:255',
            'customer_phone'         => ['required', 'string', 'regex:/^(?!\+?(\d)+$)(01[3-9]\d{8}|\+?[1-9]\d{7,14})$/'],
            'customer_email'         => 'nullable|email|max:255',
            'customer_address'       => ($digitalOnly ? 'nullable' : 'required') . '|string|max:1000',
            'district'               => ($digitalOnly ? 'nullable' : 'required') . '|string|in:' . implode(',', array_keys(\App\Support\OrderFilters::AREAS)),
            'thana'                  => 'nullable|string|max:100',
            'post_code'              => 'nullable|string|max:20',
            'payment_method'         => 'nullable|string|in:cod,card,bank,' . implode(',', CartPricing::MFS),
            // mobile banking: the money is sent first, so the TrxID is what the shop checks it against
            'transaction_id'         => 'nullable|required_if:payment_method,' . implode(',', CartPricing::needsTrx()) . '|string|min:6|max:40|regex:/^[A-Z0-9\-]+$/',
            'payment_phone'          => 'nullable|string|max:30',
            'coupon_code'            => 'nullable|string|max:50',
            'use_points'             => 'nullable|boolean',
            'prices_shown'           => 'nullable|boolean',
            'delivery_slot'          => 'nullable|string|max:80',
            'substitute'             => 'nullable|string|in:' . implode(',', array_keys(Order::SUBSTITUTE)),
            'is_gift'                => 'nullable|boolean',
            'gift_recipient_name'    => 'nullable|' . ($digitalOnly ? '' : 'required_if:is_gift,1|') . 'string|max:255',
            'gift_recipient_phone'   => 'nullable|' . ($digitalOnly ? '' : 'required_if:is_gift,1|') . 'string|max:20',
            'gift_recipient_address' => 'nullable|' . ($digitalOnly ? '' : 'required_if:is_gift,1|') . 'string|max:1000',
            'gift_message'           => 'nullable|string|max:500',
            'cart_items'             => 'required|string', // JSON array of items: [{id, title, price, qty/quantity}]
        ], [
            'customer_phone.regex'      => 'মোবাইল নম্বরটি সঠিক নয়। ১১ ডিজিটের নম্বর দিন (যেমন 01XXXXXXXXX)।',
            'customer_phone.required'   => 'মোবাইল নম্বর দিন।',
            'customer_name.required'    => 'আপনার নাম দিন।',
            'customer_address.required' => 'ডেলিভারির সম্পূর্ণ ঠিকানা দিন।',
            'transaction_id.required_if' => 'টাকা পাঠানোর পর পাওয়া TrxID দিন।',
            ...array_fill_keys(['transaction_id.min', 'transaction_id.max', 'transaction_id.regex'], 'TrxID ঠিক মনে হচ্ছে না। মেসেজ থেকে ইংরেজি অক্ষর ও সংখ্যাগুলো আবার দেখে লিখুন।'),
            'district.required'         => 'ডেলিভারির এলাকা বাছুন।',
            'district.in'               => 'ডেলিভারির এলাকা তালিকা থেকে বাছুন।',
            'payment_method.in'         => 'এই পেমেন্ট পদ্ধতি চালু নেই।',
            'gift_recipient_name.required_if'    => 'উপহার প্রাপকের নাম দিন।',
            'gift_recipient_phone.required_if'   => 'উপহার প্রাপকের মোবাইল দিন।',
            'gift_recipient_address.required_if' => 'উপহার প্রাপকের ঠিকানা দিন।',
        ]);

        // May this account order? (Waiting for approval as a seller or author does not stop anyone from buying.)
        $authUser = auth()->user();
        if ($authUser) {
            $eligibility = $authUser->getOrderEligibilityStatus();
            if (!$eligibility['can_order']) {
                $request->attributes->set('checkout_refused', $eligibility['message']);
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $eligibility['message'],
                        'reason'  => $eligibility['reason'],
                        'requires_verification' => in_array($eligibility['reason'], ['both_unverified', 'phone_unverified', 'email_unverified']),
                        'pending_approval' => $eligibility['reason'] === 'pending_approval',
                    ], 403);
                }
                return back()->withInput()->with('error', $eligibility['message']);
            }
        }

        $items = json_decode($validated['cart_items'], true);
        if (! is_array($items) || ! $items) {
            return $this->refuse($request, 'আপনার কার্টে কোনো পণ্য নেই।');
        }

        $area = (string) ($validated['district'] ?? 'outside');
        if (! $digitalOnly && DeliveryArea::tooShort((string) $validated['customer_address'])) {
            return $this->refuse($request, 'ঠিকানাটি পুরো লিখুন: বাসা বা গ্রাম, থানা ও জেলা। না হলে কুরিয়ার খুঁজে পাবে না।');
        }
        if (! $digitalOnly && ($no = DeliveryArea::mismatch((string) $validated['customer_address'], $area))) {
            $better = DeliveryArea::guess((string) $validated['customer_address']) ?? 'outside';

            return $this->refuse($request, $no, ['area' => $better, 'area_label' => \App\Support\OrderFilters::AREAS[$better] ?? '']);
        }
        $method = $validated['payment_method'] ?? 'cod';
        if ($no = $this->methodRefusal($method)) {
            return $this->refuse($request, $no);
        }
        // a TrxID typed before the buyer changed to cash belongs to no payment of this order
        $takesTrx = in_array($method, CartPricing::needsTrx(), true) || $method === 'bank';
        $trx = $takesTrx ? (strtoupper(preg_replace('/\s+/', '', (string) ($validated['transaction_id'] ?? ''))) ?: null) : null;
        if (! $takesTrx) {
            unset($validated['payment_phone']);
        }
        $online = $method === 'card' || ($method === 'bkash' && PaymentController::bkashReady());

        // Two taps, or a second try after the card page did not open: the order that was just made is the answer
        $lock = \Illuminate\Support\Facades\Cache::lock('checkout:' . sha1($validated['customer_phone']), 30);
        try {
            $lock->block(10);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // carry on: the stock rows are locked below anyway
        }

        $make = function () use ($items, $area, $validated, $request, $authUser, $method, $trx) {
            // the last copies: whoever locks the rows first gets them
            $this->lockStock($items);
            if ($trx && Order::where('transaction_id', $trx)->whereNotIn('status', OrderEffects::DEAD)->lockForUpdate()->exists()) {
                return 'এই TrxID দিয়ে আগেই একটি অর্ডার আছে। নতুন পেমেন্টের TrxID দিন, বা আমাদের ফোন করুন।';
            }
            $user = $authUser ? User::lockForUpdate()->find($authUser->id) : null;
            $quote = CartQuote::make($items, [
                'area' => $area, 'coupon' => $validated['coupon_code'] ?? null, 'gift' => ! empty($validated['is_gift']),
                'points' => ! empty($validated['use_points']), 'phone' => $validated['customer_phone'],
            ], $user);
            if ($stop = $quote->problem()) {
                return empty($stop['login']) ? $stop['message'] : ['login' => $stop['message']];
            }
            if (! $quote->lines) {
                return 'আপনার কার্টে কোনো পণ্য নেই।';
            }
            if ($quote->coupon && ! $quote->coupon['ok']) {
                return $quote->coupon['message'] . ' কুপন ছাড়া অর্ডার করতে কোডটি মুছে আবার চাপুন।';
            }
            // The page showed the buyer an older price: say so once, instead of quietly charging another one.
            $up = array_filter($quote->changed, fn ($c) => $c['now'] > $c['was']);
            if ($up && $request->boolean('prices_shown')) {
                $c = reset($up);

                return ['changed' => $quote->changed, 'message' => "“{$c['title']}”-এর দাম বদলে ৳" . Bn::num(round($c['now'])) . ' হয়েছে (আগে ৳' . Bn::num(round($c['was'])) . ')। নতুন দামে রাজি থাকলে আবার অর্ডার করুন।'];
            }
            // nothing is delivered to a door, so there is no moment to take cash: e-books alone are paid first
            if (! $quote->physical && $quote->total > 0 && $method === 'cod' && CartPricing::payLine(false) !== '') {
                return 'শুধু ই-বুকের অর্ডারে ক্যাশ অন ডেলিভারি নেই। আগে টাকা দিন: ' . CartPricing::payLine(false) . '।';
            }

            return [$quote, $this->place($quote, $validated, $method, $trx, $user)];
        };

        try {
            $print = $this->orderPrint($items, $validated, $method, $trx);
            $same = $this->justPlaced($print);
            $made = $same ? ['again' => $same] : null;
            for ($try = 1; ! $made; $try++) {
                try {
                    $made = DB::transaction($make);
                    if (is_array($made) && ($made[1] ?? null) instanceof Order) {
                        \Illuminate\Support\Facades\Cache::put($print, $made[1]->id, now()->addMinutes($online ? 60 : 3));
                    }
                } catch (UniqueConstraintViolationException $e) {   // two orders took the same number in the same moment
                    if ($try >= 5) {
                        throw $e;
                    }
                    usleep(random_int(20, 120) * 1000);
                }
            }
        } finally {
            $lock->release();
        }
        if (is_string($made)) {
            return $this->refuse($request, $made);
        }
        if (isset($made['login'])) {
            return $this->refuseEbook($request, $made['login'], true);
        }
        if (isset($made['message'])) {
            return $this->refuse($request, $made['message'], ['changed' => $made['changed']]);
        }
        /** @var CartQuote $quote @var Order $order */
        $again = isset($made['again']);
        [$quote, $order] = $again ? [null, $made['again']] : $made;

        if ($authUser) {
            SavedCart::where('user_id', $authUser->id)->delete();
        }
        CheckoutLog::solved($order);
        if (! $again) {
            OrderAlertService::orderPlaced($order);
        }

        // the last number placed from this browser can be opened without signing in
        $request->session()->put('placed_orders', array_slice(array_merge([$order->id], (array) $request->session()->get('placed_orders', [])), 0, 10));

        // the next page of the shop this browser opens empties its cart (partials/cart-sent): it is in the order now
        $request->session()->put('cart_sent', true);

        if ($online && $order->amountDue() > 0) {
            $go = $method === 'card' ? app(PaymentController::class)->openCard($order) : app(PaymentController::class)->openBkash($order);

            return $request->expectsJson()
                ? response()->json(['success' => true, 'order_number' => $order->order_number, 'message' => 'অর্ডার হয়েছে। অর্ডার নম্বর: #' . $order->order_number, 'redirect' => $go->getTargetUrl()])
                : $go;
        }

        $done = route('order.placed', $order->order_number);
        $successMsg = 'অর্ডার হয়েছে। অর্ডার নম্বর: #' . $order->order_number;
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'order_number' => $order->order_number, 'message' => $successMsg, 'redirect' => $done]);
        }

        return redirect()->to($done)->with('success', $successMsg);
    }

    /** Prices, stock limits and the whole bill for the cart page; nothing is saved. */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => 'present|array|max:200', 'items.*' => 'array', 'area' => 'nullable|string|max:20', 'coupon_code' => 'nullable|string|max:50',
            'gift' => 'nullable|boolean', 'points' => 'nullable|boolean', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:1000',
        ]);

        return response()->json(['area_guess' => DeliveryArea::guess((string) ($data['address'] ?? ''))] + CartQuote::make($data['items'], [
            'area' => $data['area'] ?? 'outside', 'coupon' => $data['coupon_code'] ?? null, 'gift' => ! empty($data['gift']),
            'points' => ! empty($data['points']), 'phone' => PhoneNormalizer::toLocal($data['phone'] ?? null),
        ], $request->user())->toArray());
    }

    /** The signed-in buyer's cart follows them to another device. */
    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate(['items' => 'present|array|max:200', 'items.*' => 'array']);
        $keep = array_values(array_map(fn ($i) => array_map(
            fn ($v) => is_string($v) ? mb_substr($v, 0, 500) : (is_numeric($v) || is_bool($v) ? $v : null),
            array_intersect_key($i, array_flip(['id', 'title', 'price', 'image', 'quantity', 'qty', 'type', 'format']))
        ), $data['items']));
        if ($keep) {
            SavedCart::updateOrCreate(['user_id' => $request->user()->id], ['items' => $keep, 'reminded_at' => null]);
        } else {
            SavedCart::where('user_id', $request->user()->id)->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function saved(Request $request): JsonResponse
    {
        return response()->json(['items' => SavedCart::where('user_id', $request->user()->id)->first()?->items ?? []]);
    }

    /** Saves the priced cart as an order. $byBuyer false: an admin writes it down, so nobody's referral link counts. */
    public function place(CartQuote $quote, array $validated, string $method, ?string $trx, ?User $user, bool $byBuyer = true): Order
    {
        $isGift = ! empty($validated['is_gift']) && $quote->physical;
        $copies = array_sum(array_column($quote->lines, 'qty'));
        $notes = ['অর্ডার আইটেম: ' . implode(', ', array_map(fn ($l) => $l['title']
            . match ($l['type']) {
                'ebook' => " [ডিজিটাল ই-বুক] [EBOOK_ID:{$l['id']}]",
                'product' => ' [' . (\App\Models\Product::TYPE_LABELS_BN[$l['kind']] ?? 'পণ্য') . ']',
                default => $l['format'] === 'hardcover' ? ' [হার্ডকভার]' : '',
            } . " (x{$l['qty']})", $quote->lines))];
        if ($quote->couponDiscount > 0) {
            $notes[] = "কুপন কোড: {$quote->coupon['code']} (ছাড়: ৳{$quote->couponDiscount})";
        }
        if ($quote->offerDiscount > 0) {
            $notes[] = "বিশেষ অফার ছাড়: ৳{$quote->offerDiscount}";
        }
        if ($quote->pointsUsed > 0) {
            $notes[] = "পয়েন্ট ব্যবহার: {$quote->pointsUsed} (ছাড়: ৳{$quote->pointsDiscount})";
        }

        $partner = $byBuyer ? Affiliate::fromRef(request()->cookie('ref_id')) : null;
        if ($partner && ($partner->user_id === auth()->id())) {
            $partner = null;                                    // nobody earns on their own order
        }
        $goods = max(0.0, $quote->subtotal - $quote->discount());

        return Order::create([
            'items'                  => $quote->orderItems(),
            'user_id'                => $user?->id,
            'customer_name'          => $validated['customer_name'],
            'customer_phone'         => $validated['customer_phone'],
            'customer_email'         => $validated['customer_email'] ?? $user?->email,
            'customer_address'       => ($validated['customer_address'] ?? '') ?: 'ই-বুক (ডেলিভারি নেই)',
            'district'               => $validated['district'] ?? null,
            'thana'                  => $validated['thana'] ?? null,
            'post_code'              => $validated['post_code'] ?? null,
            'delivery_slot'          => $validated['delivery_slot'] ?? null,
            'is_gift'                => $isGift,
            'gift_recipient_name'    => $validated['gift_recipient_name'] ?? null,
            'gift_recipient_phone'   => $validated['gift_recipient_phone'] ?? null,
            'gift_recipient_address' => $validated['gift_recipient_address'] ?? null,
            'gift_message'           => $validated['gift_message'] ?? null,
            'book_id'                => $quote->firstBookId(),
            'quantity'               => $copies,
            'unit_price'             => round($quote->subtotal / max(1, $copies), 2),
            'shipping_cost'          => $quote->shipping,
            'discount_amount'        => $quote->discount(),
            'gift_wrap_fee'          => $quote->gift,
            'total_amount'           => $quote->total,
            'payment_method'         => $method,
            'payment_status'         => $quote->total <= 0 && ! $quote->physical ? 'paid' : 'pending',
            'transaction_id'         => $trx,
            'payment_phone'          => $validated['payment_phone'] ?? null,
            'status'                 => 'pending',
            'admin_notes'            => implode(' | ', $notes),
            'coupon_code'            => $quote->couponDiscount > 0 ? $quote->coupon['code'] : null,
            'points_used'            => $quote->pointsUsed,
            'points_earned'          => (int) (floor($quote->total / 100) * 5),
            'affiliate_id'           => $partner?->user_id,
            'commission_amount'      => $partner ? round($goods * (float) $partner->commission_rate / 100, 2) : 0,
        ] + (! empty($validated['substitute']) && in_array('grocery', array_column($quote->lines, 'kind'), true) && \App\Support\SchemaCache::hasColumn('orders', 'substitute') ? ['substitute' => $validated['substitute']] : []));
    }

    /** Everything the buyer sent, in one key: two taps send exactly the same; another binding, area, coupon or TrxID is another order. */
    private function orderPrint(array $items, array $v, string $method, ?string $trx): string
    {
        $lines = array_map(fn ($i) => array_map(fn ($x) => is_scalar($x) ? (string) $x : json_encode($x), array_diff_key($i, ['price' => 0, 'title' => 0, 'image' => 0])), array_filter($items, 'is_array'));
        $form = array_filter(array_diff_key($v, ['cart_items' => 0, 'payment_method' => 0, 'transaction_id' => 0]), fn ($x) => $x !== null && $x !== '');
        ksort($form);

        return 'just-placed:' . sha1(json_encode([$lines, $form, $method, $trx, auth()->id()]));
    }

    /** The order these very details made a moment ago, while it is still waiting and unpaid. */
    private function justPlaced(string $print): ?Order
    {
        $order = Order::find((int) \Illuminate\Support\Facades\Cache::get($print));

        return $order && $order->status === 'pending' && $order->amountPaid() <= 0 ? $order : null;
    }

    /** Holds the rows of these goods until the order is written. Call inside a transaction. */
    public function lockStock(array $items): void
    {
        $ids = ['book' => [], 'product' => []];
        $packs = array_map(fn ($i) => (int) str_replace('bundle_', '', (string) ($i['id'] ?? '')), array_filter($items, fn ($i) => is_array($i) && is_scalar($i['id'] ?? null)
            && (str_starts_with((string) $i['id'], 'bundle_') || ($i['type'] ?? '') === 'bundle')));
        if ($packs) {   // a package takes its copies from each of its books
            $ids['book'] = \App\Models\BundleItem::whereIn('bundle_id', $packs)->pluck('book_id')->all();
        }
        foreach ($items as $i) {
            if (is_array($i) && ! str_contains((string) ($i['id'] ?? ''), 'ebook')) {
                $type = strtolower((string) ($i['type'] ?? ''));
                $ids[$type === 'product' || isset(\App\Models\Product::TYPES[$type]) ? 'product' : 'book'][] = (int) ($i['id'] ?? 0);
            }
        }
        if ($ids['book']) {
            Book::whereIn('id', $ids['book'])->orderBy('id')->lockForUpdate()->pluck('id');
        }
        if ($ids['product']) {
            \App\Models\Product::whereIn('id', $ids['product'])->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    /** Is this way of paying switched on? */
    private function methodRefusal(string $method): ?string
    {
        $open = CartPricing::payMethods();
        if (isset($open[$method])) {
            return null;
        }
        $name = ['cod' => 'ক্যাশ অন ডেলিভারি', 'card' => 'কার্ড', 'bank' => 'ব্যাংক'][$method] ?? 'এই পেমেন্ট পদ্ধতি';

        return $name . ' এখন চালু নেই। ' . ($open ? 'এখন টাকা দেওয়া যায়: ' . CartPricing::payLine() . '।' : 'অর্ডার করতে ' . \App\Support\SiteSetting::helplinePhone() . ' নম্বরে ফোন করুন।');
    }

    private function refuse(Request $request, string $message, array $more = [], int $status = 422): RedirectResponse|JsonResponse
    {
        if ($status === 422) {
            $request->attributes->set('checkout_refused', $message);
        }
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message] + $more, $status);
        }

        return back()->withInput()->with('error', $message)->with('cart_changed', $more['changed'] ?? null)->with('area_better', isset($more['area']) ? [$more['area'], $more['area_label']] : null);
    }

    /** Are all lines of the cart e-books? Only decides which form fields are needed; the lines are checked one by one later. */
    private function isDigitalOnly(mixed $json): bool
    {
        $items = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($items) || ! $items) {
            return false;
        }
        foreach ($items as $i) {
            if (! is_array($i) || ! str_starts_with((string) ($i['id'] ?? ''), 'ebook_')) {
                return false;
            }
        }

        return true;
    }

    private function refuseEbook(Request $request, string $message, bool $login = false): RedirectResponse|JsonResponse
    {
        $request->attributes->set('checkout_refused', $message);
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message, 'login' => $login ? route('login') : null], $login ? 401 : 422);
        }

        return $login
            ? redirect()->guest(route('login'))->with('info', $message)
            : back()->withInput()->with('error', $message);
    }
}

