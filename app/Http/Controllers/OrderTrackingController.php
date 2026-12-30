<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\CartPricing;
use App\Support\OrderPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Public order tracking. Ordering needs no verification; this is where it happens:
 * the order number (sent by SMS to the buyer) plus the phone used on the order must match.
 * The buyer can also report a bKash/Nagad payment here; it waits as "যাচাই বাকি" until an admin
 * matches the TrxID and records the money.
 */
class OrderTrackingController extends Controller
{
    public function show(Request $request)
    {
        // a "track parcel" link from My Account or SMS arrives with the order number already filled in
        $orderNo = (string) ($request->query('order_number') ?: $request->query('order_no', ''));
        $order = $orderNo === '' ? null : Order::where('order_number', $orderNo)->first();
        // the buyer's own browser or account needs no phone number typed again
        if ($order && (in_array($order->id, (array) $request->session()->get('placed_orders', []), true)
            || ($request->user() && Order::ownedBy($request->user())->whereKey($order->id)->exists()))) {
            return $this->page($request, $order, ['order_number' => $orderNo, 'phone' => (string) $order->customer_phone]);
        }

        return view('frontend.pages.track-order', [
            'query' => ['order_number' => $orderNo],
        ]);
    }

    public function lookup(Request $request)
    {
        [$order, $query] = $this->verifiedOrder($request);

        return $this->page($request, $order, $query);
    }

    /** The buyer says they sent the money by mobile banking: keep the TrxID for an admin to check. */
    public function reportPayment(Request $request)
    {
        [$order, $query] = $this->verifiedOrder($request);

        try {
            $this->savePaymentReport($request, $order);
        } catch (ValidationException $e) {
            // stay on the order with the form's mistakes shown, instead of going back to the empty search
            return response($this->page($request, $order, $query, [
                'payErrors' => $e->validator->errors(),
                'payOld'    => $request->only(['method', 'transaction_id', 'payment_phone', 'amount']),
            ]), 422);
        }

        return $this->page($request, $order->fresh(), $query, [
            'paymentReported' => 'ধন্যবাদ! আপনার পেমেন্টের তথ্য পেয়েছি। মিলিয়ে দেখে অর্ডারে পরিশোধিত দেখানো হবে।',
        ]);
    }

