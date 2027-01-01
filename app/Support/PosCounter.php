<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminNotice;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Book;

/**
 * What a counter sale does to the books: the lines of a bill, a cancelled bill, an exchange and the handing over of a
 * pre-order. Copies always leave and return through BookStock, so the shop's count and the stall's shelf stay together.
 */
final class PosCounter
{
    /** The most copies of one title on a bill. */
    public const MAX_QTY = 999;

    /**
     * One line of a bill; the copies are taken here. $ctx: settings, stall (?int), strict (a seller sells only what lies on the
     * stall), offline (already sold: kept whatever the count says), note.
     */
    public static function line(array $item, array $ctx): array
    {
        $qty = max(1, min($ctx['offline'] ? 100000 : self::MAX_QTY, (int) ($item['qty'] ?? $item['quantity'] ?? 1)));
        $typed = is_numeric($item['price'] ?? null) ? round(max(0.0, min(1000000.0, (float) $item['price'])), 2) : null;
        $title = trim(is_scalar($item['title'] ?? null) ? (string) $item['title'] : '');
        $id = (int) ($item['id'] ?? 0);
        $byHand = $id < 1;
        if ($byHand) {
            $id = self::match($title, $ctx['stall'] ?? null) ?? 0;   // a typed-in book of ours leaves the stock too
        }
        $book = $id ? Book::lockForUpdate()->find($id) : null;
        if (!$book) {
            if (!$byHand && !$ctx['offline']) {
                throw new \DomainException('কার্টের একটি বই আর পাওয়া যাচ্ছে না। কার্ট থেকে সরিয়ে আবার চেষ্টা করুন।');
            }

            return ['id' => null, 'manual' => true, 'title' => mb_substr($title ?: 'Book', 0, 200), 'price' => $typed ?? 0.0, 'quantity' => $qty, 'total' => round(($typed ?? 0.0) * $qty, 2)];
        }

        $list = PosTerminal::unitPrice($book);
        $price = ($ctx['settings']['edit_price'] || $byHand) ? ($typed ?? $list) : $list;
        if ($price <= 0 && !$ctx['offline']) {
            throw new \DomainException("‘{$book->title}’ বইয়ের দাম লেখা নেই। দাম লিখে বিল করুন।");
        }
        $line = ['id' => $book->id, 'title' => $book->title, 'isbn' => $book->isbn, 'sku' => $book->sku, 'price' => $price, 'quantity' => $qty, 'total' => round($price * $qty, 2)]
            + ($byHand ? ['by_hand' => true] : []) + (abs($price - $list) > 0.001 ? ['list_price' => $list] : []);

        if (!empty($item['preorder']) && FairStall::ready()) {
            if (!$ctx['offline'] && (!$book->is_active || $book->format === 'ebook')) {
                throw new \DomainException("‘{$book->title}’ প্রি-অর্ডার নেওয়া যাবে না।");
            }

            return $line + ['preorder' => true, 'taken' => 0];   // no copy moves until it is handed over
        }

        $total = (int) $book->stock_quantity;
        $stock = ($ctx['stall'] ?? null) ? (int) (FairStall::shelf($ctx['stall'], [$book->id])[$book->id] ?? 0) : $total;
        if ($stock < $qty && !$ctx['offline']) {
            if ($ctx['strict']) {
                throw new \DomainException("‘{$book->title}’ স্টলে আছে " . Bn::num(max(0, $stock)) . ' কপি। বাকিটা প্রি-অর্ডারে নিন।');
            }
            if (!$ctx['settings']['sell_without_stock']) {
                throw new \DomainException("‘{$book->title}’ " . (($ctx['stall'] ?? null) ? 'স্টলে' : 'স্টকে') . " আছে মাত্র {$stock} কপি।");
            }
        }
        $line['taken'] = self::take($book, $qty, $ctx['stall'] ?? null, $ctx['note'] ?? 'POS বিক্রি');
        if ($stock < $qty) {
            $line['uncounted'] = $qty - max(0, $stock);
        }

        return $line;
    }

