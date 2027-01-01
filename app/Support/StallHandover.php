<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminNotice;
use App\Models\PosPosting;
use App\Models\SellerNotice;
use App\Models\StallDelivery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Services\InventoryService;

/**
 * Copies on their way to a fair stall. They can be sold at once; the seller counts them and says what came. When the count
 * differs, only the administrator changes the stock. One open delivery per stall: later copies join it until it is counted.
 */
final class StallHandover
{
    public static function ready(): bool
    {
        return FairStall::ready() && SchemaCache::has('stall_deliveries');
    }

    /* ---------------- moving copies ---------------- */

    /**
     * Moves copies between the online stock and a stall: book id => copies to the stall, below zero back to the warehouse.
     * The shop's count does not change. Call inside a transaction.
     *
     * @return array{0: array<int,int>, 1: array<int,int>} sent and returned, by book
     */
    public static function move(Location $place, array $moves): array
    {
        $service = app(InventoryService::class);
        $central = $service->ensureCentralWarehouse();
        $ids = array_keys($moves);
        $books = Book::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id', 'title', 'stock_quantity'])->keyBy('id');
        $here = Inventory::where('location_id', $place->id)->whereIn('book_id', $ids)->lockForUpdate()->pluck('quantity', 'book_id');
        $away = Inventory::where('location_id', '<>', $central->id)->whereIn('book_id', $ids)->groupBy('book_id')->selectRaw('book_id, SUM(quantity) AS n')->pluck('n', 'book_id');
        $send = $back = $short = [];
        foreach ($books as $id => $book) {
            $move = (int) $moves[$id];
            $now = (int) ($here[$id] ?? 0);
            $free = max(0, (int) $book->stock_quantity - (int) ($away[$id] ?? 0));
            if ($move > $free) {
                $short[] = "‘{$book->title}’ আর " . Bn::num($free) . ' কপি পাঠানো যায়';
            } elseif ($move > 0) {
                $send[$id] = $move;
            } elseif ($move < 0 && $now > 0) {
                $back[$id] = min(-$move, $now);
            }
        }
        if ($short) {
            throw new \DomainException('অনলাইন স্টকে এত কপি নেই: ' . implode(', ', array_slice($short, 0, 5)) . (count($short) > 5 ? ' …' : '') . '। আগে বইয়ের মোট স্টক বাড়ান।');
        }
        $lines = fn (array $list) => array_map(fn ($id, $n) => ['book_id' => $id, 'quantity' => $n], array_keys($list), $list);
        if ($send) {
            self::fillWarehouse(array_keys($send), $central);
            $service->receiveTransfer($service->createTransfer($central->id, $place->id, $lines($send), 'স্টলে পাঠানো: ' . $place->name, auth()->id())->id, null, auth()->id());
        }
        if ($back) {
            $service->receiveTransfer($service->createTransfer($place->id, $central->id, $lines($back), 'স্টল থেকে ফেরত: ' . $place->name, auth()->id())->id, null, auth()->id());
        }

        return [$send, $back];
    }

    /** The warehouse row of a book is what the shop has and no other place holds; older books may lack a row or lag behind. */
    private static function fillWarehouse(array $ids, Location $central): void
    {
        foreach (Book::withTrashed()->whereIn('id', $ids)->lockForUpdate()->get(['id', 'stock_quantity']) as $book) {
            $rows = Inventory::where('book_id', $book->id)->lockForUpdate()->get();
            $missing = (int) $book->stock_quantity - (int) $rows->sum('quantity');
            if ($missing > 0) {
                app(InventoryService::class)->mirrorBookStock($book->id, $missing, 'adjustment_in', 'OpeningBalance', null, 'মোট স্টকের সঙ্গে মেলানো', auth()->id(), $central->id);
            }
        }
    }

    /* ---------------- telling and counting ---------------- */

    /** Copies lie on the stall now: they wait for the seller's count, and the sellers hear of them. Call after the stock has moved. */
    public static function sent(Location $place, array $copies): void
    {
        $copies = array_filter(array_map('intval', $copies), fn ($n) => $n > 0);
        if (!$copies) {
            return;
        }
        if (self::ready()) {
            DB::transaction(function () use ($place, $copies) {
                Location::whereKey($place->id)->lockForUpdate()->value('id');
                $delivery = StallDelivery::where('location_id', $place->id)->where('status', 'waiting')->first() ?? StallDelivery::create(['location_id' => $place->id, 'sent_by' => auth()->id()]);
                $titles = Book::withTrashed()->whereIn('id', array_keys($copies))->pluck('title', 'id');
                foreach ($copies as $id => $n) {
                    $item = $delivery->items()->firstOrCreate(['book_id' => $id], ['title' => mb_substr((string) ($titles[$id] ?? '#' . $id), 0, 255), 'sent' => 0]);
                    $item->increment('sent', $n);
                }
            });
        }
        rescue(function () use ($place, $copies) {
            $here = array_sum(FairStall::shelf($place->id));
            foreach (PosPosting::where('location_id', $place->id)->whereDate('to_on', '>=', today())->distinct()->pluck('user_id') as $id) {
                SellerNotice::tell((int) $id, "“{$place->name}” স্টলে " . Bn::num(array_sum($copies)) . ' কপি বই এসেছে, গুনে বুঝে নিন। এখন স্টলে মোট ' . Bn::num($here) . ' কপি।', '/admin/pos/my-stall');
            }
        });
    }

