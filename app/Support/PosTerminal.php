<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminDashboardSetting;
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
    /**
     * Publisher id of Idea Prokashon. A book with no publisher is Idea's too, as everywhere else on the
     * site (Book::is_idea_prokashon); its books come first on the counter.
     */
    public const OWN_PUBLISHER = 2;
    public const OWN_NAME = 'আইডিয়া প্রকাশন';

    public const BOOK_COLUMNS = ['id', 'slug', 'title', 'title_en', 'subtitle', 'format', 'price', 'discount_price', 'hardcover_price', 'hardcover_discount_price', 'cover_type', 'stock_quantity', 'isbn', 'sku', 'idea_serial_no', 'cover_image', 'category_id', 'author_name', 'author_link_id', 'publisher_id'];

    /** Counter settings an admin can change on the page (stored as pos_settings). */
    public const DEFAULTS = [
        'sell_without_stock' => true,   // book fairs often sell copies the system never counted in
        'edit_price'         => true,   // the cashier may change a line's price
        'presets'            => [0, 10, 15, 20, 25, 30],
        'alert_discount'     => 30,     // the administrator is told of a bill with more off than this (%); 0 = never
    ];

    public static function settings(): array
    {
        $stored = rescue(fn () => AdminDashboardSetting::where('key', 'pos_settings')->first()?->value, null, false);
        $s = array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);
        $s['sell_without_stock'] = (bool) $s['sell_without_stock'];
        $s['edit_price'] = (bool) $s['edit_price'];
        $s['presets'] = self::presets($s['presets']);
        $s['alert_discount'] = max(0, min(100, (int) $s['alert_discount']));

        return $s;
    }

    public static function saveSettings(array $data, ?int $userId): array
    {
        $value = [
            'sell_without_stock' => (bool) ($data['sell_without_stock'] ?? false),
            'edit_price'         => (bool) ($data['edit_price'] ?? false),
            'presets'            => self::presets($data['presets'] ?? self::DEFAULTS['presets']),
            'alert_discount'     => max(0, min(100, (int) ($data['alert_discount'] ?? self::settings()['alert_discount']))),
        ];
        AdminDashboardSetting::updateOrCreate(['key' => 'pos_settings'], ['value' => $value, 'updated_by' => $userId]);

        return $value;
    }

    /** "0, 10, ১৫" or [0, 10, 15] → [0, 10, 15]: whole percentages 0–100, at most eight. */
    public static function presets(array|string|null $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\s,]+/', strtr($raw, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9', '%' => '']), -1, PREG_SPLIT_NO_EMPTY);
        }
        $out = [];
        foreach ((array) $raw as $v) {
            if (is_numeric($v) && (int) $v >= 0 && (int) $v <= 100) {
                $out[(int) $v] = (int) $v;
            }
        }
        ksort($out);

        return array_slice(array_values($out), 0, 8) ?: self::DEFAULTS['presets'];
    }

    /** SQL: Idea's own books (no publisher, or Idea) first. */
    public static function ownFirstSql(): string
    {
        return 'CASE WHEN publisher_id IS NULL OR publisher_id = ' . self::OWN_PUBLISHER . ' THEN 0 ELSE 1 END';
    }

    public static function whereOwn($query)
    {
        return $query->where(fn ($q) => $q->whereNull('publisher_id')->orWhere('publisher_id', self::OWN_PUBLISHER));
    }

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

    /**
     * The books the shop sells (active ones, the same list as /books), own titles first. Stock is shown,
     * not used to hide a book: copies on the stall table are often not counted into the system.
     */
    public static function books(?int $limit = null): Collection
    {
        $query = self::shelf()
            ->select(self::BOOK_COLUMNS)
            ->orderByRaw(self::ownFirstSql())
            ->orderBy('title');

        if ($limit) {
            $query->take($limit);
        }

        return $query->get()->map(fn (Book $b) => self::book($b))->values();
    }

    /** Books the shop sells that can leave the stall in a hand: active, and not e-books. */
    public static function shelf()
    {
        return Book::with('category:id,name', 'authorLink:id,name', 'authors:id,name', 'publisher:id,name')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('format')->orWhere('format', '!=', 'ebook'));
    }

    /**
     * Search like the shop's own search box: title (Bangla or English), subtitle, author(s), category,
     * publisher, Idea serial, SKU, ISBN. Every word must match somewhere.
     */
    public static function search(string $q, ?string $filter = null, int $limit = 60): Collection
    {
        $query = self::shelf()->select(self::BOOK_COLUMNS);
        if ($filter === 'own') {
            self::whereOwn($query);
        } elseif ($filter && str_starts_with($filter, 'pub:')) {
            $query->where('publisher_id', (int) substr($filter, 4));
        } elseif ($filter && str_starts_with($filter, 'cat:')) {
            $query->where('category_id', (int) substr($filter, 4));
        }

        $words = array_slice(preg_split('/\s+/u', self::fold($q), -1, PREG_SPLIT_NO_EMPTY), 0, 6);
        foreach ($words as $word) {
            $likes = array_map(fn ($v) => '%' . addcslashes($v, '%_\\') . '%', self::spellings($word));
            $query->where(function ($w) use ($likes) {
                foreach ($likes as $like) {
                    foreach (['title', 'title_en', 'subtitle', 'author_name', 'idea_serial_no', 'sku', 'isbn'] as $col) {
                        $w->orWhere($col, 'like', $like);
                    }
                    $w->orWhereHas('authors', fn ($a) => $a->where('name', 'like', $like))
                      ->orWhereHas('authorLink', fn ($a) => $a->where('name', 'like', $like))
                      ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like))
                      ->orWhereHas('publisher', fn ($p) => $p->where('name', 'like', $like));
                }
            });
        }

        // alphabetical, as the page shows it (the page sorts again with the Bangla alphabet)
        return $query->orderBy('title')->take($limit)->get()
            ->map(fn (Book $b) => self::book($b))->values();
    }

    /** Bangla folded for matching (BanglaText); the page folds what is typed the same way (admin-pos.js). */
    public static function fold(?string $text): string
    {
        return BanglaText::fold($text);
    }

    /** The stored text may use either spelling of য়/ড়/ঢ়/ো/ৌ or of the digits, so the database is asked for each. */
    private static function spellings(string $word): array
    {
        return BanglaText::spellings($word);
    }

    public static function book(Book $b): array
    {
        $cover = (string) $b->cover_image;
        $author = $b->author_name ?: ($b->authorLink?->name ?? ($b->relationLoaded('authors') ? $b->authors->pluck('name')->implode(', ') : ''));
        $codes = array_values(array_unique(array_filter([(string) $b->idea_serial_no, (string) $b->sku, (string) $b->isbn, str_replace('-', '', (string) $b->isbn)])));

        return [
            'id'       => $b->id,
            'title'    => $b->title,
            'author'   => $author,
            // everything the search box matches against, folded once here
            'q'        => self::fold(implode(' ', array_filter([
                $b->title, $b->title_en, $b->subtitle, $author, $b->authorLink?->name,
                $b->relationLoaded('authors') ? $b->authors->pluck('name')->implode(' ') : null,
                $b->category?->name, $b->relationLoaded('publisher') ? $b->publisher?->name : null,
                implode(' ', $codes),
            ]))),
            'cat'      => $b->category_id,
            'own'      => $b->is_idea_prokashon,
            // publisher shelf on the page: Idea's books (no publisher, or Idea) share one
            'pub'      => $b->is_idea_prokashon ? 'own' : (string) $b->publisher_id,
            'pub_name' => $b->is_idea_prokashon ? self::OWN_NAME : ($b->relationLoaded('publisher') ? ($b->publisher?->name ?? 'অন্যান্য') : 'অন্যান্য'),
            'price'    => max(self::unitPrice($b), (float) $b->active_regular_price),
            'final'    => self::unitPrice($b),
            // at a stall: the copies on the stall's shelf; elsewhere: the shop's whole stock
            'stock'    => (($here = self::stallStock()) !== null) ? ($here[$b->id] ?? 0) : (int) $b->stock_quantity,
            // the barcode label prints the Idea serial first (Book::barcode_svg), then SKU, then ISBN
            'code'     => $codes,
            'url'      => $b->slug ? route('book.show', $b->slug) : null,
            'cover'    => $cover === '' ? null : (str_starts_with($cover, 'http') ? $cover : asset('storage/' . ltrim($cover, '/'))),
        ];
    }

    /** What the counter charges for one copy: the shop's own selling price (binding and sale price included). */
    public static function unitPrice(Book $b): float
    {
        return (float) $b->active_selling_price;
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

    /**
     * The least a seller may take for these lines: the shop's price of each book, or the printed price less the
     * seller's own discount limit when that is lower. An item typed in by hand counts at the price typed.
     */
    public static function sellerFloor(array $lines, int $sellerId): float
    {
        $keep = 1 - SellerMoney::maxDiscount($sellerId) / 100;
        $books = Book::whereIn('id', array_filter(array_column($lines, 'id')))->get()->keyBy('id');

        return round(array_sum(array_map(function ($l) use ($books, $keep) {
            $book = $books[$l['id'] ?? 0] ?? null;
            $least = $book ? min(self::unitPrice($book), $book->active_regular_price * $keep) : $l['price'] * $keep;

            return $least * $l['quantity'];
        }, $lines)), 2);
    }

    public static function newReceiptNo(string $prefix = 'POS'): string
    {
        do {
            $no = $prefix . '-' . now()->format('ymd') . '-' . random_int(1000, 9999);
        } while (PosSale::where('receipt_no', $no)->exists());

        return $no;
    }

    /** book id => copies the open register's stall can sell (FairStall::shelf), or null when the counter sells from the warehouse. Once per request. */
    public static function stallStock(): ?array
    {
        $bag = request()->attributes;
        if (! $bag->has('pos.shelf')) {
            $stall = self::openRegister()?->stallLocationId() ?? FairStall::mine()?->location_id;
            $bag->set('pos.shelf', $stall ? FairStall::shelf($stall) : null);
        }

        return $bag->get('pos.shelf');
    }

    /** The register the person at the counter works with (several can be open at once). */
    public static function openRegister(): ?PosRegister
    {
        return FairStall::register();
    }

    /** Today's figures for the strip at the top of the terminal; $only: of one seller (the drawer is always the whole drawer). */
    public static function today(?int $only = null): array
    {
        $all = PosSale::whereDate('created_at', today())->when($only, fn ($q) => FairStall::visible($q));
        $done = (clone $all)->where('status', '!=', 'voided');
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
            'voided'   => (int) (clone $all)->where('status', 'voided')->count(),
            'drawer'   => $register ? (float) $register->current_cash : null,
            'here'     => ($place = $register?->stallLocationId() ?? FairStall::mine()?->location_id) ? array_sum(FairStall::shelf($place)) : null,
        ];
    }

    /** False until the database update has run: the counter sells as before, without sellers. */
    public static function sellersReady(): bool
    {
        return SchemaCache::hasColumn('pos_sales', 'seller_id') && SchemaCache::hasColumn('seller_collections', 'pos_sale_id');
    }

    /** Who a sale can be given to. @return array<int, string> id => name */
    public static function sellers(): array
    {
        if (!self::sellersReady()) {
            return [];
        }

        return \App\Models\User::where('role', \App\Models\User::ROLE_SELLER)->where('is_active', true)->where('reg_status', \App\Models\User::STATUS_APPROVED)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Today, seller by seller: at the counter and on their own bills. $only: that seller alone. */
    public static function sellersToday(?int $only = null): array
    {
        if (!self::sellersReady()) {
            return [];
        }
        $day = today()->toDateString();
        $sum = fn ($q) => $q->toBase()->selectRaw('seller_id, COUNT(*) AS n, SUM(total) AS total')->groupBy('seller_id')->get()->keyBy('seller_id');
        $counter = $sum(PosSale::ofSellers($only, $day, $day));
        $own = $sum(\App\Models\Bill::sales()->dated($day, $day)->whereIn('seller_id', $only ? [$only] : CashFigures::sellerIds()));
        $names = \App\Models\User::withTrashed()->whereIn('id', $counter->keys()->merge($own->keys())->unique())->pluck('name', 'id');

        return $names->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'counter' => (float) ($counter[$id]->total ?? 0), 'counter_bills' => (int) ($counter[$id]->n ?? 0),
            'own' => (float) ($own[$id]->total ?? 0), 'own_bills' => (int) ($own[$id]->n ?? 0)])->sortByDesc(fn ($p) => $p['counter'] + $p['own'])->values()->all();
    }

    /**
     * The bills the person at the counter may see, newest first: of one day, or of every day without one. $q looks in the receipt,
     * the customer, the seller, the TrxID and the books. As many as are asked for; 'total' says how many there are.
     *
     * @return array{rows: Collection, total: int}
     */
    public static function bills(?string $day, string $q = '', int $take = 60): array
    {
        $query = FairStall::visible(PosSale::query())->when($day, fn ($w) => $w->whereDate('created_at', $day));
        if (($q = trim($q)) !== '') {
            $query->where(function ($w) use ($q) {
                foreach (array_unique([...BanglaText::spellings($q), Bn::latin($q)]) as $v) {
                    $like = '%' . addcslashes($v, '%_\\') . '%';
                    foreach (['receipt_no', 'customer_name', 'customer_phone', 'trx_id'] as $column) {
                        $w->orWhere($column, 'like', $like);
                    }
                    // the lines are kept as JSON, with Bangla written as it is or as \u codes
                    $w->orWhereRaw('INSTR(items_json, ?) > 0', [$v])->orWhereRaw('INSTR(items_json, ?) > 0', [substr(json_encode($v), 1, -1)]);
                    if (self::sellersReady()) {
                        $w->orWhereHas('seller', fn ($s) => $s->where('name', 'like', $like));
                    }
                }
            });
        }

        return ['total' => (clone $query)->count(), 'rows' => $query->with(array_merge(['cashier:id,name', 'register:id,name,location_id'], self::sellersReady() ? ['seller:id,name'] : []))
            ->latest('created_at')->latest('id')->take($take)->get()];
    }

    /** The shift's sales by seller; the office's own come last. Empty when no sale has a seller. */
    private static function shiftSellers($sales): array
    {
        if (!self::sellersReady() || !(clone $sales)->whereNotNull('seller_id')->exists()) {
            return [];
        }
        $rows = (clone $sales)->toBase()->selectRaw('seller_id, COUNT(*) AS bills, SUM(total) AS amount')->groupBy('seller_id')->get();
        $names = \App\Models\User::withTrashed()->whereIn('id', $rows->pluck('seller_id')->filter())->pluck('name', 'id');

        return $rows->map(fn ($r) => ['name' => $r->seller_id ? ($names[$r->seller_id] ?? '#' . $r->seller_id) : 'অফিসের বিক্রি', 'office' => !$r->seller_id, 'bills' => (int) $r->bills, 'amount' => (float) $r->amount])
            ->sortBy(fn ($r) => [$r['office'], -$r['amount']])->values()->all();
    }

    /** The register's shift: money by method, what the drawer should hold, and its totals. */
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
            'register'  => $register ? ['name' => $register->name, 'location' => $register->location, 'stall' => $register->stallLocationId() ? $register->stockPlace?->name : null, 'opened' => $register->created_at?->format('d/m/Y h:i A'), 'by' => $register->user?->name] : null,
            'gross'     => (float) (clone $sales)->sum('subtotal'),
            'discount'  => (float) (clone $sales)->sum('discount'),
            'net'       => (float) (clone $sales)->sum('total'),
            'cash'      => $cashIn,
            'online'    => (float) (clone $sales)->sum('paid_online'),
            'opening'   => $opening,
            'expected'  => $register ? (float) $register->current_cash : $opening + $cashIn,
            'bills'     => (int) (clone $sales)->count(),
            'methods'   => array_values($byMethod),
            'sellers'   => self::shiftSellers($sales),
            'date'      => now()->format('d/m/Y h:i A'),
            'cashier'   => auth()->user()?->name,
        ];
    }
}
