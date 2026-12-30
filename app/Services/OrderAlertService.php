<?php

namespace App\Services;

use App\Models\Order;
use App\Support\SiteSetting;
use Illuminate\Support\Facades\Log;

/**
 * Everything that tells someone about a web order:
 *  - admins, when a new order comes in (email; optional SMS to a shop phone)
 *  - the admin panel's live alert (pulse(): newest order + pending count)
 *  - the customer, when the order moves to the next step (SMS)
 */
class OrderAlertService
{
    /** Customer-facing wording per status. Statuses not listed send nothing. */
    public const CUSTOMER_STATUS_TEXT = [
        'confirmed'  => 'নিশ্চিত করা হয়েছে',
        'processing' => 'প্যাকিং চলছে',
        'shipped'    => 'কুরিয়ারে পাঠানো হয়েছে',
        'delivered'  => 'ডেলিভারি সম্পন্ন হয়েছে',
        'cancelled'  => 'বাতিল করা হয়েছে',
        'returned'   => 'ফেরত এসেছে',
    ];

    /** The order's items as one short line: "বই A ×2, বই B (হার্ডকভার) ×1". */
    public static function itemsLine(Order $order, int $max = 4): string
    {
        $items = $order->lineItems();
        $parts = array_map(fn ($i) => $i['title'] . ($i['format'] === 'hardcover' && !str_contains($i['title'], 'হার্ডকভার') ? ' (হার্ডকভার)' : '') . ' ×' . $i['qty'], array_slice($items, 0, $max));
        if (count($items) > $max) {
            $parts[] = '+' . (count($items) - $max) . ' আরও';
        }

        return implode(', ', $parts);
    }

