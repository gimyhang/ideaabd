<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\BookBundle;
use App\Models\Product;
use App\Models\User;
use Modules\Book\Models\Book;
use Modules\Ebook\Models\Ebook;

/**
 * Prices a cart from the database: every line, what stands in the way of ordering it, and the whole bill.
 * The cart page asks for it (cart.quote) and the checkout charges by it, so both always say the same.
 */
final class CartQuote
{
    public const MAX_QTY = 99;

    /** @var array<int, array{type:string,id:int,title:string,format:?string,qty:int,price:float,kind:string,index:int,weight:int}> */
    public array $lines = [];

    /** @var array<int, array{index:int, message:string, max?:int, login?:bool}> what must be put right before the order can be placed */
    public array $problems = [];

    /** @var array<int, array{index:int, title:string, was:float, now:float}> lines whose price is not what the browser remembered */
    public array $changed = [];

    public float $subtotal = 0;
    public float $shipping = 0;
    public float $offerDiscount = 0;

    /** Part of offerDiscount: "take 3, 5% off" of single products. */
    public float $dealDiscount = 0;
    public float $couponDiscount = 0;
    public float $pointsDiscount = 0;
    public int $pointsUsed = 0;
    public float $gift = 0;
    public float $total = 0;
    public int $weight = 0;
    public bool $physical = false;
    public ?array $coupon = null;

    /** The wholesale tier this cart is priced by (books only, once the tier's smallest number of copies is reached). */
    public ?\App\Models\PriceTier $tier = null;

    /** @param array{hidden?:bool, area?:?string, coupon?:?string, gift?:bool, points?:bool, phone?:?string} $ask */
    public static function make(array $items, array $ask = [], ?User $user = null): self
    {
        $q = new self;
        $q->readLines($items, $user, ! empty($ask['hidden']), (string) ($ask['area'] ?? ''));
        $q->bill($ask, $user);

        return $q;
    }

    /** The first thing that stops the order, or null. */
    public function problem(): ?array
    {
        return $this->problems[0] ?? null;
    }

    public function ebookIds(): array
    {
        return array_values(array_map(fn ($l) => $l['id'], array_filter($this->lines, fn ($l) => $l['type'] === 'ebook')));
    }

    public function firstBookId(): ?int
    {
        foreach ($this->lines as $l) {
            if ($l['type'] === 'book') {
                return $l['id'];
            }
        }

        return null;
    }

    /** What orders.items keeps. */
    public function orderItems(): array
    {
        return array_map(fn ($l) => array_intersect_key($l, array_flip(['type', 'id', 'title', 'format', 'qty', 'price', 'kind', 'bundle'])) + (empty($l['arrives']) ? [] : ['arrives' => $l['arrives']]), $this->lines);
    }

    public function discount(): float
    {
        return $this->offerDiscount + $this->couponDiscount + $this->pointsDiscount;
    }

    /** Copies that can still be ordered; null = no limit (an e-book, a pre-order). */
    public static function left(Book|Product $item): ?int
    {
        if ($item instanceof Product && $item->isExpired()) {
            return 0;
        }
        if ($item->stock_status === 'pre_order') {
            return null;
        }
        if ($item->stock_status === 'out_of_stock') {
            return 0;
        }
        $count = $item instanceof Book ? $item->stock_quantity : $item->stock;

        return $count === null ? null : max(0, (int) $count);
    }

    /** The paperback price a shopper pays. */
    public static function bookPrice(Book $b): float
    {
        return (float) ($b->discount_price > 0 && $b->discount_price < $b->price ? $b->discount_price : $b->price);
    }

