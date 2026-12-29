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

    public const STATES = [
        'paid'    => 'পরিশোধিত',
        'partial' => 'আংশিক',
        'due'     => 'বাকি',
        'verify'  => 'যাচাই বাকি',
    ];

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
        if ($order->payment_status === 'paid' || ($order->total_amount > 0 && $order->amountDue() <= 0)) {
            return 'paid';
        }
        if ($order->amountPaid() > 0) {
            return 'partial';
        }

        return filled($order->transaction_id) && self::isMobileBanking($order->payment_method) ? 'verify' : 'due';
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

    /**
     * A delivered cash-on-delivery parcel means the cash was collected, unless the admin says it was not ($received
     * false). Money promised any other way is never assumed: it counts when it is recorded, or when $received is true.
     *
     * @return array{payment_status?: string} what to save along with the new status
     */
    public static function paidOnDelivery(Order $order, string $to, ?bool $received): array
    {
        if ($to !== 'delivered' || $order->payment_status === 'paid') {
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