    /** Who gets the shop's own news: the helpline email plus `order_alert_emails` (Ecommerce settings). */
    public static function adminEmails(): array
    {
        return array_values(array_filter(array_unique(array_map('trim', array_merge(
            [SiteSetting::helplineEmail()],
            preg_split('/[\s,;]+/', (string) (SiteSetting::ecommerce()['order_alert_emails'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []
        ))), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
    }

    /** A short note to the shop's own e-mail addresses, after the visitor has got the page. */
    public static function tellShop(string $subject, string $body, string $url): void
    {
        dispatch(function () use ($subject, $body, $url) {
            foreach (self::adminEmails() as $email) {
                rescue(fn () => EmailService::sendSingle($email, $subject, $body, 'খুলে দেখুন', $url));
            }
        })->afterResponse();
    }

    /**
     * Tell the shop about a new order. Runs after the customer's response has been sent.
     * Email goes to the helpline email (Ecommerce settings) plus `order_alert_emails`;
     * an SMS is sent only when `order_alert_phone` is set, because SMS costs money.
     */
    public static function notifyAdmins(int $orderId): void
    {
        $order = Order::with('book')->find($orderId);
        if (!$order) {
            return;
        }

        $ecom = SiteSetting::ecommerce();
        $url = route('admin.ecommerce-orders', ['search' => $order->order_number]);
        $total = number_format((float) $order->total_amount, 2);
        $items = self::itemsLine($order);

        $subject = "নতুন অর্ডার #{$order->order_number} — ৳{$total}";
        $body = "নতুন একটি অর্ডার এসেছে।\n\n"
            . "অর্ডার: #{$order->order_number}\n"
            . "গ্রাহক: {$order->customer_name} ({$order->customer_phone})\n"
            . "ঠিকানা: {$order->full_address}\n"
            . "পণ্য: {$items}\n"
            . "মোট: ৳{$total} · পেমেন্ট: {$order->payment_method_label}"
            . ($order->transaction_id ? " · TrxID: {$order->transaction_id}" : '')
            . "\n\nঅর্ডারটি নিশ্চিত করতে নিচের বাটনে ক্লিক করুন।";

        $no = null;
        $emails = self::adminEmails();
        foreach ($emails as $email) {
            try {
                $sent = EmailService::sendSingle($email, $subject, $body, 'অর্ডার দেখুন', $url, 'Admin');
                $no ??= $sent['success'] ? null : $email . ': ' . $sent['message'];
            } catch (\Throwable $e) {
                $no ??= $email . ': ' . $e->getMessage();
                Log::warning('New-order admin email failed: ' . $e->getMessage(), ['order' => $order->id, 'to' => $email]);
            }
        }
        self::note('email', $emails ? $no : 'কোনো ই-মেইল ঠিকানা দেওয়া নেই', $order);

        $phone = trim((string) ($ecom['order_alert_phone'] ?? ''));
        if ($phone !== '') {
            try {
                $sent = SmsService::send($phone, "New order #{$order->order_number} Tk{$total} - {$order->customer_name} {$order->customer_phone}", [
                    'purpose' => 'order', 'once_key' => 'admin-new-order:' . $order->order_number,
                ]);
                self::note('sms', empty($sent['success']) ? (string) ($sent['message'] ?? 'গেটওয়ে নেয়নি') : null, $order);
            } catch (\Throwable $e) {
                self::note('sms', $e->getMessage(), $order);
                Log::warning('New-order admin SMS failed: ' . $e->getMessage(), ['order' => $order->id]);
            }
        }
    }

    /** Remembers that the last order's news did not arrive, until one does. $why null: it arrived. */
    private static function note(string $way, ?string $why, Order $order): void
    {
        rescue(fn () => $why === null ? \Illuminate\Support\Facades\Cache::forget('order-alert-failed:' . $way)
            : \Illuminate\Support\Facades\Cache::put('order-alert-failed:' . $way, ['order' => $order->order_number, 'why' => mb_substr($why, 0, 200), 'at' => now()->toDateTimeString()], now()->addDays(14)), null, false);
    }

    /**
     * What keeps orders, or the news of them, from the shop today. For the top of the admin's order page.
     *
     * @return array<int, array{text: string, url: ?string, go: ?string, bad: bool}>
     */
    public static function warnings(): array
    {
        $out = [];
        $pay = route('admin.system-settings') . '#tab-payment';
        $methods = \App\Support\CartPricing::payMethods();
        if (! $methods) {
            $out[] = ['text' => 'কোনো পেমেন্ট পদ্ধতি চালু নেই, তাই কেউ অর্ডার করতে পারছেন না।', 'url' => $pay, 'go' => 'পেমেন্ট চালু করুন', 'bad' => true];
        } elseif (! isset($methods['cod'])) {
            $out[] = ['text' => 'ক্যাশ অন ডেলিভারি বন্ধ। অর্ডার করতে ক্রেতাকে আগেই টাকা পাঠাতে হচ্ছে (' . \App\Support\CartPricing::payLine() . ')।', 'url' => $pay, 'go' => 'পেমেন্ট সেটিংস', 'bad' => false];
        }
        foreach (['email' => 'ই-মেইল', 'sms' => 'এসএমএস'] as $way => $word) {
            if ($f = \Illuminate\Support\Facades\Cache::get('order-alert-failed:' . $way)) {
                $out[] = ['text' => "অর্ডার #{$f['order']}-এর খবর {$word}-এ পৌঁছায়নি: {$f['why']}", 'url' => null, 'go' => null, 'bad' => true];
            }
        }
        if (trim((string) (SiteSetting::ecommerce()['order_alert_phone'] ?? '')) === '') {
            $out[] = ['text' => 'নতুন অর্ডারের এসএমএস কোন নম্বরে যাবে দেওয়া নেই। এখন শুধু ই-মেইল যায়।', 'url' => route('admin.system-settings') . '#f_order_alert_phone', 'go' => 'নম্বর দিন', 'bad' => false];
        }

        return $out;
    }

    /**
     * Live state for the admin panel: pending count and orders newer than $sinceId.
     * $sinceId null = this browser has not seen any order yet (first visit): nothing is announced.
     * 0 is a real value (the shop had no orders), so the very first order is still announced.
     */
    public static function pulse(?int $sinceId = null): array
    {
        $pending = Order::where('status', 'pending')->count();
        $latestId = (int) Order::max('id');
        $new = $sinceId !== null
            ? Order::with('book')->where('id', '>', $sinceId)->orderByDesc('id')->limit(5)->get()
            : collect();

        return [
            'pending'   => $pending,
            'latest_id' => $latestId,
            'more'      => $new->count() < 5 ? 0 : Order::where('id', '>', $sinceId)->count() - 5,
            'all'       => route('admin.ecommerce-orders', ['status' => 'pending']),
            'new'       => $new->map(fn (Order $o) => [
                'id'     => $o->id,
                'number' => $o->order_number,
                'name'   => $o->customer_name,
                'phone'  => $o->customer_phone,
                'total'  => (float) $o->total_amount,
                'items'  => self::itemsLine($o, 2),
                'when'   => $o->created_at?->diffForHumans(),
                'url'    => route('admin.ecommerce-orders', ['search' => $o->order_number]),
            ])->values()->all(),
        ];
    }

    public static function returnAnswered(Order $order): void
    {
        $text = $order->return_status === 'approved' ? 'ফেরতের আবেদন মেনে নিয়েছি। পণ্য কীভাবে ফেরত দেবেন ফোনে জানাব।' : 'ফেরতের আবেদন মানা যায়নি। জানতে ' . SiteSetting::helplinePhone() . ' নম্বরে ফোন করুন।';
        rescue(fn () => SmsService::send($order->customer_phone, "আইডিয়া প্রকাশন: অর্ডার #{$order->order_number}: {$text}", [
            'purpose' => 'order', 'once_key' => 'order-return:' . $order->order_number . ':' . $order->return_status,
        ]));
    }

    public static function returnAsked(Order $order): void
    {
        foreach (self::adminEmails() as $email) {
            dispatch(fn () => rescue(fn () => EmailService::sendSingle($email, "ফেরতের আবেদন: #{$order->order_number}",
                "গ্রাহক: {$order->customer_name} ({$order->customer_phone})\nকারণ: {$order->return_reason}", 'অর্ডার দেখুন',
                route('admin.ecommerce-orders', ['search' => $order->order_number]), 'Admin')))->afterResponse();
        }
    }

    /** The buyer's own copy of a new order: SMS now, e-mail (when an address is known) after the page has been sent. */
    public static function orderPlaced(Order $order): void
    {
        if ($order->customer_phone) {
            rescue(fn () => SmsService::sendOrderPlacementSms($order->customer_phone, (string) $order->order_number, $order->customer_name, (float) $order->total_amount));
        }
        if (filter_var($order->customer_email, FILTER_VALIDATE_EMAIL) && ! preg_match('/@(buyer|customer)\.ideaabd\.com$/i', $order->customer_email)) {
            $id = $order->id;
            dispatch(fn () => self::emailBuyer($id))->afterResponse();
        }
    }

    public static function emailBuyer(int $orderId): void
    {
        if (! ($order = Order::find($orderId))) {
            return;
        }
        $tk = fn ($n) => '৳' . \App\Support\Bn::num(number_format((float) $n));
        $lines = array_map(fn ($l) => '• ' . $l['title'] . ' × ' . \App\Support\Bn::num($l['qty']) . ($l['price'] !== null ? ' = ' . $tk($l['price'] * $l['qty']) : '') . (empty($l['arrives']) ? '' : ' (আসবে ' . $l['arrives'] . ')'), $order->lineItems());
        $body = "আপনার অর্ডার পেয়েছি। ধন্যবাদ!\n\nঅর্ডার নম্বর: #{$order->order_number}\n" . implode("\n", $lines) . "\n\n"
            . ($order->discount_amount > 0 ? 'ছাড়: ' . $tk($order->discount_amount) . "\n" : '')
            . ($order->shipping_cost > 0 ? 'ডেলিভারি: ' . $tk($order->shipping_cost) . "\n" : '')
            . 'মোট: ' . $tk($order->total_amount) . "\nঠিকানা: {$order->full_address}\n\nঅর্ডার কোথায় আছে তা নিচের বাটনে চাপলে দেখতে পাবেন।";
        rescue(fn () => EmailService::sendSingle($order->customer_email, "অর্ডার #{$order->order_number} পেয়েছি", $body, 'অর্ডার দেখুন', route('order.track', ['order_number' => $order->order_number]), $order->customer_name));
    }

    /**
     * SMS the customer that their order moved on. Each status is sent at most once per order (once_key).
     * Returns true when an SMS was attempted.
     */
    public static function notifyCustomer(Order $order): bool
    {
        $text = self::CUSTOMER_STATUS_TEXT[$order->status] ?? null;
        if (!$text || empty($order->customer_phone)) {
            return false;
        }

        $site = 'আইডিয়া প্রকাশন';
        $msg = "{$site}: আপনার অর্ডার #{$order->order_number} {$text}।";
        if ($order->status === 'shipped' && ($order->courier_name || $order->tracking_code)) {
            $msg .= ' কুরিয়ার: ' . trim($order->courier_name . ' ' . ($order->tracking_code ? "ট্র্যাকিং {$order->tracking_code}" : ''));
        }
        if ($order->status === 'cancelled' && $order->cancel_reason) {
            $msg .= ' কারণ: ' . mb_substr($order->cancel_reason, 0, 80) . '।';
        }
        if ($order->status === 'confirmed') {
            $msg .= ' মোট ৳' . number_format((float) $order->total_amount) . '।';
        }
        $msg .= ' ' . url('/track-order?order_no=' . urlencode((string) $order->order_number));

        try {
            SmsService::send($order->customer_phone, $msg, [
                'purpose' => 'order', 'once_key' => 'order-status:' . $order->order_number . ':' . $order->status,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Order status SMS failed: ' . $e->getMessage(), ['order' => $order->id]);

            return false;
        }
    }
}
