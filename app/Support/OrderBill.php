<?php

namespace App\Support;

use App\Models\Order;
use Modules\Book\Models\Book;

/**
 * The money side of a shop order, worked out once so the invoice (and anything else that prints a bill)
 * always adds up: one line per item, then subtotal, delivery, gift wrap, discount, total, paid and due.
 *
 * All sums are done in paisa (whole numbers), so 0.1 + 0.2 never turns into 0.30000000000000004.
 *
 * Prices: each line uses the price saved with the order (what the customer was charged). Orders from before
 * prices were saved per line only have the titles; for those the book's price is looked up, and if those
 * lines do not add up to what the order actually charged, a visible "price adjustment" line makes up the
 * difference: the total on the invoice is always the amount the customer was asked to pay.
 */
class OrderBill
{
    /**
     * @return array{
     *   lines: array<int, array{sl:int, title:string, format:?string, author:?string, code:?string, qty:int, unit:float, mrp:?float, amount:float, estimated:bool, suspicious:bool}>,
     *   pieces:int, subtotal:float, adjustment:float, shipping:float, gift:float, discount:float, discount_notes:array<int,string>,
     *   total:float, paid:float, due:float, words:string, estimated:bool, suspicious:bool
     * }
     */
    public static function for(Order $order): array
    {
        $raw = $order->lineItems();

        // Books for these lines, in one query (by id, else by title)
        $ids = array_values(array_filter(array_map(fn ($l) => ($l['type'] ?? 'book') === 'book' ? $l['id'] : null, $raw)));
        $titles = array_values(array_filter(array_map(fn ($l) => $l['id'] ? null : self::cleanTitle($l['title']), $raw)));
        $books = collect();
        if ($ids || $titles) {
            $books = Book::with('authors')
                ->where(fn ($q) => $q->whereIn('id', $ids ?: [0])->orWhereIn('title', $titles ?: ['']))
                ->get();
        }

        $lines = [];
        $sum = 0;      // paisa
        $estimated = false;
        $suspicious = false;
        foreach ($raw as $i => $l) {
            $title = self::cleanTitle($l['title']);
            $book = $l['id'] ? $books->firstWhere('id', $l['id']) : $books->firstWhere('title', $title);
            if (!$book && $l['id'] === null) {
                $book = $books->firstWhere('title', $title);
            }
            $format = $l['format'] ?? (str_contains($l['title'], 'হার্ডকভার') ? 'hardcover' : null);
            $isBookLine = $book && in_array($l['type'] ?? 'book', ['book', null], true);
            $mrp = $isBookLine ? self::mrp($book, $format) : null;
            $listed = $isBookLine ? self::salePrice($book, $format) : null;

            $unit = $l['price'];
            $isEstimate = false;
            if ($unit === null) {
                $unit = $listed ?? 0.0;
                $isEstimate = true;
                $estimated = true;
            }
            $qty = max(1, (int) $l['qty']);
            $unitP = self::paisa($unit);
            $amountP = $unitP * $qty;
            $sum += $amountP;

            // Charged far below the book's own price: very likely a wrong price on the book at checkout time
            $bad = !$isEstimate && $listed !== null && $listed > 0 && $unit > 0 && $unit < $listed * 0.4;
            $suspicious = $suspicious || $bad;

            $lines[] = [
                'sl'         => $i + 1,
                'title'      => $title,
                'format'     => $format,
                'author'     => $isBookLine ? ($book->authors->pluck('name')->implode(', ') ?: $book->author_name) : null,
                'code'       => $isBookLine ? ($book->isbn ?: ($book->idea_serial_no ?: $book->sku)) : null,
                'qty'        => $qty,
                'unit'       => $unitP / 100.0,
                'mrp'        => ($mrp !== null && $mrp > $unitP / 100.0) ? $mrp : null,
                'amount'     => $amountP / 100.0,
                'estimated'  => $isEstimate,
                'suspicious' => $bad,
                'listed'     => $listed,                       // the book's price today (null: not a book / no price)
                'book_id'    => $isBookLine ? $book->id : null,
                'type'       => $l['type'] ?? null,
                'item_id'    => $l['id'] ?? null,
            ];
        }

        $shipping = self::paisa((float) $order->shipping_cost);
        $gift = $order->is_gift ? self::paisa((float) ($order->gift_wrap_fee > 0 ? $order->gift_wrap_fee : 0)) : 0;
        $discount = self::paisa((float) $order->discount_amount);
        $total = self::paisa((float) $order->total_amount);
        if ($total <= 0 && $sum > 0) {
            $total = max(0, $sum - $discount) + $shipping + $gift;   // very old orders without a stored total
        }

        // What the lines should add up to, given what was charged
        $itemsCharged = $total - $shipping - $gift + $discount;
        $adjustment = $itemsCharged - $sum;
        if (abs($adjustment) < 1) {     // under one paisa: rounding, not a difference
            $adjustment = 0;
        }

        // a part payment (App\Support\OrderPayment) counts as received; "paid" is the whole bill
        $paid = $order->payment_status === 'paid' ? $total : min($total, self::paisa((float) ($order->paid_amount ?? 0)));

        return [
            'lines'          => $lines,
            'pieces'         => array_sum(array_column($lines, 'qty')),
            'subtotal'       => $sum / 100.0,
            'adjustment'     => $adjustment / 100.0,
            'shipping'       => $shipping / 100.0,
            'gift'           => $gift / 100.0,
            'discount'       => $discount / 100.0,
            'discount_notes' => self::discountNotes((string) $order->admin_notes),
            'total'          => $total / 100.0,
            'paid'           => $paid / 100.0,
            'due'            => ($total - $paid) / 100.0,
            'words'          => self::words($total / 100.0),
            'estimated'      => $estimated,
            'suspicious'     => $suspicious,
        ];
    }