    private function savePaymentReport(Request $request, Order $order): void
    {
        $wallets = self::ways();
        // copied with spaces, or typed on a Bangla keyboard
        foreach (['transaction_id', 'payment_phone', 'amount'] as $k) {
            if (is_string($request->input($k))) {
                $request->merge([$k => preg_replace($k === 'amount' ? '/[\s,৳]+/u' : '/[\s\-]+/u', '', self::digits($request->input($k)))]);
            }
        }

        $data = $request->validate([
            'method'         => ['required', Rule::in(array_keys($wallets))],
            'transaction_id' => ['required', 'string', 'min:6', 'max:40', 'regex:/^[A-Za-z0-9]+$/'],
            'payment_phone'  => [Rule::requiredIf($request->input('method') !== 'bank'), 'nullable', 'string', 'max:25'],
            'amount'         => ['nullable', 'numeric', 'min:1', 'max:10000000'],
        ], [
            'method.required'         => 'কোন মাধ্যমে টাকা পাঠিয়েছেন বাছুন।',
            'method.in'               => 'কোন মাধ্যমে টাকা পাঠিয়েছেন বাছুন।',
            'transaction_id.required' => 'ট্রানজেকশন আইডি (TrxID) দিন।',
            'transaction_id.min'      => 'ট্রানজেকশন আইডি ঠিক মনে হচ্ছে না। মেসেজ থেকে আবার দেখুন।',
            'transaction_id.max'      => 'ট্রানজেকশন আইডি ঠিক মনে হচ্ছে না। মেসেজ থেকে আবার দেখুন।',
            'transaction_id.regex'    => 'ট্রানজেকশন আইডিতে শুধু ইংরেজি অক্ষর ও সংখ্যা থাকে।',
            'payment_phone.required'  => 'যে নম্বর থেকে টাকা পাঠিয়েছেন সেটি দিন।',
            'amount.numeric'          => 'টাকার অঙ্ক সংখ্যায় লিখুন।',
            'amount.min'              => 'টাকার অঙ্ক সংখ্যায় লিখুন।',
        ]);

        if (! self::canReportPayment($order)) {
            throw ValidationException::withMessages(['transaction_id' => 'এই অর্ডারের পেমেন্ট আর জানানোর দরকার নেই।']);
        }

        $trx = strtoupper(trim($data['transaction_id']));
        if (OrderPayment::trxOwner($trx, $order->getKey())) {
            throw ValidationException::withMessages(['transaction_id' => 'এই ট্রানজেকশন আইডি আগে অন্য অর্ডারে ব্যবহার হয়েছে।']);
        }

        $payer = self::normalizePhone((string) ($data['payment_phone'] ?? ''));
        if (($payer !== '' || $data['method'] !== 'bank') && ! preg_match('/^01\d{9}$/', $payer)) {
            throw ValidationException::withMessages(['payment_phone' => 'যে নম্বর থেকে পাঠিয়েছেন সেটি ১১ সংখ্যায় লিখুন (01XXXXXXXXX)।']);
        }

        // only the claim is stored; the money counts once an admin records it (paid_amount stays as is)
        $order->payment_method = $data['method'];
        $order->transaction_id = $trx;
        $order->payment_phone = $payer ?: null;
        $amount = isset($data['amount']) ? round((float) $data['amount'], 2) : null;
        $note = 'গ্রাহক পেমেন্ট জানিয়েছেন: ' . $wallets[$data['method']]['label'] . ' ' . $trx
            . ($amount ? ', ৳' . rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.') : '')
            . ' (' . now()->format('d/m/Y h:i A') . ')';
        $order->admin_notes = trim(trim((string) $order->admin_notes) . "\n" . $note);
        $order->save();

        Log::info('Customer reported payment', ['order' => $order->order_number, 'method' => $data['method'], 'trx' => $trx]);
    }

    /** The buyer may report a payment until an admin has recorded any money on the order. */
    public static function canReportPayment(Order $order): bool
    {
        return ! in_array($order->status, ['cancelled', 'returned', 'delivered'], true)
            && in_array(OrderPayment::state($order), ['due', 'verify'], true);
    }

    /** @return array{0: Order, 1: array} the order whose number and phone both match the request */
    private function verifiedOrder(Request $request): array
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:40'],
            'phone'        => ['required', 'string', 'max:25'],
        ], [
            'order_number.required' => 'অর্ডার নম্বর দিন।',
            'phone.required'        => 'মোবাইল নম্বর দিন।',
        ]);

        $phone = self::normalizePhone($data['phone']);
        $number = strtoupper(ltrim(trim(self::digits($data['order_number'])), '#'));

        $order = Order::where('order_number', $number)->first();

        // same answer for "no such order" and "wrong phone": nobody can probe which order numbers exist
        if (!$order || self::normalizePhone((string) $order->customer_phone) !== $phone) {
            throw ValidationException::withMessages(['order_number' => 'এই অর্ডার নম্বর ও মোবাইল নম্বরের মিল পাওয়া যায়নি। এসএমএসে পাওয়া নম্বরটি আবার দেখুন।']);
        }

        // number and phone both match: this browser may now also pay the order or call it off
        $request->session()->put('placed_orders', array_slice(array_unique([...(array) $request->session()->get('placed_orders', []), $order->id]), -20));

        return [$order, ['order_number' => $number, 'phone' => $data['phone']]];
    }

    private function page(Request $request, Order $order, array $query, array $extra = [])
    {
        $user = $request->user();
        $needsVerification = $user && $user->isCustomer() && (!$user->isPhoneVerified() || !$user->isEmailVerified());

        return view('frontend.pages.track-order', [
            'order' => $order,
            'query' => $query,
            'needsVerification' => $needsVerification,
            'canReport' => self::canReportPayment($order),
            'wallets' => self::ways(),
            'lines' => \App\Support\OrderLines::of([$order])[$order->id] ?? [],
        ] + $extra);
    }

    /** Where money can be sent by hand: the wallets, and the bank account when there is one. */
    private static function ways(): array
    {
        $ways = CartPricing::wallets();
        if ($bank = CartPricing::bankAccount()) {
            $ways['bank'] = ['label' => 'ব্যাংক', 'color' => '#475569', 'number' => $bank['হিসাব নম্বর'], 'note' => $bank['ব্যাংক'] ?? 'ব্যাংক', 'how' => 'জমা'];
        }

        return $ways;
    }

    private static function digits(string $v): string
    {
        return strtr($v, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    public static function normalizePhone(string $value): string
    {
        $v = preg_replace('/[\s\-().]+/', '', self::digits($value));

        return preg_replace('/^(\+?88)(?=01)/', '', $v);
    }
}
