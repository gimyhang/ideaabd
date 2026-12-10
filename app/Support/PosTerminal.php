<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PosRegister;
use App\Models\PosSale;
use Illuminate\Support\Collection;
use Modules\Book\Models\Book;

/**
 * The stall POS (admin/pos): what a book looks like to the terminal, which payment methods the counter
 * takes, the server's own bill arithmetic, and the running figures for today and the open register.
 */
class PosTerminal
{
    /** Publisher id of Idea Prokashon: its books come first on the counter. */
    public const OWN_PUBLISHER = 2;

    public const BOOK_COLUMNS = ['id', 'title', 'price', 'discount_price', 'stock_quantity', 'isbn', 'sku', 'cover_image', 'category_id', 'author_name', 'author_link_id', 'publisher_id'];

    /** Methods every counter has; mobile-banking wallets come from Admin → Gateways in between. */
    private const CASH = ['label' => 'ক্যাশ', 'color' => '#16a34a', 'kind' => 'cash'];
    private const CARD = ['label' => 'কার্ড', 'color' => '#0284c7', 'kind' => 'online'];
    private const SPLIT = ['label' => 'ভাগে', 'color' => '#475569', 'kind' => 'split'];

    /** Old method keys still accepted from bills made offline before a gateway was switched off. */
    private const LEGACY = ['cash', 'bkash', 'nagad', 'rocket', 'cellfin', 'upay', 'card', 'split'];

    /** key => ['label', 'color', 'kind' (cash|online|split), 'number'?] */
    public static function methods(): array
    {
        $wallets = array_map(fn (array $w) => [
            'label'  => $w['label'],
            'color'  => $w['color'],
            'kind'   => 'online',
            'number' => (string) $w['number'],
        ], CartPricing::wallets());

        return ['cash' => self::CASH] + $wallets + ['card' => self::CARD, 'split' => self::SPLIT];
    }

    public static function acceptedMethods(): array
    {
        return array_values(array_unique(array_merge(array_keys(self::methods()), self::LEGACY)));
    }

    public static function methodLabel(?string $key): string
    {
        return self::methods()[$key]['label'] ?? match ($key) {
            'bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট', 'cellfin' => 'সেলফিন', 'upay' => 'উপায়',
            default => (string) $key,
        };
    }

    /** In-stock books, own titles first. */
    public static function books(?int $limit = null): Collection
    {
        $query = Book::with('category:id,name', 'authorLink:id,name')
            ->where('stock_quantity', '>', 0)
            ->select(self::BOOK_COLUMNS)
            ->orderByRaw('CASE WHEN publisher_id = ? THEN 0 ELSE 1 END', [self::OWN_PUBLISHER])
            ->orderBy('title');

        if ($limit) {
            $query->take($limit);
        }

        return $query->get()->map(fn (Book $b) => self::book($b))->values();
    }

    public static function book(Book $b): array
    {
        $cover = (string) $b->cover_image;

        return [
            'id'       => $b->id,
            'title'    => $b->title,
            'author'   => $b->author_name ?: ($b->authorLink?->name ?? ''),
            'cat'      => $b->category_id,
            'own'      => (int) $b->publisher_id === self::OWN_PUBLISHER,
            'price'    => (float) $b->price,
            'final'    => self::unitPrice($b),
            'stock'    => (int) $b->stock_quantity,
            'code'     => array_values(array_filter([(string) $b->isbn, (string) $b->sku])),
            'cover'    => $cover === '' ? null : (str_starts_with($cover, 'http') ? $cover : asset('storage/' . ltrim($cover, '/'))),
        ];
    }

    /** What the counter charges for one copy: the sale price when there is a lower one. */
    public static function unitPrice(Book $b): float
    {
        $sale = (float) ($b->discount_price ?? 0);

        return $sale > 0 && $sale < (float) $b->price ? $sale : (float) $b->price;
    }

