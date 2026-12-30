<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;

/**
 * Payment of an online order: which methods the shop takes (from Admin → Gateways), recording money
 * received (full or part) and the words the order list shows.
 */
class OrderPayment
{
    public const STATUS_WORDS = [
        'pending'    => 'নতুন',
        'confirmed'  => 'নিশ্চিত',
        'processing' => 'প্যাকিং',
        'shipped'    => 'পাঠানো',
        'delivered'  => 'ডেলিভারড',
        'cancelled'  => 'বাতিল',
        'returned'   => 'ফেরত',
    ];

    /** The usual next step from each status: [status, button word]. */
    public const NEXT = [
        'pending'    => ['confirmed', 'নিশ্চিত করুন'],
        'confirmed'  => ['shipped', 'কুরিয়ারে দিন'],
        'processing' => ['shipped', 'কুরিয়ারে দিন'],
        'shipped'    => ['delivered', 'ডেলিভারড'],
    ];

    private const RANK = ['pending' => 0, 'confirmed' => 1, 'processing' => 2, 'shipped' => 3, 'delivered' => 4];

    /**
     * Why this order cannot go to that status, or null. A parcel that was sent or handed over does not become a new
     * order again, and a cancelled one only comes back while its goods are still there. $many: several at once, forward only.
     */
    public static function moveRefusal(Order $order, string $to, bool $many = false): ?string
    {
        $from = (string) ($order->status ?: 'pending');
        if ($from === $to) {
            return null;
        }
        $no = "অর্ডার #{$order->order_number}";
        $word = self::STATUS_WORDS[$from] ?? $from;
        if (in_array($from, OrderEffects::DEAD, true)) {
            if (! in_array($to, ['pending', 'confirmed'], true)) {
                return "{$no} “{$word}” হয়ে আছে। আগে “নিশ্চিত” করুন, তারপর পরের ধাপে নিন।";
            }

            return self::stockRefusal($order);
        }
        if ($from === 'delivered' && ! in_array($to, ['returned', 'shipped'], true)) {
            return "{$no} ডেলিভারি হয়ে গেছে। পণ্য ফেরত এলে “ফেরত” বাছুন; ভুলে ডেলিভারড করে থাকলে “পাঠানো” বাছুন।";
        }
        if ($from === 'shipped' && $to === 'pending') {
            return "{$no} পাঠানো হয়ে গেছে, “নতুন” করা যাবে না।";
        }
        if ($many && (self::RANK[$to] ?? 9) < (self::RANK[$from] ?? 0)) {
            return "{$no} এর চেয়ে এগিয়ে আছে (“{$word}”)।";
        }

        return null;
    }

    /** Are the goods of an order that gave its stock back still there? */
    public static function stockRefusal(Order $order): ?string
    {
        $need = [];
        foreach ($order->lineItems() as $l) {
            if ($l['id'] && in_array($l['type'], ['book', 'product'], true)) {
                $need[$l['type']][$l['id']] = ($need[$l['type']][$l['id']] ?? 0) + max(1, $l['qty']);
            }
        }
        foreach ($need as $type => $rows) {
            $model = $type === 'book' ? \Modules\Book\Models\Book::class : \App\Models\Product::class;
            foreach ($model::whereIn('id', array_keys($rows))->orderBy('id')->lockForUpdate()->get() as $item) {
                $left = CartQuote::left($item);
                if ($left !== null && $left < $rows[$item->id]) {
                    return "“{$item->title}” এখন " . ($left ? 'মাত্র ' . Bn::num($left) . 'টি আছে' : 'স্টকে নেই') . ", তাই অর্ডার #{$order->order_number} আবার চালু করা যাচ্ছে না।";
                }
            }
        }

        return null;
    }

    /** What to say when this TrxID already pays another order, or null. */
    public static function trxRefusal(?string $trx, ?int $exceptId = null): ?string
    {
        $owner = self::trxOwner($trx, $exceptId);

        return $owner ? 'এই TrxID আগে থেকেই অর্ডার #' . $owner->order_number . '-এ আছে। এক TrxID দুই অর্ডারে বসানো যায় না।' : null;
    }

