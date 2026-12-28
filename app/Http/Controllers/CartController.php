<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\User;
use App\Support\CartPricing;
use App\Support\EbookShop;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Book\Models\Book;

class CartController extends Controller
{
    /** The cart page: items come from the browser (localStorage), everything else from the shop settings. */
    public function index(): View
    {
        $s = CartPricing::settings();
        $gw = CartPricing::gateways() ?? [];

        $areas = [
            ['value' => 'dhaka',     'fee' => (float) $s['delivery_dhaka'],   'label' => 'ঢাকা সিটি',    'note' => null],
            ['value' => 'dhaka_sub', 'fee' => (float) $s['delivery_sub'],     'label' => 'ঢাকার আশপাশ', 'note' => 'সাভার, গাজীপুর, কেরানীগঞ্জ'],
            ['value' => 'outside',   'fee' => (float) $s['delivery_outside'], 'label' => 'ঢাকার বাইরে', 'note' => null],
        ];

        // cash on delivery unless switched off in Admin → Gateways, then the mobile-banking wallets
        $methods = ($gw['cod']['enabled'] ?? true)
            ? ['cod' => ['label' => $gw['cod']['name'] ?? 'ক্যাশ অন ডেলিভারি', 'note' => 'বই হাতে পেয়ে টাকা', 'color' => '#16a34a']]
            : [];
        $methods += CartPricing::wallets($s, $gw);

        // what public/js/cart-page.js needs to show the same total the checkout will charge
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
            'couponMin'    => (float) $s['coupon_min_order'],
            'couponUrl'    => route('cart.validate-coupon'),
            'mfs'          => array_map(fn ($m) => ['title' => $m['label'] . ' নম্বর', 'number' => (string) $m['number']],
                array_filter($methods, fn ($m) => isset($m['number']))),
        ];