    /** Copies leave; never below zero, since copies the system did not know about can be sold. Returns what was really taken. */
    private static function take(Book $book, int $qty, ?int $place, string $note, ?int $saleId = null): int
    {
        $taken = max(0, min($qty, (int) $book->stock_quantity));
        $book->decrement('stock_quantity', $taken);
        BookStock::mirror($book->id, -$qty, 'sale_out', 'PosSale', $saleId, $note, $place);

        return $taken;
    }

    private static function giveBack(int $bookId, int $copies, ?int $place, string $note, ?int $saleId = null): void
    {
        $book = $copies !== 0 ? Book::withoutGlobalScopes()->lockForUpdate()->find($bookId) : null;
        if (!$book) {
            return;
        }
        if ($copies < 0) {
            self::take($book, -$copies, $place, $note, $saleId);

            return;
        }
        Book::withoutGlobalScopes()->whereKey($book->id)->increment('stock_quantity', $copies);
        BookStock::mirror($book->id, $copies, 'adjustment_in', 'PosSale', $saleId, $note, $place);
    }

    /** The shop's book a typed-in title, serial, SKU or ISBN means; one lying on the stall first. */
    public static function match(string $title, ?int $place = null): ?int
    {
        $want = PosTerminal::fold($title);
        if (mb_strlen($want) < 2) {
            return null;
        }
        $code = str_replace([' ', '-'], '', $want);
        $word = collect(explode(' ', $want))->sortByDesc(fn ($w) => mb_strlen($w))->first();
        $books = Book::query()->where('is_active', true)->where(fn ($q) => $q->whereNull('format')->orWhere('format', '!=', 'ebook'))
            ->where(function ($q) use ($word) {
                foreach (BanglaText::spellings($word) as $v) {
                    foreach (['title', 'title_en', 'isbn', 'sku', 'idea_serial_no'] as $column) {
                        $q->orWhere($column, 'like', '%' . addcslashes($v, '%_\\') . '%');
                    }
                }
            })->orderBy('id')->limit(200)->get(['id', 'title', 'title_en', 'isbn', 'sku', 'idea_serial_no', 'stock_quantity'])
            ->filter(fn ($b) => in_array($want, [PosTerminal::fold($b->title), PosTerminal::fold($b->title_en)], true)
                || in_array($code, array_filter(array_map(fn ($c) => str_replace([' ', '-'], '', PosTerminal::fold((string) $c)), [$b->isbn, $b->sku, $b->idea_serial_no])), true));
        if ($books->count() > 1) {
            $here = $place ? FairStall::shelf($place, $books->pluck('id')->all()) : $books->pluck('stock_quantity', 'id')->all();
            $books = $books->sortByDesc(fn ($b) => (int) ($here[$b->id] ?? 0) > 0);
        }

        return $books->first()?->id;
    }

    /* ---------------- exchange ---------------- */

    /** How many copies of each line have come back already: line number => copies. */
    public static function returned(PosSale $sale): array
    {
        $out = [];
        foreach (FairStall::ready() ? PosSale::where('exchange_of', $sale->id)->where('status', '<>', 'voided')->pluck('items_json') : [] as $items) {
            foreach ((array) $items as $i) {
                if (!empty($i['returned'])) {
                    $out[(int) $i['of']] = ($out[(int) $i['of']] ?? 0) - (int) $i['quantity'];
                }
            }
        }

        return $out;
    }

    /** What the customer paid of each taka on the bill, after the discount. */
    private static function share(PosSale $sale): float
    {
        $gross = array_sum(array_map(fn ($i) => max(0.0, (float) ($i['total'] ?? 0)), (array) $sale->items_json));

        return $gross > 0 ? max(0.0, ($gross - (float) $sale->discount) / $gross) : 0.0;
    }

    /** The lines that can still come back, for the page. */
    public static function exchangeable(PosSale $sale): array
    {
        $back = self::returned($sale);
        $share = self::share($sale);
        $out = [];
        foreach ((array) $sale->items_json as $n => $i) {
            $left = (int) ($i['quantity'] ?? 0) - ($back[$n] ?? 0);
            if ($left > 0 && empty($i['returned']) && (empty($i['preorder']) || $sale->delivered_on)) {
                $out[] = ['i' => $n, 'title' => (string) ($i['title'] ?? ''), 'left' => $left, 'each' => round((float) ($i['price'] ?? 0) * $share, 2)];
            }
        }

        return $out;
    }

