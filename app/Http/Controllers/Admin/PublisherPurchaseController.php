<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublisherPurchase;
use App\Models\PublisherPurchaseItem;
use App\Models\PublisherPayment;
use App\Support\Csv;
use App\Support\SupplierLedger;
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
    public const STATES = ['' => 'সব অবস্থা', 'open' => 'টাকা বাকি আছে', 'overdue' => 'তারিখ পেরিয়েছে', 'due' => 'কিছুই দেওয়া হয়নি', 'partial' => 'আংশিক দেওয়া', 'paid' => 'শোধ'];

    private const PAID_FOR = ['' => 'সব পরিশোধ', 'bill' => 'বিলের টাকা', 'loose' => 'বিলে বসেনি'];

    /** All purchase bills: one set of filters for the list, the totals and the export. */
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        \App\Support\RawMaterialStock::ensureSchema(); // first visit after deploy: creates the stock book

        $f = $this->billFilters($request);
        $bills = fn (array $skip = []) => $this->billsWhere(PublisherPurchase::query(), array_diff_key($f, array_flip($skip)) + ['type' => '', 'age' => '']);

        if (self::text($request, 'export') === 'csv') {
            return $this->billsCsv($this->billsSorted($bills(), $f), $f);
        }

        // totals of everything the filters select (not only this page)
        $today = now()->toDateString();
        $t = $bills()->toBase()->selectRaw('
                COUNT(*) AS n,
                COALESCE(SUM(grand_total), 0) AS total,
                COALESCE(SUM(discount_amount), 0) AS discount,
                COALESCE(SUM(paid_amount), 0) AS paid,
                COALESCE(SUM(due_amount), 0) AS due,
                COALESCE(SUM(CASE WHEN due_amount > 0 THEN 1 ELSE 0 END), 0) AS due_count,
                COALESCE(SUM(CASE WHEN due_amount > 0 AND due_date IS NOT NULL AND due_date < ? THEN 1 ELSE 0 END), 0) AS overdue_count,
                COALESCE(SUM(CASE WHEN due_amount > 0 AND due_date IS NOT NULL AND due_date < ? THEN due_amount ELSE 0 END), 0) AS overdue_due', [$today, $today])
            ->first();

        // how old the unpaid bills are, by purchase date
        $aging = array_fill_keys(array_keys(SupplierLedger::AGES), 0.0);
        foreach ($bills(['age'])->where('due_amount', '>', 0)->toBase()->get(['purchase_date', 'due_amount']) as $r) {
            $days = $r->purchase_date ? (int) \Carbon\Carbon::parse($r->purchase_date)->startOfDay()->diffInDays(now()->startOfDay(), false) : 0;
            $aging[$days <= 30 ? 'current' : ($days <= 60 ? 'days_30' : ($days <= 90 ? 'days_60' : 'days_90p'))] += (float) $r->due_amount;
        }
        $counts = $bills(['type'])->toBase()->select('purchase_category')->selectRaw('COUNT(*) AS n')->groupBy('purchase_category')->get()
            ->groupBy(fn ($r) => $r->purchase_category ?: 'books')->map(fn ($g) => (int) $g->sum('n'));

        $per = $request->boolean('all') ? max(1, (int) $t->n) : 25;
        $page = min(max(1, (int) ceil($t->n / $per)), max(1, (int) self::text($request, 'page')));
        $purchases = $this->billsSorted($bills(), $f)->with('publisher')->withCount('items')->paginate($per, ['*'], 'page', $page)->withQueryString();

        return view('admin.purchases.index', [
            'purchases' => $purchases, 'f' => $f, 't' => $t, 'aging' => $aging, 'counts' => $counts, 'states' => self::STATES,
            'choices' => SupplierLedger::choices(), 'periods' => SupplierLedgerController::PERIODS, 'periodText' => SupplierLedgerController::periodText($f),
            'methods' => PublisherPayment::paymentMethods(), 'needsRef' => SupplierLedgerController::NEEDS_REF, 'settings' => IdeaAccountingController::getInvoiceSettings(),
            'canPay' => $request->user()->hasPermission('purchases.pay'), 'canDelete' => $request->user()->hasPermission('purchases.delete'),
        ]);
    }

    /** A text of the address; anything else (search[]=…) is empty. */
    private static function text(Request $request, string $key): string
    {
        $v = $request->input($key);

        return is_scalar($v) ? trim((string) $v) : '';
    }

    private function billFilters(Request $request): array
    {
        $pick = fn (string $v, array $of) => array_key_exists($v, $of) ? $v : '';
        $period = $pick(self::text($request, 'period'), SupplierLedgerController::PERIODS);
        [$from, $to] = SupplierLedger::period($period) ?? [self::day($request->input('date_from')), self::day($request->input('date_to'))];
        if ($period === '' && ($from || $to)) {
            $period = 'custom';
        }
        $turned = $from && $to && $from > $to;
        if ($turned) {
            [$from, $to] = [$to, $from];
        }
        $party = self::text($request, 'party') ?: ((int) self::text($request, 'publisher_id') ? 'pub_' . (int) self::text($request, 'publisher_id') : '');

        return [
            'search' => mb_substr(self::text($request, 'search'), 0, 100),
            'type'   => $pick(self::text($request, 'category') ?: self::text($request, 'type'), SupplierLedger::TYPES),
            'state'  => $pick(self::text($request, 'payment_status'), self::STATES),
            'age'    => $pick(self::text($request, 'age'), SupplierLedger::AGES),
            'party'  => $party !== '' ? SupplierLedger::resolve($party) : null,
            'period' => $period, 'from' => $from, 'to' => $to, 'turned' => $turned,
            'sort'   => $pick(self::text($request, 'sort'), ['date' => 1, 'total' => 1, 'paid' => 1, 'due' => 1]),
            'dir'    => $pick(self::text($request, 'dir'), ['asc' => 1, 'desc' => 1]),
        ];
    }

    private function billsWhere($q, array $f)
    {
        $today = now()->toDateString();
        $ago = fn (int $days) => now()->subDays($days)->toDateString();
        $q->when($f['type'] === 'books', fn ($q) => $q->where(fn ($w) => $w->where('purchase_category', 'books')->orWhereNull('purchase_category')->orWhere('purchase_category', '')))
            ->when($f['type'] && $f['type'] !== 'books', fn ($q) => $q->where('purchase_category', $f['type']))
            ->when($f['search'] !== '', function ($q) use ($f) {
                $like = '%' . addcslashes($f['search'], '\\%_') . '%';
                $phone = preg_replace('/\D/', '', \App\Support\Bn::latin($f['search']));
                $q->where(function ($w) use ($like, $phone) {
                    foreach (['purchase_no', 'publisher_memo_no', 'supplier_name', 'vendor_name', 'vendor_phone', 'notes'] as $col) {
                        $w->orWhere($col, 'like', $like);
                    }
                    $w->orWhereHas('publisher', fn ($p) => $p->where('name', 'like', $like)->orWhere('phone', 'like', $like))
                        ->orWhereHas('items', fn ($i) => $i->where('book_title', 'like', $like)->orWhere('item_name', 'like', $like))
                        ->orWhereHas('payments', fn ($p) => $p->where('payment_no', 'like', $like)->orWhere('transaction_ref', 'like', $like));
                    if (strlen($phone) >= 6) {
                        $w->orWhere('vendor_phone', 'like', "%{$phone}%");
                    }
                });
            })
            ->when($f['party'], fn ($q) => SupplierLedger::billsOf($q, $f['party']))
            ->when($f['state'] === 'open', fn ($q) => $q->where('due_amount', '>', 0))
            ->when($f['state'] === 'overdue', fn ($q) => $q->where('due_amount', '>', 0)->whereNotNull('due_date')->whereDate('due_date', '<', $today))
            ->when(in_array($f['state'], ['due', 'partial', 'paid'], true), fn ($q) => $q->where('payment_status', $f['state']))
            ->when($f['from'], fn ($q) => $q->whereDate('purchase_date', '>=', $f['from']))
            ->when($f['to'], fn ($q) => $q->whereDate('purchase_date', '<=', $f['to']));
        if ($f['age']) {
            [$newest, $oldest] = ['current' => [null, 30], 'days_30' => [31, 60], 'days_60' => [61, 90], 'days_90p' => [91, null]][$f['age']];
            $q->where('due_amount', '>', 0)
                ->when($newest !== null, fn ($q) => $q->whereDate('purchase_date', '<=', $ago($newest)))
                ->when($oldest !== null, fn ($q) => $q->whereDate('purchase_date', '>=', $ago($oldest)));
        }

        return $q;
    }

    private function billsSorted($q, array $f)
    {
        $col = ['date' => 'purchase_date', 'total' => 'grand_total', 'paid' => 'paid_amount', 'due' => 'due_amount'][$f['sort'] ?: 'date'];

        return $q->orderBy($col, $dir = $f['dir'] ?: 'desc')->orderBy('id', $dir);
    }

    /** A real date typed in the address, or null. */
    private static function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /** Every bill the filters select, one line each. */
    private function billsCsv($query, array $f): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $rows = (function () use ($query) {
            $sum = [0, 0, 0, 0, 0];
            foreach ($query->with(['publisher:id,name,phone', 'items:id,purchase_id,item_name,book_title,quantity,reams_quantity'])->lazy(300) as $p) {
                $money = [$p->total_amount, $p->discount_amount, $p->grand_total, $p->paid_amount, $p->due_amount];
                foreach ($money as $i => $v) {
                    $sum[$i] += (float) $v;
                }
                $items = $p->items->map(fn ($i) => trim(($i->item_name ?: $i->book_title) . ' x' . ((float) $i->reams_quantity > 0 ? (float) $i->reams_quantity : $i->quantity)))->implode('; ');
                yield [$p->purchase_no, $p->publisher_memo_no, $p->purchase_date?->format('Y-m-d'), SupplierLedger::TYPES[$p->purchase_category ?: 'books'] ?? $p->purchase_category, $p->party_name, Csv::phone($p->party_phone),
                    $items, ...array_map(fn ($v) => Csv::n($v), $money), ['paid' => 'শোধ', 'partial' => 'আংশিক'][$p->payment_status] ?? 'বাকি', $p->due_date?->format('Y-m-d'), $p->notes];
            }
            yield ['মোট', '', '', '', '', '', '', ...array_map(fn ($v) => Csv::n($v), $sum), '', '', ''];
        })();

        return Csv::download('purchases' . ($f['from'] ? '-' . $f['from'] : '') . ($f['to'] ? '-to-' . $f['to'] : ''),
            ['বিল নম্বর', 'মেমো নম্বর', 'তারিখ', 'ধরন', 'সরবরাহকারী', 'মোবাইল', 'পণ্য', 'উপমোট', 'ছাড়', 'মোট', 'পরিশোধ', 'বাকি', 'অবস্থা', 'শোধের তারিখ', 'নোট'], $rows);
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

        $party = \App\Support\SupplierLedger::resolve($publisherId ? 'pub_' . $publisherId : 'vendor_' . $vendorName)
            ?? ['key' => 'vendor_' . $vendorName, 'pub_id' => $publisherId, 'vendor' => $vendorName, 'names' => [$vendorName]];
        $publisherId = $party['pub_id'];
        $purchasesQuery = \App\Support\SupplierLedger::billsOf(PublisherPurchase::query(), $party)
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
        $standalonePayments = \App\Support\SupplierLedger::paymentsOf(PublisherPayment::whereNull('purchase_id'), $party)->sum('amount');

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
                        $pub = \App\Support\SameNames::find('publisher', $publisherName);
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
                        $cat = \App\Support\SameNames::find('category', $categoryName);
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

            if ($initialPaid > 0 && ! auth()->user()?->hasPermission('purchases.pay')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['paid_amount' => 'টাকা দেওয়ার অনুমতি আপনার নেই। পরিশোধ ০ রেখে বিলটি রাখুন।']);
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

    /** The bill of copies sold at the fair follows the stall's own sales; its copies came in with the stall's receipt. */
    private function fairBill(PublisherPurchase $purchase): RedirectResponse
    {
        return redirect()->route('admin.purchases.show', $purchase->id)->with('info', 'মেলায় বিক্রি হওয়া কপির বিল সংশোধন করা যায় না। ভুল হলে মুছে স্টলের চালান থেকে আবার বিল করুন।');
    }

    /**
     * Show form to edit an existing publisher purchase.
     */
    public function edit(PublisherPurchase $purchase): View|RedirectResponse
    {
        if ($purchase->fair_receipt_id) {
            return $this->fairBill($purchase);
        }
        if (in_array($purchase->purchase_category, ['stationery', 'electronics', 'appliance', 'grocery'], true)) {
            return redirect()->route('admin.purchases.show', $purchase->id)->with('info', 'দোকানের পণ্যের বিল সংশোধন করা যায় না। ভুল হলে মুছে আবার লিখুন।');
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
        if ($purchase->fair_receipt_id) {
            return $this->fairBill($purchase);
        }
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
                        $pub = \App\Support\SameNames::find('publisher', $publisherName);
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
                        $cat = \App\Support\SameNames::find('category', $categoryName);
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
        if (request()->boolean('peek')) {   // the quick look on the list
            return view('admin.purchases.partials.bill-peek', ['p' => $purchase, 'canPay' => request()->user()->hasPermission('purchases.pay')]);
        }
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

    /** The money paid to suppliers. One line is one voucher, however many bills it paid. */
    public function payments(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $f = $this->billFilters($request);
        $pick = fn (string $key, array $of) => array_key_exists($v = self::text($request, $key), $of) ? $v : '';
        $methods = PublisherPayment::paymentMethods();
        if (! $f['party'] && self::text($request, 'vendor_name') !== '') {
            $f['party'] = SupplierLedger::byName(self::text($request, 'vendor_name'));
        }
        $f['method'] = $pick('payment_method', $methods);
        $f['kind'] = $pick('kind', self::PAID_FOR);
        $f['sort'] = $pick('sort', ['date' => 1, 'amount' => 1]);
        $writers = \App\Models\User::whereIn('id', PublisherPayment::whereNotNull('recorded_by')->distinct()->select('recorded_by'))->orderBy('name')->pluck('name', 'id')->all();
        $f['by'] = $pick('by', $writers);

        $voucher = SupplierLedger::voucherSql();
        $rows = fn (array $change = []) => PublisherPayment::query()->whereIn(DB::raw($voucher), $this->paymentsWhere(PublisherPayment::query(), $change + $f)->select(DB::raw($voucher)));
        $list = fn () => $rows()->toBase()->selectRaw("{$voucher} AS v, SUM(amount) AS amount, MAX(payment_date) AS paid_on, MIN(id) AS first_id")->groupBy('v')   // by its alias: MySQL does not match the expression
            ->orderBy($f['sort'] === 'amount' ? 'amount' : 'paid_on', $f['dir'] ?: 'desc')->orderBy('first_id', $f['dir'] ?: 'desc');

        if (self::text($request, 'export') === 'csv') {
            return $this->paymentsCsv($list()->pluck('v')->all(), $f, $methods);
        }

        $sums = fn ($q) => $q->toBase()->selectRaw("COUNT(DISTINCT {$voucher}) AS n, COALESCE(SUM(amount), 0) AS total, COALESCE(SUM(CASE WHEN purchase_id IS NULL THEN amount ELSE 0 END), 0) AS loose")->first();
        $t = $sums($rows());
        [$from, $to] = SupplierLedger::period('month');
        $month = $sums($rows(['from' => $from, 'to' => $to]));
        $byMethod = $rows(['method' => ''])->toBase()->select('payment_method')->selectRaw('SUM(amount) AS total')->groupBy('payment_method')->pluck('total', 'payment_method')->all();
        $due = $f['party'] ? SupplierLedger::statement($f['party'])['due'] : round(array_sum(array_column(SupplierLedger::summaries(), 'current_due')), 2);   // the same figure as the ledger

        $per = $request->boolean('all') ? max(1, (int) $t->n) : 25;
        $page = min(max(1, (int) ceil($t->n / $per)), max(1, (int) self::text($request, 'page')));
        $vouchers = $list()->paginate($per, ['*'], 'page', $page, (int) $t->n)->withQueryString();

        return view('admin.purchases.payments', [
            'vouchers' => $vouchers, 'parts' => $this->voucherParts($vouchers->pluck('v')->all()), 'f' => $f, 't' => $t, 'month' => $month, 'due' => $due, 'byMethod' => $byMethod,
            'kinds' => self::PAID_FOR, 'writers' => $writers, 'voids' => SupplierLedger::voids($f['party']), 'choices' => SupplierLedger::choices(),
            'periods' => SupplierLedgerController::PERIODS, 'periodText' => SupplierLedgerController::periodText($f), 'methods' => $methods, 'needsRef' => SupplierLedgerController::NEEDS_REF,
            'settings' => IdeaAccountingController::getInvoiceSettings(),
            'canPay' => $request->user()->hasPermission('purchases.pay'), 'canDelete' => $request->user()->hasPermission('purchases.delete'),
        ]);
    }

    private function paymentsWhere($q, array $f)
    {
        return $q->when($f['party'], fn ($q) => SupplierLedger::paidTo($q, $f['party']))
            ->when($f['method'], fn ($q) => $q->where('payment_method', $f['method']))
            ->when($f['by'], fn ($q) => $q->where('recorded_by', $f['by']))
            ->when($f['kind'] === 'bill', fn ($q) => $q->whereNotNull('purchase_id'))
            ->when($f['kind'] === 'loose', fn ($q) => $q->whereNull('purchase_id'))
            ->when($f['type'], fn ($q) => $q->whereHas('purchase', fn ($p) => $f['type'] === 'books'
                ? $p->where(fn ($w) => $w->where('purchase_category', 'books')->orWhereNull('purchase_category')->orWhere('purchase_category', '')) : $p->where('purchase_category', $f['type'])))
            ->when($f['from'], fn ($q) => $q->whereDate('payment_date', '>=', $f['from']))
            ->when($f['to'], fn ($q) => $q->whereDate('payment_date', '<=', $f['to']))
            ->when($f['search'] !== '', function ($q) use ($f) {
                $like = '%' . addcslashes($f['search'], '\\%_') . '%';
                $q->where(function ($w) use ($like) {
                    foreach (['payment_no', 'transaction_ref', 'note', 'vendor_name'] as $col) {
                        $w->orWhere($col, 'like', $like);
                    }
                    $w->orWhereHas('publisher', fn ($p) => $p->where('name', 'like', $like)->orWhere('phone', 'like', $like))
                        ->orWhereHas('purchase', fn ($p) => $p->where(function ($x) use ($like) {
                            foreach (['purchase_no', 'publisher_memo_no', 'vendor_name', 'supplier_name', 'vendor_phone'] as $col) {
                                $x->orWhere($col, 'like', $like);
                            }
                        }));
                });
            });
    }

    /** The rows of each voucher: voucher number => payments. */
    private function voucherParts(array $numbers): \Illuminate\Support\Collection
    {
        return PublisherPayment::with(['purchase.publisher', 'publisher', 'recorder:id,name'])->whereIn(DB::raw(SupplierLedger::voucherSql()), $numbers)->orderBy('id')->get()
            ->groupBy(fn ($p) => $p->batch_no ?: $p->payment_no);
    }

    private function paymentsCsv(array $numbers, array $f, array $methods): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $rows = (function () use ($numbers, $methods) {
            $sum = $loose = 0.0;
            foreach (array_chunk($numbers, 300) as $some) {
                $parts = $this->voucherParts($some);
                foreach ($some as $no) {
                    $g = $parts[$no] ?? collect();
                    if (! $p = $g->first()) {
                        continue;
                    }
                    $sum += $all = (float) $g->sum('amount');
                    $loose += $free = (float) $g->whereNull('purchase_id')->sum('amount');
                    yield [$no, $p->payment_date?->format('Y-m-d'), $p->party_name, $g->map(fn ($r) => $r->purchase?->purchase_no)->filter()->unique()->implode('; '), $methods[$p->payment_method] ?? $p->payment_method,
                        $p->transaction_ref, Csv::n($all), Csv::n($free), $p->note, $p->recorder?->name];
                }
            }
            yield ['মোট', '', '', '', '', '', Csv::n($sum), Csv::n($loose), '', ''];
        })();

        return Csv::download('supplier-payments' . ($f['from'] ? '-' . $f['from'] : '') . ($f['to'] ? '-to-' . $f['to'] : ''),
            ['ভাউচার', 'তারিখ', 'সরবরাহকারী', 'বিল', 'মাধ্যম', 'লেনদেন নম্বর', 'টাকা', 'বিলে বসেনি', 'নোট', 'লিখেছেন'], $rows);
    }

    /**
     * Delete a purchase and safely roll back inventory stock quantities.
     */
    public function destroy(PublisherPurchase $purchase): RedirectResponse
    {
        $no = $purchase->purchase_no;
        \App\Support\RawMaterialStock::ensureSchema(); // DDL before the transaction

        // The copies of this memo go out again
        $kept = 0.0;
        DB::transaction(function () use ($purchase, $no, &$kept) {
        foreach ($purchase->items as $item) {
            if ($item->book_id && ! $purchase->fair_receipt_id) {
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

        $kept = \App\Support\SupplierLedger::keepPayments($purchase);   // money that went out did go out
        $purchase->items()->delete();
        $purchase->delete();
        });
        \App\Support\RawMaterialStock::syncPurchase($purchase); // trashed: its stock-in moves go away
        app(\App\Services\AdminAccessService::class)->log('purchase_delete', "ক্রয় বিল {$no} (৳{$purchase->grand_total}) মোছা হয়েছে", PublisherPurchase::class, $purchase->id);

        return redirect()->route('admin.purchases.index')
            ->with('success', "ক্রয় ইনভয়েস #{$no} সফলভাবে মুছে ফেলা হয়েছে" . ($purchase->fair_receipt_id ? "।" : " এবং ইনভেন্টরি স্টক সমন্বয় করা হয়েছে।")
                . ($kept > 0 ? ' এই বিলে দেওয়া ' . \App\Support\Bn::tk($kept) . ' সরবরাহকারীর অগ্রিম হিসেবে রাখা হয়েছে; টাকা আসলে দেওয়া না হয়ে থাকলে খতিয়ান থেকে পরিশোধটি মুছুন।' : ''));
    }

    /** One month: what was sold, bought and paid, beside the five months before it. */
    public function monthlyReport(Request $request): View
    {
        $month = (int) self::text($request, 'month') ?: (int) now()->month;
        $year = (int) self::text($request, 'year') ?: (int) now()->year;
        if ($month < 1 || $month > 12 || $year < 2020 || $year > now()->year + 1) {
            [$month, $year] = [(int) now()->month, (int) now()->year];
        }
        $start = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
        [$from, $to] = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];

        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $a = $start->copy()->subMonths($i);
            [$x, $y] = [$a->toDateString(), $a->copy()->endOfMonth()->toDateString()];
            $sales = $this->salesBetween($x, $y);
            $sold = round(array_sum(array_column($sales, 'total')), 2);
            $bought = round((float) PublisherPurchase::whereDate('purchase_date', '>=', $x)->whereDate('purchase_date', '<=', $y)->sum('grand_total'), 2);
            $months[] = ['start' => $a, 'sales' => $sales, 'sold' => $sold, 'bought' => $bought, 'left' => round($sold - $bought, 2),
                'paid' => round((float) PublisherPayment::whereDate('payment_date', '>=', $x)->whereDate('payment_date', '<=', $y)->sum('amount'), 2)];
        }

        $inMonth = fn () => PublisherPurchase::query()->whereDate('purchase_date', '>=', $from)->whereDate('purchase_date', '<=', $to);
        $bills = $inMonth()->with('publisher')->get(['id', 'publisher_id', 'vendor_name', 'supplier_name', 'purchase_category', 'grand_total', 'paid_amount', 'due_amount']);
        $sum = fn ($g) => ['n' => $g->count(), 'total' => (float) $g->sum('grand_total'), 'paid' => (float) $g->sum('paid_amount'), 'due' => (float) $g->sum('due_amount')];
        $byType = $bills->groupBy(fn ($p) => ! $p->purchase_category ? 'books' : (isset(SupplierLedger::TYPES[$p->purchase_category]) ? $p->purchase_category : 'other'))->map($sum)->sortByDesc('total');
        $bySupplier = $bills->groupBy(fn ($p) => $p->publisher_id ? 'pub_' . $p->publisher_id : (($n = SupplierLedger::norm($p->vendor_name ?: $p->supplier_name)) === '' ? SupplierLedger::NONE : 'vendor_' . $n))
            ->map(fn ($g, $key) => $sum($g) + ['key' => str_starts_with($key, 'vendor_') ? 'vendor_' . ($g[0]->vendor_name ?: $g[0]->supplier_name) : $key, 'name' => $key === SupplierLedger::NONE ? 'নাম লেখা নেই' : $g[0]->party_name])
            ->sortByDesc('total');

        // the orders carry customers' names and phones: only for those who may open the orders
        $canOrders = \App\Http\Middleware\RoleMiddleware::canOpen($request->user(), 'admin.ecommerce-orders.show');
        $show = $canOrders && self::text($request, 'list') === 'orders' ? 'orders' : 'bills';
        $q = $show === 'orders'
            ? \App\Models\Order::counted()->where('created_at', '>=', $from)->where('created_at', '<', $start->copy()->addMonth()->toDateString())->latest()->latest('id')
            : $inMonth()->with('publisher')->withCount('items')->latest('purchase_date')->latest('id');
        $n = $show === 'orders' ? $months[0]['sales']['orders']['n'] : $bills->count();
        $per = $request->boolean('all') ? max(1, $n) : 25;
        $page = min(max(1, (int) ceil($n / $per)), max(1, (int) self::text($request, 'page')));

        return view('admin.purchases.monthly-report', [
            'month' => $month, 'year' => $year, 'start' => $start, 'from' => $from, 'until' => $to, 'months' => $months, 'now' => $months[0], 'before' => $months[1],
            'bills' => $sum($bills), 'byType' => $byType, 'bySupplier' => $bySupplier, 'press' => $byType->has('raw_materials') ? $this->pressCosts($from, $to) : [],
            'show' => $show, 'rows' => $q->paginate($per, ['*'], 'page', $page, $n)->withQueryString(), 'canOrders' => $canOrders,
            'canBooks' => \App\Http\Middleware\RoleMiddleware::canOpen($request->user(), 'admin.accounting.index'), 'settings' => IdeaAccountingController::getInvoiceSettings(),
        ]);
    }

    /** Sales of some days from the four books the shop keeps; a sale written in two of them is counted once. */
    private function salesBetween(string $from, string $to): array
    {
        $next = \Carbon\Carbon::parse($to)->addDay()->toDateString();
        $sum = function ($q, string $column) {
            $r = $q->toBase()->selectRaw("COUNT(*) AS n, COALESCE(SUM({$column}), 0) AS total")->first();

            return ['n' => (int) $r->n, 'total' => round((float) $r->total, 2)];
        };
        $none = ['n' => 0, 'total' => 0.0];
        $office = \App\Support\CashFigures::invoiceSales($from, $to);

        return [
            'orders'   => $sum(\App\Models\Order::counted()->where('created_at', '>=', $from)->where('created_at', '<', $next), 'total_amount'),
            'pos'      => \App\Support\SchemaCache::has('pos_sales') ? $sum(\App\Models\PosSale::where('status', '!=', 'voided')->where('created_at', '>=', $from)->where('created_at', '<', $next), 'total') : $none,
            'bills'    => \App\Support\SchemaCache::has('bills') ? $sum(\App\Models\Bill::once()->dated($from, $to), 'total') : $none,
            'invoices' => ['n' => (int) array_sum(array_column($office, 'count')), 'total' => round((float) array_sum(array_column($office, 'total')), 2)],
        ];
    }

    /** What the paper and press bills of some days were for, by the words of each line. */
    private function pressCosts(string $from, string $to): array
    {
        $words = ['কাগজ' => ['কাগজ', 'paper', 'রিম', 'আর্টকার্ড', 'আর্ট কার্ড'], 'ছাপা' => ['ছাপা', 'প্রিন্ট', 'print', 'কালার', 'ইম্প্রেশন'],
            'বাঁধাই' => ['বাঁধাই', 'বাইন্ডিং', 'bind', 'ল্যামিনেশন'], 'প্লেট' => ['প্লেট', 'plate']];
        $out = array_fill_keys([...array_keys($words), 'অন্যান্য'], 0.0);
        $lines = PublisherPurchaseItem::whereHas('purchase', fn ($q) => $q->where('purchase_category', 'raw_materials')->whereDate('purchase_date', '>=', $from)->whereDate('purchase_date', '<=', $to))
            ->toBase()->get(['item_name', 'book_title', 'subtotal']);
        foreach ($lines as $l) {
            $name = mb_strtolower((string) ($l->item_name ?: $l->book_title));
            $kind = collect($words)->search(fn ($list) => Str::contains($name, $list)) ?: 'অন্যান্য';
            $out[$kind] += (float) $l->subtotal;
        }

        return array_filter($out);
    }

    private function bengaliToEnglish(string $text): string
    {
        $bengali = ['অ','আ','ই','ঈ','উ','ঊ','ঋ','এ','ঐ','ও','ঔ','ক','খ','গ','ঘ','ঙ','চ','ছ','জ','ঝ','ঞ','ট','ঠ','ড','ঢ','ণ','ত','থ','দ','ধ','ন','প','ফ','ব','ভ','ম','য','র','ল','শ','ষ','স','হ','ড়','ঢ়','য়','ৎ','ং','ঃ','ঁ','া','ি','ী','ু','ূ','ৃ','ে','ৈ','ো','ৌ','্'];
        $english = ['a','a','i','i','u','u','ri','e','oi','o','ou','k','kh','g','gh','ng','ch','ch','j','jh','n','t','th','d','dh','n','t','th','d','dh','n','p','f','b','bh','m','z','r','l','sh','sh','s','h','r','rh','y','t','ng','h','n','a','i','i','u','u','ri','e','oi','o','ou',''];
        $text = str_replace($bengali, $english, $text);
        return Str::slug($text, '-', null);
    }
}
