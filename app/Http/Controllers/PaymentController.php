<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    /* =========================================================================
     | ১. বিকাশ (bKash Tokenized API Integration)
     | ========================================================================= */

    /**
     * Get bKash configuration from DB settings or config
     */
    private function getBkashConfig(): array
    {
        $settings = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('admin_dashboard_settings')) {
            $row = \App\Models\AdminDashboardSetting::where('key', 'payment_gateways')->first();
            $settings = $row?->value['bkash'] ?? [];
        }

        $sandboxRaw = $settings['sandbox'] ?? config('services.bkash.sandbox', true);
        $isSandbox = $sandboxRaw == '1' || $sandboxRaw === true;

        return [
            'app_key'    => $settings['app_key'] ?? config('services.bkash.app_key', ''),
            'app_secret' => $settings['app_secret'] ?? config('services.bkash.app_secret', ''),
            'username'   => $settings['username'] ?? config('services.bkash.username', ''),
            'password'   => $settings['password'] ?? config('services.bkash.password', ''),
            'sandbox'    => $isSandbox,
            'base_url'   => $isSandbox
                ? 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'
                : 'https://tokenized.pay.bka.sh/v1.2.0-beta',
        ];
    }

    /**
     * বিকাশের অ্যাথেন্টিকেশন টোকেন জেনারেট করে
     */
    private function getBkashToken()
    {
        $config = $this->getBkashConfig();

        $response = Http::timeout(20)->withHeaders([
            'username' => $config['username'],
            'password' => $config['password'],
        ])->post($config['base_url'] . '/checkout/token/grant', [
            'app_key'    => $config['app_key'],
            'app_secret' => $config['app_secret'],
        ]);

        if ($response->successful() && isset($response->json()['id_token'])) {
            return $response->json()['id_token'];
        }

        Log::channel('json')->error('bKash Token Generation Failed', (array) $response->json());
        throw new Exception('bKash authentication failed.');
    }

    /**
     * বিকাশ পেমেন্ট ইনিশিয়েট বা ক্রিয়েট করে
     */
    public function createBkashPayment(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);

        $order = $this->payable($request);
        if (is_string($order)) {
            return $request->expectsJson() ? response()->json(['status' => 'error', 'message' => $order], 422) : back()->with('error', $order);
        }
        [$url, $why] = $this->startBkash($order);
        if (! $request->expectsJson()) {
            return $url ? redirect()->away($url) : back()->with('error', $why);
        }

        return $url ? response()->json(['status' => 'success', 'redirect_url' => $url]) : response()->json(['status' => 'error', 'message' => $why], 502);
    }

    /** Can buyers pay on bKash's own page? (Admin → Gateways: "automated", with all four keys) */
    public static function bkashReady(): bool
    {
        if ((\App\Support\CartPricing::gateways()['bkash']['mode'] ?? '') !== 'automated' || empty(\App\Support\CartPricing::gateways()['bkash']['enabled'])) {
            return false;
        }
        $config = (new self)->getBkashConfig();

        return self::mayUse($config['sandbox']) && ! in_array('', array_map(fn ($k) => trim((string) $config[$k]), ['app_key', 'app_secret', 'username', 'password']), true);
    }

    /** On the live site a test gateway would mark orders paid without any money. */
    private static function mayUse(bool $sandbox): bool
    {
        return ! $sandbox || ! app()->isProduction();
    }

    /** Sends the buyer to bKash; when that cannot be opened, to their order, where they can try again. */
    public function openBkash(Order $order)
    {
        [$url, $why] = $this->startBkash($order);

        return $url ? redirect()->away($url) : redirect()->route('order.placed', $order->order_number)->with('error', 'অর্ডার রাখা হয়েছে। ' . $why);
    }

    /** @return array{0: ?string, 1: string} the address of bKash's page, or why there is none */
    private function startBkash(Order $order): array
    {
        $sorry = 'বিকাশের পাতা খোলা যায়নি। একটু পরে আবার চেষ্টা করুন।';
        if (! self::bkashReady()) {
            return [null, 'বিকাশের অনলাইন পেমেন্ট এখন চালু নেই।'];
        }
        $config = $this->getBkashConfig();

        try {
            $token = $this->getBkashToken();

            $response = Http::timeout(20)->withHeaders([
                'Authorization' => $token,
                'X-APP-Key'     => $config['app_key'],
            ])->post($config['base_url'] . '/checkout/create', [
                'mode'                  => '0011',
                'payerReference'        => $order->customer_phone ?: ($order->phone ?? '01700000000'),
                'callbackURL'           => route('bkash.callback'),
                'amount'                => number_format($order->amountDue(), 2, '.', ''),   // what is still owed, not the whole bill again
                'currency'              => 'BDT',
                'intent'                => 'sale',
                'merchantInvoiceNumber' => $order->order_number,
            ]);

            $resData = $response->json();

            if (isset($resData['paymentID']) && isset($resData['bkashURL'])) {
                // ডাটাবেজে বিকাশ পেমেন্ট আইডি সেভ রাখা
                $order->update(['payment_id' => $resData['paymentID']]);

                return [$resData['bkashURL'], ''];
            }
            Log::channel('json')->error('bKash refused to open', ['order' => $order->id, 'why' => $resData['statusMessage'] ?? null]);

            return [null, $sorry];

        } catch (Exception $e) {
            Log::channel('json')->error('bKash Create Payment Error', ['error' => $e->getMessage()]);

            return [null, $sorry];
        }
    }

    /**
     * বিকাশ পেমেন্ট এক্সিকিউট বা কনফার্মেশন হ্যান্ডলার (Callback)
     */
    public function bkashCallback(Request $request)
    {
        $paymentID = trim((string) $request->input('paymentID', ''));
        $status    = $request->input('status');
        $config    = $this->getBkashConfig();
        // known before the money is taken, so a payment is never executed for an order we cannot find
        $order = $paymentID !== '' ? Order::where('payment_id', $paymentID)->first() : null;

        if ($status === 'success' && $order) {
            try {
                $token = $this->getBkashToken();

                $say = fn (string $path) => Http::timeout(30)->withHeaders([
                    'Authorization' => $token,
                    'X-APP-Key'     => $config['app_key'],
                ])->post($config['base_url'] . $path, ['paymentID' => $paymentID])->json();

                $resData = rescue(fn () => $say('/checkout/execute'), null, false);
                if (($resData['transactionStatus'] ?? '') !== 'Completed') {
                    $resData = $say('/checkout/payment/status');      // no clear answer: ask whether the money was taken after all
                }

                if (isset($resData['transactionStatus']) && $resData['transactionStatus'] === 'Completed') {
                    // the amount bKash says it took is what counts: less than the bill leaves the order part paid
                    $took = (float) ($resData['amount'] ?? 0);
                    if ($took <= 0) {
                        throw new Exception('bKash answered without an amount for ' . $paymentID);
                    }
                    $order = \App\Support\OrderPayment::received($order->id, $took, 'bkash', (string) ($resData['trxID'] ?? $paymentID), 'বিকাশ গেটওয়ে');

                    // সিকিউরিটি ও ইনভেন্টরি লগ
                    Log::channel('audit')->info('bKash Payment Successful', [
                        'order_id' => $order->id,
                        'trx_id'   => $resData['trxID'] ?? $paymentID,
                        'amount'   => $took,
                    ]);

                    return self::result($order, true);
                }
            } catch (Exception $e) {
                Log::channel('json')->error('bKash Execute Payment Exception', ['error' => $e->getMessage()]);
            }
        }

        return self::result($order, false, $status === 'cancel' ? 'cancel' : 'bkash');
    }


    /* =========================================================================
     | ২. নগদ (Nagad Payment Gateway Integration)
     | ========================================================================= */

    /**
     * The shop has no working Nagad gateway yet: buyers send the money to the Nagad number and give the TrxID. This used
     * to answer "ready" with an address that does not exist and rename the order's payment method.
     */
    public function createNagadPayment(Request $request)
    {
        return response()->json(['status' => 'error', 'message' => 'নগদের অনলাইন গেটওয়ে চালু নেই। নগদ নম্বরে টাকা পাঠিয়ে অর্ডার ট্র্যাকিং পাতায় TrxID দিন।'], 422);
    }

    /**
     * The address Nagad would send the buyer back to. It carries nothing a visitor could not type, so it proves nothing
     * and changes nothing on the order; the buyer is shown where to give the TrxID.
     */
    public function nagadCallback(Request $request)
    {
        Log::channel('audit')->warning('Nagad redirect received', ['order_id' => mb_substr((string) $request->input('order_id'), 0, 60), 'ref' => mb_substr((string) $request->input('payment_ref_id'), 0, 60), 'ip' => $request->ip()]);

        return self::result(null, false, 'nagad');
    }



    /* =========================================================================
     | ৩. SSLCommerz পেমেন্ট গেটওয়ে ইন্টিগ্রেশন
     | ========================================================================= */

    /**
     * Get SSLCommerz configuration from DB settings or config
     */
    private function getSslcommerzConfig(): array
    {
        $settings = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('admin_dashboard_settings')) {
            $row = \App\Models\AdminDashboardSetting::where('key', 'payment_gateways')->first();
            $settings = $row?->value['sslcommerz'] ?? [];
        }

        $sandboxRaw = $settings['sandbox'] ?? config('services.sslcommerz.sandbox', true);
        $isSandbox = $sandboxRaw == '1' || $sandboxRaw === true;

        return [
            'store_id'     => $settings['store_id'] ?? config('services.sslcommerz.store_id', ''),
            'store_passwd' => $settings['store_passwd'] ?? config('services.sslcommerz.store_password', ''),
            'sandbox'      => $isSandbox,
            'api_url'      => $isSandbox
                ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
                : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php',
        ];
    }

    /**
     * SSLCommerz পেমেন্ট ইনিশিয়েট করে গেটওয়ে ইউআরএলে রিডাইরেক্ট করে
     */
    public function createSslcommerzPayment(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);

        $order = $this->payable($request);

        return is_string($order) ? back()->with('error', $order) : $this->openCard($order);
    }

    /** Is the card gateway switched on and set up? */
    public static function cardReady(): bool
    {
        $config = (new self)->getSslcommerzConfig();

        return ! empty(\App\Support\CartPricing::gateways()['sslcommerz']['enabled']) && ! empty($config['store_id']) && ! empty($config['store_passwd']) && self::mayUse($config['sandbox']);
    }

    /** Sends the buyer to the card page; when it cannot be opened, to their order, where they can try again. */
    public function openCard(Order $order)
    {
        $config = $this->getSslcommerzConfig();
        $back = fn (string $why) => redirect()->route('order.placed', $order->order_number)->with('error', $why);
        if (! self::cardReady()) {
            return $back('কার্ডে পেমেন্ট এখন চালু নেই। অর্ডারটি রাখা হয়েছে; অন্যভাবে টাকা দিতে আমাদের ফোন করুন।');
        }

        $postData = [
            'store_id'         => $config['store_id'],
            'store_passwd'     => $config['store_passwd'],
            'total_amount'     => number_format($order->amountDue(), 2, '.', ''),
            'currency'         => 'BDT',
            // the gateway refuses a number it has seen: every new try gets its own ending
            'tran_id'          => $order->order_number . ($order->payment_id ? '-T' . now()->format('His') : ''),
            'success_url'      => route('sslcommerz.success'),
            'fail_url'         => route('sslcommerz.fail'),
            'cancel_url'       => route('sslcommerz.cancel'),
            'ipn_url'          => route('sslcommerz.ipn'),
            
            // Customer Information
            'cus_name'         => $order->customer_name ?? 'Customer',
            'cus_email'        => $order->customer_email ?? ($order->user?->email ?? 'customer@ideaabd.com'),
            'cus_add1'         => $order->customer_address ?? 'Bangladesh',
            'cus_city'         => $order->district_label ?? 'Dhaka',
            'cus_country'      => 'Bangladesh',
            'cus_phone'        => $order->customer_phone ?: ($order->phone ?? '01700000000'),

            // Shipment Information
            'shipping_method'  => 'Courier',
            'num_of_item'      => $order->quantity ?? 1,
            'product_name'     => mb_substr(implode(', ', array_column($order->lineItems(), 'title')) ?: 'Idea Prokashon', 0, 250),
            'product_category' => 'Shop',
            'product_profile'  => 'physical-goods',
        ];

        try {
            $response = Http::asForm()->timeout(20)->post($config['api_url'], $postData);
            $sslcz = $response->json();

            if (!empty($sslcz['GatewayPageURL'])) {
                $order->update(['payment_id' => $postData['tran_id']]);
                return redirect()->away($sslcz['GatewayPageURL']);
            }

            Log::warning('SSLCommerz session refused', ['order' => $order->id, 'reason' => $sslcz['failedreason'] ?? null]);

            return $back('অর্ডার রাখা হয়েছে, কিন্তু কার্ডের পাতা খোলা যায়নি। নিচের বোতামে আবার চেষ্টা করুন।');

        } catch (Exception $e) {
            Log::channel('json')->error('SSLCommerz Initialization Exception', ['error' => $e->getMessage()]);

            return $back('অর্ডার রাখা হয়েছে, কিন্তু কার্ডের পাতা খোলা যায়নি। নিচের বোতামে আবার চেষ্টা করুন।');
        }
    }

    /**
     * SSLCommerz পেমেন্ট সফল হওয়ার পর হ্যান্ডলার
     */
    public function sslcommerzSuccess(Request $request)
    {
        $tran_id = trim((string) $request->input('tran_id', ''));
        $val_id = trim((string) $request->input('val_id'));
        $card_type = mb_substr(strip_tags((string) $request->input('card_type')), 0, 60);

        if ($tran_id === '') {
            return self::result(self::namedOrder($request), false, 'unproved');
        }

        $order = self::orderOfTran($tran_id);

        if ($order && $order->payment_status === 'paid') {
            return self::result($order, true);
        }

        $took = $order ? $this->sslcommerzPaid($tran_id, $val_id) : null;
        if (! $took) {
            Log::channel('audit')->warning('SSLCommerz success callback rejected (not confirmed by gateway)', ['order' => $order?->id, 'ip' => $request->ip()]);

            return self::result(self::namedOrder($request), false, 'unproved');
        }

        $order = \App\Support\OrderPayment::received($order->id, $took, 'card', $val_id, "Card: {$card_type}");

        return self::result($order, true);
    }

    public function sslcommerzFail(Request $request)
    {
        // Anyone can post here, and a try that failed took no money: nothing on the order changes.
        return self::result(self::namedOrder($request), false, 'card');
    }

    /** Only so that its buyer can try again; failed() shows it to nobody else. */
    private static function namedOrder(Request $request): ?Order
    {
        $tran = $request->input('tran_id');

        return is_string($tran) && $tran !== '' ? self::orderOfTran($tran) : null;
    }

    public function sslcommerzCancel(Request $request)
    {
        return self::result(self::namedOrder($request), false, 'cancel');
    }

    public function sslcommerzIpn(Request $request)
    {
        $tran_id = trim((string) $request->input('tran_id', ''));
        $status = $request->input('status');

        if ($tran_id !== '' && ($status === 'VALID' || $status === 'VALIDATED')) {
            $order = self::orderOfTran($tran_id);
            $val_id = trim((string) $request->input('val_id'));
            if ($order && $order->payment_status !== 'paid' && ($took = $this->sslcommerzPaid($tran_id, $val_id))) {
                \App\Support\OrderPayment::received($order->id, $took, 'card', $val_id, 'Card (IPN)');
            }
        }

        return response()->json(['status' => 'IPN Processed']);
    }


    /* =========================================================================
     | ৪. সার্বজনীন রেসপন্স ভিউ
     | ========================================================================= */

    /**
     * Where the buyer lands after paying. The order travels in a signed address, because the gateway's own form post
     * brings no session along to remember it in.
     */
    private static function result(?Order $order, bool $paid, ?string $why = null)
    {
        return redirect()->to(url(\Illuminate\Support\Facades\URL::signedRoute($paid ? 'payment.success' : 'payment.fail',
            array_filter(['order' => $order?->order_number, 'why' => $why]), null, false)));
    }

    private const WHY = [
        'cancel'   => 'আপনি পেমেন্টটি বাতিল করেছেন। টাকা কাটা হয়নি।',
        'card'     => 'কার্ডের পেমেন্ট সম্পন্ন হয়নি।',
        'bkash'    => 'বিকাশের পেমেন্ট সম্পন্ন হয়নি।',
        'nagad'    => 'নগদের পেমেন্ট এখান থেকে নিশ্চিত হয় না। টাকা পাঠিয়ে থাকলে অর্ডার ট্র্যাকিং পাতায় TrxID দিন, আমরা মিলিয়ে নেব।',
        'unproved' => 'পেমেন্টটি যাচাই করা যায়নি। টাকা কেটে থাকলে আমাদের জানান, আমরা মিলিয়ে দেব।',
    ];

    /** Anybody can make the gateway's "failed" address name an order, so its details are only for the one who placed it. */
    private function failed(Request $request, ?string $why): \Illuminate\Contracts\View\View
    {
        $order = $this->signedOrder($request);

        return view('payment.fail', ['order' => $order && $this->isMine($request, $order) ? $order : null, 'why' => $why]);
    }

    private function isMine(Request $request, Order $order): bool
    {
        $user = $request->user();

        return ($request->hasSession() && in_array($order->id, (array) $request->session()->get('placed_orders', []), true))
            || ($user && ($user->isAdmin() || Order::ownedBy($user)->whereKey($order->id)->exists()));
    }

    /** The order named in the address, only when we signed that address ourselves. */
    private function signedOrder(Request $request): ?Order
    {
        return $request->filled('order') && $request->hasValidSignature(false) ? Order::where('order_number', (string) $request->query('order'))->first() : null;
    }

    public function success(Request $request)
    {
        $order = $this->signedOrder($request);

        $order = $order && $order->amountPaid() > 0 ? $order : null;

        return view('payment.success', ['order' => $order, 'mine' => $order && $this->isMine($request, $order)]);
    }

    public function fail(Request $request)
    {
        return $this->failed($request, self::WHY[(string) $request->query('why')] ?? null);
    }

    public function cancel(Request $request)
    {
        return $this->failed($request, self::WHY['cancel']);
    }

    /**
     * Asks SSLCommerz itself whether this payment is real. The browser/IPN request alone proves nothing, because anyone
     * can post a fake "success" to our public URL. A payment counts only when the gateway says VALID/VALIDATED for the
     * same transaction, and for the amount the gateway names. Null when it is not real.
     */
    private function sslcommerzPaid(string $tranId, string $valId): ?float
    {
        $config = $this->getSslcommerzConfig();

        if ($valId === '' || empty($config['store_id']) || empty($config['store_passwd'])) {
            return null;
        }

        $base = $config['sandbox'] ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';

        try {
            $res = Http::timeout(15)->get($base . '/validator/api/validationserverAPI.php', [
                'val_id'       => $valId,
                'store_id'     => $config['store_id'],
                'store_passwd' => $config['store_passwd'],
                'format'       => 'json',
            ]);
            $data = $res->json();
        } catch (\Throwable $e) {
            Log::warning('SSLCommerz validation request failed: ' . $e->getMessage());
            return null;
        }

        if (!is_array($data) || !in_array($data['status'] ?? '', ['VALID', 'VALIDATED'], true) || (string) ($data['tran_id'] ?? '') !== $tranId) {
            return null;
        }
        $paid = (float) ($data['currency_amount'] ?? $data['amount'] ?? 0);

        return $paid > 0 && strtoupper((string) ($data['currency_type'] ?? $data['currency'] ?? 'BDT')) === 'BDT' ? $paid : null;
    }

    /** The order a card transaction belongs to: its number, with "-T…" at the end from the second try on. */
    private static function orderOfTran(string $tranId): ?Order
    {
        return Order::where('order_number', $tranId)->first()
            ?? Order::where('order_number', preg_replace('/-T\d{6}$/', '', $tranId))->first();
    }

    /** The order asked for, when this visitor may pay it and there is something to pay; otherwise the reason. */
    private function payable(Request $request): Order|string
    {
        $order = Order::findOrFail($request->integer('order_id'));
        abort_unless($this->isMine($request, $order), 403);
        if (in_array($order->status, \App\Support\OrderEffects::DEAD, true) || $order->amountDue() <= 0) {
            return 'এই অর্ডারে আর টাকা দেওয়ার দরকার নেই।';
        }

        return $order;
    }

}