    /** One package becomes its books, so stock, sales and royalty follow each book as usual. */
    private function addBundle(array $item, int $index, array &$wanted): void
    {
        $name = mb_substr((string) ($item['title'] ?? 'প্যাকেজ'), 0, 255);
        $bundle = BookBundle::with('items.book')->where('is_active', true)->find((int) str_replace('bundle_', '', (string) ($item['id'] ?? '')));
        $books = $bundle ? $bundle->items->pluck('book')->filter() : collect();
        if (! $bundle || $books->count() < 2 || $books->count() !== $bundle->items->count() || $books->contains(fn ($b) => ! $b->is_active)) {
            $this->problems[] = ['index' => $index, 'max' => 0, 'message' => "“{$name}” প্যাকেজটি এখন আর নেই। কার্ট থেকে সরিয়ে আবার চেষ্টা করুন।", 'drop' => true];

            return;
        }
        $qty = min(self::MAX_QTY, max(1, (int) ($item['qty'] ?? $item['quantity'] ?? 1)));
        $this->physical = true;
        $sum = $books->sum(fn ($b) => self::bookPrice($b));
        $price = round((float) $bundle->bundle_price, 2);
        $leftOver = $price;
        foreach ($books->values() as $i => $b) {
            $key = 'book' . $b->id;
            $wanted[$key] = ($wanted[$key] ?? 0) + $qty;
            $left = self::left($b);
            if ($left !== null && $wanted[$key] > $left) {
                $this->problems[] = ['index' => $index, 'max' => max(0, $left - ($wanted[$key] - $qty)), 'message' => "“{$bundle->title}” প্যাকেজের “{$b->title}” " . ($left ? 'মাত্র ' . Bn::num($left) . 'টি আছে।' : 'এখন স্টকে নেই।')];
            }
            $share = $i === $books->count() - 1 ? round($leftOver, 2) : round($sum > 0 ? $price * self::bookPrice($b) / $sum : $price / $books->count(), 2);
            $leftOver -= $share;
            $this->lines[] = [
                'left' => self::left($b), 'url' => route('bundles.index'),
                'type' => 'book', 'id' => (int) $b->id, 'title' => (string) $b->title, 'format' => $b->bindings() === ['hardcover'] ? 'hardcover' : 'paperback',
                'qty' => $qty, 'price' => $share, 'kind' => 'book', 'index' => $index, 'weight' => (int) $b->weight, 'bundle' => (string) $bundle->title,
            ];
        }
        $sent = (float) preg_replace('/[^\d.]/', '', (string) ($item['price'] ?? 0));
        if (abs($sent - $price) >= 0.5) {
            $this->changed[] = ['index' => $index, 'title' => (string) $bundle->title, 'was' => $sent, 'now' => $price];
        }
    }

