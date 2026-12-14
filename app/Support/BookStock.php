<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Modules\Book\Models\Book;

/**
 * One place that moves a book's stock: the book's own count (what the shop, the POS and the site
 * read) and, beside it, the central warehouse row with a movement log line (what admin/inventory
 * shows). The count never goes below zero — copies the system did not know about can still be sold.
 */
final class BookStock
{
    /** Returns the change really made (a sale of 5 from a stock of 3 takes 3). */
    public static function move(int $bookId, int $delta, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null): int
    {
        if ($delta === 0) {
            return 0;
        }
        $book = Book::lockForUpdate()->find($bookId);
        if (! $book) {
            return 0;
        }
        $before = (int) $book->stock_quantity;
        $after = max(0, $before + $delta);
        $real = $after - $before;
        if ($real !== 0) {
            Book::whereKey($bookId)->update(['stock_quantity' => $after]);
        }
        self::mirror($bookId, $delta, $type, $refType, $refId, $note);

        return $real;
    }

    /**
     * Only the warehouse side, for code that already changed books.stock_quantity itself.
     * With a location (a book-fair stall): copies come out of / go back to that place; a sale of more
     * than the stall holds takes the rest from the central warehouse, so the places still add up.
     */
    public static function mirror(int $bookId, int $delta, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null, ?int $locationId = null): void
    {
        if ($delta === 0 || ! class_exists(\Modules\Inventory\Services\InventoryService::class)) {
            return;
        }
        try {
            $service = app(\Modules\Inventory\Services\InventoryService::class);
            if ($locationId) {
                $here = (int) \Modules\Inventory\Models\Inventory::where('book_id', $bookId)->where('location_id', $locationId)->value('quantity');
                $atStall = $delta > 0 ? $delta : -min(-$delta, max(0, $here));
                if ($atStall !== 0) {
                    $service->mirrorBookStock($bookId, $atStall, $type, $refType, $refId, $note, auth()->id(), $locationId);
                }
                $delta -= $atStall;
                if ($delta === 0) {
                    return;
                }
            }
            $service->mirrorBookStock($bookId, $delta, $type, $refType, $refId, $note, auth()->id());
        } catch (\Throwable $e) {
            Log::warning("Stock mirror failed ({$type} {$refType}#{$refId}): " . $e->getMessage());
        }
    }

    /** book id => copies at one place, for the counter's cards. */
    public static function at(int $locationId, ?array $bookIds = null): array
    {
        if (! class_exists(\Modules\Inventory\Models\Inventory::class)) {
            return [];
        }
        $q = \Modules\Inventory\Models\Inventory::where('location_id', $locationId);
        if ($bookIds !== null) {
            $q->whereIn('book_id', $bookIds ?: [0]);
        }

        return $q->pluck('quantity', 'book_id')->map(fn ($v) => (int) $v)->all();
    }
}
