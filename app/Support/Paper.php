<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Bill;
use App\Models\IdeaInvoice;
use App\Models\Order;

/**
 * One sale as a sheet of paper: an online order, an office bill or a seller's bill read the same way, so that bill,
 * invoice and challan always look alike. Printing is only printing: nothing is saved and no number is used up.
 */
final class Paper
{
    /** what can be printed of a sale */
    public const DOCS = ['invoice' => 'Invoice', 'bill' => 'Bill', 'challan' => 'Delivery Challan'];

    /** the copies, in the order they come out */
    public const COPIES = ['Original', 'Duplicate', 'Triplicate'];

    public const FOR = ['invoice' => ['Customer copy', 'Office copy', 'Extra copy'], 'bill' => ['Customer copy', 'Office copy', 'Extra copy'],
        'challan' => ['Customer copy', 'Office copy', 'Delivery copy']];

    public static function of(Order|IdeaInvoice|Bill $m): array
    {
        $paper = match (true) {
            $m instanceof Order       => self::order($m),
            $m instanceof IdeaInvoice => self::invoice($m),
            default                   => self::bill($m),
        };
        $goods = array_filter($paper['lines'], fn ($l) => !$l['fee']);

        return $paper + [
            'copies'    => array_sum(array_column($goods, 'qty')),
            'discounts' => collect($paper['lines'])->contains(fn ($l) => $l['off'] > 0),
            'preorder'  => (bool) $m->getAttribute('is_preorder'),
            'expected'  => $m->getAttribute('expected_on'),
            'delivered' => $m->getAttribute('delivered_on'),
        ];
    }

    private static function line(string $title, ?string $more, float $qty, string $unit, float $rate, float $off, float $amount, bool $fee = false): array
    {
        return compact('title', 'more', 'qty', 'unit', 'rate', 'off', 'amount', 'fee');
    }

    private static function order(Order $o): array
    {
        $lines = array_map(fn ($l) => self::line($l['title'], trim(($l['format'] === 'hardcover' ? 'Hardcover' : '') . ($l['type'] === 'ebook' ? 'E-book' : '')) ?: null,
            (float) $l['qty'], in_array($l['type'], ['book', null], true) ? 'Copy' : 'Pcs', (float) ($l['price'] ?? $o->unit_price), 0.0,
            round((float) ($l['price'] ?? $o->unit_price) * $l['qty'], 2)), $o->lineItems());

        return [
            'no' => (string) ($o->order_number ?: $o->id), 'date' => $o->created_at, 'type' => 'invoice', 'reference' => $o->tracking_code, 'subject' => null,
            'to' => ['name' => $o->customer_name, 'role' => null, 'org' => null, 'phone' => $o->customer_phone, 'email' => $o->customer_email,
                'address' => implode(', ', array_filter([$o->house_road, $o->customer_address, $o->thana, $o->post_code]))],
            'lines' => $lines, 'subtotal' => round(array_sum(array_column($lines, 'amount')), 2), 'discount' => (float) $o->discount_amount, 'tax' => 0.0, 'before' => 0.0,
            'fees' => array_filter(['Delivery charge' => (float) $o->shipping_cost, 'Gift wrapping' => (float) $o->gift_wrap_fee]),
            'total' => (float) $o->total_amount, 'paid' => $o->amountPaid(), 'due' => $o->amountDue(), 'live' => OrderEffects::isLive($o),
            'payments' => $o->paymentLines()->map(fn ($p) => ['date' => $p->paid_on, 'method' => $p->method, 'ref' => $p->transaction_id, 'amount' => (float) $p->amount])->all(),
            'note' => null, 'terms' => null,
        ];
    }