    private function readLines(array $items, ?User $user, bool $hidden = false, string $area = ''): void
    {
        $wanted = $goods = [];
        $tier = \App\Models\PriceTier::of($user);
        $copies = array_sum(array_map(fn ($i) => is_array($i) && in_array(strtolower((string) ($i['type'] ?? 'book')), ['', 'book'], true) ? max(1, (int) ($i['qty'] ?? $i['quantity'] ?? 1)) : 0, $items));
        $this->tier = $tier && $copies >= $tier->min_qty ? $tier : null;
        foreach (array_values($items) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $rawId = (string) ($item['id'] ?? '');
            $id = (int) str_replace('ebook_', '', $rawId);
            $type = strtolower((string) ($item['type'] ?? ''));
            if ($type === 'bundle' || str_starts_with($rawId, 'bundle_')) {
                $this->addBundle($item, $index, $wanted);
                continue;
            }
            $name = mb_substr((string) ($item['title'] ?? 'একটি পণ্য'), 0, 255);
            $qty = max(1, (int) ($item['qty'] ?? $item['quantity'] ?? 1));
            $format = null;
            // Old carts carry no type: there the name tells. A printed book may have the word in its title too, so the shelf is asked first.
            $isEbook = str_contains($rawId, 'ebook') || $type === 'ebook'
                || ($type === '' && str_contains($name, 'ই-বুক') && ! Book::whereKey($id)->where('title', $name)->exists());
            // A product's number means nothing in the book table, so a line that names its family is never looked up there.
            $isProduct = $type === 'product' || isset(Product::TYPES[$type]);

            $model = $id <= 0 ? null : ($isEbook ? Ebook::find($id) : ($isProduct ? Product::find($id) : (Book::find($id) ?? Product::find($id))));
            // what the shop does not show cannot be bought either; the desk may still sell a hidden book by phone
            if (($model instanceof Product && ! $model->is_active) || ($model instanceof Book && ! $model->is_active && ! $hidden)) {
                $model = null;
            }
            if (! $model) {
                $this->problems[] = ['index' => $index, 'max' => 0, 'message' => "“{$name}” আর পাওয়া যাচ্ছে না। কার্ট থেকে সরিয়ে আবার চেষ্টা করুন।", 'drop' => true];
                continue;
            }
            if ($model instanceof Ebook) {
                if (in_array($model->id, $this->ebookIds(), true)) {
                    continue;                                           // the same e-book twice in the cart is one e-book
                }
                if ($no = EbookShop::refusal($user, $model)) {
                    $this->problems[] = ['index' => $index, 'message' => $no, 'login' => ! $user];
                }
                [$kind, $price, $qty] = ['ebook', EbookShop::price($model), 1];
            } elseif ($model instanceof Product) {
                [$kind, $price] = [(string) $model->type, (float) $model->final_price];
            } else {
                $kind = 'book';
                $hard = strtolower((string) ($item['format'] ?? '')) === 'hardcover';
                $sale = fn ($mrp, $offer) => (float) ($offer > 0 && $offer < $mrp ? $offer : $mrp);
                $price = $hard && ! empty($model->hardcover_price)
                    ? $sale($model->hardcover_price, $model->hardcover_discount_price)
                    : $sale($model->price, $model->discount_price);
                if ($this->tier) {
                    $mrp = $hard && ! empty($model->hardcover_price) ? (float) $model->hardcover_price : (float) $model->price;
                    $price = min($price, $this->tier->priceFor($mrp));      // never dearer than for everybody else
                }
                $format = $hard || $model->bindings() === ['hardcover'] ? 'hardcover' : 'paperback';
            }
            $title = (string) $model->title;

            // a price that is not set yet would go out for ৳0
            if ($price < 0 || ($kind !== 'ebook' && $price <= 0)) {
                $this->problems[] = ['index' => $index, 'message' => "“{$title}”-এর দাম এখনো নির্ধারিত হয়নি, তাই এটি এখন অর্ডার করা যাচ্ছে না। কার্ট থেকে সরিয়ে বাকিগুলো অর্ডার করুন, বা আমাদের ফোন করুন।", 'drop' => true];
                continue;
            }
            if (! $model instanceof Ebook) {
                $this->physical = true;
                $key = ($model instanceof Book ? 'book' : 'product') . $model->id;     // two bindings of a book share one stock
                $wanted[$key] = ($wanted[$key] ?? 0) + $qty;
                $left = self::left($model);
                if ($left === 0) {
                    $this->problems[] = ['index' => $index, 'max' => 0, 'message' => "“{$title}” এখন স্টকে নেই। কার্ট থেকে সরিয়ে বাকিগুলো অর্ডার করুন।", 'drop' => true];
                } elseif ($left !== null && $wanted[$key] > $left) {
                    $this->problems[] = ['index' => $index, 'max' => max(0, $left - ($wanted[$key] - $qty)), 'message' => "“{$title}” মাত্র " . Bn::num($left) . 'টি আছে। সংখ্যা কমিয়ে আবার চেষ্টা করুন।'];
                } elseif ($qty > self::MAX_QTY) {
                    $this->problems[] = ['index' => $index, 'max' => self::MAX_QTY, 'message' => 'একবারে সর্বোচ্চ ' . Bn::num(self::MAX_QTY) . 'টি অর্ডার করা যায়। বেশি লাগলে আমাদের ফোন করুন।'];
                } elseif ($model instanceof Product && ! $hidden && $model->max_qty && $wanted[$key] > $model->max_qty) {
                    $this->problems[] = ['index' => $index, 'max' => max(0, $model->max_qty - ($wanted[$key] - $qty)), 'message' => "“{$title}” একজন সর্বোচ্চ " . Bn::num($model->max_qty) . 'টি নিতে পারেন।'];
                } elseif ($model instanceof Product && ! $hidden && $area !== '' && $model->area_list && ! in_array($area, $model->area_list, true)) {
                    $this->problems[] = ['index' => $index, 'message' => "“{$title}” আপনার এলাকায় পাঠানো যায় না। কার্ট থেকে সরিয়ে বাকিগুলো অর্ডার করুন।", 'drop' => true];
                }
                if ($model instanceof Product) {
                    $goods[$key] = [$model, $index, $price];
                }
            }

            $sent = $item['price'] ?? null;
            $sent = is_numeric($sent) ? (float) $sent : (float) preg_replace('/[^\d.]/', '', (string) $sent);
            if (abs($sent - $price) >= 0.5) {
                $this->changed[] = ['index' => $index, 'title' => $title, 'was' => $sent, 'now' => round($price, 2)];
            }

            $this->lines[] = [
                'type' => $model instanceof Ebook ? 'ebook' : ($model instanceof Product ? 'product' : 'book'),
                'id' => (int) $model->id, 'title' => $title, 'format' => $format, 'qty' => $qty, 'price' => round($price, 2),
                'kind' => $kind, 'index' => $index,
                'left' => $model instanceof Ebook ? 1 : ($model instanceof Product && ! $hidden && $model->max_qty ? min($model->max_qty, self::left($model) ?? $model->max_qty) : self::left($model)),
                'min' => $model instanceof Product ? max(1, (int) $model->min_qty) : 1,
                'url' => $model instanceof Ebook ? route('ebook.show', $model->slug ?: $model->id) : ($model instanceof Product ? ($model->slug ? route('products.show', ['type' => $model->type ?: 'electronics', 'slug' => $model->slug]) : null) : route('book.show', $model->slug ?: $model->id)),
                'arrives' => match (true) {
                    $model instanceof Ebook || $model->stock_status !== 'pre_order' => null,
                    $model instanceof Product => $model->arrivalFor(now()),
                    // a book's day that has gone by promises nothing
                    default => ($day = PreOrders::releaseDay($model)) && $day >= today()->toDateString() ? Bn::date($day) : null,
                },
                'weight' => $model instanceof Ebook ? 0 : (int) ($model instanceof Book ? $model->weight : $model->weight_grams),
            ];
        }
        // a product may be in the cart on two lines: how many are taken is known only now
        foreach ($goods as $key => [$p, $index, $price]) {
            if (! $hidden && $p->min_qty > 1 && $wanted[$key] < $p->min_qty) {
                $this->problems[] = ['index' => $index, 'message' => "“{$p->title}” একসঙ্গে অন্তত " . Bn::num($p->min_qty) . 'টি নিতে হয়।'];
            }
            if ($p->deal_qty > 1 && $p->deal_percent > 0 && $wanted[$key] >= $p->deal_qty) {
                $this->dealDiscount += round($price * $wanted[$key] * min(90, $p->deal_percent) / 100, 2);
            }
        }
    }

