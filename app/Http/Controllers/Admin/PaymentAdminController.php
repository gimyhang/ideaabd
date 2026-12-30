<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentController;
use App\Models\Order;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\OrderEffects;
use App\Support\OrderFilters;
use App\Support\OrderPayment;
use App\Support\PayGateways;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** How the shop takes money (settings) and which money has come in (list). Only for the main administrator. */
class PaymentAdminController extends Controller
{
    public function __construct(private readonly AdminAccessService $access)
    {
    }

    public function index(Request $request): View
    {
        $this->adminOnly();
        $list = $request->input('tab') === 'trx' || $request->hasAny(['search', 'method', 'payment', 'page']);
        $paid = Order::paidSql();

        $orders = null;
        if ($list) {
            $words = preg_split('/\s+/u', Bn::latin($request->string('search')->trim()->value()), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $only = new Request($request->only(['payment', 'from', 'to']));
            $orders = OrderFilters::apply(Order::query(), $only, $words)
                ->when($request->filled('method'), fn ($q) => $q->whereIn('payment_method', $request->string('method')->value() === 'card' ? ['card', 'sslcommerz'] : [$request->string('method')->value()]))
                ->latest('id')->paginate(25)->withQueryString()->appends('tab', 'trx');
        }
        $sum = Order::counted()->selectRaw("SUM({$paid}) as got, SUM(total_amount - ({$paid})) as due")->first();
        $verify = OrderFilters::apply(Order::query(), new Request(['payment' => 'verify']), [])->selectRaw('COUNT(*) as n, SUM(total_amount) as sum')->first();

        return view('admin.payments.index', [
            'list'    => $list,
            'g'       => PayGateways::forPage(),
            'orders'  => $orders,
            'stats'   => ['got' => (float) $sum->got, 'due' => max(0.0, (float) $sum->due), 'verify' => (int) $verify->n, 'verifySum' => (float) $verify->sum],
            'ready'   => ['bkash' => PaymentController::bkashReady(), 'card' => PaymentController::cardReady()],
        ]);
    }

    public function updateGateways(Request $request): RedirectResponse
    {
        $this->adminOnly();
        $request->validate(['g' => 'required|array', 'qr' => 'nullable|array', 'qr.*' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096'],
            ['qr.*.image' => 'QR কোডের ছবি দিন (JPG, PNG বা WebP)।', 'qr.*.mimes' => 'QR কোডের ছবি দিন (JPG, PNG বা WebP)।', 'qr.*.max' => 'QR কোডের ছবি ৪ মেগাবাইটের কম হতে হবে।']);
        PayGateways::save($request);
        $this->access->log('update_payment_gateways', 'পেমেন্ট গেটওয়ের সেটিংস বদলানো হয়েছে');

        return back()->with('success', 'পেমেন্ট সেটিংস সংরক্ষণ হয়েছে। কার্ট পাতায় এখন থেকেই এভাবে দেখাবে।');
    }

    /** What the administrator found when looking for the money of one order. */
    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $this->adminOnly();
        $to = $request->validate(['payment_status' => 'required|in:paid,failed,refunded'])['payment_status'];

        $no = DB::transaction(function () use ($order, $to) {
            $o = Order::lockForUpdate()->findOrFail($order->id);
            if ($to === 'refunded') {
                if ($o->amountPaid() <= 0) {
                    return 'এই অর্ডারে ফেরত দেওয়ার মতো টাকা জমা নেই।';
                }
                OrderPayment::refund($o);

                return null;
            }
            if (in_array($o->status, OrderEffects::DEAD, true)) {
                return "অর্ডার #{$o->order_number} “{$o->statusWord()}” হয়ে আছে। আগে অর্ডারটি চালু করুন।";
            }
            if ($to === 'paid') {
                if ($no = OrderPayment::trxRefusal($o->transaction_id, $o->id)) {
                    return $no;
                }
                OrderPayment::setPaid($o, (float) $o->total_amount)->save();

                return null;
            }
            if (OrderPayment::state($o) !== 'verify') {
                return 'এই অর্ডারে মেলানোর মতো TrxID নেই।';
            }
            // the TrxID goes to the notes, so that the buyer can send the right one from the tracking page
            $o->admin_notes = trim(trim((string) $o->admin_notes) . "\nTrxID {$o->transaction_id} মেলেনি (" . now()->format('d/m/Y') . ')');
            $o->transaction_id = null;
            $o->save();

            return null;
        });
        if ($no) {
            return back()->with('error', $no);
        }
        Cache::forget('admin_dash_pending_alerts');
        $word = ['paid' => 'টাকা পাওয়া গেছে', 'failed' => 'TrxID মেলেনি', 'refunded' => 'টাকা ফেরত দেওয়া হয়েছে'][$to];
        $this->access->log('update_order_payment', "অর্ডার #{$order->order_number}: {$word}");

        return back()->with('success', "অর্ডার #{$order->order_number}: {$word}।");
    }

    private function adminOnly(): void
    {
        abort_unless((bool) auth()->user()?->isAdmin(), 403, 'এই পাতা শুধু মূল অ্যাডমিনের জন্য।');
    }
}