        return view('frontend.pages.cart', [
            'settings'    => $s,
            'areas'       => $areas,
            'methods'     => $methods,
            'firstMethod' => array_key_first($methods),
            'cartConfig'  => $config,
        ]);
    }

    /** Checks a coupon code for the cart page (the checkout checks it again). */
    public function validateCoupon(Request $request): JsonResponse
    {
        $data = $request->validate([
            'coupon_code' => 'required|string|max:50',
            'subtotal'    => 'required|numeric|min:0',
        ]);

        $s = CartPricing::settings();
        $result = CartPricing::coupon($data['coupon_code'], (float) $data['subtotal'], $s);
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

    /**
     * Process checkout from cart drawer or cart page.
     */
    public function checkout(Request $request): RedirectResponse|JsonResponse
    {
        // Bangla digits (০-৯) and separators typed on a phone keyboard must not break the order
        foreach (['customer_phone', 'payment_phone', 'gift_recipient_phone'] as $phoneField) {
            if (is_string($request->input($phoneField))) {
                $digits = strtr($request->input($phoneField), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
                $digits = preg_replace('/[\s\-().]+/', '', $digits);
                $digits = preg_replace('/^(\+?88)(?=01)/', '', $digits);          // +8801XXXXXXXXX -> 01XXXXXXXXX
                $request->merge([$phoneField => $digits]);
            }
        }

        // An order of e-books only goes to the buyer's library: no address, no delivery area, no gift wrap.
        $digitalOnly = $this->isDigitalOnly($request->input('cart_items'));

        $validated = $request->validate([
            'customer_name'          => 'required|string|max:255',
            'customer_phone'         => ['required', 'string', 'regex:/^(01[3-9]\d{8}|\+?\d{8,15})$/'],
            'customer_email'         => 'nullable|email|max:255',
            'customer_address'       => ($digitalOnly ? 'nullable' : 'required') . '|string|max:1000',
            'district'               => ($digitalOnly ? 'nullable' : 'required') . '|string',
            'thana'                  => 'nullable|string|max:100',
            'post_code'              => 'nullable|string|max:20',
            'payment_method'         => 'nullable|string|in:cod,card,bank,' . implode(',', CartPricing::MFS),
            // mobile banking: the money is sent first, so the TrxID is what the shop checks it against
            'transaction_id'         => 'nullable|required_if:payment_method,' . implode(',', CartPricing::MFS) . '|string|max:100',
            'payment_phone'          => 'nullable|string|max:30',
            'coupon_code'            => 'nullable|string|max:50',
            'is_gift'                => 'nullable|boolean',
            'gift_recipient_name'    => 'nullable|' . ($digitalOnly ? '' : 'required_if:is_gift,1|') . 'string|max:255',
            'gift_recipient_phone'   => 'nullable|' . ($digitalOnly ? '' : 'required_if:is_gift,1|') . 'string|max:20',
            'gift_recipient_address' => 'nullable|' . ($digitalOnly ? '' : 'required_if:is_gift,1|') . 'string',
            'gift_message'           => 'nullable|string',
            'cart_items'             => 'required|string', // JSON array of items: [{id, title, price, qty/quantity}]
        ], [
            'customer_phone.regex'      => 'মোবাইল নম্বরটি সঠিক নয়। ১১ ডিজিটের নম্বর দিন (যেমন 01XXXXXXXXX)।',
            'customer_phone.required'   => 'মোবাইল নম্বর দিন।',
            'customer_name.required'    => 'আপনার নাম দিন।',
            'customer_address.required' => 'ডেলিভারির সম্পূর্ণ ঠিকানা দিন।',
            'transaction_id.required_if' => 'টাকা পাঠানোর পর পাওয়া TrxID দিন।',
            'payment_method.in'         => 'এই পেমেন্ট পদ্ধতি চালু নেই।',
            'gift_recipient_name.required_if'    => 'উপহার প্রাপকের নাম দিন।',
            'gift_recipient_phone.required_if'   => 'উপহার প্রাপকের মোবাইল দিন।',
            'gift_recipient_address.required_if' => 'উপহার প্রাপকের ঠিকানা দিন।',
        ]);

        // Check user verification & approval status
        $authUser = auth()->user();
        if ($authUser) {
            $eligibility = $authUser->getOrderEligibilityStatus();
            if (!$eligibility['can_order']) {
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
        if (!is_array($items) || empty($items)) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'আপনার কার্টে কোনো পণ্য নেই।'], 422);
            }
            return back()->with('error', 'আপনার কার্টে কোনো বই বা পণ্য পাওয়া যায়নি।');
        }

        $ecomSettings = CartPricing::settings();
        $giftWrapFee = (float) $ecomSettings['gift_wrap_fee'];
        $freeThreshold = (float) $ecomSettings['free_delivery_threshold'];
        $shippingCost = CartPricing::deliveryFee((string) ($validated['district'] ?? 'outside'), $ecomSettings);

        // Calculate subtotal from items
        $subtotal = 0;
        $totalQuantity = 0;
        $primaryBookId = null;
        $titles = [];
        $lineItems = [];

        $hasPhysicalBooks = false;
        $ebookIds = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $dbEbook = $dbProd = $dbBook = $fallbackProd = null;
            $itemFormat = '';
            $rawId = (string)($item['id'] ?? '');
            $cleanId = intval(str_replace('ebook_', '', $rawId));
            $isEbookItem = str_contains($rawId, 'ebook') || strtolower($item['type'] ?? '') === 'ebook' || str_contains(strtolower((string)($item['title'] ?? '')), 'ই-বুক');
            $qty = max(1, intval($item['qty'] ?? $item['quantity'] ?? 1));
            
            // Clean price from any string or formatted value
            $priceRaw = $item['price'] ?? 0;
            $price = is_numeric($priceRaw) ? floatval($priceRaw) : floatval(preg_replace('/[^\d.]/', '', (string)$priceRaw));

            // 1. Check if it's an Ebook model
            if ($isEbookItem && $cleanId > 0 && class_exists(\Modules\Ebook\Models\Ebook::class)) {
                $dbEbook = \Modules\Ebook\Models\Ebook::find($cleanId);
                if ($dbEbook) {
                    if ($no = EbookShop::refusal($authUser, $dbEbook)) {
                        return $this->refuseEbook($request, $no, ! $authUser);
                    }
                    if (isset($ebookIds[$dbEbook->id])) {
                        continue;                       // the same e-book twice in the cart is one e-book
                    }
                    $ebookIds[$dbEbook->id] = true;
                    $qty = 1;                           // one reader, one copy
                    $price = EbookShop::price($dbEbook);
                    $titles[] = $dbEbook->title . " [ডিজিটাল ই-বুক] [EBOOK_ID:{$dbEbook->id}]" . " (x{$qty})";
                } else {
                    $titles[] = ($item['title'] ?? 'ডিজিটাল ই-বুক') . " (x{$qty})";
                }
            } elseif ($cleanId > 0) {
                // 2. Electronics or Stationery Product model
                $itemType = strtolower($item['type'] ?? '');
                $dbProd = null;
                if (in_array($itemType, ['electronics', 'stationery', 'product'], true)) {
                    $dbProd = \App\Models\Product::find($cleanId);
                }

                if ($dbProd) {
                    $hasPhysicalBooks = true;
                    $price = floatval($dbProd->final_price);
                    $typeLabel = $dbProd->type === 'electronics' ? ' [ইলেক্ট্রনিক্স]' : ' [স্টেশনারি]';
                    $titles[] = $dbProd->title . $typeLabel . " (x{$qty})";
                } else {
                    // 3. Physical Book model
                    $dbBook = Book::find($cleanId);
                    if ($dbBook) {
                        $hasPhysicalBooks = true;
                        $itemFormat = strtolower($item['format'] ?? '');
                        if ($itemFormat === 'hardcover' && !empty($dbBook->hardcover_price)) {
                            $price = floatval($dbBook->hardcover_discount_price > 0 && $dbBook->hardcover_discount_price < $dbBook->hardcover_price ? $dbBook->hardcover_discount_price : $dbBook->hardcover_price);
                        } else {
                            $price = floatval($dbBook->discount_price > 0 && $dbBook->discount_price < $dbBook->price ? $dbBook->discount_price : $dbBook->price);
                        }
                        if (!$primaryBookId) {
                            $primaryBookId = $dbBook->id;
                        }
                        $formatSuffix = $itemFormat === 'hardcover' ? ' [হার্ডকভার]' : '';
                        $titles[] = $dbBook->title . $formatSuffix . " (x{$qty})";
                    } else {
                        // Fallback: check Product if not found in Book
                        $fallbackProd = \App\Models\Product::find($cleanId);
                        if ($fallbackProd) {
                            $hasPhysicalBooks = true;
                            $price = floatval($fallbackProd->final_price);
                            $typeLabel = $fallbackProd->type === 'electronics' ? ' [ইলেক্ট্রনিক্স]' : ' [স্টেশনারি]';
                            $titles[] = $fallbackProd->title . $typeLabel . " (x{$qty})";
                        } else {
                            $titles[] = ($item['title'] ?? 'পণ্য') . " (x{$qty})";
                        }
                    }
                }
            }

            // Structured line for the admin's packing list (admin_notes keeps the old text line too).
            $lineModel = $dbEbook ?? $dbProd ?? $dbBook ?? $fallbackProd;

            // The price always comes from the database. An item we cannot find would otherwise be
            // charged at whatever price the browser sent (even a negative one), and a book whose
            // price is not set yet would go out for ৳0.
            $itemName = (string) ($lineModel->title ?? ($item['title'] ?? 'একটি পণ্য'));
            $refuse = null;
            if (! $lineModel) {
                $refuse = "“{$itemName}” আর পাওয়া যাচ্ছে না। কার্ট থেকে সরিয়ে আবার চেষ্টা করুন।";
            } elseif ($price < 0 || (! $dbEbook && $price <= 0)) {
                $refuse = "“{$itemName}”-এর দাম এখনো নির্ধারিত হয়নি, তাই এটি এখন অর্ডার করা যাচ্ছে না। কার্ট থেকে সরিয়ে বাকিগুলো অর্ডার করুন, বা আমাদের ফোন করুন।";
            }
            if ($refuse) {
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $refuse], 422);
                }
                return back()->withInput()->with('error', $refuse);
            }
            $lineItems[] = [
                'type'   => $dbEbook ? 'ebook' : (($dbProd || $fallbackProd) ? 'product' : ($dbBook ? 'book' : ($isEbookItem ? 'ebook' : 'item'))),
                'id'     => $lineModel?->id,
                'title'  => (string) ($lineModel->title ?? ($item['title'] ?? 'পণ্য')),
                'format' => $dbBook ? (($itemFormat === 'hardcover' || $dbBook->bindings() === ['hardcover']) ? 'hardcover' : 'paperback') : null,
                'qty'    => $qty,
                'price'  => round((float) $price, 2),
            ];

            $subtotal += ($price * $qty);
            $totalQuantity += $qty;
        }

        // Automatic Free Shipping Threshold or Pure Digital E-Book Orders
        if ((!$hasPhysicalBooks && !empty($titles)) || ($freeThreshold > 0 && $subtotal >= $freeThreshold)) {
            $shippingCost = 0;
        }

        // threshold offer and coupon (same rules the cart page showed: App\Support\CartPricing)
        $offer = CartPricing::offer($subtotal, $ecomSettings);
        $thresholdDiscount = $offer['discount'];
        if ($offer['free_delivery']) {
            $shippingCost = 0;
        }

        $couponDiscount = 0;
        $appliedCoupon = null;
        if (!empty($validated['coupon_code'])) {
            $coupon = CartPricing::coupon($validated['coupon_code'], $subtotal, $ecomSettings);
            if ($coupon['ok']) {
                $couponDiscount = $coupon['discount'];
                $appliedCoupon = $coupon['code'];
            }
        }

        $totalDiscount = $couponDiscount + $thresholdDiscount;

        $isGift = !empty($validated['is_gift']) && $hasPhysicalBooks;
        $giftFee = $isGift ? $giftWrapFee : 0;
        $totalAmount = max(0, $subtotal - $totalDiscount) + $shippingCost + $giftFee;

        // Fallback primary book ID if none matched
        if (!$primaryBookId) {
            $firstBook = Book::first();
            $primaryBookId = $firstBook?->id;
        }

        $paymentMethod = $validated['payment_method'] ?? 'cod';
        // nothing is delivered to a door, so there is no moment to take cash: e-books alone are paid first
        if ($ebookIds && ! $hasPhysicalBooks && $totalAmount > 0 && $paymentMethod === 'cod' && CartPricing::wallets($ecomSettings)) {
            return $this->refuseEbook($request, 'শুধু ই-বুকের অর্ডারে ক্যাশ অন ডেলিভারি নেই। বিকাশ বা নগদে টাকা পাঠিয়ে TrxID দিন।');
        }
        $paymentStatus = ($totalAmount <= 0 && !$hasPhysicalBooks) ? 'paid' : 'pending';

        // Affiliate commission
        $affiliateId = null;
        $commissionAmount = 0;
        if (request()->cookie('ref_id')) {
            $affiliate = User::find(request()->cookie('ref_id'));
            if ($affiliate && $affiliate->id !== auth()->id()) {
                $affiliateId = $affiliate->id;
                $commissionAmount = $subtotal * 0.05;
                if (\App\Support\SchemaCache::hasColumn('users', 'affiliate_balance')) {
                    $affiliate->increment('affiliate_balance', $commissionAmount);
                }
            }
        }

        // Loyalty points
        $pointsEarned = (int) (floor($totalAmount / 100) * 5);

        $adminNoteParts = [];
        $adminNoteParts[] = 'অর্ডার আইটেম: ' . implode(', ', $titles);
        if ($appliedCoupon) {
            $adminNoteParts[] = "কুপন কোড: {$appliedCoupon} (ছাড়: ৳{$couponDiscount})";
        }
        if ($thresholdDiscount > 0) {
            $adminNoteParts[] = "বিশেষ অফার ছাড়: ৳{$thresholdDiscount}";
        }

        $order = Order::create(array_merge(
            // Only once the `items` column exists (migration), so checkout never breaks before it runs.
            \App\Support\SchemaCache::hasColumn('orders', 'items') ? ['items' => $lineItems] : [],
            [
            'user_id'                => auth()->id(),
            'customer_name'          => $validated['customer_name'],
            'customer_phone'         => $validated['customer_phone'],
            'customer_address'       => ($validated['customer_address'] ?? '') ?: 'ই-বুক (ডেলিভারি নেই)',
            'district'               => $validated['district'] ?? null,
            'thana'                  => $validated['thana'] ?? null,
            'post_code'              => $validated['post_code'] ?? null,
            'is_gift'                => $isGift,
            'gift_recipient_name'    => $validated['gift_recipient_name'] ?? null,
            'gift_recipient_phone'   => $validated['gift_recipient_phone'] ?? null,
            'gift_recipient_address' => $validated['gift_recipient_address'] ?? null,
            'gift_message'           => $validated['gift_message'] ?? null,
            'book_id'                => $primaryBookId,
            'quantity'               => $totalQuantity,
            'unit_price'             => $totalQuantity > 0 ? round($subtotal / $totalQuantity, 2) : $subtotal,
            'shipping_cost'          => $shippingCost,
            'discount_amount'        => $totalDiscount,
            'gift_wrap_fee'          => $giftFee,
            'total_amount'           => $totalAmount,
            'payment_method'         => $paymentMethod,
            'payment_status'         => $paymentStatus,
            'transaction_id'         => $validated['transaction_id'] ?? null,
            'payment_phone'          => $validated['payment_phone'] ?? null,
            'status'                 => 'pending',
            'admin_notes'            => implode(' | ', $adminNoteParts),
            'points_earned'          => $pointsEarned,
            'affiliate_id'           => $affiliateId,
            'commission_amount'      => $commissionAmount,
            ]
        ));

        if (auth()->check()) {
            auth()->user()->increment('loyalty_points', $pointsEarned);
        }

        // Process e-book royalty split and user library access if applicable
        \App\Services\RoyaltyService::processOrderRoyalties($order);

        // Send instant short English SMS to customer with order number
        try {
            if (!empty($order->customer_phone)) {
                \App\Services\SmsService::sendOrderPlacementSms(
                    $order->customer_phone,
                    $order->order_number,
                    $order->customer_name,
                    $order->total_amount
                );
            }
        } catch (\Throwable $smsEx) {
            \Illuminate\Support\Facades\Log::warning("Order placement SMS notification error: " . $smsEx->getMessage(), [
                'order_id' => $order->id,
                'phone'    => $order->customer_phone,
            ]);
        }

        // Check if automated PGW redirection is active
        $gwSettings = CartPricing::gateways() ?? [];

        if ($paymentMethod === 'card' && !empty($gwSettings['sslcommerz']['enabled'])) {
            $payReq = new Request(['order_id' => $order->id]);
            return app(PaymentController::class)->createSslcommerzPayment($payReq);
        }

        $successMsg = "আপনার অর্ডারটি সফলভাবে সম্পন্ন হয়েছে! অর্ডার নম্বর: #{$order->order_number}। আমাদের প্রতিনিধি শীঘ্রই আপনার সাথে যোগাযোগ করবেন। অর্ডারের অবস্থা দেখুন: " . route('order.track');

        $home = route('home');
        if ($ebookIds) {
            $successMsg .= $paymentStatus === 'paid'
                ? ' ই-বুকটি “ই-বুক ও লাইব্রেরি”-তে আছে, এখনই পড়তে পারেন।'
                : ' পেমেন্ট যাচাই হলে ই-বুকটি “আমার অ্যাকাউন্ট → ই-বুক ও লাইব্রেরি”-তে খুলে যাবে।';
            if (! $hasPhysicalBooks) {
                $home = route('my-account', ['tab' => 'digitalServices']);
                $request->session()->flash('success', $successMsg);
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success'      => true,
                'order_number' => $order->order_number,
                'message'      => $successMsg,
                'redirect'     => $home,
            ]);
        }

        return redirect()->to($home)->with('success', $successMsg);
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
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message, 'login' => $login ? route('login') : null], $login ? 401 : 422);
        }

        return $login
            ? redirect()->guest(route('login'))->with('info', $message)
            : back()->withInput()->with('error', $message);
    }
}

