<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublisherPurchase;
use App\Models\PublisherPurchaseItem;
use App\Models\PublisherPayment;
use Modules\Publisher\Models\Publisher;
use Modules\Book\Models\Book;
use Modules\Book\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;

class PublisherPurchaseController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    /**
     * List all purchases (Separated into 3 classes: Books, Raw Materials, and Other Purchases).
     */
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        \App\Support\RawMaterialStock::ensureSchema(); // first visit after deploy: creates the stock book

        $category = $request->input('category'); // 'books', 'raw_materials', 'other', 'stationery', 'electronics' or null (all)
        if (!in_array($category, ['books', 'raw_materials', 'other', 'stationery', 'electronics', 'appliance', 'grocery'], true)) {
            $category = null;
        }
        $search = $request->string('search')->trim()->value();
        $publisherId = (int) $request->string('publisher_id')->value() ?: null;
        $paymentStatus = $request->string('payment_status')->trim()->value();
        $period = $request->string('period')->trim()->value();
        [$dateFrom, $dateTo] = $this->periodRange($period, self::day($request->input('date_from')), self::day($request->input('date_to')));

        // one set of filters for the list, the totals and the export
        $filter = function ($q) use ($category, $search, $publisherId, $paymentStatus, $dateFrom, $dateTo) {
            return $q
                ->when($category, function ($q) use ($category) {
                    if ($category === 'books') {
                        $q->where(fn ($sub) => $sub->where('purchase_category', 'books')->orWhereNull('purchase_category'));
                    } else {
                        $q->where('purchase_category', $category);
                    }
                })
                ->when($search, function ($q, $term) {
                    $like = '%' . $term . '%';
                    $q->where(function ($w) use ($like) {
                        $w->where('purchase_no', 'like', $like)
                          ->orWhere('publisher_memo_no', 'like', $like)
                          ->orWhere('supplier_name', 'like', $like)
                          ->orWhere('vendor_name', 'like', $like)
                          ->orWhere('vendor_phone', 'like', $like)
                          ->orWhereHas('publisher', fn ($p) => $p->where('name', 'like', $like))
                          ->orWhereHas('items', fn ($i) => $i->where('book_title', 'like', $like)->orWhere('item_name', 'like', $like));
                    });
                })
                ->when($publisherId, fn ($q) => $q->where('publisher_id', $publisherId))
                ->when($paymentStatus === 'overdue', fn ($q) => $q->where('due_amount', '>', 0)->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString()))
                ->when($paymentStatus && !in_array($paymentStatus, ['all', 'overdue'], true), fn ($q) => $q->where('payment_status', $paymentStatus))
                ->when($dateFrom, fn ($q) => $q->whereDate('purchase_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('purchase_date', '<=', $dateTo));
        };

        if ($request->input('export') === 'csv') {
            return $this->exportPurchasesCsv($filter(PublisherPurchase::query()));
        }

        $purchases = $filter(PublisherPurchase::query())
            ->with(['publisher', 'items.book', 'payments'])
            ->latest('purchase_date')
            ->latest('id')
            ->paginate(20)->withQueryString();

        $publishers = Publisher::orderBy('name')->pluck('name', 'id')->all();

        // totals of everything the filters select (not only this page)
        $today = now()->toDateString();
        $t = $filter(PublisherPurchase::query())->toBase()->selectRaw("
                COUNT(*) AS n,
                COALESCE(SUM(grand_total), 0) AS total,
                COALESCE(SUM(discount_amount), 0) AS discount,
                COALESCE(SUM(paid_amount), 0) AS paid,
                COALESCE(SUM(due_amount), 0) AS due,
                COALESCE(SUM(CASE WHEN due_amount > 0 THEN 1 ELSE 0 END), 0) AS due_count,
                COALESCE(SUM(CASE WHEN due_amount > 0 AND due_date IS NOT NULL AND due_date < ? THEN 1 ELSE 0 END), 0) AS overdue_count,
                COALESCE(SUM(CASE WHEN due_amount > 0 AND due_date IS NOT NULL AND due_date < ? THEN due_amount ELSE 0 END), 0) AS overdue_due", [$today, $today])
            ->first();

        // due aging: how old the unpaid bills are (by purchase date)
        $aging = ['0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];
        $todayStart = now()->startOfDay();
        foreach ($filter(PublisherPurchase::query())->where('due_amount', '>', 0)->toBase()->get(['purchase_date', 'due_amount']) as $r) {
            $days = $r->purchase_date ? (int) \Carbon\Carbon::parse($r->purchase_date)->startOfDay()->diffInDays($todayStart, false) : 0;
            $bucket = $days <= 30 ? '0-30' : ($days <= 60 ? '31-60' : ($days <= 90 ? '61-90' : '90+'));
            $aging[$bucket] += (float) $r->due_amount;
        }

        // tab counts: one grouped query
        $byCat = PublisherPurchase::query()->toBase()
            ->selectRaw("COALESCE(purchase_category, 'books') AS c, COUNT(*) AS n, COALESCE(SUM(grand_total), 0) AS s")
            ->groupByRaw("COALESCE(purchase_category, 'books')")->get()->keyBy('c');
        $cnt = fn ($c) => (int) ($byCat[$c]->n ?? 0);
        $sum = fn ($c) => (float) ($byCat[$c]->s ?? 0);

        $stats = [
            'total_invoices'    => (int) $t->n,
            'total_purchase'    => (float) $t->total,
            'total_discount'    => (float) $t->discount,
            'total_paid'        => (float) $t->paid,
            'total_due'         => (float) $t->due,
            'due_count'         => (int) $t->due_count,
            'overdue_count'     => (int) $t->overdue_count,
            'overdue_due'       => (float) $t->overdue_due,
            'paid_ratio'        => (float) $t->total > 0 ? round((float) $t->paid / (float) $t->total * 100, 1) : 0,
            'aging'             => $aging,
            'all_invoices'      => (int) $byCat->sum('n'),
            'books_count'       => $cnt('books'),
            'books_total'       => $sum('books'),
            'raw_count'         => $cnt('raw_materials'),
            'raw_total'         => $sum('raw_materials'),
            'other_count'       => $cnt('other'),
            'other_total'       => $sum('other'),
            'stationery_count'  => $cnt('stationery'),
            'electronics_count' => $cnt('electronics'),
            'grocery_count'     => $cnt('grocery'),
            'appliance_count'   => $cnt('appliance'),
        ];

        $settings = IdeaAccountingController::getInvoiceSettings();

        return view('admin.purchases.index', compact('purchases', 'publishers', 'stats', 'search', 'publisherId', 'paymentStatus', 'dateFrom', 'dateTo', 'category', 'settings', 'period'));
    }

    /** Quick periods for the list. Bangladesh fiscal year: 1 July – 30 June. */
    /** A real date typed in the address, or null. */
    private static function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    private function periodRange(?string $period, ?string $from, ?string $to): array
    {
        $now = now();
        $fyStart = $now->month >= 7 ? $now->copy()->month(7)->startOfMonth() : $now->copy()->subYear()->month(7)->startOfMonth();

        return match ($period) {
            'today'      => [$now->toDateString(), $now->toDateString()],
            'month'      => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'fy'         => [$fyStart->toDateString(), $fyStart->copy()->addYear()->subDay()->toDateString()],
            'year'       => [$now->copy()->startOfYear()->toDateString(), $now->copy()->endOfYear()->toDateString()],
            default      => [
                $from && strtotime($from) ? date('Y-m-d', strtotime($from)) : null,
                $to && strtotime($to) ? date('Y-m-d', strtotime($to)) : null,
            ],
        };
    }

    /** Every purchase the filters select, one line each, for Excel (UTF-8 with BOM so Bangla opens correctly). */
    private function exportPurchasesCsv($query): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $labels = ['books' => 'Books', 'raw_materials' => 'Raw materials', 'other' => 'Other', 'stationery' => 'Stationery', 'electronics' => 'Electronics', 'appliance' => 'Appliance', 'grocery' => 'Grocery'];
        $name = 'purchases-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($query, $labels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Invoice', 'Memo no', 'Date', 'Type', 'Vendor', 'Phone', 'Items', 'Subtotal', 'Discount', 'Total', 'Paid', 'Due', 'Status', 'Due date', 'Notes']);
            $sums = [0, 0, 0, 0, 0];
            $query->with(['publisher:id,name,phone', 'items:id,purchase_id,item_name,book_title,quantity,reams_quantity'])
                ->orderBy('purchase_date')->orderBy('id')
                ->chunk(300, function ($rows) use ($out, $labels, &$sums) {
                    foreach ($rows as $p) {
                        $items = $p->items->map(fn ($i) => trim(($i->item_name ?: $i->book_title) . ' x' . ((float) $i->reams_quantity > 0 ? rtrim(rtrim(number_format((float) $i->reams_quantity, 3, '.', ''), '0'), '.') : $i->quantity)))->implode('; ');
                        fputcsv($out, [
                            $p->purchase_no, $p->publisher_memo_no, optional($p->purchase_date)->format('Y-m-d'),
                            $labels[$p->purchase_category ?: 'books'] ?? $p->purchase_category, $p->party_name, $p->party_phone,
                            $items, number_format((float) $p->total_amount, 2, '.', ''), number_format((float) $p->discount_amount, 2, '.', ''),
                            number_format((float) $p->grand_total, 2, '.', ''), number_format((float) $p->paid_amount, 2, '.', ''),
                            number_format((float) $p->due_amount, 2, '.', ''), $p->payment_status, optional($p->due_date)->format('Y-m-d'),
                            preg_replace('/\s+/u', ' ', (string) $p->notes),
                        ]);
                        $sums[0] += (float) $p->total_amount; $sums[1] += (float) $p->discount_amount; $sums[2] += (float) $p->grand_total;
                        $sums[3] += (float) $p->paid_amount; $sums[4] += (float) $p->due_amount;
                    }
                });
            fputcsv($out, ['TOTAL', '', '', '', '', '', '', ...array_map(fn ($v) => number_format($v, 2, '.', ''), $sums), '', '', '']);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Show form to create a new purchase.
     */
    public function create(Request $request): View
    {
        $currentType = $request->input('type', 'books');
        if (!in_array($currentType, ['books', 'raw_materials', 'other'])) {
            $currentType = 'books';
        }

        $publishers = Publisher::where('is_active', true)
            ->withCount('books')
            ->withSum('purchases as total_due', 'due_amount')
            ->orderBy('name')
            ->get();
        $authors = \Modules\Author\Models\Author::where('is_active', true)->orderBy('name')->get();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $books = Book::with(['publisher:id,name', 'category:id,name'])
            ->select('id', 'title', 'subtitle', 'slug', 'price', 'discount_price', 'cost_price', 'stock_quantity', 'publisher_id', 'category_id', 'author_name', 'isbn', 'edition', 'paper_type', 'book_size', 'page_count', 'cover_type', 'cover_image')
            ->orderBy('title')
            ->limit(1000)
            ->get()
            ->map(function ($b) {
                return [
                    'id'            => $b->id,
                    'title'         => $b->title,
                    'subtitle'      => $b->subtitle ?? '',
                    'author'        => $b->author_name ?? '',
                    'category_id'   => $b->category_id,
                    'category_name' => $b->category?->name ?? '',
                    'publisher_id'  => $b->publisher_id,
                    'publisher_name'=> $b->publisher?->name ?? '',
                    'price'         => (float)($b->price ?: 0),
                    'mrp_price'     => (float)($b->price ?: 0),
                    'discount_price'=> (float)($b->discount_price ?: 0),
                    'sale_price'    => (float)($b->discount_price > 0 ? $b->discount_price : $b->price),
                    'cost_price'    => (float)($b->cost_price ?: 0),
                    'stock'         => (int)$b->stock_quantity,
                    'isbn'          => $b->isbn ?? '',
                    'edition'       => $b->edition ?? '',
                    'cover_type'    => $b->cover_type ?? 'paperback',
                    'page_count'    => $b->page_count ?? '',
                    'book_size'     => $b->book_size ?? '',
                    'paper_type'    => $b->paper_type ?? '',
                ];
            });

        // Auto generate next purchase invoice number based on class
        $dateStr = date('Ymd');
        $prefix = $currentType === 'raw_materials' ? 'RM-' : ($currentType === 'other' ? 'OTH-' : 'PUR-');
        $countToday = PublisherPurchase::whereDate('created_at', today())->count() + 1;
        $suggestedInvoiceNo = $prefix . $dateStr . '-' . str_pad((string)$countToday, 3, '0', STR_PAD_LEFT);

        // Fetch distinct registered vendors for raw materials / production
        $existingVendors = PublisherPurchase::whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->select('vendor_name', 'vendor_phone', 'vendor_address')
            ->distinct()
            ->orderBy('vendor_name')
            ->get();

        // Preload publisher dues and pending invoices maps
        $publisherDueMap = [];
        $publisherInvoicesMap = [];
        $publisherPurchases = PublisherPurchase::whereNotNull('publisher_id')
            ->whereIn('payment_status', ['due', 'partial'])
            ->orderBy('purchase_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        foreach ($publisherPurchases as $p) {
            $pid = (int)$p->publisher_id;
            if (!isset($publisherDueMap[$pid])) {
                $publisherDueMap[$pid] = 0.0;
                $publisherInvoicesMap[$pid] = [];
            }
            $publisherDueMap[$pid] += (float)$p->due_amount;
            $publisherInvoicesMap[$pid][] = [
                'id'                => $p->id,
                'purchase_no'       => $p->purchase_no,
                'publisher_memo_no' => $p->publisher_memo_no,
                'purchase_date'     => $p->purchase_date ? $p->purchase_date->format('d/m/Y') : $p->created_at->format('d/m/Y'),
                'grand_total'       => (float) $p->grand_total,
                'paid_amount'       => (float) $p->paid_amount,
                'due_amount'        => (float) $p->due_amount,
                'is_overdue'        => (bool) $p->is_overdue,
            ];
        }

        // Preload vendor dues and pending invoices maps
        $vendorDueMap = [];
        $vendorInvoicesMap = [];
        $vendorPurchases = PublisherPurchase::whereNull('publisher_id')
            ->where(function($q) {
                $q->whereNotNull('vendor_name')->where('vendor_name', '!=', '')
                  ->orWhere(fn($s) => $s->whereNotNull('supplier_name')->where('supplier_name', '!=', ''));
            })
            ->whereIn('payment_status', ['due', 'partial'])
            ->orderBy('purchase_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        foreach ($vendorPurchases as $p) {
            $vname = trim((string)($p->vendor_name ?: $p->supplier_name));
            if (empty($vname)) continue;
            if (!isset($vendorDueMap[$vname])) {
                $vendorDueMap[$vname] = 0.0;
                $vendorInvoicesMap[$vname] = [];
            }
            $vendorDueMap[$vname] += (float)$p->due_amount;
            $vendorInvoicesMap[$vname][] = [
                'id'                => $p->id,
                'purchase_no'       => $p->purchase_no,
                'publisher_memo_no' => $p->publisher_memo_no,
                'purchase_date'     => $p->purchase_date ? $p->purchase_date->format('d/m/Y') : $p->created_at->format('d/m/Y'),
                'grand_total'       => (float) $p->grand_total,
                'paid_amount'       => (float) $p->paid_amount,
                'due_amount'        => (float) $p->due_amount,
                'is_overdue'        => (bool) $p->is_overdue,
            ];
        }

        $settings = IdeaAccountingController::getInvoiceSettings();

        return view('admin.purchases.create', compact(
            'publishers', 'authors', 'categories', 'books', 'suggestedInvoiceNo',
            'currentType', 'existingVendors', 'publisherDueMap', 'publisherInvoicesMap', 'vendorDueMap', 'vendorInvoicesMap', 'settings'
        ));
    }

    /**
     * AJAX Endpoint to get real-time party dues, previous pending invoices (memo # and date), and total running balance.
     */
    public function ajaxPartyDue(Request $request): JsonResponse
    {
        $publisherId = $request->input('publisher_id') ? (int)$request->input('publisher_id') : null;
        $vendorName = $request->string('vendor_name')->trim()->value() ?: null;
        $excludeId = $request->input('exclude_id') ? (int)$request->input('exclude_id') : null;

        $data = $this->getPartyFinancialSummary($publisherId, $vendorName, $excludeId);
        return response()->json($data);
    }

    /**
     * Helper to compute detailed financial summary and pending invoices for any publisher or vendor.
     */
    public function getPartyFinancialSummary(?int $publisherId, ?string $vendorName, ?int $excludePurchaseId = null, ?string $beforeDate = null): array
    {
        $vendorName = trim((string)$vendorName);
        if (!$publisherId && empty($vendorName)) {
            return [
                'previous_due'      => 0.0,
                'pending_invoices'  => [],
                'total_billed'      => 0.0,
                'total_paid'        => 0.0,
                'net_due'           => 0.0,
                'party_name'        => '',
                'party_phone'       => '',
                'party_address'     => '',
            ];
        }

        $purchasesQuery = PublisherPurchase::query()
            ->when($publisherId, fn($q) => $q->where('publisher_id', $publisherId))
            ->when(!$publisherId && !empty($vendorName), fn($q) => $q->where(fn($sub) => $sub->where('vendor_name', $vendorName)->orWhere('supplier_name', $vendorName)))
            ->when($excludePurchaseId, fn($q) => $q->where('id', '!=', $excludePurchaseId))
            ->when($beforeDate, fn($q) => $q->whereDate('purchase_date', '<=', $beforeDate))
            ->orderBy('purchase_date', 'asc')
            ->orderBy('id', 'asc');

        $allPurchases = $purchasesQuery->get();

        $pendingInvoices = [];
        $previousDue = 0.0;
        $totalBilled = 0.0;
        $totalPaid = 0.0;

        foreach ($allPurchases as $p) {
            $totalBilled += (float) $p->grand_total;
            $totalPaid += (float) $p->paid_amount;
            $due = (float) $p->due_amount;

            if ($due > 0) {
                $previousDue += $due;
                $pendingInvoices[] = [
                    'id'                => $p->id,
                    'purchase_no'       => $p->purchase_no,
                    'publisher_memo_no' => $p->publisher_memo_no,
                    'purchase_date'     => $p->purchase_date ? $p->purchase_date->format('d/m/Y') : $p->created_at->format('d/m/Y'),
                    'grand_total'       => (float) $p->grand_total,
                    'paid_amount'       => (float) $p->paid_amount,
                    'due_amount'        => $due,
                    'is_overdue'        => (bool) $p->is_overdue,
                ];
            }
        }

        // Deduct standalone payments if any
        $standalonePayments = PublisherPayment::whereNull('purchase_id')
            ->when($publisherId, fn($q) => $q->where('publisher_id', $publisherId))
            ->when(!$publisherId && !empty($vendorName), fn($q) => $q->where('vendor_name', $vendorName))
            ->sum('amount');

        $totalPaid += (float) $standalonePayments;
        $netDue = max(0, $previousDue - (float)$standalonePayments);

        $latest = $allPurchases->last();
        $pub = $publisherId ? Publisher::find($publisherId) : null;

        return [
            'previous_due'     => (float) $netDue,
            'raw_previous_due' => (float) $previousDue,
            'pending_invoices' => $pendingInvoices,
            'total_billed'     => (float) $totalBilled,
            'total_paid'       => (float) $totalPaid,
            'net_due'          => (float) $netDue,
            'party_name'       => $pub ? $pub->name : ($vendorName ?: ($latest?->party_name ?? '')),
            'party_phone'      => $pub ? ($pub->phone ?? '') : ($latest?->party_phone ?? ''),
            'party_address'    => $pub ? ($pub->address ?? '') : ($latest?->party_address ?? ''),
        ];
    }

    /**
     * Search books dynamically for autocomplete with single character, tokenized search, publisher filter, and full metadata.
     */
    public function searchBooks(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->value();
        $publisherId = $request->input('publisher_id');

        if (strlen($q) < 1) {
            return response()->json([]);
        }

        $bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $enDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $normalized = str_replace($bnDigits, $enDigits, $q);
        $words = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_values(array_unique(array_filter(array_merge([$q, $normalized], $words))));

        $books = Book::query()
            ->with(['publisher', 'authorLink', 'authors', 'category'])
            ->when($publisherId, fn($query) => $query->where('publisher_id', $publisherId))
            ->where(function ($masterQuery) use ($tokens) {
                foreach ($tokens as $token) {
                    $like = '%' . $token . '%';
                    $masterQuery->where(function ($query) use ($like, $token) {
                        $query->where('title', 'like', $like)
                              ->orWhere('subtitle', 'like', $like)
                              ->orWhere('isbn', 'like', $like)
                              ->orWhere('sku', 'like', $like)
                              ->orWhere('author_name', 'like', $like)
                              ->orWhereHas('authorLink', fn($a) => $a->where('name', 'like', $like))
                              ->orWhereHas('authors', fn($a) => $a->where('name', 'like', $like))
                              ->orWhereHas('publisher', fn($p) => $p->where('name', 'like', $like));
                    });
                }
            })
            ->limit(30)
            ->get()
            ->map(function ($book) {
                $regular = (float)($book->price ?: ($book->hardcover_price ?: 0));
                $discount = (float)($book->discount_price ?: 0);
                $cost = (float)($book->cost_price ?: ($regular > 0 ? $regular * 0.6 : 0));
                $authorName = $book->author_name ?: ($book->authors->pluck('name')->implode(', ') ?: ($book->authorLink->name ?? ''));

                return [
                    'id'            => $book->id,
                    'title'         => $book->title,
                    'subtitle'      => $book->subtitle,
                    'author'        => $authorName,
                    'category_id'   => $book->category_id,
                    'category_name' => $book->category?->name ?? '',
                    'publisher_id'  => $book->publisher_id,
                    'publisher_name'=> $book->publisher?->name ?? '',
                    'mrp_price'     => $regular,
                    'sale_price'    => $discount > 0 ? $discount : $regular,
                    'cost_price'    => $cost,
                    'stock'         => (int) $book->stock_quantity,
                    'isbn'          => $book->isbn ?? '',
                    'edition'       => $book->edition ?? '',
                    'cover_type'    => $book->cover_type ?? 'paperback',
                    'page_count'    => $book->page_count ?? '',
                    'book_size'     => $book->book_size ?? '',
                    'paper_type'    => $book->paper_type ?? '',
                ];
            });

        return response()->json($books);
    }

    /**
     * Store new purchase (Books, Raw Materials, or Other).
     */
    /**
     * Keep the central-warehouse stock in step with the book total this controller already adjusts.
     */
    /** Copies in (+) or out (−), with the shop's in-stock mark following the count. */
    private function moveCopies(int $bookId, int $delta, PublisherPurchase $purchase, string $note): void
    {
        $book = $delta === 0 ? null : Book::withTrashed()->lockForUpdate()->find($bookId);
        if (! $book) {
            return;
        }
        $book->stock_quantity = max(0, (int) $book->stock_quantity + $delta);
        if ($book->stock_status !== 'pre_order' || $book->stock_quantity > 0) {
            $book->stock_status = $book->stock_quantity > 0 ? 'in_stock' : 'out_of_stock';
        }
        $book->save();
        $this->mirrorStock($bookId, $delta, $purchase, $delta > 0 ? 'purchase_in' : 'purchase_reversal', $note);
    }

    private function mirrorStock(int $bookId, int $delta, PublisherPurchase $purchase, string $type, string $note): void
    {
        try {
            app(\Modules\Inventory\Services\InventoryService::class)->mirrorBookStock(
                $bookId, $delta, $type, 'PublisherPurchase', $purchase->id, $note, auth()->id()
            );
        } catch (\Throwable $e) {
            Log::warning('Inventory mirror failed for purchase ' . $purchase->id . ': ' . $e->getMessage());
        }
    }

    public function store(Request $request): RedirectResponse
    {
        \App\Support\RawMaterialStock::ensureSchema(); // DDL before the transaction
        $validated = $request->validate([
            'purchase_category'           => 'nullable|in:books,raw_materials,other',
            'supplier_name'               => 'nullable|string|max:255',
            'vendor_name'                 => 'nullable|string|max:255',
            'publisher_id'                => 'nullable|integer',
            'publisher_name'              => 'nullable|string|max:255',
            'publisher_phone'             => 'nullable|string|max:50',
            'publisher_email'             => 'nullable|email|max:255',
            'publisher_address'           => 'nullable|string|max:500',
            'publisher_website'           => 'nullable|string|max:255',
            'publisher_memo_no'           => 'nullable|string|max:100',
            'purchase_no'                 => 'required|string|max:50|unique:publisher_purchases,purchase_no',
            'purchase_date'               => 'required|date',
            'due_date'                    => 'nullable|date',
            'payment_type'                => 'required|in:cash,credit,partial,installment',
            'installment_count'           => 'nullable|integer|min:1',
            'installment_notes'           => 'nullable|string|max:1000',
            'discount_amount'             => 'nullable|numeric|min:0',
            'paid_amount'                 => 'nullable|numeric|min:0',
            'payment_method'              => 'nullable|string|max:50',
            'transaction_ref'             => 'nullable|string|max:100',
            'bank_name'                   => 'nullable|string|max:255',
            'branch_name'                 => 'nullable|string|max:255',
            'notes'                       => 'nullable|string|max:1000',
            'items'                       => 'required|array|min:1',
            'items.*.title'               => 'required|string|max:255',
            'items.*.book_id'             => 'nullable|integer',
            'items.*.author'              => 'nullable|string|max:255',
            'items.*.category_id'         => 'nullable|integer',
            'items.*.category_name'       => 'nullable|string|max:100',
            'items.*.quantity'            => 'nullable|numeric|min:0',
            'items.*.reams_quantity'      => 'nullable|numeric|min:0',
            'items.*.mrp_price'           => 'nullable|numeric|min:0',
            'items.*.purchase_commission_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.cost_price'          => 'required|numeric|min:0',
            'items.*.shop_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.sale_price'          => 'nullable|numeric|min:0',
            'items.*.isbn'                => 'nullable|string|max:50',
            'items.*.edition'             => 'nullable|string|max:100',
            'items.*.page_count'          => 'nullable|integer|min:0',
            'items.*.cover_type'          => 'nullable|string|max:50',
            'items.*.book_size'           => 'nullable|string|max:50',
            'items.*.paper_type'          => 'nullable|string|max:50',
        ], [
            'purchase_no.required'  => 'ক্রয় ইনভয়েস নম্বর দিন।',
            'purchase_no.unique'    => 'এই ইনভয়েস নম্বরটি পূর্বে ব্যবহার করা হয়েছে।',
            'items.required'        => 'কমপক্ষে একটি আইটেম/বই যোগ করুন।',
            'items.min'             => 'কমপক্ষে একটি আইটেম/বই যোগ করুন।',
        ]);

        $purchaseCategory = $validated['purchase_category'] ?? 'books';
        $vendorName = trim((string)($validated['vendor_name'] ?? $validated['supplier_name'] ?? $validated['publisher_name'] ?? ''));

        if ($purchaseCategory === 'books' && empty($validated['publisher_id']) && empty($vendorName)) {
            return back()->withInput()->withErrors(['publisher_id' => 'বই ক্রয়ের ক্ষেত্রে অনুগ্রহ করে প্রকাশক নির্বাচন করুন বা নতুন প্রকাশনীর নাম লিখুন।']);
        }

        if ($purchaseCategory !== 'books' && empty($vendorName)) {
            $vendorName = $purchaseCategory === 'raw_materials' ? 'কাঁচামাল ও প্রেস সরবরাহকারী' : 'বিবিধ সরবরাহকারী / বিক্রেতা';
        }

        return DB::transaction(function () use ($request, $validated, $purchaseCategory, $vendorName) {
            // If books purchase, resolve Publisher; for raw_materials & other, publisher_id is null and uses vendor_name
            $publisherId = null;
            if ($purchaseCategory === 'books') {
                $publisherId = !empty($validated['publisher_id']) ? (int)$validated['publisher_id'] : null;
                $publisherName = $vendorName;

                if (!$publisherId || !Publisher::where('id', $publisherId)->exists()) {
                    if (!empty($publisherName)) {
                        $pub = Publisher::where('name', $publisherName)->first();
                        if (!$pub) {
                            $slugBase = $this->bengaliToEnglish($publisherName) ?: 'pub-' . uniqid();
                            $slug = $slugBase;
                            $c = 1;
                            while (Publisher::where('slug', $slug)->exists()) {
                                $slug = $slugBase . '-' . (++$c);
                            }
                            $pub = Publisher::create([
                                'name'      => $publisherName,
                                'slug'      => $slug,
                                'phone'     => $validated['publisher_phone'] ?? null,
                                'email'     => $validated['publisher_email'] ?? null,
                                'address'   => $validated['publisher_address'] ?? null,
                                'website'   => $validated['publisher_website'] ?? null,
                                'is_active' => true,
                            ]);
                        }
                        $publisherId = $pub->id;
                    }
                }
            }

            $totalAmount = 0.0;
            $discount = (float) ($validated['discount_amount'] ?? 0);
            $initialPaid = (float) ($validated['paid_amount'] ?? 0);

            // Create Purchase record
            $purchase = new PublisherPurchase();
            $purchase->purchase_no = $validated['purchase_no'];
            $purchase->purchase_category = $purchaseCategory;
            $purchase->publisher_memo_no = $validated['publisher_memo_no'] ?? null;
            $purchase->publisher_id = $publisherId;
            $purchase->supplier_name = $vendorName;
            $purchase->vendor_name = $vendorName;
            $publisher = $publisherId ? Publisher::find($publisherId) : null;
            $purchase->vendor_phone = $request->input('vendor_phone') ?: ($publisher ? $publisher->phone : null);
            $purchase->vendor_address = $request->input('vendor_address') ?: ($publisher ? $publisher->address : null);
            $purchase->purchase_date = $validated['purchase_date'];
            $purchase->due_date = $validated['due_date'] ?? null;
            $purchase->payment_type = $validated['payment_type'];
            $purchase->installment_count = !empty($validated['installment_count']) ? (int)$validated['installment_count'] : 1;
            $purchase->installment_notes = $validated['installment_notes'] ?? null;
            $purchase->discount_amount = $discount;
            $purchase->notes = $validated['notes'] ?? null;
            $purchase->created_by = auth()->id();
            $purchase->save();

            // Process purchase items & sync with Bookshop (only for books class)
            foreach ($validated['items'] as $itemData) {
                $reamsQty = isset($itemData['reams_quantity']) && $itemData['reams_quantity'] !== '' ? (float)$itemData['reams_quantity'] : null;
                $rawQty = isset($itemData['quantity']) && $itemData['quantity'] !== '' ? (float)$itemData['quantity'] : 0.0;
                $qty = ($rawQty > 0) ? $rawQty : ($reamsQty ?: 1.0);
                if ($rawQty <= 0 && ! $reamsQty && isset($itemData['quantity']) && $itemData['quantity'] !== '') {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => "“{$itemData['title']}”-এর পরিমাণ ০ লেখা। সংখ্যা দিন অথবা লাইনটি মুছুন।"]);
                }
                $mrp = (float) ($itemData['mrp_price'] ?? 0);
                $commPercent = (float) ($itemData['purchase_commission_percent'] ?? 0);
                $cost = (float) $itemData['cost_price'];
                $shopDiscPercent = (float) ($itemData['shop_discount_percent'] ?? 0);
                $sale = (float) ($itemData['sale_price'] ?? $cost);

                $itemSubtotal = $qty * $cost;
                $totalAmount += $itemSubtotal;

                $bookId = !empty($itemData['book_id']) ? (int)$itemData['book_id'] : null;
                $authorName = trim((string)($itemData['author'] ?? ''));
                $categoryName = trim((string)($itemData['category_name'] ?? ''));
                $categoryId = !empty($itemData['category_id']) ? (int)$itemData['category_id'] : null;

                if ($purchaseCategory === 'books') {
                    // Auto resolve or create Category if new name is entered
                    if (!$categoryId && !empty($categoryName)) {
                        $cat = Category::where('name', $categoryName)->first();
                        if (!$cat) {
                            $catSlugBase = $this->bengaliToEnglish($categoryName) ?: 'cat-' . uniqid();
                            $catSlug = $catSlugBase;
                            $c = 1;
                            while (Category::where('slug', $catSlug)->exists()) {
                                $catSlug = $catSlugBase . '-' . (++$c);
                            }
                            $cat = Category::create([
                                'name'      => $categoryName,
                                'slug'      => $catSlug,
                                'is_active' => true,
                            ]);
                        }
                        $categoryId = $cat->id;
                    }

                    // Auto resolve or create Author in Author directory using Unified registration
                    $authorId = null;
                    if (!empty($authorName)) {
                        $author = \Modules\Author\Models\Author::findOrCreateUnified([
                            'name'      => $authorName,
                            'is_active' => true,
                        ]);
                        $authorId = $author->id;
                    }

                    $bookRegularPrice = $mrp > 0 ? $mrp : ($sale > 0 ? $sale : $cost);
                    $bookDiscountPrice = ($sale > 0 && $sale < $bookRegularPrice) ? $sale : null;

                    // Deduplication: If bookId was not explicitly selected from dropdown, check if matching title/ISBN exists
                    if (!$bookId && !empty($itemData['title'])) {
                        $existingBook = Book::where('title', trim($itemData['title']))
                            ->when($publisherId, fn($q) => $q->where('publisher_id', $publisherId))
                            ->first();
                        if (!$existingBook && !empty($itemData['isbn'])) {
                            $existingBook = Book::where('isbn', trim($itemData['isbn']))->first();
                        }
                        if (!$existingBook) {
                            $existingBook = Book::where('title', trim($itemData['title']))->first();
                        }
                        if ($existingBook) {
                            $bookId = $existingBook->id;
                        }
                    }

                    // If existing book is selected or matched, update bookshop stock and price
                    if ($bookId && Book::where('id', $bookId)->exists()) {
                        $book = Book::find($bookId);
                        $book->price = $bookRegularPrice;
                        $book->discount_price = $bookDiscountPrice;
                        $book->cost_price = $cost;
                        if (!$book->publisher_id) {
                            $book->publisher_id = $publisherId;
                        }
                        if ($categoryId && !$book->category_id) {
                            $book->category_id = $categoryId;
                        }
                        if (!empty($itemData['isbn'])) {
                            $book->isbn = $itemData['isbn'];
                        }
                        if (!empty($itemData['edition'])) {
                            $book->edition = $itemData['edition'];
                        }
                        if (!empty($itemData['cover_type'])) {
                            $book->cover_type = $itemData['cover_type'];
                        }
                        if (!empty($itemData['page_count'])) {
                            $book->page_count = (int)$itemData['page_count'];
                        }
                        if (!empty($itemData['book_size'])) {
                            $book->book_size = $itemData['book_size'];
                        }
                        if (!empty($itemData['paper_type'])) {
                            $book->paper_type = $itemData['paper_type'];
                        }
                        if ($authorId) {
                            $book->authors()->syncWithoutDetaching([$authorId]);
                        }
                        $book->save();   // hidden or refused books stay as the admin left them
                    } else {
                        // AUTO CREATE NEW BOOK IN BOOKSHOP INVENTORY!
                        $bookTitle = trim($itemData['title']);
                        $slugBase = $this->bengaliToEnglish($bookTitle) ?: Str::slug(Str::random(8));
                        $slug = $slugBase;
                        $c = 1;
                        while (Book::withTrashed()->where('slug', $slug)->exists()) {
                            $slug = $slugBase . '-' . (++$c);
                        }

                        $newBook = new Book();
                        $newBook->title = $bookTitle;
                        $newBook->slug = $slug;
                        $newBook->publisher_id = $publisherId;
                        $newBook->category_id = $categoryId;
                        $newBook->author_name = !empty($authorName) ? $authorName : null;
                        $newBook->stock_quantity = 0;   // the copies come in below
                        $newBook->stock_status = 'in_stock';
                        $newBook->price = $bookRegularPrice;
                        $newBook->discount_price = $bookDiscountPrice;
                        $newBook->cost_price = $cost;
                        $newBook->isbn = $itemData['isbn'] ?? null;
                        $newBook->edition = $itemData['edition'] ?? null;
                        $newBook->cover_type = $itemData['cover_type'] ?? 'paperback';
                        $newBook->page_count = !empty($itemData['page_count']) ? (int)$itemData['page_count'] : null;
                        $newBook->book_size = $itemData['book_size'] ?? null;
                        $newBook->paper_type = $itemData['paper_type'] ?? null;
                        $newBook->is_active = true;
                        $newBook->save();

                        if ($authorId) {
                            $newBook->authors()->syncWithoutDetaching([$authorId]);
                        }
                        $bookId = $newBook->id;
                    }
                } else {
                    $bookId = null;
                    $categoryId = null;
                }

                // Save Purchase Item
                $item = new PublisherPurchaseItem();
                $item->purchase_id = $purchase->id;
                $item->item_type = $itemData['item_type'] ?? ($purchaseCategory === 'books' ? 'book' : ($purchaseCategory === 'raw_materials' ? 'raw_material' : 'other'));
                $item->item_name = $itemData['item_name'] ?? $itemData['title'];
                // raw / other rows reuse the Category box for size and the Author box for quality
                $item->size_spec = $itemData['size_spec'] ?? ($purchaseCategory !== 'books' && $categoryName !== '' ? mb_substr($categoryName, 0, 100) : ($itemData['book_size'] ?? null));
                $item->unit = $itemData['unit'] ?? ($purchaseCategory === 'books' ? 'কপি' : 'পিস');
                $item->quality_spec = $itemData['quality_spec'] ?? ($purchaseCategory !== 'books' ? ($authorName !== '' ? mb_substr($authorName, 0, 100) : null) : ($itemData['cover_type'] ?? null));
                $item->item_notes = $itemData['item_notes'] ?? null;
                $item->book_id = $bookId;
                $item->book_title = $itemData['title'];
                $item->author_name = $authorName ?: null;
                $item->category_id = $categoryId;
                $item->quantity = $qty;
                $item->reams_quantity = isset($itemData['reams_quantity']) && $itemData['reams_quantity'] !== '' ? (float)$itemData['reams_quantity'] : null;
                $item->mrp_price = $mrp;
                $item->purchase_commission_percent = $commPercent;
                $item->unit_cost_price = $cost;
                $item->shop_discount_percent = $shopDiscPercent;
                $item->unit_sale_price = $sale;
                $item->subtotal = $itemSubtotal;
                $item->save();

                if ($bookId && $qty > 0) {
                    $this->moveCopies((int) $bookId, (int) round($qty), $purchase, "Purchase #{$purchase->purchase_no}");
                }
            }

            // Calculate Grand Total and Dues
            if ($discount > $totalAmount + 0.004) {
                throw \Illuminate\Validation\ValidationException::withMessages(['discount_amount' => 'ছাড় (৳' . number_format($discount, 2) . ') মোট দামের (৳' . number_format($totalAmount, 2) . ') চেয়ে বেশি হতে পারে না।']);
            }
            $grandTotal = max(0, $totalAmount - $discount);
            $purchase->total_amount = $totalAmount;
            $purchase->grand_total = $grandTotal;

            // If initial payment was made
            if ($initialPaid > $grandTotal + 0.004) {
                throw \Illuminate\Validation\ValidationException::withMessages(['paid_amount' => 'প্রদত্ত অর্থ (৳' . number_format($initialPaid, 2) . ') মোট ক্রয়মূল্যের (৳' . number_format($grandTotal, 2) . ') চেয়ে বেশি হতে পারে না।']);
            }

            if ($initialPaid > 0) {
                $payNo = PublisherPayment::nextPaymentNo();
                $trxRef = $request->input('transaction_ref');
                $bankName = $request->input('bank_name');
                $branchName = $request->input('branch_name');
                
                $refParts = array_filter([
                    $bankName ? "Bank: {$bankName}" : null,
                    $branchName ? "Branch: {$branchName}" : null,
                    $trxRef ? "Ref: {$trxRef}" : null,
                ]);
                $finalTrxRef = !empty($refParts) ? implode(' | ', $refParts) : $trxRef;

                PublisherPayment::create([
                    'purchase_id'     => $purchase->id,
                    'publisher_id'    => $purchase->publisher_id,
                    'vendor_name'     => $purchase->vendor_name ?: $purchase->supplier_name,
                    'payment_no'      => $payNo,
                    'payment_date'    => $purchase->purchase_date,
                    'amount'          => $initialPaid,
                    'payment_method'  => $request->input('payment_method', 'cash'),
                    'transaction_ref' => $finalTrxRef,
                    'note'            => 'Initial payment for purchase #' . $purchase->purchase_no,
                    'recorded_by'     => auth()->id(),
                ]);
            }

            $purchase->recalculate();
            $advance = $purchase->useAdvance();   // money already with this supplier
            \App\Support\RawMaterialStock::syncPurchase($purchase); // raw-material stock book

            $successMsg = $purchaseCategory === 'books'
                ? "বই ক্রয় ইনভয়েস #{$purchase->purchase_no} সফলভাবে সংরক্ষিত হয়েছে এবং বইসমূহ স্বয়ংক্রিয়ভাবে বুকশপ ইনভেনটরিতে যুক্ত হয়েছে।"
                : "কাঁচামাল ও প্রেস বিল ইনভয়েস #{$purchase->purchase_no} সফলভাবে সংরক্ষিত হয়েছে।";

            return redirect()->route('admin.purchases.show', $purchase->id)
                ->with('success', $successMsg . ($advance > 0 ? ' আগের অগ্রিম থেকে ৳' . number_format($advance, 2) . ' এই বিলে বসেছে।' : ''));
        });
    }

    /**
     * Show form to edit an existing publisher purchase.
     */
    public function edit(PublisherPurchase $purchase): View|RedirectResponse
    {
        if (in_array($purchase->purchase_category, ['stationery', 'electronics', 'appliance', 'grocery'], true)) {
            return redirect()->route('admin.purchases.show', $purchase->id)->with('info', 'Delete and re-enter to change item purchases.');
        }

        $purchase->load(['publisher', 'items.book.category', 'payments.recorder']);
        $publishers = Publisher::where('is_active', true)->orderBy('name')->get();
        $authors = \Modules\Author\Models\Author::where('is_active', true)->orderBy('name')->get();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $books = Book::select('id', 'title', 'price', 'stock_quantity', 'publisher_id', 'category_id', 'author_name')->orderBy('title')->get();

        // Distinct existing vendors for raw materials & other purchases
        $existingVendors = PublisherPurchase::whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->select('vendor_name', 'vendor_phone', 'vendor_address')
            ->distinct()
            ->orderBy('vendor_name')
            ->get();

        // Calculate previous dues for this same publisher / vendor from other invoices
        $vendorName = $purchase->vendor_name ?: $purchase->supplier_name;
        $publisherId = $purchase->publisher_id;

        $otherPurchasesQuery = PublisherPurchase::where('id', '!=', $purchase->id)
            ->whereIn('payment_status', ['due', 'partial']);

        if ($publisherId) {
            $otherPurchasesQuery->where('publisher_id', $publisherId);
        } elseif (!empty($vendorName)) {
            $otherPurchasesQuery->where(function($q) use ($vendorName) {
                $q->where('vendor_name', $vendorName)->orWhere('supplier_name', $vendorName);
            });
        } else {
            $otherPurchasesQuery->whereRaw('1 = 0');
        }

        $previousDue = (float) $otherPurchasesQuery->sum('due_amount');
        $otherPendingInvoices = $otherPurchasesQuery->orderBy('purchase_date')->get();

        $publisherDueMap = PublisherPurchase::where('id', '!=', $purchase->id)
            ->whereNotNull('publisher_id')
            ->whereIn('payment_status', ['due', 'partial'])
            ->groupBy('publisher_id')
            ->selectRaw('publisher_id, sum(due_amount) as total_due')
            ->pluck('total_due', 'publisher_id')
            ->all();

        $vendorDueMap = PublisherPurchase::where('id', '!=', $purchase->id)
            ->whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->whereIn('payment_status', ['due', 'partial'])
            ->groupBy('vendor_name')
            ->selectRaw('vendor_name, sum(due_amount) as total_due')
            ->pluck('total_due', 'vendor_name')
            ->all();

        $publisherInvoicesMap = [];
        $vendorInvoicesMap = [];

        $allOtherDues = PublisherPurchase::where('id', '!=', $purchase->id)
            ->whereIn('payment_status', ['due', 'partial'])
            ->orderBy('purchase_date', 'asc')
            ->get(['id', 'purchase_no', 'publisher_id', 'vendor_name', 'supplier_name', 'purchase_date', 'due_amount', 'grand_total']);

        foreach ($allOtherDues as $od) {
            $formattedInv = [
                'id'            => $od->id,
                'purchase_no'   => $od->purchase_no,
                'purchase_date' => $od->purchase_date ? $od->purchase_date->format('d/m/Y') : '',
                'due_amount'    => (float) $od->due_amount,
            ];
            if ($od->publisher_id) {
                $publisherInvoicesMap[$od->publisher_id][] = $formattedInv;
            }
            $vKey = $od->vendor_name ?: $od->supplier_name;
            if ($vKey) {
                $vendorInvoicesMap[$vKey][] = $formattedInv;
            }
        }

        $paymentMethods = PublisherPayment::paymentMethods();
        $settings = IdeaAccountingController::getInvoiceSettings();

        return view('admin.purchases.edit', compact(
            'purchase', 'publishers', 'authors', 'categories', 'books', 'existingVendors',
            'previousDue', 'otherPendingInvoices', 'publisherDueMap', 'vendorDueMap', 
            'publisherInvoicesMap', 'vendorInvoicesMap', 'paymentMethods', 'settings'
        ));
    }

    /**
     * Update purchase, re-adjust inventory stocks, items, and recalculate financials.
     */
    public function update(Request $request, PublisherPurchase $purchase): RedirectResponse
    {
        \App\Support\RawMaterialStock::ensureSchema(); // DDL before the transaction
        $validated = $request->validate([
            'purchase_category'           => 'nullable|in:books,raw_materials,other',
            'supplier_name'               => 'nullable|string|max:255',
            'vendor_name'                 => 'nullable|string|max:255',
            'publisher_id'                => 'nullable|integer',
            'publisher_name'              => 'nullable|string|max:255',
            'publisher_phone'             => 'nullable|string|max:50',
            'publisher_address'           => 'nullable|string|max:255',
            'publisher_memo_no'           => 'nullable|string|max:100',
            'purchase_no'                 => 'required|string|max:50|unique:publisher_purchases,purchase_no,' . $purchase->id,
            'purchase_date'               => 'required|date',
            'due_date'                    => 'nullable|date',
            'payment_type'                => 'required|in:cash,credit,partial,installment',
            'installment_count'           => 'nullable|integer|min:1',
            'installment_notes'           => 'nullable|string|max:1000',
            'discount_amount'             => 'nullable|numeric|min:0',
            'notes'                       => 'nullable|string|max:1000',
            'items'                       => 'required|array|min:1',
            'items.*.title'               => 'required|string|max:255',
            'items.*.book_id'             => 'nullable|integer',
            'items.*.author'              => 'nullable|string|max:255',
            'items.*.category_id'         => 'nullable|integer',
            'items.*.category_name'       => 'nullable|string|max:100',
            'items.*.quantity'            => 'nullable|numeric|min:0',
            'items.*.reams_quantity'      => 'nullable|numeric|min:0',
            'items.*.mrp_price'           => 'nullable|numeric|min:0',
            'items.*.purchase_commission_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.cost_price'          => 'required|numeric|min:0',
            'items.*.shop_discount_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.sale_price'          => 'nullable|numeric|min:0',
        ], [
            'purchase_no.required' => 'ক্রয় ইনভয়েস নম্বর দিন।',
            'purchase_no.unique'   => 'এই ইনভয়েস নম্বরটি অন্য ক্রয়ে ব্যবহার করা হয়েছে।',
            'items.required'       => 'কমপক্ষে একটি বই তালিকায় থাকতে হবে।',
            'items.min'            => 'কমপক্ষে একটি বই তালিকায় থাকতে হবে।',
        ]);

        $purchaseCategory = $validated['purchase_category'] ?? ($purchase->purchase_category ?: 'books');
        $vendorName = trim((string)($validated['vendor_name'] ?? $validated['supplier_name'] ?? $validated['publisher_name'] ?? ''));

        if ($purchaseCategory === 'books' && empty($validated['publisher_id']) && empty($vendorName)) {
            return back()->withInput()->withErrors(['publisher_id' => 'অনুগ্রহ করে বিদ্যমান প্রকাশনী বেছে নিন অথবা নতুন প্রকাশনীর নাম লিখুন।']);
        }

        return DB::transaction(function () use ($request, $validated, $purchase, $purchaseCategory, $vendorName) {
            // what the old memo brought in; the difference is moved once the new lines are known
            $oldItems = $purchase->items()->get();
            $oldCopies = $newCopies = [];
            foreach ($oldItems as $oldItem) {
                if ($oldItem->book_id) {
                    $oldCopies[$oldItem->book_id] = ($oldCopies[$oldItem->book_id] ?? 0) + (int) round($oldItem->quantity);
                }
            }
            $purchase->items()->delete();

            // Auto resolve or create Publisher
            $publisherId = null;
            $publisher = null;
            if ($purchaseCategory === 'books') {
                $publisherId = !empty($validated['publisher_id']) ? (int)$validated['publisher_id'] : null;
                $publisherName = $vendorName;

                if (!$publisherId || !Publisher::where('id', $publisherId)->exists()) {
                    if (!empty($publisherName)) {
                        $pub = Publisher::where('name', $publisherName)->first();
                        if (!$pub) {
                            $slugBase = $this->bengaliToEnglish($publisherName) ?: 'pub-' . uniqid();
                            $slug = $slugBase;
                            $c = 1;
                            while (Publisher::where('slug', $slug)->exists()) {
                                $slug = $slugBase . '-' . (++$c);
                            }
                            $pub = Publisher::create([
                                'name' => $publisherName,
                                'slug' => $slug,
                                'phone' => $validated['publisher_phone'] ?? null,
                                'address' => $validated['publisher_address'] ?? null,
                                'is_active' => true,
                            ]);
                        }
                        $publisherId = $pub->id;
                        $publisher = $pub;
                    } else {
                        $pub = Publisher::first();
                        $publisherId = $pub ? $pub->id : null;
                        $publisher = $pub;
                    }
                } else {
                    $publisher = Publisher::find($publisherId);
                }
            }

            $totalAmount = 0.0;
            $discount = (float) ($validated['discount_amount'] ?? 0);

            // Update Purchase header record
            $purchase->purchase_no = $validated['purchase_no'];
            $purchase->purchase_category = $purchaseCategory;
            $purchase->publisher_memo_no = $validated['publisher_memo_no'] ?? null;
            $purchase->publisher_id = $publisherId;
            $purchase->supplier_name = $vendorName ?: ($purchaseCategory === 'books' ? ($publisher?->name ?? 'বই প্রকাশনী') : 'ভেন্ডর');
            $purchase->vendor_name = $vendorName ?: ($purchaseCategory === 'books' ? ($publisher?->name ?? 'বই প্রকাশনী') : 'ভেন্ডর');
            $purchase->vendor_phone = $request->input('vendor_phone') ?: ($publisher ? $publisher->phone : null);
            $purchase->vendor_address = $request->input('vendor_address') ?: ($publisher ? $publisher->address : null);
            $purchase->purchase_date = $validated['purchase_date'];
            $purchase->due_date = $validated['due_date'] ?? null;
            $purchase->payment_type = $validated['payment_type'];
            $purchase->installment_count = !empty($validated['installment_count']) ? (int)$validated['installment_count'] : 1;
            $purchase->installment_notes = $validated['installment_notes'] ?? null;
            $purchase->discount_amount = $discount;
            $purchase->notes = $validated['notes'] ?? null;

            // Process purchase items & sync with Bookshop
            foreach ($validated['items'] as $itemData) {
                $reamsQty = isset($itemData['reams_quantity']) && $itemData['reams_quantity'] !== '' ? (float)$itemData['reams_quantity'] : null;
                $rawQty = isset($itemData['quantity']) && $itemData['quantity'] !== '' ? (float)$itemData['quantity'] : 0.0;
                $qty = ($rawQty > 0) ? $rawQty : ($reamsQty ?: 1.0);
                if ($rawQty <= 0 && ! $reamsQty && isset($itemData['quantity']) && $itemData['quantity'] !== '') {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => "“{$itemData['title']}”-এর পরিমাণ ০ লেখা। সংখ্যা দিন অথবা লাইনটি মুছুন।"]);
                }
                $mrp = (float) ($itemData['mrp_price'] ?? 0);
                $commPercent = (float) ($itemData['purchase_commission_percent'] ?? 0);
                $cost = (float) $itemData['cost_price'];
                $shopDiscPercent = (float) ($itemData['shop_discount_percent'] ?? 0);
                $sale = (float) ($itemData['sale_price'] ?? $cost);

                $itemSubtotal = $qty * $cost;
                $totalAmount += $itemSubtotal;

                $bookId = !empty($itemData['book_id']) ? (int)$itemData['book_id'] : null;
                $authorName = trim((string)($itemData['author'] ?? ''));
                $categoryName = trim((string)($itemData['category_name'] ?? ''));

                if ($purchaseCategory === 'books') {
                    // Auto resolve or create Category
                    $categoryId = !empty($itemData['category_id']) ? (int)$itemData['category_id'] : null;
                    if (!$categoryId && !empty($categoryName)) {
                        $cat = Category::where('name', $categoryName)->first();
                        if (!$cat) {
                            $catSlugBase = $this->bengaliToEnglish($categoryName) ?: 'cat-' . uniqid();
                            $catSlug = $catSlugBase;
                            $c = 1;
                            while (Category::where('slug', $catSlug)->exists()) {
                                $catSlug = $catSlugBase . '-' . (++$c);
                            }
                            $cat = Category::create([
                                'name' => $categoryName,
                                'slug' => $catSlug,
                                'is_active' => true,
                            ]);
                        }
                        $categoryId = $cat->id;
                    }

                    // Auto resolve or create Author using Unified registration
                    $authorId = null;
                    if (!empty($authorName)) {
                        $author = \Modules\Author\Models\Author::findOrCreateUnified([
                            'name'      => $authorName,
                            'is_active' => true,
                        ]);
                        $authorId = $author->id;
                    }

                    // Deduplication: Match existing book by title/publisher/ISBN if bookId wasn't passed
                    if (!$bookId && !empty($itemData['title'])) {
                        $existingBook = Book::where('title', trim($itemData['title']))
                            ->when($publisherId, fn($q) => $q->where('publisher_id', $publisherId))
                            ->first();
                        if (!$existingBook && !empty($itemData['isbn'])) {
                            $existingBook = Book::where('isbn', trim($itemData['isbn']))->first();
                        }
                        if (!$existingBook) {
                            $existingBook = Book::where('title', trim($itemData['title']))->first();
                        }
                        if ($existingBook) {
                            $bookId = $existingBook->id;
                        }
                    }

                    $bookRegularPrice = $mrp > 0 ? $mrp : ($sale > 0 ? $sale : $cost);
                    $bookDiscountPrice = ($sale > 0 && $sale < $bookRegularPrice) ? $sale : null;

                    if ($bookId && Book::where('id', $bookId)->exists()) {
                        $book = Book::find($bookId);
                        // an old memo saved again must not bring back an old price: only a changed line sets it
                        $was = $oldItems->firstWhere('book_id', $bookId);
                        if (! $was || abs((float) $was->mrp_price - $mrp) > 0.004 || abs((float) $was->unit_sale_price - $sale) > 0.004) {
                            $book->price = $bookRegularPrice;
                            $book->discount_price = $bookDiscountPrice;
                        }
                        if (!$book->publisher_id) {
                            $book->publisher_id = $publisherId;
                        }
                        if ($categoryId && !$book->category_id) {
                            $book->category_id = $categoryId;
                        }
                        if ($authorId) {
                            $book->authors()->syncWithoutDetaching([$authorId]);
                        }
                        $book->save();
                    } else {
                        $bookTitle = trim($itemData['title']);
                        $slugBase = $this->bengaliToEnglish($bookTitle) ?: Str::slug(Str::random(8));
                        $slug = $slugBase;
                        $c = 1;
                        while (Book::withTrashed()->where('slug', $slug)->exists()) {
                            $slug = $slugBase . '-' . (++$c);
                        }

                        $newBook = new Book();
                        $newBook->title = $bookTitle;
                        $newBook->slug = $slug;
                        $newBook->publisher_id = $publisherId;
                        $newBook->category_id = $categoryId;
                        $newBook->author_name = !empty($authorName) ? $authorName : null;
                        $newBook->stock_quantity = 0;   // the copies come in below
                        $newBook->stock_status = 'in_stock';
                        $newBook->price = $bookRegularPrice;
                        $newBook->discount_price = $bookDiscountPrice;
                        $newBook->is_active = true;
                        $newBook->published_at = now();
                        $newBook->save();

                        if ($authorId) {
                            $newBook->authors()->syncWithoutDetaching([$authorId]);
                        }

                        $bookId = $newBook->id;
                    }
                } else {
                    $bookId = null;
                    $categoryId = null;
                }

                // Save Purchase Item
                $item = new PublisherPurchaseItem();
                $item->purchase_id = $purchase->id;
                $item->item_type = $itemData['item_type'] ?? ($purchaseCategory === 'books' ? 'book' : ($purchaseCategory === 'raw_materials' ? 'raw_material' : 'other'));
                $item->item_name = $itemData['item_name'] ?? $itemData['title'];
                // raw / other rows reuse the Category box for size and the Author box for quality
                $item->size_spec = $itemData['size_spec'] ?? ($purchaseCategory !== 'books' && $categoryName !== '' ? mb_substr($categoryName, 0, 100) : ($itemData['book_size'] ?? null));
                $item->unit = $itemData['unit'] ?? ($purchaseCategory === 'books' ? 'কপি' : 'পিস');
                $item->quality_spec = $itemData['quality_spec'] ?? ($purchaseCategory !== 'books' ? ($authorName !== '' ? mb_substr($authorName, 0, 100) : null) : ($itemData['cover_type'] ?? null));
                $item->item_notes = $itemData['item_notes'] ?? null;
                $item->book_id = $bookId;
                $item->book_title = $itemData['title'];
                $item->author_name = $authorName ?: null;
                $item->category_id = $categoryId;
                $item->quantity = $qty;
                $item->reams_quantity = isset($itemData['reams_quantity']) && $itemData['reams_quantity'] !== '' ? (float)$itemData['reams_quantity'] : null;
                $item->mrp_price = $mrp;
                $item->purchase_commission_percent = $commPercent;
                $item->unit_cost_price = $cost;
                $item->shop_discount_percent = $shopDiscPercent;
                $item->unit_sale_price = $sale;
                $item->subtotal = $itemSubtotal;
                $item->save();

                if ($bookId && $qty > 0) {
                    $newCopies[$bookId] = ($newCopies[$bookId] ?? 0) + (int) round($qty);
                }
            }

            if ($discount > $totalAmount + 0.004) {
                throw \Illuminate\Validation\ValidationException::withMessages(['discount_amount' => 'ছাড় (৳' . number_format($discount, 2) . ') মোট দামের (৳' . number_format($totalAmount, 2) . ') চেয়ে বেশি হতে পারে না।']);
            }
            $grandTotal = max(0, $totalAmount - $discount);
            $purchase->total_amount = $totalAmount;
            $purchase->grand_total = $grandTotal;
            $purchase->save();

            $paid = round((float) $purchase->payments()->sum('amount'), 2);
            if ($paid > $grandTotal + 0.004) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'এই বিলে ৳' . number_format($paid, 2) . ' পরিশোধ করা আছে, তাই মোট ৳' . number_format($grandTotal, 2) . ' করা যাবে না। আগে পরিশোধের ভাউচার ঠিক করুন।']);
            }

            // Only the difference between the old and the new memo moves: copies sold meanwhile stay sold
            foreach (array_unique(array_merge(array_keys($oldCopies), array_keys($newCopies))) as $id) {
                $this->moveCopies((int) $id, ($newCopies[$id] ?? 0) - ($oldCopies[$id] ?? 0), $purchase, "Purchase #{$purchase->purchase_no} edited");
            }

            // Recalculate paid and due amount
            $purchase->recalculate();
            \App\Support\RawMaterialStock::syncPurchase($purchase->fresh('items')); // raw-material stock book

            return redirect()->route('admin.purchases.show', $purchase->id)
                ->with('success', "ক্রয় ইনভয়েস #{$purchase->purchase_no} সফলভাবে আপডেট ও সংশোধন করা হয়েছে।");
        });
    }

    /**
     * Show single purchase invoice with items and repayment history.
     */
    public function show(PublisherPurchase $purchase): View|JsonResponse
    {
        $purchase->load(['publisher', 'items.book.category', 'payments.recorder', 'creator']);
        $paymentMethods = PublisherPayment::paymentMethods();
        $settings = IdeaAccountingController::getInvoiceSettings();

        // Calculate previous dues and pending memo breakdown for this publisher or vendor
        $publisherId = $purchase->publisher_id;
        $vendorName = $purchase->vendor_name ?: $purchase->supplier_name;

        $partySummary = $this->getPartyFinancialSummary($publisherId, $vendorName, $purchase->id);
        $previousDue = (float) ($partySummary['previous_due'] ?? 0);
        $previousInvoices = $partySummary['pending_invoices'] ?? [];
        $totalPayable = (float) $purchase->grand_total + $previousDue;
        $currentPaid = (float) $purchase->paid_amount;
        $currentDue = (float) $purchase->due_amount;
        $netTotalDue = max(0, $previousDue + $currentDue);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success'           => true,
                'purchase'          => $purchase,
                'party_name'        => $purchase->party_name,
                'party_phone'       => $purchase->party_phone,
                'party_address'     => $purchase->party_address,
                'items'             => $purchase->items,
                'payments'          => $purchase->payments,
                'previous_due'      => $previousDue,
                'net_total_due'     => $netTotalDue,
            ]);
        }

        return view('admin.purchases.show', compact(
            'purchase', 'paymentMethods', 'settings',
            'previousDue', 'previousInvoices', 'totalPayable', 'currentPaid', 'currentDue', 'netTotalDue', 'partySummary'
        ));
    }

    /**
     * Repayment history, installment payments list, and vendor ledger overview.
     */
    public function payments(Request $request): View
    {
        $publisherId = (int) $request->string('publisher_id')->value() ?: null;
        $vendorName = $request->string('vendor_name')->trim()->value();
        $method = $request->string('payment_method')->value() ?: null;
        $category = $request->string('category')->value() ?: null;
        $dateFrom = self::day($request->input('date_from'));
        $dateTo = self::day($request->input('date_to'));
        $search = $request->string('search')->trim()->value();

        $query = PublisherPayment::query()
            ->with(['publisher', 'purchase', 'recorder'])
            ->when($publisherId, fn($q) => $q->where('publisher_id', $publisherId))
            ->when($vendorName, function($q) use ($vendorName) {
                $q->where(function($sub) use ($vendorName) {
                    $sub->where('vendor_name', $vendorName)
                        ->orWhereHas('purchase', fn($p) => $p->where('vendor_name', $vendorName)->orWhere('supplier_name', $vendorName));
                });
            })
            ->when($method, fn($q) => $q->where('payment_method', $method))
            ->when($category, function($q) use ($category) {
                $q->whereHas('purchase', fn($p) => $p->where('purchase_category', $category));
            })
            ->when($dateFrom, fn($q) => $q->whereDate('payment_date', '>=', $dateFrom))
            ->when($dateTo, fn($q) => $q->whereDate('payment_date', '<=', $dateTo))
            ->when($search, function($q, $term) {
                $like = '%' . $term . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('payment_no', 'like', $like)
                      ->orWhere('transaction_ref', 'like', $like)
                      ->orWhere('note', 'like', $like)
                      ->orWhere('vendor_name', 'like', $like)
                      ->orWhereHas('publisher', fn($p) => $p->where('name', 'like', $like))
                      ->orWhereHas('purchase', fn($p) => $p->where(fn($x) => $x->where('purchase_no', 'like', $like)->orWhere('vendor_name', 'like', $like)->orWhere('supplier_name', 'like', $like)));
                });
            })
            ->latest('payment_date')
            ->latest('id');

        $payments = $query->paginate(20)->withQueryString();

        $publishers = Publisher::orderBy('name')->pluck('name', 'id')->all();
        $paymentMethods = PublisherPayment::paymentMethods();

        // Get unique vendors (raw materials, press, paper shops, other)
        $rawVendors = PublisherPurchase::whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->distinct()
            ->pluck('vendor_name')
            ->merge(
                PublisherPurchase::whereNotNull('supplier_name')
                    ->where('supplier_name', '!=', '')
                    ->distinct()
                    ->pluck('supplier_name')
            )
            ->unique()
            ->sort()
            ->values()
            ->all();

        // Fetch all pending purchases with safe party name and due amounts
        $pendingPurchases = PublisherPurchase::whereIn('payment_status', ['due', 'partial'])
            ->with('publisher')
            ->orderBy('purchase_date')
            ->get();

        // Overall stats
        $totalPaidSum = (float) PublisherPayment::sum('amount');
        $totalDueSum = (float) PublisherPurchase::sum('due_amount');
        $totalPurchaseSum = (float) PublisherPurchase::sum('grand_total');
        $pendingCount = $pendingPurchases->count();

        // Build summary cards for vendor ledger
        $vendorLedgers = $this->buildVendorLedgersSummary();
        $settings = IdeaAccountingController::getInvoiceSettings();

        return view('admin.purchases.payments', compact(
            'payments', 'publishers', 'rawVendors', 'paymentMethods', 'pendingPurchases',
            'totalPaidSum', 'totalDueSum', 'totalPurchaseSum', 'pendingCount',
            'vendorLedgers', 'publisherId', 'vendorName', 'method', 'category', 'dateFrom', 'dateTo', 'search', 'settings'
        ));
    }

    /**
     * Dedicated Vendor / Supplier / Press / Paper Shop Running Ledger & Statement.
     */
    public function ledger(Request $request): View
    {
        $publisherId = (int) $request->string('publisher_id')->value() ?: null;
        $vendorName = $request->string('vendor_name')->trim()->value();
        $partyKey = $request->string('party')->value(); // e.g. "pub_1" or "vendor_XYZ"
        $category = $request->string('category')->value() ?: null;
        $search = $request->string('search')->trim()->value();
        $hasDue = $request->boolean('has_due');
        $dateFrom = self::day($request->input('date_from'));
        $dateTo = self::day($request->input('date_to'));

        if (!empty($partyKey)) {
            if (str_starts_with($partyKey, 'pub_')) {
                $publisherId = (int) substr($partyKey, 4);
                $vendorName = null;
            } elseif (str_starts_with($partyKey, 'vendor_')) {
                $vendorName = substr($partyKey, 7);
                $publisherId = null;
            }
        }

        $publishers = Publisher::orderBy('name')->pluck('name', 'id')->all();
        $rawVendors = PublisherPurchase::whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->distinct()
            ->pluck('vendor_name')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $paymentMethods = PublisherPayment::paymentMethods();
        $invoiceSettings = IdeaAccountingController::getInvoiceSettings();

        // If a specific party is selected, generate their detailed running statement
        $statement = null;
        $activeParty = null;

        if ($publisherId || !empty($vendorName)) {
            $statement = $this->generatePartyStatement($publisherId, $vendorName, $dateFrom, $dateTo);
            $activeParty = $statement['party'];
        }

        $allSummaries = $this->buildVendorLedgersSummary($search, $category, $hasDue, $dateFrom, $dateTo);

        return view('admin.purchases.ledger', compact(
            'publishers', 'rawVendors', 'paymentMethods', 'statement', 'activeParty',
            'allSummaries', 'publisherId', 'vendorName', 'category', 'search', 'hasDue',
            'dateFrom', 'dateTo', 'invoiceSettings'
        ));
    }

    /**
     * Printable Official Vendor Payment Voucher Slip.
     */
    public function paymentVoucher(PublisherPayment $payment): View
    {
        $payment->load(['purchase.publisher', 'recorder']);
        $settings = IdeaAccountingController::getInvoiceSettings();
        
        $partyName = $payment->party_name;
        $partyPhone = $payment->purchase ? ($payment->purchase->party_phone ?: ($payment->publisher?->phone ?? '—')) : '—';
        $partyAddress = $payment->purchase ? ($payment->purchase->party_address ?: ($payment->publisher?->address ?? '—')) : '—';
        
        return view('admin.purchases.voucher', compact('payment', 'settings', 'partyName', 'partyPhone', 'partyAddress'));
    }

    /**
     * Record a new payment (either against a specific purchase or direct to supplier ledger with FIFO auto-settlement).
    */
    public function storePayment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_target'  => 'nullable|in:specific_invoice,supplier_account',
            'purchase_id'     => 'nullable|integer|exists:publisher_purchases,id',
            'publisher_id'    => 'nullable|integer|exists:publishers,id',
            'vendor_name'     => 'nullable|string|max:255',
            'payment_date'    => 'required|date',
            'amount'          => 'required|numeric|min:0.01',
            'payment_method'  => 'required|string|max:50',
            'transaction_ref' => 'nullable|string|max:100',
            'note'            => 'nullable|string|max:500',
            'due_date'        => 'nullable|date', // Optional next installment deadline
        ], [
            'amount.required' => 'পরিশোধের পরিমাণ টাকা দিন।',
            'amount.min'      => 'পরিশোধের পরিমাণ কমপক্ষে ০.০১ টাকা হতে হবে।',
        ]);

        $amount = (float) $validated['amount'];
        $paymentDate = $validated['payment_date'];
        $paymentMethod = $validated['payment_method'];
        $trxRef = $validated['transaction_ref'] ?? null;
        $note = $validated['note'] ?? null;
        $dueDate = $request->filled('due_date') ? $request->input('due_date') : null;

        return DB::transaction(function () use ($validated, $amount, $paymentDate, $paymentMethod, $trxRef, $note, $dueDate) {
            $purchaseId = !empty($validated['purchase_id']) ? (int)$validated['purchase_id'] : null;

            // 1. SPECIFIC INVOICE PAYMENT
            if ($purchaseId) {
                $purchase = PublisherPurchase::whereKey($purchaseId)->lockForUpdate()->firstOrFail();
                $purchaseDue = round(max(0, (float) $purchase->grand_total - (float) $purchase->payments()->sum('amount')), 2);
                if ($amount > $purchaseDue + 0.004) {
                    $msg = 'পরিশোধের পরিমাণ (৳' . number_format($amount, 2) . ') বকেয়ার (৳' . number_format($purchaseDue, 2) . ') চেয়ে বেশি হতে পারে না।';
                    if (request()->wantsJson() || request()->ajax()) {
                        return response()->json(['success' => false, 'message' => $msg], 422);
                    }
                    return back()->withInput()->with('error', $msg);
                }
                $payNo = PublisherPayment::nextPaymentNo();

                PublisherPayment::create([
                    'purchase_id'     => $purchase->id,
                    'publisher_id'    => $purchase->publisher_id,
                    'vendor_name'     => $purchase->vendor_name ?: $purchase->supplier_name,
                    'payment_no'      => $payNo,
                    'payment_date'    => $paymentDate,
                    'amount'          => $amount,
                    'payment_method'  => $paymentMethod,
                    'transaction_ref' => $trxRef,
                    'note'            => $note,
                    'recorded_by'     => auth()->id(),
                ]);

                if ($dueDate !== null || request()->has('due_date')) {
                    $purchase->due_date = $dueDate;
                }

                $purchase->recalculate();

                $party = $purchase->party_name;

                if (request()->wantsJson() || request()->ajax()) {
                    return response()->json([
                        'success'        => true,
                        'message'        => "Payment of ৳" . number_format($amount, 2) . " recorded for invoice #{$purchase->purchase_no} (Voucher #{$payNo})",
                        'purchase_id'    => $purchase->id,
                        'purchase_no'    => $purchase->purchase_no,
                        'paid_amount'    => (float)$purchase->paid_amount,
                        'due_amount'     => (float)$purchase->due_amount,
                        'payment_status' => $purchase->payment_status,
                    ]);
                }

                return back()->with('success', "ইনভয়েস #{$purchase->purchase_no} ({$party})-এর বিপরীতে ৳" . number_format($amount, 2) . " টাকা সফলভাবে পরিশোধ রেকর্ড করা হয়েছে (ভাউচার #{$payNo})।");
            }

            // 2. SUPPLIER ACCOUNT / RUNNING LEDGER PAYMENT (FIFO Auto-Settlement across due invoices)
            $publisherId = !empty($validated['publisher_id']) ? (int)$validated['publisher_id'] : null;
            $vendorName = trim((string)($validated['vendor_name'] ?? ''));

            if (!$publisherId && empty($vendorName)) {
                if (request()->wantsJson() || request()->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'অনুগ্রহ করে একটি ক্রয় ইনভয়েস নির্বাচন করুন অথবা সরবরাহকারী/ভেন্ডরের নাম দিন।',
                    ], 422);
                }
                return back()->withInput()->withErrors(['purchase_id' => 'অনুগ্রহ করে একটি ক্রয় ইনভয়েস নির্বাচন করুন অথবা সরবরাহকারী/ভেন্ডরের নাম দিন।']);
            }

            // Find all pending / partial due purchases for this party in chronological order
            $duePurchasesQuery = PublisherPurchase::whereIn('payment_status', ['due', 'partial'])
                ->orderBy('purchase_date', 'asc')
                ->orderBy('id', 'asc');

            if ($publisherId) {
                $duePurchasesQuery->where('publisher_id', $publisherId);
                $pubModel = Publisher::find($publisherId);
                $partyDisplayName = $pubModel ? $pubModel->name : 'প্রকাশনী #' . $publisherId;
            } else {
                $duePurchasesQuery->where(function($q) use ($vendorName) {
                    $q->where('vendor_name', $vendorName)->orWhere('supplier_name', $vendorName);
                });
                $partyDisplayName = $vendorName;
            }

            $duePurchases = $duePurchasesQuery->get();
            $remainingPayment = $amount;
            $settledInvoices = [];

            foreach ($duePurchases as $p) {
                if ($remainingPayment <= 0.001) {
                    break;
                }

                $pDue = (float) $p->due_amount;
                if ($pDue <= 0) continue;

                $allocatedAmount = min($remainingPayment, $pDue);
                $payNo = PublisherPayment::nextPaymentNo();

                PublisherPayment::create([
                    'purchase_id'     => $p->id,
                    'publisher_id'    => $p->publisher_id,
                    'vendor_name'     => $p->vendor_name ?: ($p->supplier_name ?: $vendorName),
                    'payment_no'      => $payNo,
                    'payment_date'    => $paymentDate,
                    'amount'          => $allocatedAmount,
                    'payment_method'  => $paymentMethod,
                    'transaction_ref' => $trxRef,
                    'note'            => $note ? "{$note} [সাপ্লায়ার চলতি খাতা থেকে সমন্বয়]" : "সাপ্লায়ার চলতি খাতা থেকে ইনভয়েস #{$p->purchase_no} সমন্বয়",
                    'recorded_by'     => auth()->id(),
                ]);

                if ($dueDate !== null || request()->has('due_date')) {
                    $p->due_date = $dueDate;
                }

                $p->recalculate();
                $settledInvoices[] = "#{$p->purchase_no} (৳" . number_format($allocatedAmount, 2) . ")";
                $remainingPayment -= $allocatedAmount;
            }

            // If there was extra money or no due invoices at all, record a standalone unallocated payment on account
            if ($remainingPayment > 0.001 || empty($settledInvoices)) {
                $payNo = PublisherPayment::nextPaymentNo();
                PublisherPayment::create([
                    'purchase_id'     => null,
                    'publisher_id'    => $publisherId,
                    'vendor_name'     => $vendorName ?: null,
                    'payment_no'      => $payNo,
                    'payment_date'    => $paymentDate,
                    'amount'          => $remainingPayment > 0.001 ? $remainingPayment : $amount,
                    'payment_method'  => $paymentMethod,
                    'transaction_ref' => $trxRef,
                    'note'            => $note ? "{$note} [চলতি খাতা অগ্রিম/অতিরিক্ত জমা]" : "চলতি খাতা জমা / কিস্তি",
                    'recorded_by'     => auth()->id(),
                ]);
            }

            $settledSummary = !empty($settledInvoices) ? ' (' . implode(', ', $settledInvoices) . ')' : '';

            if (request()->wantsJson() || request()->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => "Payment of ৳" . number_format($amount, 2) . " recorded for {$partyDisplayName}{$settledSummary}",
                ]);
            }

            return back()->with('success', "{$partyDisplayName}-এর চলতি খাতায় ৳" . number_format($amount, 2) . " টাকা সফলভাবে জমা ও সমন্বয় করা হয়েছে{$settledSummary}!");
        });
    }

    /**
     * Delete an existing repayment and re-sync invoice dues.
     */
    public function destroyPayment(PublisherPayment $payment): RedirectResponse
    {
        $purchase = $payment->purchase;
        $amount = (float) $payment->amount;
        $voucherNo = $payment->payment_no;

        $payment->delete();

        if ($purchase) {
            $purchase->recalculate();
        }

        return back()->with('success', "পরিশোধ ভাউচার #{$voucherNo} (৳" . number_format($amount, 2) . ") সফলভাবে মুছে ফেলা হয়েছে এবং বকেয়া পুনঃগণনা করা হয়েছে।");
    }

    /**
     * Helper to build master ledger summaries for all active suppliers / vendors / publishers with aging.
     */
    public function buildVendorLedgersSummary(?string $search = null, ?string $categoryFilter = null, bool $hasDueOnly = false, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $purchases = PublisherPurchase::with('publisher')
            ->when($dateFrom, fn($q) => $q->whereDate('purchase_date', '>=', $dateFrom))
            ->when($dateTo, fn($q) => $q->whereDate('purchase_date', '<=', $dateTo))
            ->when($categoryFilter, fn($q) => $q->where('purchase_category', $categoryFilter))
            ->get();

        $standalonePayments = PublisherPayment::with('publisher')->whereNull('purchase_id')
            ->when($dateFrom, fn ($q) => $q->whereDate('payment_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('payment_date', '<=', $dateTo))->get();

        $parties = [];
        $today = \Carbon\Carbon::today();

        // 1. Process from purchases
        foreach ($purchases as $p) {
            $isPub = !empty($p->publisher_id) && $p->publisher;
            $key = $isPub ? 'pub_' . $p->publisher_id : 'vendor_' . ($p->vendor_name ?: ($p->supplier_name ?: 'Unknown'));
            $name = $p->party_name;
            $category = $p->purchase_category ?: ($isPub ? 'books' : 'raw_materials');
            $phone = $p->party_phone ?: ($isPub ? ($p->publisher->phone ?? '—') : '—');
            $address = $p->party_address ?: ($isPub ? ($p->publisher->address ?? '—') : '—');

            if (!isset($parties[$key])) {
                $parties[$key] = [
                    'key'              => $key,
                    'party_type'       => $isPub ? 'publisher' : 'vendor',
                    'publisher_id'     => $p->publisher_id,
                    'vendor_name'      => $p->vendor_name ?: $p->supplier_name,
                    'name'             => $name,
                    'phone'            => $phone,
                    'address'          => $address,
                    'category'         => $category,
                    'total_billed'     => 0.0,
                    'total_paid'       => 0.0,
                    'current_due'      => 0.0,
                    'advance'          => 0.0,
                    'invoice_count'    => 0,
                    'overdue_count'    => 0,
                    'last_transaction' => null,
                    'aging'            => [
                        'current'  => 0.0, // 0-30 days
                        'days_30'  => 0.0, // 31-60 days
                        'days_60'  => 0.0, // 61-90 days
                        'days_90p' => 0.0, // 90+ days
                    ],
                ];
            }

            if ($phone !== '—' && $parties[$key]['phone'] === '—') {
                $parties[$key]['phone'] = $phone;
            }
            if ($address !== '—' && $parties[$key]['address'] === '—') {
                $parties[$key]['address'] = $address;
            }

            $parties[$key]['total_billed'] += (float)$p->grand_total;
            $parties[$key]['total_paid'] += (float)$p->paid_amount;
            $pDue = (float)$p->due_amount;
            $parties[$key]['current_due'] += $pDue;
            $parties[$key]['invoice_count'] += 1;

            if ($p->is_overdue) {
                $parties[$key]['overdue_count'] += 1;
            }

            if (!$parties[$key]['last_transaction'] || $p->purchase_date > $parties[$key]['last_transaction']) {
                $parties[$key]['last_transaction'] = $p->purchase_date;
            }

            // Calculate Accounts Payable Aging
            if ($pDue > 0) {
                $pDate = $p->purchase_date ?: $p->created_at;
                $days = $pDate ? (int) $pDate->copy()->startOfDay()->diffInDays($today) : 0;
                $parties[$key]['aging'][IdeaAccountingController::ageBucket($days)] += $pDue;
            }
        }

        // 2. Adjust standalone payments on account
        foreach ($standalonePayments as $pay) {
            $isPub = !empty($pay->publisher_id);
            $key = $isPub ? 'pub_' . $pay->publisher_id : 'vendor_' . ($pay->vendor_name ?: 'Unknown');

            if ($categoryFilter && ! isset($parties[$key])) {
                continue;
            }
            $parties[$key] ??= [
                'key' => $key, 'party_type' => $isPub ? 'publisher' : 'vendor', 'publisher_id' => $pay->publisher_id, 'vendor_name' => $pay->vendor_name,
                'name' => $pay->party_name, 'phone' => $pay->publisher?->phone ?: '—', 'address' => $pay->publisher?->address ?: '—', 'category' => $isPub ? 'books' : 'raw_materials',
                'total_billed' => 0.0, 'total_paid' => 0.0, 'current_due' => 0.0, 'advance' => 0.0, 'invoice_count' => 0, 'overdue_count' => 0, 'last_transaction' => $pay->payment_date,
                'aging' => ['current' => 0.0, 'days_30' => 0.0, 'days_60' => 0.0, 'days_90p' => 0.0],
            ];
            $row = &$parties[$key];
            $left = (float) $pay->amount;
            $row['total_paid'] += $left;
            $covered = min($left, $row['current_due']);
            $row['current_due'] = round($row['current_due'] - $covered, 2);
            $row['advance'] = round($row['advance'] + $left - $covered, 2);
            foreach (['days_90p', 'days_60', 'days_30', 'current'] as $bucket) {   // the oldest dues are covered first
                $use = min($covered, $row['aging'][$bucket]);
                $row['aging'][$bucket] = round($row['aging'][$bucket] - $use, 2);
                $covered -= $use;
            }
            unset($row);
        }

        // Filter search term
        if (!empty($search)) {
            $term = mb_strtolower($search);
            $parties = array_filter($parties, function ($c) use ($term) {
                return str_contains(mb_strtolower($c['name']), $term) ||
                       str_contains(mb_strtolower($c['phone']), $term) ||
                       str_contains(mb_strtolower($c['address']), $term);
            });
        }

        // Filter has_due only
        if ($hasDueOnly) {
            $parties = array_filter($parties, fn($c) => $c['current_due'] > 0);
        }

        // Sort parties by highest due balance first
        uasort($parties, fn($a, $b) => $b['current_due'] <=> $a['current_due']);

        return array_values($parties);
    }

    /**
     * Helper to generate full chronological statement for a specific vendor or publisher.
     */
    public function generatePartyStatement(?int $publisherId, ?string $vendorName, ?string $dateFrom, ?string $dateTo): array
    {
        $purchasesQuery = PublisherPurchase::with(['items', 'payments.recorder'])
            ->when($publisherId, fn($q) => $q->where('publisher_id', $publisherId))
            ->when(!$publisherId && $vendorName, fn($q) => $q->where(fn($sub) => $sub->where('vendor_name', $vendorName)->orWhere('supplier_name', $vendorName)));

        $paymentsQuery = PublisherPayment::with(['purchase', 'recorder'])
            ->when($publisherId, fn($q) => $q->where('publisher_id', $publisherId))
            ->when(!$publisherId && $vendorName, fn($q) => $q->where(fn($sub) => $sub->where('vendor_name', $vendorName)->orWhereHas('purchase', fn($p) => $p->where('vendor_name', $vendorName)->orWhere('supplier_name', $vendorName))));

        $allPurchases = $purchasesQuery->get();
        $allPayments = $paymentsQuery->get();
        $latestPurchase = $allPurchases->last();

        $partyInfo = [
            'name'     => $publisherId ? (Publisher::find($publisherId)?->name ?? 'Publisher #' . $publisherId) : ($vendorName ?: 'Vendor'),
            'phone'    => $publisherId ? (Publisher::find($publisherId)?->phone ?? '—') : ($latestPurchase?->party_phone ?? '—'),
            'address'  => $publisherId ? (Publisher::find($publisherId)?->address ?? '—') : ($latestPurchase?->party_address ?? '—'),
            'category' => $publisherId ? 'books' : ($allPurchases->first()?->purchase_category ?? 'raw_materials'),
            'type'     => $publisherId ? 'publisher' : 'vendor',
            'pub_id'   => $publisherId,
            'vendor'   => $vendorName,
        ];

        // Due Purchases for Quick Settlement
        $duePurchases = $allPurchases->filter(fn($p) => (float)$p->due_amount > 0);

        // Combine into unified entries
        $entries = [];

        foreach ($allPurchases as $pur) {
            $itemTitles = $pur->items->pluck('item_name')->filter()->take(3)->implode(', ');
            $desc = "ক্রয় চালান/বিল #{$pur->purchase_no}";
            if ($itemTitles) $desc .= " ({$itemTitles})";

            $entries[] = [
                'date'        => $pur->purchase_date ? $pur->purchase_date->format('Y-m-d') : $pur->created_at->format('Y-m-d'),
                'sort_time'   => $pur->purchase_date ? $pur->purchase_date->timestamp : $pur->created_at->timestamp,
                'type'        => 'purchase',
                'type_label'  => 'বাকিতে ক্রয় দাবি (Purchase)',
                'ref_no'      => $pur->purchase_no,
                'purchase_id' => $pur->id,
                'due_date'    => $pur->due_date ? $pur->due_date->format('d M, Y') : null,
                'is_overdue'  => $pur->is_overdue,
                'description' => $desc,
                'category'    => $pur->purchase_category,
                'debit'       => (float) $pur->grand_total, // Payable added
                'credit'      => 0.0,
                'notes'       => $pur->notes,
            ];

            // If this purchase has legacy paid_amount > 0 and no explicit payments linked
            $hasLinkedPayments = $allPayments->where('purchase_id', $pur->id)->count() > 0;
            if (!$hasLinkedPayments && (float)$pur->paid_amount > 0) {
                $entries[] = [
                    'date'        => $pur->purchase_date ? $pur->purchase_date->format('Y-m-d') : $pur->created_at->format('Y-m-d'),
                    'sort_time'   => ($pur->purchase_date ? $pur->purchase_date->timestamp : $pur->created_at->timestamp) + 1,
                    'type'        => 'payment',
                    'type_label'  => 'অগ্রিম পরিশোধ (Advance Paid)',
                    'ref_no'      => $pur->purchase_no . '-ADV',
                    'purchase_id' => $pur->id,
                    'payment_id'  => null,
                    'description' => "ক্রয় চালান #{$pur->purchase_no} এর অগ্রিম পরিশোধ",
                    'category'    => $pur->purchase_category,
                    'debit'       => 0.0,
                    'credit'      => (float) $pur->paid_amount,
                    'notes'       => 'অগ্রিম পরিশোধ',
                    'method'      => $pur->payment_method ?: 'cash',
                ];
            }
        }

        foreach ($allPayments as $pay) {
            $desc = "পরিশোধ / কিস্তি প্রদান (ভাউচার #{$pay->payment_no})";
            if ($pay->purchase) {
                $desc .= " — বিল #{$pay->purchase->purchase_no}";
            }
            if ($pay->transaction_ref) {
                $desc .= " (Trx: {$pay->transaction_ref})";
            }

            $entries[] = [
                'date'        => $pay->payment_date ? $pay->payment_date->format('Y-m-d') : $pay->created_at->format('Y-m-d'),
                'sort_time'   => ($pay->payment_date ? $pay->payment_date->timestamp : $pay->created_at->timestamp) + 1, // payments after purchases on same day
                'type'        => 'payment',
                'type_label'  => 'কিস্তি পরিশোধ (Payment)',
                'ref_no'      => $pay->payment_no,
                'purchase_id' => $pay->purchase_id,
                'payment_id'  => $pay->id,
                'description' => $desc,
                'category'    => $pay->purchase?->purchase_category ?? 'payment',
                'debit'       => 0.0,
                'credit'      => (float) $pay->amount, // Paid
                'notes'       => $pay->note,
                'method'      => $pay->payment_method,
            ];
        }

        // Sort chronologically
        usort($entries, fn($a, $b) => $a['sort_time'] <=> $b['sort_time']);

        // Calculate opening balance before $dateFrom if filter is active
        $openingBalance = 0.0;
        $totalBilled = 0.0;
        $totalPaid = 0.0;
        $filteredEntries = [];

        if ($dateFrom) {
            foreach ($entries as $e) {
                if ($e['date'] < $dateFrom) {
                    $openingBalance += ($e['debit'] - $e['credit']);
                    $totalBilled += $e['debit'];
                    $totalPaid += $e['credit'];
                }
            }
            if ($openingBalance != 0) {
                $filteredEntries[] = [
                    'date'        => $dateFrom,
                    'sort_time'   => strtotime($dateFrom) - 1,
                    'type'        => 'opening',
                    'type_label'  => 'প্রারম্ভিক জের (Opening Balance)',
                    'ref_no'      => 'B/F',
                    'purchase_id' => null,
                    'payment_id'  => null,
                    'description' => "বিগত হিসাব হতে প্রারম্ভিক জের (Opening Balance brought forward)",
                    'category'    => 'opening',
                    'debit'       => $openingBalance > 0 ? $openingBalance : 0.0,
                    'credit'      => $openingBalance < 0 ? abs($openingBalance) : 0.0,
                    'notes'       => 'পূর্বের জের',
                    'method'      => null,
                    'balance'     => $openingBalance,
                ];
            }
        }

        $runningBalance = $openingBalance;

        foreach ($entries as $e) {
            if ($dateFrom && $e['date'] < $dateFrom) {
                continue;
            }
            if ($dateTo && $e['date'] > $dateTo) {
                continue;
            }

            $runningBalance += ($e['debit'] - $e['credit']);
            $e['balance'] = $runningBalance;
            $totalBilled += $e['debit'];
            $totalPaid += $e['credit'];
            $filteredEntries[] = $e;
        }

        return [
            'party'           => $partyInfo,
            'entries'         => array_values($filteredEntries),
            'due_purchases'   => $duePurchases,
            'total_billed'    => $totalBilled,
            'total_paid'      => $totalPaid,
            'net_due_balance' => max(0, $totalBilled - $totalPaid),
            'total_entries'   => count($filteredEntries),
        ];
    }

    /**
     * Delete a purchase and safely roll back inventory stock quantities.
     */
    public function destroy(PublisherPurchase $purchase): RedirectResponse
    {
        $no = $purchase->purchase_no;
        \App\Support\RawMaterialStock::ensureSchema(); // DDL before the transaction

        // The copies of this memo go out again
        DB::transaction(function () use ($purchase, $no) {
        foreach ($purchase->items as $item) {
            if ($item->book_id) {
                $this->moveCopies((int) $item->book_id, -(int) round($item->quantity), $purchase, "Purchase #{$no} deleted");
            }
        }

        foreach ($purchase->items as $item) {
            if ($item->product_id && $product = \App\Models\Product::find($item->product_id)) {
                $had = (int) $product->stock;
                $product->stock = max(0, $had - (int) $item->quantity);
                $product->stock_status = $product->stock > 0 ? 'in_stock' : 'out_of_stock';
                $product->save();
                \App\Support\ProductStock::log($product->id, $had, (int) $product->stock, 'purchase_void', 'Purchase', $purchase->id, $purchase->purchase_no);
            }
        }

        $purchase->payments()->delete();
        $purchase->items()->delete();
        $purchase->delete();
        });
        \App\Support\RawMaterialStock::syncPurchase($purchase); // trashed: its stock-in moves go away

        return redirect()->route('admin.purchases.index')
            ->with('success', "ক্রয় ইনভয়েস #{$no} সফলভাবে মুছে ফেলা হয়েছে এবং ইনভেন্টরি স্টক সমন্বয় করা হয়েছে।");
    }

    /**
     * Monthly Purchase & Sales Comprehensive Report.
     */
    public function monthlyReport(Request $request): View
    {
        $month = (int) ($request->string('month')->value() ?: date('n'));
        $year = (int) ($request->string('year')->value() ?: date('Y'));

        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }
        if ($year < 2020 || $year > 2035) {
            $year = (int) date('Y');
        }

        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));

        // 1. All Purchases in this month
        $purchases = PublisherPurchase::with(['publisher', 'items.book', 'payments'])
            ->whereDate('purchase_date', '>=', $startDate)
            ->whereDate('purchase_date', '<=', $endDate)
            ->latest('purchase_date')
            ->get();

        $booksPurchases = $purchases->filter(fn($p) => $p->purchase_category === 'books' || is_null($p->purchase_category));
        $rawPurchases = $purchases->filter(fn($p) => $p->purchase_category === 'raw_materials');
        $otherPurchases = $purchases->filter(fn($p) => $p->purchase_category === 'other');
        $stationeryPurchases = $purchases->filter(fn($p) => $p->purchase_category === 'stationery');
        $electronicsPurchases = $purchases->filter(fn($p) => $p->purchase_category === 'electronics');
        $groceryPurchases = $purchases->filter(fn($p) => $p->purchase_category === 'grocery');

        // Raw Materials Categorized Breakdown (কাগজ, ছাপা বিল, বাঁধাই বিল, প্লেট, কালি, অন্যান্য)
        $rawItems = PublisherPurchaseItem::whereHas('purchase', function($q) use ($startDate, $endDate) {
            $q->where('purchase_category', 'raw_materials')
              ->whereDate('purchase_date', '>=', $startDate)
              ->whereDate('purchase_date', '<=', $endDate);
        })->get();

        $paperTotal = 0; $printTotal = 0; $bindingTotal = 0; $plateTotal = 0; $otherRawTotal = 0;
        foreach ($rawItems as $rItem) {
            $name = mb_strtolower($rItem->item_name ?: $rItem->book_title);
            $sub = (float) $rItem->subtotal;
            if (str_contains($name, 'কাগজ') || str_contains($name, 'paper') || str_contains($name, 'রিম') || str_contains($name, 'আর্টকার্ড')) {
                $paperTotal += $sub;
            } elseif (str_contains($name, 'ছাপা') || str_contains($name, 'প্রিন্ট') || str_contains($name, 'print') || str_contains($name, 'কালার') || str_contains($name, 'ইম্প্রেশন')) {
                $printTotal += $sub;
            } elseif (str_contains($name, 'বাঁধাই') || str_contains($name, 'বাইন্ডিং') || str_contains($name, 'bind') || str_contains($name, 'ল্যামিনেশন')) {
                $bindingTotal += $sub;
            } elseif (str_contains($name, 'প্লেট') || str_contains($name, 'plate')) {
                $plateTotal += $sub;
            } else {
                $otherRawTotal += $sub;
            }
        }

        // 2. Sales in this month (from Orders)
        $orders = \App\Models\Order::counted()
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->latest()
            ->get();

        $onlineSales = (float) $orders->sum('total_amount');
        // the counter, the sellers' bills and the shop's own bills sell the same books
        $between = fn ($q, string $column) => $q->whereDate($column, '>=', $startDate)->whereDate($column, '<=', $endDate);
        $posSales = \App\Support\SchemaCache::has('pos_sales') ? (float) $between(\App\Models\PosSale::where('status', '!=', 'voided'), 'created_at')->sum('total') : 0.0;
        $sellerSales = \App\Support\SchemaCache::has('bills') ? (float) $between(\App\Models\Bill::sales(), 'bill_date')->sum('total') : 0.0;
        $invoiceSales = array_sum(array_column(\App\Support\CashFigures::invoiceSales(\Carbon\Carbon::parse($startDate)->toDateString(), \Carbon\Carbon::parse($endDate)->toDateString()), 'total'));
        $salesBy = ['অনলাইন অর্ডার' => $onlineSales, 'কাউন্টার' => $posSales, 'সেলার বিল' => $sellerSales, 'বিল ও চালান' => (float) $invoiceSales];
        $totalSalesAmount = array_sum($salesBy);
        $totalOrdersCount = $orders->count();
        $deliveredOrders = $orders->where('status', 'delivered');
        $deliveredSalesAmount = (float) $deliveredOrders->sum('total_amount');

        // Financial Totals
        $totalPurchaseAmount = (float) $purchases->sum('grand_total');
        $totalPurchasePaid = (float) $purchases->sum('paid_amount');
        $totalPurchaseDue = (float) $purchases->sum('due_amount');

        $booksPurchaseTotal = (float) $booksPurchases->sum('grand_total');
        $rawPurchaseTotal = (float) $rawPurchases->sum('grand_total');
        $otherPurchaseTotal = (float) $otherPurchases->sum('grand_total');
        $stationeryPurchaseTotal = (float) $stationeryPurchases->sum('grand_total');
        $electronicsPurchaseTotal = (float) $electronicsPurchases->sum('grand_total');
        $appliancePurchases = $purchases->filter(fn($p) => $p->purchase_category === 'appliance');

        $netBalance = $totalSalesAmount - $totalPurchaseAmount;
        $settings = IdeaAccountingController::getInvoiceSettings();

        return view('admin.purchases.monthly-report', compact(
            'month', 'year', 'startDate', 'endDate',
            'purchases', 'booksPurchases', 'rawPurchases', 'otherPurchases', 'stationeryPurchases', 'electronicsPurchases', 'groceryPurchases',
            'stationeryPurchaseTotal', 'electronicsPurchaseTotal', 'appliancePurchases', 'salesBy',
            'totalPurchaseAmount', 'totalPurchasePaid', 'totalPurchaseDue',
            'booksPurchaseTotal', 'rawPurchaseTotal', 'otherPurchaseTotal',
            'paperTotal', 'printTotal', 'bindingTotal', 'plateTotal', 'otherRawTotal',
            'orders', 'totalSalesAmount', 'totalOrdersCount', 'deliveredSalesAmount', 'netBalance', 'settings'
        ));
    }

    private function bengaliToEnglish(string $text): string
    {
        $bengali = ['অ','আ','ই','ঈ','উ','ঊ','ঋ','এ','ঐ','ও','ঔ','ক','খ','গ','ঘ','ঙ','চ','ছ','জ','ঝ','ঞ','ট','ঠ','ড','ঢ','ণ','ত','থ','দ','ধ','ন','প','ফ','ব','ভ','ম','য','র','ল','শ','ষ','স','হ','ড়','ঢ়','য়','ৎ','ং','ঃ','ঁ','া','ি','ী','ু','ূ','ৃ','ে','ৈ','ো','ৌ','্'];
        $english = ['a','a','i','i','u','u','ri','e','oi','o','ou','k','kh','g','gh','ng','ch','ch','j','jh','n','t','th','d','dh','n','t','th','d','dh','n','p','f','b','bh','m','z','r','l','sh','sh','s','h','r','rh','y','t','ng','h','n','a','i','i','u','u','ri','e','oi','o','ou',''];
        $text = str_replace($bengali, $english, $text);
        return Str::slug($text, '-', null);
    }
}