    /** Copies taken back before they were counted are no longer waited for. */
    public static function takenBack(int $placeId, array $copies): void
    {
        if (!$copies || !self::ready()) {
            return;
        }
        DB::transaction(function () use ($placeId, $copies) {
            Location::whereKey($placeId)->lockForUpdate()->value('id');
            $delivery = self::waiting($placeId);
            foreach ($delivery?->items ?? [] as $item) {
                if ($n = (int) ($copies[$item->book_id] ?? 0)) {
                    $item->sent > $n ? $item->decrement('sent', $n) : $item->delete();
                }
            }
            if ($delivery && !$delivery->items()->exists()) {
                $delivery->delete();
            }
        });
    }

    public static function waiting(int $placeId): ?StallDelivery
    {
        return self::ready() ? StallDelivery::where('location_id', $placeId)->where('status', 'waiting')->with(['items' => fn ($q) => $q->orderBy('title')])->first() : null;
    }

    /** For the administrator: not counted yet, differing, and the last ones counted. */
    public static function recent(int $placeId): Collection
    {
        return self::ready() ? StallDelivery::where('location_id', $placeId)->with(['items' => fn ($q) => $q->orderBy('title'), 'taker:id,name'])
            ->orderByRaw("CASE status WHEN 'differs' THEN 0 WHEN 'waiting' THEN 1 ELSE 2 END")->orderByDesc('id')->limit(12)->get() : collect();
    }

    /** The seller has counted. $seen: item id => copies the page showed as sent. Returns true when everything was there. */
    public static function take(StallDelivery $delivery, array $got, array $seen, ?string $note, int $userId): bool
    {
        $ok = DB::transaction(function () use ($delivery, $got, $seen, $note, $userId) {
            Location::whereKey($delivery->location_id)->lockForUpdate()->value('id');
            $row = StallDelivery::with('items')->lockForUpdate()->find($delivery->id);
            if (!$row || $row->status !== 'waiting') {
                throw new \DomainException('এই বইগুলো আগেই বুঝে নেওয়া হয়েছে।');
            }
            $ok = true;
            foreach ($row->items as $item) {
                if (!isset($got[$item->id]) || (int) ($seen[$item->id] ?? -1) !== $item->sent) {
                    throw new \DomainException('এর মধ্যে তালিকা বদলেছে। আবার গুনে দেখুন।');
                }
                $item->update(['got' => (int) $got[$item->id]]);
                $ok = $ok && $item->got === $item->sent;
            }
            $row->update(['status' => $ok ? 'ok' : 'differs', 'note' => $note, 'taken_by' => $userId, 'taken_at' => now()]);

            return $ok;
        });
        $row = $delivery->fresh(['items', 'stall', 'taker']);
        $sent = $row->items->sum('sent');
        $who = $row->taker?->name ?? 'সেলার';
        AdminNotice::tell('delivery', $ok ? "{$who} “{$row->stall?->name}” স্টলে " . Bn::num($sent) . ' কপি বুঝে পেয়েছেন।'
            : "{$who} “{$row->stall?->name}” স্টলে " . Bn::num($sent) . ' কপির জায়গায় ' . Bn::num($row->items->sum('got')) . ' কপি পেয়েছেন। মিলিয়ে দিন।', FairStall::link($row->location_id) . '#handover', 'delivery:' . $row->id);

        return $ok;
    }

    /** The administrator ends a difference: the stall's stock follows the seller's count ($follow), or stays as it was sent. */
    public static function settle(StallDelivery $delivery, bool $follow): void
    {
        DB::transaction(function () use ($delivery, $follow) {
            $row = StallDelivery::with(['items', 'stall'])->lockForUpdate()->findOrFail($delivery->id);
            if ($row->status !== 'differs') {
                throw new \DomainException('এটি আগেই মেলানো হয়েছে।');
            }
            $moves = $row->items->mapWithKeys(fn ($i) => [$i->book_id => $i->got - $i->sent])->filter()->all();
            if ($follow) {
                [, $back] = self::move($row->stall, $moves);
                foreach ($moves as $id => $n) {
                    if ($n < 0 && ($back[$id] ?? 0) < -$n) {
                        throw new \DomainException('‘' . $row->items->firstWhere('book_id', $id)->title . '’ বইয়ের এত কপি স্টলের হিসাবে আর নেই। “যা পাঠিয়েছি তা-ই থাক” চাপুন, তারপর নিচের তালিকায় সংখ্যা ঠিক করুন।');
                    }
                }
            }
            $row->update(['status' => 'settled', 'settled_by' => auth()->id()]);
        });
    }
}
