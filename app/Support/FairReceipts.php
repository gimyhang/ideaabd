<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\FairReceipt;
use App\Models\PosSale;
use App\Models\PublisherPurchase;
use App\Models\PublisherPurchaseItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Services\InventoryService;
use Modules\Publisher\Models\Publisher;

/**
 * Books other publishers hand over at a fair stall, sold by us as distributor. The copies join the shop's one count and the
 * stall's shelf together. What was sold is read from the stall's own bills: the copies handed over first are sold first, and a
 * bill made before the books came does not count. Sold copies are billed as a supplier bill, so the money is kept in one place.
 */
final class FairReceipts
{
    public static function ready(): bool
    {
        return FairStall::ready() && SchemaCache::has('fair_receipts') && SchemaCache::hasColumn('publisher_purchases', 'fair_receipt_id');
    }

    /* ---------------- figures ---------------- */

    /**
     * The receipts of a stall, newest first. Each item carries sold, billed, unbilled and left; each receipt their sums in "sum".
     *
     * @return Collection<int, FairReceipt>
     */
    public static function of(int $locationId): Collection
    {
        if (!self::ready()) {
            return collect();
        }
        $receipts = FairReceipt::where('location_id', $locationId)->with(['items', 'bills.items'])->orderBy('created_at')->orderBy('id')->get();
        if ($receipts->isEmpty()) {
            return $receipts;
        }
        $lots = [];
        foreach ($receipts as $r) {
            foreach ($r->items as $i) {
                $i->sold = 0;
                $lots[$i->book_id][] = (object) ['item' => $i, 'at' => $r->created_at->getTimestamp()];
            }
        }
        foreach (self::events($locationId, $receipts->first()->created_at, array_keys($lots)) as [$at, $book, $copies]) {
            if ($copies > 0) {
                foreach ($lots[$book] as $lot) {
                    $take = $lot->at <= $at ? min($copies, max(0, $lot->item->quantity - $lot->item->returned - $lot->item->sold)) : 0;
                    $lot->item->sold += $take;
                    $copies -= $take;
                }
                continue;
            }
            // a customer brought copies back
            foreach (array_reverse($lots[$book]) as $lot) {
                $take = min(-$copies, $lot->item->sold);
                $lot->item->sold -= $take;
                $copies += $take;
            }
        }
        foreach ($receipts as $r) {
            $billed = $r->bills->flatMap->items->groupBy('book_id')->map->sum('quantity');
            foreach ($r->items as $i) {
                $i->billed = (int) ($billed[$i->book_id] ?? 0);
                $i->unbilled = max(0, $i->sold - $i->billed);
                $i->left = max(0, $i->quantity - $i->returned - max($i->sold, $i->billed));
            }
            $r->sum = [
                'copies' => $r->items->sum('quantity'), 'sold' => $r->items->sum('sold'), 'returned' => $r->items->sum('returned'), 'left' => $r->items->sum('left'),
                'unbilled' => $r->items->sum('unbilled'), 'owed' => round($r->items->sum(fn ($i) => $i->unbilled * $i->net), 2),
                'billed' => round((float) $r->bills->sum('grand_total'), 2), 'paid' => round((float) $r->bills->sum('paid_amount'), 2), 'due' => round((float) $r->bills->sum('due_amount'), 2),
            ];
        }

        return $receipts->reverse()->values();
    }

    public static function one(FairReceipt $receipt): FairReceipt
    {
        return self::of($receipt->location_id)->firstWhere('id', $receipt->id);
    }

    /** Copies sold (above zero) and brought back (below zero) at the stall since a moment, in order: [time, book id, copies]. */
    private static function events(int $locationId, $since, array $bookIds): array
    {
        $books = array_flip($bookIds);
        $out = [];
        FairStall::salesAt(PosSale::query(), $locationId)->where('status', '<>', 'voided')
            ->where(fn ($q) => $q->where('created_at', '>=', $since)->orWhereDate('delivered_on', '>=', $since->toDateString()))
            ->select(['id', 'items_json', 'created_at', 'delivered_on', 'updated_at'])->chunkById(500, function ($sales) use (&$out, $books) {
                foreach ($sales as $sale) {
                    foreach ((array) $sale->items_json as $i) {
                        $id = (int) ($i['id'] ?? 0);
                        $waits = !empty($i['preorder']);
                        if (!isset($books[$id]) || ($waits && !$sale->delivered_on)) {
                            continue;
                        }
                        // a pre-order leaves the stall on the day it is handed over
                        $at = $waits ? max($sale->created_at->getTimestamp(), \Illuminate\Support\Carbon::parse($sale->delivered_on)->endOfDay()->getTimestamp()) : $sale->created_at->getTimestamp();
                        $out[] = [$at, $id, (int) ($i['quantity'] ?? 0)];
                    }
                }
            });
        usort($out, fn ($a, $b) => $a[0] <=> $b[0]);

        return $out;
    }

    /* ---------------- books come and go ---------------- */

