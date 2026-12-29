<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\CartController;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\AdminAccessService;
use App\Services\OrderAlertService;
use App\Support\Bn;
use App\Support\CartQuote;
use App\Support\OrderFilters;
use App\Support\OrderPayment;
use App\Support\PhoneNormalizer;
use App\Support\SchemaCache;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Book\Models\Book;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Online orders, beyond one at a time: many at once, a file for Excel, an order taken by phone, the bin. */
class OrderToolsController extends Controller
{
    public function __construct(private AdminAccessService $access)
    {
    }

    /** The office has called this buyer (App\Support\CheckoutLog). */
    public function attemptDone(\App\Models\OrderAttempt $attempt): RedirectResponse
    {
        $attempt->update(['handled_at' => now(), 'handled_by' => auth()->id()]);

        return back()->with('success', 'তালিকা থেকে সরানো হলো।');
    }

    /** Moves the ticked orders to one status. An order that is already closed is left as it is. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer',
            'status' => 'required|in:confirmed,processing,shipped,delivered,cancelled',
            'cancel_reason' => 'nullable|string|max:300',
        ], ['ids.required' => 'আগে অর্ডার বাছুন।']);

        $done = $skipped = 0;
        foreach (Order::whereIn('id', $data['ids'])->orderBy('id')->pluck('id') as $id) {
            $order = DB::transaction(function () use ($id, $data) {
                $o = Order::lockForUpdate()->find($id);
                if (! $o || $o->status === $data['status'] || in_array($o->status, ['delivered', 'cancelled', 'returned'], true)
                    || OrderPayment::moveRefusal($o, $data['status'], true)) {
                    return null;
                }
                $change = ['status' => $data['status']];
                if ($data['status'] === 'cancelled') {
                    $change['cancel_reason'] = $data['cancel_reason'] ?? null;
                }
                $o->update($change + OrderPayment::paidOnDelivery($o, $data['status'], null));

                return $o;
            });
            if (! $order) {
                $skipped++;
                continue;
            }
            $done++;
            if ($request->boolean('notify_customer')) {
                OrderAlertService::notifyCustomer($order);
            }
        }
        Cache::forget('admin_dash_pending_alerts');
        $word = OrderPayment::STATUS_WORDS[$data['status']];
        $this->access->log('order_status_update', "একসাথে {$done}টি অর্ডার → {$word}");

        return back()->with($done ? 'success' : 'error', Bn::num($done) . "টি অর্ডার “{$word}” হয়েছে।"
            . ($skipped ? ' ' . Bn::num($skipped) . 'টি আগেই শেষ, এগিয়ে থাকা বা একই অবস্থায় ছিল, বদলানো হয়নি।' : ''));
    }

    public function export(Request $request): StreamedResponse
    {
        $words = preg_split('/\s+/u', $request->string('search')->trim()->value(), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $query = OrderFilters::apply(Order::query()->with('book:id,title'), $request, $words)->orderByDesc('id');
        $this->access->log('order_export', 'অর্ডারের তালিকা ডাউনলোড');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['অর্ডার নম্বর', 'তারিখ', 'নাম', 'মোবাইল', 'এলাকা', 'ঠিকানা', 'পণ্য', 'সংখ্যা', 'ডেলিভারি', 'ছাড়', 'মোট', 'পাওয়া', 'বাকি', 'পদ্ধতি', 'TrxID', 'অবস্থা', 'কুরিয়ার', 'ট্র্যাকিং']);
            foreach ($query->lazy(300) as $o) {
                $lines = $o->lineItems();
                fputcsv($out, array_map([self::class, 'cell'], [
                    $o->order_number, $o->created_at?->format('Y-m-d H:i'), $o->customer_name, $o->customer_phone,
                    OrderFilters::AREAS[$o->district] ?? $o->district, $o->customer_address,
                    implode('; ', array_map(fn ($l) => $l['title'] . ' x' . $l['qty'], $lines)), array_sum(array_column($lines, 'qty')),
                    $o->shipping_cost, $o->discount_amount, $o->total_amount, $o->amountPaid(), $o->amountDue(), $o->payment_method, $o->transaction_id,
                    OrderPayment::STATUS_WORDS[$o->status] ?? $o->status, $o->courier_name, $o->tracking_code,
                ]));
            }
            fclose($out);
        }, 'orders-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A cell that starts like a formula would run in Excel; a quote in front keeps it text. */
    public static function cell(mixed $v): string
    {
        $v = (string) $v;

        return $v !== '' && str_contains("=+-@\t\r", $v[0]) && ! is_numeric($v) ? "'" . $v : $v;
    }