    private function bill(array $ask, ?User $user): void
    {
        $s = CartPricing::settings();
        foreach ($this->lines as $l) {
            $this->subtotal += $l['price'] * $l['qty'];
            $this->weight += $l['weight'] * $l['qty'];
        }
        // a wholesale price is the whole discount: no offer or coupon on top of it
        $offer = $this->tier ? ['discount' => 0.0, 'free_delivery' => false] : CartPricing::offer($this->subtotal, $s);
        $this->offerDiscount = round(min($this->subtotal, $offer['discount'] + $this->dealDiscount), 2);

        if (trim((string) ($ask['coupon'] ?? '')) !== '') {
            $this->coupon = $this->tier ? ['ok' => false, 'message' => 'পাইকারি দামের সঙ্গে কুপন চলে না।'] : CartPricing::coupon((string) $ask['coupon'], $this->subtotal, $s, $this->lines, $ask['phone'] ?? null);
            $this->couponDiscount = $this->coupon['ok'] ? (float) $this->coupon['discount'] : 0.0;
        }
        $goods = max(0.0, $this->subtotal - $this->offerDiscount - $this->couponDiscount);

        // points are worth something only when the shop has given them a value (settings: points_value)
        $worth = (float) $s['points_value'];
        if (! empty($ask['points']) && $user && $worth > 0 && $goods > 0) {
            $this->pointsUsed = (int) min(max(0, (int) $user->loyalty_points), floor($goods / $worth));
            $this->pointsDiscount = round($this->pointsUsed * $worth, 2);
        }

        if ($this->physical) {
            $this->shipping = CartPricing::deliveryFee((string) ($ask['area'] ?? 'outside'), $s) + CartPricing::weightFee($this->weight, $s);
            // free delivery is for what is really paid for the goods, not for the price before the discounts
            if ($offer['free_delivery'] || ((float) $s['free_delivery_threshold'] > 0 && $goods >= (float) $s['free_delivery_threshold'])) {
                $this->shipping = 0;
            }
            $this->gift = ! empty($ask['gift']) ? (float) $s['gift_wrap_fee'] : 0.0;
        }
        $this->total = round(max(0.0, $goods - $this->pointsDiscount) + $this->shipping + $this->gift, 2);
    }

    /** For the cart page. */
    public function toArray(): array
    {
        return [
            // the books of a package share one line of the cart
            'items' => array_values(array_reduce($this->lines, function (array $all, array $l) {
                $was = $all[$l['index']] ?? null;
                $left = array_filter([$was['left'] ?? null, $l['left'] ?? null], fn ($n) => $n !== null);
                $all[$l['index']] = ['index' => $l['index'], 'price' => round(($was['price'] ?? 0) + $l['price'], 2), 'qty' => $l['qty'],
                    'left' => $left ? min($left) : null, 'min' => $l['min'] ?? 1, 'url' => $l['url'] ?? null, 'arrives' => $l['arrives'] ?? null];

                return $all;
            }, [])),
            'problems' => $this->problems, 'changed' => $this->changed,
            'subtotal' => $this->subtotal, 'shipping' => $this->shipping, 'offer' => $this->offerDiscount, 'deal' => $this->dealDiscount,
            'coupon' => $this->coupon, 'points' => ['used' => $this->pointsUsed, 'discount' => $this->pointsDiscount],
            'gift' => $this->gift, 'total' => $this->total, 'tier' => $this->tier?->name,
        ];
    }
}