    /** Books given back by the customer, as lines below zero. Their copies return to the shelf here. */
    public static function takeReturns(PosSale $sale, array $returns): array
    {
        if ($sale->isVoided()) {
            throw new \DomainException('এই বিল বাতিল হয়েছে, বদল করা যাবে না।');
        }
        $left = array_column(self::exchangeable($sale), null, 'i');
        $gone = self::returned($sale);
        $lines = [];
        foreach ($returns as $r) {
            $n = (int) ($r['i'] ?? -1);
            $qty = (int) ($r['qty'] ?? 0);
            if ($qty < 1) {
                continue;
            }
            if (!isset($left[$n]) || $qty > $left[$n]['left'] || isset($lines[$n])) {
                throw new \DomainException('এত কপি ফেরত নেওয়া যাবে না।');
            }
            $item = $sale->items_json[$n];
            // only copies the count knew about go back on it
            $took = (int) ($item['taken'] ?? max(0, (int) $item['quantity'] - (int) ($item['uncounted'] ?? 0)));
            $back = max(0, min($qty, $took - ($gone[$n] ?? 0)));
            $place = array_key_exists('place', $item) ? $item['place'] : $sale->register?->stallLocationId();
            if (!empty($item['id'])) {
                self::giveBack((int) $item['id'], $back, $place, 'বই বদল, বিল ' . $sale->receipt_no, $sale->id);
            }
            $lines[$n] = ['id' => $item['id'] ?? null, 'title' => $item['title'] ?? '', 'price' => $left[$n]['each'], 'quantity' => -$qty, 'total' => -round($left[$n]['each'] * $qty, 2),
                'taken' => -$back, 'place' => $place, 'returned' => true, 'of' => $n];
        }
        if (!$lines) {
            throw new \DomainException('কোন বই ফেরত নিলেন বাছুন।');
        }

        return array_values($lines);
    }

    /* ---------------- cancel, hand over ---------------- */

    /** Cancels a bill: its copies go back on the shelf and its cash leaves the drawer. Returns the books touched. */
    public static function void(int $id, string $reason): array
    {
        return DB::transaction(function () use ($id, $reason) {
            $sale = PosSale::with('register')->lockForUpdate()->findOrFail($id);   // two clicks return the copies once
            if ($sale->isVoided()) {
                throw new \DomainException('এই বিল আগেই বাতিল হয়েছে।');
            }
            if (FairStall::ready() && ($next = PosSale::where('exchange_of', $id)->where('status', '<>', 'voided')->value('receipt_no'))) {
                throw new \DomainException("এই বিলের বই বদল হয়েছে। আগে বদলের বিল {$next} বাতিল করুন।");
            }
            $ids = [];
            $stall = $sale->register?->stallLocationId();   // copies go back to the shelf they left
            foreach ((array) $sale->items_json as $item) {
                if (!empty($item['id'])) {
                    // only what the sale took: copies the count did not know about must not appear now
                    $back = (int) ($item['taken'] ?? max(0, (int) ($item['quantity'] ?? 1) - (int) ($item['uncounted'] ?? 0)));
                    self::giveBack((int) $item['id'], $back, array_key_exists('place', $item) ? $item['place'] : $stall, 'POS বিল বাতিল ' . $sale->receipt_no, $sale->id);
                    $ids[] = (int) $item['id'];
                }
            }
            if ((float) $sale->paid_cash != 0.0 && ($drawer = self::drawer($sale->register))) {
                $drawer->update(['current_cash' => max(0.0, round((float) $drawer->current_cash - (float) $sale->paid_cash, 2))]);
            }
            $sale->update(['status' => 'voided', 'voided_by' => auth()->id(), 'voided_at' => now(), 'void_reason' => mb_substr($reason, 0, 250)]);
            SellerMoney::syncPos($sale);   // nobody earns on it any more
            app(\App\Services\AdminAccessService::class)->log('pos_sale_void', "Bill #{$sale->receipt_no} voided and stock restored. Reason: {$reason}");

            return $ids;
        });
    }