    /** An order taken by phone or at the desk. */
    public function create(): View
    {
        return view('admin.orders.create', ['methods' => OrderPayment::methods()]);
    }

    /** Books and products for the phone order's picker. */
    public function items(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->value();
        if (mb_strlen($q) < 2) {
            return response()->json(['items' => []]);
        }
        $like = '%' . $q . '%';
        $row = fn ($m, string $type, string $label) => [
            'id' => $m->id, 'type' => $type, 'title' => $m->title, 'label' => $label, 'left' => CartQuote::left($m),
            'price' => $m instanceof Product ? $m->final_price : (float) ($m->discount_price > 0 && $m->discount_price < $m->price ? $m->discount_price : $m->price),
        ];
        $books = Book::where(fn ($w) => $w->where('title', 'like', $like)->orWhere('title_en', 'like', $like)->orWhere('isbn', 'like', $like)->orWhere('sku', 'like', $like))
            ->orderByDesc('is_active')->limit(12)->get()->map(fn ($b) => $row($b, 'book', 'বই'));
        $products = Product::active()->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('brand', 'like', $like))
            ->limit(12)->get()->map(fn ($p) => $row($p, (string) $p->type, $p->type_label_bn));

        return response()->json(['items' => $books->concat($products)->values()]);
    }

    public function store(Request $request, CartController $cart): RedirectResponse
    {
        $request->merge(['customer_phone' => PhoneNormalizer::toLocal((string) $request->input('customer_phone'))]);
        $data = $request->validate([
            'customer_name' => 'required|string|max:255', 'customer_phone' => ['required', 'regex:/^01[3-9]\d{8}$/'],
            'customer_email' => 'nullable|email|max:255', 'customer_address' => 'required|string|max:1000',
            'district' => 'required|in:dhaka,dhaka_sub,outside', 'payment_method' => ['required', \Illuminate\Validation\Rule::in(array_keys(OrderPayment::methods()))], 'transaction_id' => 'nullable|string|max:100',
            'paid_amount' => 'nullable|numeric|min:0|max:99999999', 'coupon_code' => 'nullable|string|max:50', 'shipping_cost' => 'nullable|numeric|min:0|max:100000',
            'extra_discount' => 'nullable|numeric|min:0|max:99999999', 'items' => 'required|json', 'note' => 'nullable|string|max:500',
        ], ['customer_phone.regex' => 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন।', 'items.required' => 'অন্তত একটি পণ্য যোগ করুন।', 'payment_method.in' => 'এই পেমেন্ট পদ্ধতি চালু নেই।']);

        $made = DB::transaction(function () use ($data, $cart) {
            $items = (array) json_decode($data['items'], true);
            $cart->lockStock($items);
            if ($no = OrderPayment::trxRefusal($data['transaction_id'] ?? null)) {
                return $no;
            }
            $quote = CartQuote::make($items, ['hidden' => true, 'area' => $data['district'], 'coupon' => $data['coupon_code'] ?? null, 'phone' => $data['customer_phone']]);
            if ($stop = $quote->problem()) {
                return $stop['message'];
            }
            if (! $quote->lines) {
                return 'অন্তত একটি পণ্য যোগ করুন।';
            }
            if ($quote->coupon && ! $quote->coupon['ok']) {
                return $quote->coupon['message'];
            }
            $off = (float) ($data['extra_discount'] ?? 0);
            $room = round(max(0, $quote->subtotal - $quote->discount()), 2);
            if ($off > $room) {
                return 'বাড়তি ছাড় ৳' . number_format($off) . ' পণ্যের দামের (৳' . number_format($room) . ') চেয়ে বেশি। ঠিক করে আবার চেষ্টা করুন।';
            }
            $total = round($room - $off + (float) ($data['shipping_cost'] ?? $quote->shipping), 2);
            if ((float) ($data['paid_amount'] ?? 0) > $total + 0.004) {
                return 'পাওয়া টাকা অর্ডারের মোটের (৳' . number_format($total) . ') চেয়ে বেশি।';
            }
            $order = $cart->place($quote, $data, $data['payment_method'], strtoupper(trim((string) ($data['transaction_id'] ?? ''))) ?: null, null, false);
            $goods = $quote->subtotal;
            $order->shipping_cost = $data['shipping_cost'] ?? $order->shipping_cost;
            $order->discount_amount = $order->discount_amount + $off;
            $order->total_amount = round($goods - $order->discount_amount + $order->shipping_cost, 2);
            $order->points_earned = 0;                              // no account to give them to
            $order->status = 'confirmed';                           // the buyer has been spoken to already
            $order->admin_notes = trim($order->admin_notes . ' | ফোনে/অফিসে নেওয়া অর্ডার' . (! empty($data['note']) ? ' | ' . $data['note'] : ''));
            $order->save();
            if ((float) ($data['paid_amount'] ?? 0) > 0) {
                OrderPayment::record($order, ['amount' => $data['paid_amount'], 'method' => $data['payment_method']]);
            }

            return $order;
        });
        if (is_string($made)) {
            return back()->withInput()->with('error', $made);
        }
        $this->access->log('order_create', "অর্ডার #{$made->order_number} হাতে তৈরি করা হয়েছে");
        if ($request->boolean('notify_customer')) {
            OrderAlertService::orderPlaced($made);
        }

        return redirect()->route('admin.ecommerce-orders', ['search' => $made->order_number])->with('success', "অর্ডার #{$made->order_number} তৈরি হয়েছে।");
    }

    public function restore(int $id): RedirectResponse
    {
        $order = Order::onlyTrashed()->findOrFail($id);
        $no = DB::transaction(function () use ($order) {
            // a live order takes its copies again: only while they are there
            if (! in_array($order->status, \App\Support\OrderEffects::DEAD, true) && $order->payment_status !== 'refunded' && ($no = OrderPayment::stockRefusal($order))) {
                return $no;
            }
            $order->restore();

            return null;
        });
        if ($no) {
            return back()->with('error', $no);
        }
        $this->access->log('order_restore', "অর্ডার #{$order->order_number} ফিরিয়ে আনা হয়েছে");

        return back()->with('success', "অর্ডার #{$order->order_number} ফিরিয়ে আনা হয়েছে।");
    }

    /** Gone for good, with everything that hangs off it. Only from the bin, where its stock and money are already released. */
    public function destroyForever(int $id): RedirectResponse
    {
        $order = Order::onlyTrashed()->findOrFail($id);
        DB::transaction(function () use ($order) {
            foreach (['author_royalties', 'user_ebook_library', 'affiliate_referrals', 'courier_consignments', 'order_items', 'payments'] as $table) {
                if (SchemaCache::has($table) && Schema::hasColumn($table, 'order_id')) {
                    DB::table($table)->where('order_id', $order->id)->delete();
                }
            }
            $order->forceDelete();
        });
        $this->access->log('order_delete', "অর্ডার #{$order->order_number} স্থায়ীভাবে মুছে ফেলা হয়েছে");

        return back()->with('success', "অর্ডার #{$order->order_number} স্থায়ীভাবে মুছে গেছে।");
    }

    /** The answer to a buyer's return request. Approved: the order becomes "returned" when the goods are back. */
    public function answerReturn(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['answer' => 'required|in:approved,refused,received']);
        abort_unless(in_array($order->return_status, ['asked', 'approved'], true), 422);
        $order->update($data['answer'] === 'received'
            ? ['status' => 'returned', 'return_status' => 'approved']
            : ['return_status' => $data['answer']]);
        if ($data['answer'] === 'received') {
            OrderAlertService::notifyCustomer($order);
        } else {
            OrderAlertService::returnAnswered($order);
        }
        $this->access->log('order_return', "অর্ডার #{$order->order_number} ফেরতের আবেদন: {$data['answer']}");

        return back()->with('success', ['approved' => 'আবেদন মেনে নেওয়া হয়েছে। পণ্য হাতে এলে “ফেরত পেয়েছি” চাপুন।', 'refused' => 'আবেদন ফিরিয়ে দেওয়া হয়েছে।', 'received' => 'ফেরত হিসেবে ধরা হয়েছে; স্টক ও হিসাব ঠিক হয়ে গেছে।'][$data['answer']]);
    }
}
