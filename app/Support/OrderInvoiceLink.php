<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\IdeaAccountingEntry;
use App\Models\IdeaInvoice;
use App\Models\IdeaInvoicePayment;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Book;

/**
 * An online order and the bill made from it hold the same money. A payment written on one is written on the other,
 * a changed total follows, and the bill goes to the bin when the order is cancelled, returned, refunded or deleted.
 */
final class OrderInvoiceLink
{
    private static bool $busy = false;

    public static function quietly(callable $do): mixed
    {
        $was = self::$busy;
        self::$busy = true;
        try {
            return $do();
        } finally {
            self::$busy = $was;
        }
    }

    public static function invoiceOf(Order $order): ?IdeaInvoice
    {
        return $order->order_number && SchemaCache::has('idea_invoices')
            ? IdeaInvoice::whereIn('type', ['invoice', 'challan'])->where('reference_no', $order->order_number)->oldest('id')->first() : null;
    }

    /** Money was added to (or taken off) the bill. */
    public static function invoicePaid(IdeaInvoice $invoice, float $change): void
    {
        if (self::$busy || abs($change) < 0.005 || ! $invoice->reference_no || ! SchemaCache::has('orders')) {
            return;
        }
        $order = Order::where('order_number', $invoice->reference_no)->first();
        if (! $order || ! OrderEffects::isLive($order)) {
            return;
        }
        self::quietly(function () use ($order, $change, $invoice) {
            $order->paymentLine = ['note' => 'বিল ' . $invoice->invoice_no . ' থেকে'];
            OrderPayment::setPaid($order, $order->amountPaid() + $change)->save();
        });
    }

    /** The order was saved, deleted or brought back. */
    public static function orderChanged(Order $order): void
    {
        if (self::$busy || ! ($invoice = self::invoiceOf($order))) {
            return;
        }
        self::quietly(fn () => DB::transaction(function () use ($order, $invoice) {
            if (! OrderEffects::isLive($order)) {
                $invoice->deleteWithLedger();

                return;
            }
            if ($order->wasChanged(['total_amount', 'items', 'quantity', 'shipping_cost', 'discount_amount'])) {
                $invoice->update(self::figures($order));
            }
            self::matchPaid($invoice, $order);
            $invoice->recalculatePayments();
        }));
    }

    /**
     * The money received on an order, as payments for its bill: each on its own day, with what was given back taken off.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function received(Order $order): array
    {
        $paid = round($order->amountPaid(), 2);
        $first = ($order->created_at ?? now())->toDateString();
        $parts = [];
        $cut = function (float $less) use (&$parts): void {
            for ($i = count($parts) - 1; $i >= 0 && $less > 0.004; $i--) {
                $use = min($less, $parts[$i]['amount']);
                $parts[$i]['amount'] = round($parts[$i]['amount'] - $use, 2);
                $less -= $use;
            }
        };
        foreach ($order->paymentLines() as $line) {
            if ((float) $line->amount < 0) {
                $cut(-(float) $line->amount);
                continue;
            }
            $parts[] = [
                'payment_date'    => $line->paid_on ? substr((string) $line->paid_on, 0, 10) : $first,
                'amount'          => round((float) $line->amount, 2),
                'payment_method'  => $line->method ?: ($order->payment_method ?: 'cash'),
                'transaction_ref' => $line->transaction_id,
                'note'            => 'অনলাইন অর্ডার থেকে পাওয়া টাকা',
            ];
        }
        $gap = round($paid - array_sum(array_column($parts, 'amount')), 2);
        if ($gap > 0.004) {
            // received before payments were written line by line
            array_unshift($parts, ['payment_date' => $first, 'amount' => $gap, 'payment_method' => $order->payment_method ?: 'cash',
                'transaction_ref' => $order->transaction_id, 'note' => 'অনলাইন অর্ডার থেকে পাওয়া টাকা']);
        } elseif ($gap < -0.004) {
            $cut(-$gap);
        }

        return array_values(array_filter($parts, fn ($p) => $p['amount'] > 0.004));
    }

    /** Brings the money on the bill to what the order holds. */
    public static function matchPaid(IdeaInvoice $invoice, Order $order): void
    {
        $diff = round($order->amountPaid() - (float) $invoice->payments()->sum('amount'), 2);
        if ($diff > 0.004) {
            IdeaInvoicePayment::record($invoice, [
                'payment_date'    => $order->paymentLine['paid_on'] ?? now()->toDateString(),
                'amount'          => $diff,
                'payment_method'  => $order->payment_method ?: 'cash',
                'transaction_ref' => $order->transaction_id,
                'note'            => 'অনলাইন অর্ডার থেকে পাওয়া টাকা',
            ], IdeaInvoicePayment::actorId());

            return;
        }
        foreach ($diff < -0.004 ? $invoice->payments()->reorder()->latest('id')->get() : [] as $payment) {
            $cut = min(-$diff, (float) $payment->amount);
            if ($cut >= (float) $payment->amount - 0.004) {
                $payment->deleteWithLedger();
            } else {
                $left = round((float) $payment->amount - $cut, 2);
                $net = max(0.0, round($left - $payment->total_deductions, 2));
                $payment->update(['amount' => $left, 'net_amount' => $net]);
                IdeaAccountingEntry::where('voucher_no', $payment->payment_no)->update(['amount' => $net]);
            }
            $diff = round($diff + $cut, 2);
            if ($diff > -0.005) {
                break;
            }
        }
    }

    /** Lines and totals of the order as a bill keeps them. The stock left when the order was placed, so the bill moves none. */
    public static function figures(Order $order): array
    {
        $items = [];
        foreach ($order->lineItems() as $line) {
            $price = (float) ($line['price'] ?? $order->unit_price);
            $isBook = ($line['type'] ?? 'book') === 'book';
            $items[] = [
                'title'            => $line['title'] . ($line['format'] === 'hardcover' ? ' (হার্ডকভার)' : ''),
                'author_name'      => $isBook && $line['id'] ? (string) Book::withTrashed()->whereKey($line['id'])->value('author_name') : '',
                'item_type'        => $isBook ? 'Book' : ($line['type'] === 'ebook' ? 'E-Book' : 'Product'),
                'unit'             => $isBook ? 'Copy' : 'Pcs',
                'book_id'          => $isBook ? $line['id'] : null,
                'quantity'         => (float) $line['qty'],
                'regular_price'    => $price,
                'discount_percent' => 0,
                'price'            => $price,
                'subtotal'         => round($price * $line['qty'], 2),
            ];
        }
        foreach (['উপহার র‍্যাপিং' => ['Pcs', (float) $order->gift_wrap_fee], 'Shipping Cost' => ['Trip', (float) $order->shipping_cost]] as $title => [$unit, $fee]) {
            if ($fee > 0) {
                $items[] = ['title' => $title, 'author_name' => '', 'item_type' => 'Service', 'unit' => $unit, 'book_id' => null, 'quantity' => 1,
                    'regular_price' => $fee, 'discount_percent' => 0, 'price' => $fee, 'subtotal' => $fee];
            }
        }

        return [
            'items'       => $items,
            'subtotal'    => round(array_sum(array_column($items, 'subtotal')), 2),
            'discount'    => (float) $order->discount_amount,
            'grand_total' => (float) $order->total_amount,
        ];
    }
}