    private static function invoice(IdeaInvoice $i): array
    {
        $lines = [];
        foreach ((array) $i->items as $l) {
            $qty = (float) ($l['quantity'] ?? 1);
            $price = (float) ($l['price'] ?? 0);
            $list = (float) ($l['regular_price'] ?? 0) ?: $price;
            $lines[] = self::line((string) ($l['title'] ?? ''), ($l['author_name'] ?? null) ?: null, $qty, (string) (($l['unit'] ?? null) ?: 'Pcs'),
                max($list, $price), $list > $price && $list > 0 ? round(($list - $price) / $list * 100, 2) : 0.0, (float) ($l['subtotal'] ?? $qty * $price),
                strtolower((string) ($l['item_type'] ?? '')) === 'service' && preg_match('/shipping|delivery|ডেলিভারি|র‍্যাপিং/iu', (string) ($l['title'] ?? '')) === 1);
        }
        $proposal = in_array($i->type, ['quotation', 'tender'], true);

        return [
            'no' => (string) $i->invoice_no, 'date' => $i->invoice_date, 'type' => $i->type ?: 'invoice', 'reference' => $i->reference_no, 'subject' => $i->subject,
            'to' => ['name' => $i->customer_name, 'role' => $i->customer_designation, 'org' => $i->customer_org, 'phone' => $i->customer_phone, 'email' => $i->customer_email, 'address' => $i->customer_address],
            'lines' => $lines, 'subtotal' => (float) $i->subtotal, 'discount' => (float) $i->discount, 'tax' => (float) $i->tax, 'before' => (float) $i->previous_due, 'fees' => [],
            'total' => (float) $i->grand_total, 'paid' => $proposal ? 0.0 : (float) $i->paid_amount, 'due' => $proposal ? 0.0 : max(0.0, (float) $i->due_amount), 'live' => true,
            'payments' => $i->payments()->get()->map(fn ($p) => ['date' => $p->payment_date, 'method' => $p->payment_method, 'ref' => $p->transaction_ref, 'amount' => (float) $p->amount])->all(),
            'note' => $i->notes, 'terms' => $i->terms_conditions,
        ];
    }

    private static function bill(Bill $b): array
    {
        $lines = [];
        foreach ((array) $b->items as $l) {
            $qty = (float) ($l['qty'] ?? $l['quantity'] ?? 1);
            if ($qty <= 0) {
                continue;       // all of it was brought back
            }
            $price = (float) ($l['price'] ?? 0);
            $amount = (float) ($l['line_total'] ?? $qty * $price);
            $lines[] = self::line((string) ($l['title'] ?? ''), ($l['author'] ?? null) ?: null, $qty, 'Copy', $price,
                $price > 0 && $amount < $qty * $price - 0.004 ? round((1 - $amount / ($qty * $price)) * 100, 2) : 0.0, $amount);
        }
        $goods = round(array_sum(array_column($lines, 'amount')), 2);

        return [
            'no' => (string) $b->bill_no, 'date' => $b->bill_date, 'type' => $b->type ?: 'invoice', 'reference' => $b->reference_no, 'subject' => $b->subject,
            'to' => ['name' => $b->customer_name, 'role' => $b->customer_designation, 'org' => $b->customer_org, 'phone' => $b->customer_phone, 'email' => $b->customer_email, 'address' => $b->customer_address],
            // the rows show their own discount already: only what was taken off the whole bill is left to show
            'lines' => $lines, 'subtotal' => $goods, 'discount' => max(0.0, round($goods + (float) $b->tax - (float) $b->total, 2)), 'tax' => (float) $b->tax, 'before' => 0.0, 'fees' => [],
            'total' => (float) $b->total, 'paid' => (float) $b->paid_amount, 'due' => max(0.0, (float) $b->due_amount), 'live' => true,
            'payments' => SellerMoney::ready() ? $b->collections()->get()->map(fn ($p) => ['date' => $p->paid_on, 'method' => $p->method, 'ref' => null, 'amount' => (float) $p->amount])->all() : [],
            'note' => $b->notes, 'terms' => $b->terms_conditions,
        ];
    }
}