    /**
     * The bill from the server's prices: subtotal, the discount (a percentage, or taka, never more than
     * the subtotal) and the total.
     */
    public static function bill(array $lines, float $percent, float $flat): array
    {
        $subtotal = round(array_sum(array_map(fn ($l) => $l['price'] * $l['quantity'], $lines)), 2);
        $percent = max(0.0, min(100.0, $percent));
        $discount = $percent > 0 ? $subtotal * $percent / 100 : max(0.0, $flat);
        $discount = round(min($subtotal, $discount), 2);

        return ['subtotal' => $subtotal, 'discount' => $discount, 'percent' => $percent, 'total' => round($subtotal - $discount, 2)];
    }

    public static function newReceiptNo(string $prefix = 'POS'): string
    {
        do {
            $no = $prefix . '-' . now()->format('ymd') . '-' . random_int(1000, 9999);
        } while (PosSale::where('receipt_no', $no)->exists());

        return $no;
    }

    public static function openRegister(): ?PosRegister
    {
        return PosRegister::where('status', 'open')->latest('id')->first();
    }

    /** Today's figures for the strip at the top of the terminal. */
    public static function today(): array
    {
        $done = PosSale::whereDate('created_at', today())->where('status', '!=', 'voided');
        $register = self::openRegister();

        $copies = 0;
        foreach ((clone $done)->pluck('items_json') as $items) {
            if (is_array($items)) {
                $copies += (int) array_sum(array_column($items, 'quantity'));
            }
        }

        return [
            'sales'    => (float) (clone $done)->sum('total'),
            'bills'    => (int) (clone $done)->count(),
            'copies'   => $copies,
            'cash'     => (float) (clone $done)->sum('paid_cash'),
            'online'   => (float) (clone $done)->sum('paid_online'),
            'discount' => (float) (clone $done)->sum('discount'),
            'voided'   => (int) PosSale::whereDate('created_at', today())->where('status', 'voided')->count(),
            'drawer'   => $register ? (float) $register->current_cash : null,
        ];
    }

    public static function recentSales(int $limit = 60): Collection
    {
        return PosSale::with('cashier:id,name')
            ->whereDate('created_at', today())
            ->latest('id')
            ->take($limit)
            ->get();
    }

    /**
     * The open register's shift: money by method, what the drawer should hold, and today's totals.
     */
    public static function shift(): array
    {
        $register = self::openRegister();
        $sales = PosSale::where('status', '!=', 'voided')
            ->when($register, fn ($q) => $q->where('register_id', $register->id), fn ($q) => $q->whereDate('created_at', today()));

        $byMethod = [];
        foreach ((clone $sales)->get(['payment_method', 'paid_cash', 'paid_online', 'total']) as $s) {
            $key = $s->payment_method ?: 'cash';
            $byMethod[$key] ??= ['label' => self::methodLabel($key), 'bills' => 0, 'amount' => 0.0];
            $byMethod[$key]['bills']++;
            $byMethod[$key]['amount'] += (float) $s->total;
        }

        $cashIn = (float) (clone $sales)->sum('paid_cash');
        $opening = (float) ($register?->opening_cash ?? 0);

        return [
            'register'  => $register ? ['name' => $register->name, 'location' => $register->location, 'opened' => $register->created_at?->format('d/m/Y h:i A')] : null,
            'gross'     => (float) (clone $sales)->sum('subtotal'),
            'discount'  => (float) (clone $sales)->sum('discount'),
            'net'       => (float) (clone $sales)->sum('total'),
            'cash'      => $cashIn,
            'online'    => (float) (clone $sales)->sum('paid_online'),
            'opening'   => $opening,
            'expected'  => $register ? (float) $register->current_cash : $opening + $cashIn,
            'bills'     => (int) (clone $sales)->count(),
            'methods'   => array_values($byMethod),
            'date'      => now()->format('d/m/Y h:i A'),
            'cashier'   => auth()->user()?->name,
        ];
    }
}
