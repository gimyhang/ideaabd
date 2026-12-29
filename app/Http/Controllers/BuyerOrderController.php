<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderAlertService;
use App\Support\OrderLines;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What a buyer does with their own order: see it right after placing it, call it off, ask to return it. */
class BuyerOrderController extends Controller
{
    public function placed(Request $request, string $number): View|RedirectResponse
    {
        $order = $this->mine($request, $number);
        if (! $order) {
            return redirect()->route('order.track', ['order_number' => $number]);
        }

        return view('frontend.pages.order-placed', ['order' => $order, 'lines' => OrderLines::of([$order])[$order->id]]);
    }

    public function cancel(Request $request, string $number): RedirectResponse
    {
        $data = $request->validate(['reason' => 'nullable|string|max:300', 'phone' => 'nullable|string|max:25']);
        $found = $this->mine($request, $number) ?? abort(404);

        $done = DB::transaction(function () use ($found, $data) {
            $order = Order::lockForUpdate()->findOrFail($found->id);
            if (! $order->canBeCancelledByBuyer()) {
                return false;
            }
            $order->update([
                'status' => 'cancelled', 'cancel_reason' => 'গ্রাহক: ' . (trim((string) ($data['reason'] ?? '')) ?: 'আর দরকার নেই'),
            ]);

            return true;
        });

        return back()->with($done ? 'success' : 'error', $done
            ? "অর্ডার #{$found->order_number} বাতিল হয়েছে।"
            : 'এই অর্ডারের কাজ শুরু হয়ে গেছে বা টাকা জমা পড়েছে, তাই এখান থেকে বাতিল হবে না। আমাদের ফোন করুন।');
    }

    public function askReturn(Request $request, string $number): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:500', 'phone' => 'nullable|string|max:25'], [
            'reason.required' => 'কেন ফেরত দিতে চান লিখুন।', 'reason.min' => 'কেন ফেরত দিতে চান একটু বিস্তারিত লিখুন।',
        ]);
        $order = $this->mine($request, $number) ?? abort(404);
        if (! $order->canAskForReturn()) {
            return back()->with('error', 'পণ্য পাওয়ার ৭ দিনের মধ্যে একবার ফেরতের আবেদন করা যায়।');
        }
        $order->update(['return_reason' => $data['reason'], 'return_requested_at' => now(), 'return_status' => 'asked']);
        OrderAlertService::returnAsked($order);

        return back()->with('success', 'ফেরতের আবেদন পেয়েছি। আমরা ফোনে জানাব।');
    }

    /** The order, only for the person who placed it: signed in, from the same browser, or with its phone number. */
    private function mine(Request $request, string $number): ?Order
    {
        $order = Order::where('order_number', $number)->first();
        if (! $order) {
            return null;
        }
        $user = $request->user();
        $ok = in_array($order->id, (array) $request->session()->get('placed_orders', []), true)
            || ($user && Order::ownedBy($user)->whereKey($order->id)->exists())
            || ($request->isMethod('post') && $request->filled('phone')
                && OrderTrackingController::normalizePhone((string) $request->input('phone')) === OrderTrackingController::normalizePhone((string) $order->customer_phone));

        return $ok ? $order : null;
    }
}