    /** Where cash given back today comes from: the register itself, or the one open now at the same place once it has been counted. */
    private static function drawer(?PosRegister $register): ?PosRegister
    {
        if (!$register || $register->isOpen() || $register->closing_cash === null) {
            return $register ? PosRegister::lockForUpdate()->find($register->id) : null;
        }

        return PosRegister::where('status', 'open')->where('location_id', $register->location_id)->when(!$register->location_id, fn ($q) => $q->where('name', $register->name))->lockForUpdate()->latest('id')->first();
    }

    /** The pre-ordered copies are handed over (from $place, or the warehouse), or that was a mistake. */
    public static function deliver(int $id, bool $undo, ?int $place, bool $strict, ?string $day = null): PosSale
    {
        return DB::transaction(function () use ($id, $undo, $place, $strict, $day) {
            $sale = PosSale::lockForUpdate()->findOrFail($id);
            if ($sale->isVoided() || !$sale->is_preorder) {
                throw new \DomainException('এটি চালু প্রি-অর্ডার নয়।');
            }
            if ((bool) $sale->delivered_on === !$undo) {
                throw new \DomainException($undo ? 'ডেলিভারি লেখা ছিল না।' : 'ডেলিভারি আগেই লেখা হয়েছে।');
            }
            if ($undo && self::returned($sale)) {
                throw new \DomainException('এই বিলের বই বদল হয়েছে, ডেলিভারি ফেরানো যাবে না।');
            }
            $lines = (array) $sale->items_json;
            foreach ($lines as $n => $i) {
                if (empty($i['preorder']) || empty($i['id'])) {
                    continue;
                }
                if ($undo) {
                    self::giveBack((int) $i['id'], (int) ($i['taken'] ?? 0), $i['place'] ?? null, 'প্রি-অর্ডার ডেলিভারি ফেরানো ' . $sale->receipt_no, $id);
                    $lines[$n]['taken'] = 0;
                    unset($lines[$n]['place']);
                    continue;
                }
                $book = Book::withoutGlobalScopes()->lockForUpdate()->find($i['id']);
                if ($strict && $place && (FairStall::shelf($place, [(int) $i['id']])[(int) $i['id']] ?? 0) < (int) $i['quantity']) {
                    throw new \DomainException("‘{$i['title']}’ এখনো স্টলে আসেনি।");
                }
                $lines[$n]['taken'] = $book ? self::take($book, (int) $i['quantity'], $place, 'প্রি-অর্ডার ডেলিভারি ' . $sale->receipt_no, $id) : 0;
                $lines[$n]['place'] = $place;
            }
            $sale->forceFill(['items_json' => $lines, 'delivered_on' => $undo ? null : ($day ?? today()->toDateString())])->save();
            SellerMoney::syncPos($sale);   // the commission comes with the books

            return $sale;
        });
    }

    /* ---------------- news for the administrator ---------------- */

    /** A bill sold far below the shop's price by somebody who is not the administrator. */
    public static function watchDiscount(PosSale $sale, ?User $by): void
    {
        $limit = (float) PosTerminal::settings()['alert_discount'];
        $sold = array_filter((array) $sale->items_json, fn ($i) => (int) ($i['quantity'] ?? 0) > 0);
        $asked = array_sum(array_map(fn ($i) => (float) ($i['list_price'] ?? $i['price'] ?? 0) * (int) $i['quantity'], $sold));
        $got = array_sum(array_map(fn ($i) => (float) ($i['total'] ?? 0), $sold)) - (float) $sale->discount;
        if ($limit <= 0 || $asked <= 0 || $by?->isAdmin() || ($off = (1 - $got / $asked) * 100) <= $limit + 0.01) {
            return;
        }
        AdminNotice::tell('discount', ($by?->name ?? 'কাউন্টার') . ' বিল ' . $sale->receipt_no . '-এ ' . Bn::num($off, 1) . '% ছাড় দিয়েছেন (৳' . Bn::num($asked) . ' থেকে ৳' . Bn::num($got) . ')।',
            route('admin.pos.receipt', $sale->id, false), 'discount:' . $sale->id);
    }
}
