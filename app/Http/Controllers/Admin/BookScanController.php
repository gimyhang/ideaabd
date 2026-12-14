<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BanglaText;
use App\Support\BookSearch;
use App\Support\CoverSignature;
use App\Support\PosTerminal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Modules\Book\Models\Book;

/**
 * "Which book is this?" — point the phone at a cover (or its barcode, or type a name) and see the
 * price and the stock. Covers are matched in the browser against small fingerprints of every cover
 * (App\Support\CoverSignature), so a match takes no round trip; only the details are fetched.
 */
class BookScanController extends Controller
{
    public function page(Request $request): View
    {
        return view('admin.books.scan', [
            'embed' => $request->boolean('embed'),
        ]);
    }

    /** Every fingerprint: [[id, sig], …]. Small enough to keep in the browser (≈ 340 bytes a book). */
    public function index(): JsonResponse
    {
        $items = Book::query()
            ->whereNotNull('cover_sig')->where('cover_sig', '!=', '')
            ->orderBy('id')
            ->get(['id', 'cover_sig'])
            ->map(fn ($b) => [(int) $b->id, $b->cover_sig])
            ->values();

        return response()->json([
            'items'     => $items,
            'remaining' => CoverSignature::staleQuery()->count(),
            'version'   => md5($items->count() . '|' . (string) Book::max('updated_at')),
        ]);
    }

    /** Make the missing fingerprints, a batch at a time (the page calls this until nothing is left). */
    public function build(): JsonResponse
    {
        @set_time_limit(120);

        return response()->json(CoverSignature::build(80));
    }

    /**
     * Details for the books a match found (ids, best first), for a scanned code (ISBN / SKU / serial),
     * or for a typed name.
     */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids'  => 'nullable|string|max:200',
            'code' => 'nullable|string|max:60',
            'q'    => 'nullable|string|max:120',
        ]);

        $query = Book::query()->with(['publisher:id,name']);
        $order = [];

        if (! empty($data['ids'])) {
            $order = array_values(array_unique(array_filter(array_map('intval', explode(',', $data['ids'])))));
            $order = array_slice($order, 0, 12);
            $query->whereIn('id', $order ?: [0]);
        } elseif (! empty($data['code'])) {
            $code = preg_replace('/[\s-]+/', '', BanglaText::fold($data['code']));
            $query->where(function ($w) use ($code) {
                $w->whereRaw("REPLACE(REPLACE(COALESCE(isbn, ''), '-', ''), ' ', '') = ?", [$code])
                    ->orWhere('sku', $code)
                    ->orWhere('idea_serial_no', $code);
            })->limit(10);
        } elseif (! empty($data['q'])) {
            BookSearch::search($query, $data['q']);
            BookSearch::byRelevance($query, $data['q']);
            $query->limit(10);
        } else {
            return response()->json(['books' => []]);
        }

        $books = $query->get();
        if ($order) {
            $pos = array_flip($order);
            $books = $books->sortBy(fn ($b) => $pos[$b->id] ?? 999)->values();
        }

        $places = $this->placesFor($books->pluck('id')->all());

        return response()->json([
            'books' => $books->map(fn (Book $b) => $this->present($b, $places[$b->id] ?? []))->values(),
        ]);
    }

    private function present(Book $b, array $places): array
    {
        $regular = (float) $b->price;
        $selling = PosTerminal::unitPrice($b);

        return [
            'id'        => $b->id,
            'title'     => $b->title,
            'title_en'  => $b->title_en,
            'author'    => $b->author_name,
            'publisher' => $b->publisher?->name,
            'isbn'      => $b->isbn,
            'code'      => $b->idea_serial_no ?: $b->sku,
            'price'     => $regular,
            'selling'   => $selling,
            'hardcover' => (float) $b->hardcover_price > 0 ? (float) ($b->hardcover_discount_price ?: $b->hardcover_price) : null,
            'stock'     => (int) $b->stock_quantity,
            'places'    => $places,
            'cover'     => $b->cover_url,
            'active'    => (bool) ($b->is_active ?? true),
            'edit'      => route('admin.content.edit', ['type' => 'books', 'id' => $b->id]),
        ];
    }

    /** Stock by place (warehouse, showroom, stall …) where the inventory module counts it. */
    private function placesFor(array $ids): array
    {
        if (! $ids || ! Schema::hasTable('inventories') || ! Schema::hasTable('locations')) {
            return [];
        }
        $rows = \DB::table('inventories')
            ->join('locations', 'locations.id', '=', 'inventories.location_id')
            ->whereIn('inventories.book_id', $ids)
            ->where('inventories.quantity', '!=', 0)
            ->orderBy('locations.name')
            ->get(['inventories.book_id', 'locations.name', 'inventories.quantity', 'inventories.shelf_location']);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->book_id][] = ['name' => $r->name, 'qty' => (int) $r->quantity, 'shelf' => $r->shelf_location];
        }

        return $out;
    }
}