    /** $lines: book_id, or title with author, publisher and price; and quantity. */
    public static function receive(Location $stall, array $data, array $lines): FairReceipt
    {
        return DB::transaction(function () use ($stall, $data, $lines) {
            $giver = trim(preg_replace('/\s+/u', ' ', $data['giver_name']));
            $receipt = FairReceipt::create([
                'receipt_no' => self::number('FR', fn ($no) => FairReceipt::where('receipt_no', $no)->exists()), 'location_id' => $stall->id,
                'publisher_id' => SameNames::find('publisher', $giver)?->id, 'giver_name' => $giver, 'giver_phone' => $data['giver_phone'] ?? null,
                'commission' => (float) $data['commission'], 'received_on' => $data['received_on'], 'note' => $data['note'] ?? null, 'submit_key' => $data['submit_key'], 'created_by' => auth()->id(),
            ]);
            $items = [];
            foreach ($lines as $line) {
                $book = self::book($line, $receipt);
                $price = (float) $book->active_regular_price;
                $items[$book->id] ??= ['book_id' => $book->id, 'title' => mb_substr((string) $book->title, 0, 255), 'price' => $price, 'net' => self::net($price, $receipt->commission), 'quantity' => 0];
                $items[$book->id]['quantity'] += (int) $line['quantity'];
            }
            ksort($items);   // books are locked in one order
            foreach ($items as $item) {
                $receipt->items()->create($item);
                self::count($item['book_id'], $item['quantity']);
                app(InventoryService::class)->mirrorBookStock($item['book_id'], $item['quantity'], 'purchase_in', 'FairReceipt', $receipt->id, "পরিবেশক হিসেবে গ্রহণ: {$giver}, {$receipt->receipt_no}", auth()->id(), $stall->id);
            }

            return $receipt;
        });
    }

    /** Unsold copies go back to the giver. $back: item id => copies; $seen: item id => what the page showed as left. Returns the copies. */
    public static function giveBack(FairReceipt $receipt, array $back, array $seen): int
    {
        return DB::transaction(function () use ($receipt, $back, $seen) {
            FairReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $n = 0;
            $gone = [];
            foreach (self::one($receipt)->items->sortBy('book_id') as $item) {
                $copies = (int) ($back[$item->id] ?? 0);
                if ($copies < 1) {
                    continue;
                }
                if ((int) ($seen[$item->id] ?? -1) !== $item->left) {
                    throw new \DomainException("‘{$item->title}’ বইয়ের সংখ্যা এর মধ্যে বদলেছে। আবার দেখে লিখুন।");
                }
                if ($copies > $item->left) {
                    throw new \DomainException("‘{$item->title}’ আর " . Bn::num($item->left) . ' কপি বাকি আছে।');
                }
                self::takeOut($receipt, $item, $copies, 'ফেরত দেওয়া');
                $receipt->items()->whereKey($item->id)->increment('returned', $copies);
                $n += $copies;
                $gone[$item->book_id] = $copies;
            }
            StallHandover::takenBack($receipt->location_id, $gone);

            return $n;
        });
    }

    /** A receipt written by mistake: only while nothing of it was sold, billed or given back. */
    public static function remove(FairReceipt $receipt): void
    {
        DB::transaction(function () use ($receipt) {
            FairReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $now = self::one($receipt);
            if ($now->sum['sold'] || $now->sum['returned'] || $now->bills->isNotEmpty()) {
                throw new \DomainException('এই চালানের বই বিক্রি, ফেরত বা বিল হয়েছে, তাই মোছা যাবে না। বাকি কপি ফেরত লিখুন।');
            }
            foreach ($now->items->sortBy('book_id') as $item) {
                self::takeOut($receipt, $item, $item->quantity, 'চালান মোছা');
            }
            StallHandover::takenBack($receipt->location_id, $now->items->pluck('quantity', 'book_id')->all());
            $receipt->items()->delete();
            $receipt->delete();
        });
    }

    private static function takeOut(FairReceipt $receipt, $item, int $copies, string $why): void
    {
        self::count($item->book_id, -$copies);
        // from the stall first, the rest from the warehouse where unsold books may have gone already
        BookStock::mirror($item->book_id, -$copies, 'purchase_reversal', 'FairReceipt', $receipt->id, "{$why}: {$receipt->giver_name}, {$receipt->receipt_no}", $receipt->location_id);
    }

    /** The shop's own count of a book, with its in-stock mark. */
    private static function count(int $bookId, int $delta): void
    {
        $book = Book::withTrashed()->lockForUpdate()->findOrFail($bookId);
        if ((int) $book->stock_quantity + $delta < 0) {
            throw new \DomainException("‘{$book->title}’ এত কপি আর স্টকে নেই।");
        }
        $book->stock_quantity = (int) $book->stock_quantity + $delta;
        if ($book->stock_status !== 'pre_order' || $book->stock_quantity > 0) {
            $book->stock_status = $book->stock_quantity > 0 ? 'in_stock' : 'out_of_stock';
        }
        $book->save();
    }

    /* ---------------- money ---------------- */