    public const STATES = [
        'paid'    => 'পরিশোধিত',
        'partial' => 'আংশিক',
        'due'     => 'বাকি',
        'refunded' => 'ফেরত দেওয়া',
        'verify'  => 'যাচাই বাকি',
    ];

    /** Every method an order can carry, on or off. */
    public const ALL_METHODS = ['cod' => 'ক্যাশ অন ডেলিভারি', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট', 'cellfin' => 'সেলফিন', 'upay' => 'উপায়', 'bank' => 'ব্যাংক', 'card' => 'কার্ড / অনলাইন'];

    public static function word(?string $method): string
    {
        return self::ALL_METHODS[$method === 'sslcommerz' ? 'card' : ($method ?: 'cod')] ?? strtoupper((string) $method);
    }

    private const MFS = ['bkash', 'nagad', 'rocket', 'cellfin', 'upay'];

    /**
     * Payment methods an admin can record: the ones switched on in Admin → Gateways, plus whatever
     * method an existing order already carries. key => label.
     */
    public static function methods(?string $keep = null): array
    {
        $gw = CartPricing::gateways() ?? [];
        $all = [
            'cod'     => ['ক্যাশ অন ডেলিভারি', true],
            'bkash'   => ['বিকাশ', true],
            'nagad'   => ['নগদ', true],
            'rocket'  => ['রকেট', false],
            'cellfin' => ['সেলফিন', false],
            'upay'    => ['উপায়', false],
            'bank'    => ['ব্যাংক', false],
            'card'    => ['কার্ড / অনলাইন', false],
        ];
        $out = [];
        foreach ($all as $key => [$label, $default]) {
            $on = (bool) ($gw[$key]['enabled'] ?? ($key === 'card' ? ($gw['sslcommerz']['enabled'] ?? false) : $default));
            if ($on || $key === $keep) {
                $out[$key] = $label;
            }
        }

        return $out;
    }

    public static function isMobileBanking(?string $method): bool
    {
        return in_array($method, self::MFS, true);
    }

    /**
     * One word for the order's payment: paid, partial, due, or "verify" (the buyer sent a TrxID that
     * nobody has checked yet).
     */
    public static function state(Order $order): string
    {
        if ($order->payment_status === 'refunded') {
            return 'refunded';
        }
        if ($order->payment_status === 'paid' || ($order->total_amount > 0 && $order->amountPaid() >= (float) $order->total_amount)) {
            return 'paid';
        }
        if ($order->amountPaid() > 0) {
            return 'partial';
        }

        return filled($order->transaction_id) && ($order->payment_method === 'bank' || self::isMobileBanking($order->payment_method)) ? 'verify' : 'due';
    }

    /**
     * Records what was received. The payment status follows from the amount:
     * nothing → pending, less than the bill → partial, the whole bill → paid.
     */
    public static function record(Order $order, array $data): Order
    {
        $total = (float) $order->total_amount;
        $amount = round(max(0.0, min((float) ($data['amount'] ?? 0), $total > 0 ? $total : PHP_FLOAT_MAX)), 2);

        $order->payment_method = $data['method'] ?? $order->payment_method;
        $order->transaction_id = self::clean($data['transaction_id'] ?? $order->transaction_id, true);
        $order->payment_phone = self::clean($data['payment_phone'] ?? $order->payment_phone);
        $order->paid_amount = $amount;
        $order->payment_status = match (true) {
            $total > 0 && $amount >= $total => 'paid',
            $amount > 0                     => 'partial',
            default                         => 'pending',
        };
        $order->save();

        return $order;
    }

    /** Sets the money received so far; the payment word follows from it. Does not save. */
    public static function setPaid(Order $order, float $amount): Order
    {
        $total = (float) $order->total_amount;
        $amount = round(max(0.0, min($amount, $total)), 2);
        $order->paid_amount = $amount;
        $order->payment_status = $total > 0 && $amount >= $total - 0.004 ? 'paid' : ($amount > 0 ? 'partial' : 'pending');

        return $order;
    }

    /**
     * Money a payment gateway has confirmed. The gateway may tell us twice (the buyer's browser and its own message), so
     * a transaction already written down is not added again. Whatever was paid before stays: this comes on top of it.
     */
    public static function received(int $orderId, float $amount, string $method, string $trx, ?string $note = null): Order
    {
        $new = false;
        $order = \Illuminate\Support\Facades\DB::transaction(function () use ($orderId, $amount, $method, $trx, $note, &$new) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            $known = $order->transaction_id === $trx && $order->amountPaid() > 0
                || (SchemaCache::has('order_payments') && \Illuminate\Support\Facades\DB::table('order_payments')->where('order_id', $order->id)->where('transaction_id', $trx)->exists());
            if ($known) {
                return $order;
            }
            $new = true;
            $dead = in_array($order->status, OrderEffects::DEAD, true);
            self::setPaid($order, $order->amountPaid() + $amount);
            $order->payment_method = $method;
            $order->transaction_id = $trx;
            if ($dead) {
                $note = trim($note . ' | সতর্কতা: বাতিল/ফেরত অর্ডারে অনলাইন পেমেন্ট এসেছে — পাঠাবেন না টাকা ফেরত দেবেন, ঠিক করুন।', ' |');
            } elseif (in_array($order->status, ['pending', null, ''], true)) {
                $order->status = 'processing';
            }
            if ($note) {
                $order->admin_notes = trim(trim((string) $order->admin_notes) . ' | ' . $note, ' |');
            }
            $order->save();

            return $order;
        });
        if ($new && $order->payment_status === 'paid') {
            \App\Services\RoyaltyService::processOrderRoyalties($order);
        }

        return $order;
    }