    /** The admin note without the item list (the invoice already lists the items) and without the price-update log. */
    public static function priceUpdates(?string $notes): array
    {
        return array_values(array_filter(array_map('trim', explode('|', (string) $notes)), fn ($p) => str_starts_with($p, 'মূল্য হালনাগাদ')));
    }

    /** The admin note without the item list (the invoice already lists the items). */
    public static function noteWithoutItems(?string $notes): string
    {
        $parts = array_filter(array_map('trim', explode('|', (string) $notes)), fn ($p) => $p !== '' && !str_starts_with($p, 'অর্ডার আইটেম:') && !str_starts_with($p, 'মূল্য হালনাগাদ'));

        return implode(' | ', $parts);
    }

    /** "Two Thousand Three Hundred Forty Five Taka and Fifty Paisa Only" (Bangladeshi lakh / crore grouping). */
    public static function words(float $amount): string
    {
        $paisaAll = (int) round($amount * 100);
        $taka = intdiv($paisaAll, 100);
        $paisa = $paisaAll % 100;

        $text = $taka === 0 ? 'Zero' : self::groupWords($taka);
        $text .= ' Taka';
        if ($paisa > 0) {
            $text .= ' and ' . self::belowHundred($paisa) . ' Paisa';
        }

        return $text . ' Only';
    }

    // ── helpers ──────────────────────────────────────────────

    private static function groupWords(int $n): string
    {
        $out = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$size, $name]) {
            if ($n >= $size) {
                $count = intdiv($n, $size);
                $n %= $size;
                // a count of crores can itself be large: 150 crore = "One Hundred Fifty Crore"
                $out[] = ($size === 10000000 ? self::groupWords($count) : self::belowHundred($count)) . ' ' . $name;
            }
        }
        if ($n > 0) {
            $out[] = self::belowHundred($n);
        }

        return implode(' ', $out);
    }

    private static function belowHundred(int $n): string
    {
        static $units = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        static $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        if ($n < 20) {
            return $units[$n];
        }

        return $tens[intdiv($n, 10)] . ($n % 10 ? ' ' . $units[$n % 10] : '');
    }

    private static function paisa(float $v): int
    {
        return (int) round($v * 100);
    }

    private static function cleanTitle(string $t): string
    {
        return trim(preg_replace('/\s*\[(হার্ডকভার|পেপারব্যাক|' . implode('|', \App\Models\Product::TYPE_LABELS_BN) . '|ডিজিটাল ই-বুক|EBOOK_ID:\d+)\]/u', '', $t));
    }

    private static function mrp(Book $b, ?string $format): ?float
    {
        $v = $format === 'hardcover' && $b->hardcover_price > 0 ? (float) $b->hardcover_price : (float) $b->price;

        return $v > 0 ? $v : null;
    }

    /** The price the shop sells it for, the same rule checkout uses. */
    private static function salePrice(Book $b, ?string $format): ?float
    {
        if ($format === 'hardcover' && $b->hardcover_price > 0) {
            $reg = (float) $b->hardcover_price;
            $d = (float) $b->hardcover_discount_price;
        } else {
            $reg = (float) $b->price;
            $d = (float) $b->discount_price;
        }

        return $reg > 0 ? (($d > 0 && $d < $reg) ? $d : $reg) : null;
    }

    /** @return array<int,string> e.g. ["কুপন কোড: IDEA2026 (ছাড়: ৳50)"] */
    private static function discountNotes(string $notes): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $notes)), fn ($p) => str_starts_with($p, 'কুপন কোড:') || str_starts_with($p, 'বিশেষ অফার ছাড়:')));
    }
}