    /** The sold copies not billed yet become a supplier bill; it is paid and kept with the other supplier bills. */
    public static function bill(FairReceipt $receipt): PublisherPurchase
    {
        return DB::transaction(function () use ($receipt) {
            FairReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $now = self::one($receipt);
            if ($now->sum['unbilled'] < 1) {
                throw new \DomainException('বিল করার মতো বিক্রি হওয়া কপি নেই।');
            }
            $bill = PublisherPurchase::create([
                'purchase_no' => self::number('FB', fn ($no) => PublisherPurchase::withTrashed()->where('purchase_no', $no)->exists()), 'purchase_category' => 'books', 'publisher_memo_no' => $receipt->receipt_no,
                'publisher_id' => $receipt->publisher_id, 'supplier_name' => $receipt->giver_name, 'vendor_name' => $receipt->giver_name, 'vendor_phone' => $receipt->giver_phone,
                'purchase_date' => today()->toDateString(), 'payment_type' => 'credit', 'installment_count' => 1, 'notes' => "বইমেলায় বিক্রি হওয়া কপি, চালান {$receipt->receipt_no}", 'created_by' => auth()->id(),
                'fair_receipt_id' => $receipt->id,
            ]);
            foreach ($now->items->where('unbilled', '>', 0) as $i) {
                PublisherPurchaseItem::create(['purchase_id' => $bill->id, 'item_type' => 'book', 'item_name' => $i->title, 'unit' => 'কপি', 'book_id' => $i->book_id, 'book_title' => $i->title, 'quantity' => $i->unbilled,
                    'mrp_price' => $i->price, 'purchase_commission_percent' => $receipt->commission, 'unit_cost_price' => $i->net, 'unit_sale_price' => $i->price, 'subtotal' => round($i->unbilled * $i->net, 2)]);
            }
            $bill->recalculate();
            $bill->useAdvance();

            return $bill;
        });
    }

    public static function net(float $price, float $commission): float
    {
        return round($price * (100 - $commission) / 100, 2);
    }

    /* ---------------- books ---------------- */

    /** The shop's book a line means; a title the shop has never had is added under its publisher. */
    private static function book(array $line, FairReceipt $receipt): Book
    {
        $price = round((float) ($line['price'] ?? 0), 2);
        $book = !empty($line['book_id']) ? PosTerminal::shelf()->find((int) $line['book_id']) : null;
        if (!empty($line['book_id']) && !$book) {
            throw new \DomainException('তালিকার একটি বই আর পাওয়া যাচ্ছে না। সেটি সরিয়ে আবার বাছুন।');
        }
        if (!$book) {
            $title = trim((string) $line['title']);
            $publisher = self::publisher(trim((string) ($line['publisher'] ?? '')) ?: $receipt->giver_name, $receipt);
            $author = trim((string) ($line['author'] ?? ''));
            $book = PosTerminal::shelf()->where('title', $title)->where('publisher_id', $publisher->id)->when($author !== '', fn ($q) => $q->where('author_name', $author))->first();
            if (!$book) {
                if ($price <= 0) {
                    throw new \DomainException("‘{$title}’ বইয়ের দাম লিখুন।");
                }

                return Book::create(['title' => $title, 'slug' => self::slug($title, 'book', fn ($s) => Book::withTrashed()->where('slug', $s)->exists()), 'publisher_id' => $publisher->id, 'author_name' => $author ?: null, 'format' => 'printed',
                    'price' => $price, 'cost_price' => self::net($price, $receipt->commission), 'stock_quantity' => 0, 'stock_status' => 'out_of_stock', 'is_active' => true]);
            }
        }
        if ($book->is_idea_prokashon) {
            throw new \DomainException("‘{$book->title}’ আইডিয়া প্রকাশনের বই। এটি স্টলের তালিকা থেকে পাঠান।");
        }
        if ((float) $book->active_regular_price <= 0) {
            if ($price <= 0) {
                throw new \DomainException("‘{$book->title}’ বইয়ের দাম লিখুন।");
            }
            $book->update(['price' => $price]);
        }

        return $book;
    }

    private static function publisher(string $name, FairReceipt $receipt): Publisher
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $own = $name === $receipt->giver_name;
        $publisher = SameNames::find('publisher', $name)
            ?? Publisher::create(['name' => $name, 'slug' => self::slug($name, 'publisher', fn ($s) => Publisher::withTrashed()->where('slug', $s)->exists()), 'phone' => $own ? $receipt->giver_phone : null, 'is_active' => true]);
        if ((int) $publisher->id === PosTerminal::OWN_PUBLISHER) {
            throw new \DomainException('আইডিয়া প্রকাশনের বই এখানে নয়, স্টলের তালিকা থেকে পাঠান।');
        }
        if ($own && !$receipt->publisher_id) {
            $receipt->update(['publisher_id' => $publisher->id]);
        }

        return $publisher;
    }

    private static function slug(string $text, string $else, \Closure $taken): string
    {
        $base = mb_substr(Str::slug($text), 0, 150) ?: $else . '-' . Str::lower(Str::random(8));
        for ($slug = $base, $n = 2; $taken($slug); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private static function number(string $prefix, \Closure $taken): string
    {
        do {
            $no = $prefix . '-' . now()->format('Ymd') . '-' . random_int(1000, 9999);
        } while ($taken($no));

        return $no;
    }
}