    /** Another order that already carries this TrxID (one transaction pays one order). */
    public static function trxOwner(?string $trx, ?int $exceptId = null): ?Order
    {
        $trx = strtoupper(trim((string) $trx));

        return $trx === '' ? null : Order::whereRaw('UPPER(transaction_id) = ?', [$trx])->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereNotIn('status', OrderEffects::DEAD)->first();
    }

    /** Gives the money back: the order no longer counts as a sale and nothing is due on it. */
    public static function refund(Order $order, ?string $note = null): Order
    {
        $order->paymentLine = ['note' => 'টাকা ফেরত' . ($note ? ': ' . $note : '')];
        $order->payment_status = 'refunded';
        $order->paid_amount = 0;
        $order->save();

        return $order;
    }

    /** Called after every save: writes the difference in money received as one line. */
    public static function log(Order $order): void
    {
        if (! SchemaCache::has('order_payments')) {
            return;
        }
        $before = (new Order())->setRawAttributes($order->wasRecentlyCreated && ! $order->getRawOriginal('id') ? [] : $order->getRawOriginal());
        $had = $before->amountPaid();
        $change = round($order->amountPaid() - $had, 2);
        if (abs($change) < 0.005) {
            return;
        }
        $table = \Illuminate\Support\Facades\DB::table('order_payments');
        $row = fn (float $amount, string $day, ?string $note, array $l = []) => ['order_id' => $order->id, 'amount' => $amount,
            'method' => $l['method'] ?? $order->payment_method, 'transaction_id' => $l['transaction_id'] ?? $order->transaction_id, 'phone' => $l['phone'] ?? $order->payment_phone,
            'paid_on' => $day, 'note' => $note ? mb_substr($note, 0, 250) : null, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()];
        if ($had > 0 && ! (clone $table)->where('order_id', $order->id)->exists()) {
            $table->insert($row($had, ($order->created_at ?? now())->toDateString(), 'আগে পাওয়া'));
        }
        $table->insert($row($change, $order->paymentLine['paid_on'] ?? now()->toDateString(), $order->paymentLine['note'] ?? null, $order->paymentLine));
        $order->paymentLine = [];
    }

    /**
     * A delivered cash-on-delivery parcel means the cash was collected, unless the admin says it was not ($received
     * false). Money promised any other way is never assumed: it counts when it is recorded, or when $received is true.
     *
     * @return array{payment_status?: string} what to save along with the new status
     */
    public static function paidOnDelivery(Order $order, string $to, ?bool $received): array
    {
        if ($to !== 'delivered' || in_array($order->payment_status, ['paid', 'refunded'], true)) {
            return [];
        }

        return $received ?? (($order->payment_method ?: 'cod') === 'cod') ? ['payment_status' => 'paid'] : [];
    }

    private static function clean(?string $value, bool $upper = false): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return $upper ? strtoupper($value) : $value;
    }
}
