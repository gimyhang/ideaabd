<?php

namespace App\Support;

/**
 * One rule for which price columns a book keeps, used by the full book form, Quick Add and Quick Edit.
 *
 *  - paperback: price / discount_price; no hardcover prices.
 *  - hardcover: hardcover_price / hardcover_discount_price, and `price` / `discount_price` mirror them
 *               (lists, carts, sorting and price filters read `price`). A hardcover price left empty takes
 *               the price typed in the other box.
 *  - both:      each binding keeps its own price; `price` falls back to the hardcover price when empty.
 *
 * An offer (discount) price is kept only when it is below its MRP; otherwise there is no discount.
 */
class BookPricing
{
    /**
     * @param  float|string|null  $price  paperback MRP (or the only MRP typed)
     * @return array{price: float, discount_price: ?float, hardcover_price: ?float, hardcover_discount_price: ?float}
     */
    public static function forBinding(?string $binding, $price, $discount, $hardPrice = null, $hardDiscount = null): array
    {
        $num = static fn ($v) => ($v === null || $v === '' || ! is_numeric($v)) ? null : round(max(0, (float) $v), 2);
        $offer = static fn (?float $base, ?float $d) => ($base !== null && $base > 0 && $d !== null && $d > 0 && $d < $base) ? $d : null;

        $p = $num($price);
        $d = $num($discount);
        $hp = $num($hardPrice);
        $hd = $num($hardDiscount);
        $binding = in_array($binding, ['paperback', 'hardcover', 'both'], true) ? $binding : 'paperback';

        if ($binding === 'hardcover') {
            if ($hp === null || $hp <= 0) {
                $hp = $p;
                $hd = $hd ?? $d;
            }
            $hd = $offer($hp, $hd);

            return ['price' => $hp ?? 0.0, 'discount_price' => $hd, 'hardcover_price' => $hp, 'hardcover_discount_price' => $hd];
        }

        if ($binding === 'both') {
            $hdOk = $offer($hp, $hd);
            if ($p === null || $p <= 0) {
                return ['price' => $hp ?? 0.0, 'discount_price' => $hdOk, 'hardcover_price' => $hp, 'hardcover_discount_price' => $hdOk];
            }

            return ['price' => $p, 'discount_price' => $offer($p, $d), 'hardcover_price' => ($hp ?: null), 'hardcover_discount_price' => $hdOk];
        }

        // paperback
        if ($p === null || $p <= 0) {
            return ['price' => $hp ?? 0.0, 'discount_price' => $offer($hp, $hd ?? $d), 'hardcover_price' => null, 'hardcover_discount_price' => null];
        }

        return ['price' => $p, 'discount_price' => $offer($p, $d), 'hardcover_price' => null, 'hardcover_discount_price' => null];
    }
    /**
     * An offer price that is really a percentage typed in the price box: Tk 25 for a Tk 600 book is the
     * 25 % commission, not a price. (A real offer that deep is so rare that it must be typed as a % instead.)
     */
    public static function looksLikePercent($mrp, $offer): bool
    {
        $mrp = (float) $mrp;
        $offer = (float) $offer;

        return $mrp >= 100 && $offer > 0 && $offer <= 100 && $offer < $mrp * 0.35;
    }

    /** What the offer would be if the number was meant as a discount %. */
    public static function asPercentOf($mrp, $pct): float
    {
        return round((float) $mrp * (1 - min(100, max(0, (float) $pct)) / 100), 2);
    }

    /**
     * Refuses to save an offer price that is really a percentage (see looksLikePercent).
     * @param array $priced  result of forBinding()
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function assertNoPercentAsPrice(array $priced): void
    {
        $errors = [];
        foreach (['discount_price' => ['price', ''], 'hardcover_discount_price' => ['hardcover_price', 'হার্ডকভারের ']] as $field => [$mrpField, $label]) {
            $mrp = $priced[$mrpField] ?? null;
            $offer = $priced[$field] ?? null;
            if ($offer !== null && self::looksLikePercent($mrp, $offer)) {
                $n = rtrim(rtrim(number_format((float) $offer, 2, '.', ''), '0'), '.');
                $errors[$field] = "{$label}বিক্রয়মূল্য ৳{$n} — MRP ৳" . rtrim(rtrim(number_format((float) $mrp, 2, '.', ''), '0'), '.')
                    . " এর তুলনায় অস্বাভাবিক কম। এটা কি {$n}% ছাড়/কমিশন? তাহলে “Discount %” ঘরে {$n} লিখুন — দাম হবে ৳"
                    . rtrim(rtrim(number_format(self::asPercentOf($mrp, $offer), 2, '.', ''), '0'), '.') . '।';
            }
        }
        // a hardcover-only book mirrors the same price into both columns: one message is enough
        if (isset($errors['discount_price'], $errors['hardcover_discount_price']) && ($priced['price'] ?? null) == ($priced['hardcover_price'] ?? null)) {
            unset($errors['discount_price']);
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
    }
}
