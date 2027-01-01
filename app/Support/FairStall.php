<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminNotice;
use App\Models\PosPosting;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;

/**
 * The book-fair stalls. A stall is a stock place of its own (an inventory location that is not the central warehouse), so its
 * copies are part of the shop's one count and never counted twice. The administrator posts sellers to a stall by date; a
 * posted seller works with that stall's register, books and sales, and with no other.
 */
final class FairStall
{
    /** A register of an earlier day is left alone while somebody is still selling from it. */
    private const STILL_SELLING_HOURS = 2;

    /** False until the database update has run: the counter works as before. */
    public static function ready(): bool
    {
        return SchemaCache::has('pos_postings') && SchemaCache::has('locations') && SchemaCache::hasColumn('pos_sales', 'client_uid');
    }

    /** The places that are stalls. */
    public static function stalls()
    {
        return Location::query()->where('is_central', false)->where('type', '<>', 'warehouse');
    }

    public static function seller(?User $user): bool
    {
        return $user?->role === User::ROLE_SELLER;
    }

    /* ---------------- who stands where ---------------- */

    /** Where the seller is posted on a day (today without one). */
    public static function posting(int $userId, $day = null): ?PosPosting
    {
        return self::ready() ? PosPosting::onDay($day ?? today())->where('user_id', $userId)->whereHas('stall', fn ($q) => $q->where('is_active', true))->with('stall')->latest('id')->first() : null;
    }

    /** The same for the person at the counter, asked once per request. */
    public static function mine(): ?PosPosting
    {
        $user = auth()->user();

        return self::once('stall.mine.' . $user?->id, fn () => self::seller($user) ? self::posting((int) $user->id) : null);
    }

    /** A seller nobody has posted today: the counter stays shut for them. */
    public static function homeless(?User $user): bool
    {
        return self::ready() && self::seller($user) && !self::mine();
    }

    /** The next posting still to come. */
    public static function next(int $userId): ?PosPosting
    {
        return self::ready() ? PosPosting::whereDate('from_on', '>', today())->where('user_id', $userId)->with('stall')->orderBy('from_on')->first() : null;
    }

    /** Another posting of the seller on any of these days: nobody can stand at two stalls. */
    public static function clash(int $userId, string $from, string $to, ?int $except = null): ?PosPosting
    {
        return PosPosting::where('user_id', $userId)->whereDate('from_on', '<=', $to)->whereDate('to_on', '>=', $from)
            ->when($except, fn ($q) => $q->whereKeyNot($except))->with('stall')->first();
    }

    /** A posting opens the counter for the seller, also when their role does not. */
    public static function giveCounter(User $user): void
    {
        if ($user->hasPermission('pos.operate')) {
            return;
        }
        $key = DB::table('admin_permissions')->where('key', 'pos.operate')->value('id');
        if ($key) {
            DB::table('user_has_permissions')->where('user_id', $user->id)->where('permission_id', $key)->delete();
            DB::table('user_has_permissions')->insert(['user_id' => $user->id, 'permission_id' => $key, 'is_granted' => true]);
        }
    }

    /* ---------------- registers ---------------- */

    /**
     * The open register the person at the counter works with. A seller: that of their stall. The office: the one chosen on the
     * page, else the one they opened, else the shop's own, else whichever is open.
     */
    public static function register(): ?PosRegister
    {
        self::closeStale();
        $open = fn () => PosRegister::where('status', 'open')->latest('id');
        $user = auth()->user();
        if (!self::ready()) {
            return $open()->first();
        }
        if (self::seller($user)) {
            return ($mine = self::mine()) ? $open()->where('location_id', $mine->location_id)->first() : null;
        }
        $chosen = app()->bound('session') ? (int) session('pos_register', 0) : 0;

        return ($chosen ? $open()->whereKey($chosen)->first() : null)
            ?? ($user ? $open()->where('opened_by', $user->id)->first() : null)
            ?? $open()->whereNull('location_id')->first()
            ?? $open()->first();
    }

    /** Every open register, for the office to move between. */
    public static function openRegisters(): Collection
    {
        return PosRegister::where('status', 'open')->with(['user:id,name', 'stockPlace:id,name,is_central'])->orderBy('id')->get();
    }

    /** A register nobody closed yesterday closes itself, once. Its cash stays uncounted until the office counts it. */
    public static function closeStale(): int
    {
        if (!self::ready() || !SchemaCache::hasColumn('pos_registers', 'auto_closed')) {
            return 0;
        }

        return self::once('stall.stale', function () {
            $n = 0;
            foreach (PosRegister::where('status', 'open')->where('created_at', '<', today())->get() as $r) {
                $last = PosSale::where('register_id', $r->id)->max('created_at');
                if ($last && Carbon::parse($last)->between(now()->subHours(self::STILL_SELLING_HOURS), now())) {
                    continue;
                }
                $done = PosRegister::whereKey($r->id)->where('status', 'open')->update(['status' => 'closed', 'auto_closed' => true, 'closed_at' => now(), 'updated_at' => now()]);
                if ($done) {
                    $n++;
                    AdminNotice::tell('register', "“{$r->name}” রেজিস্টার রাতে নিজে বন্ধ হয়েছে। ড্রয়ারে থাকার কথা ৳" . Bn::num((float) $r->current_cash) . ', টাকা গোনা হয়নি।',
                        self::link($r->location_id), 'auto:' . $r->id);
                }
            }

            return $n;
        });
    }

    /** Page of a stall for the administrator, or the list. */
    public static function link(?int $locationId = null): string
    {
        return $locationId ? route('admin.pos.stalls.show', $locationId, false) : route('admin.pos.stalls.index', [], false);
    }

    /* ---------------- books ---------------- */

    /**
     * What a stall can sell: book id => copies. The copies sent to it, and of Idea's own books also every copy that lies in no
     * other place: those need not be sent, the sale takes them out of the warehouse (BookStock::mirror). One count, never two.
     */
    public static function shelf(int $locationId, ?array $bookIds = null): array
    {
        $here = BookStock::at($locationId, $bookIds);
        foreach (self::ready() ? self::ownFree($bookIds) : [] as $id => $free) {
            $here[$id] = ($here[$id] ?? 0) + $free;
        }

        return $here;
    }

    /** Idea's own printed books: id => copies that no stall or other place holds. */
    public static function ownFree(?array $bookIds = null): array
    {
        $own = PosTerminal::whereOwn(Book::query()->toBase())->where('stock_quantity', '>', 0)->where(fn ($q) => $q->whereNull('format')->orWhere('format', '<>', 'ebook'))
            ->when($bookIds !== null, fn ($q) => $q->whereIn('id', $bookIds ?: [0]))->pluck('stock_quantity', 'id');
        $away = Inventory::query()->toBase()->whereIn('location_id', Location::query()->select('id')->where('is_central', false))
            ->when($bookIds !== null, fn ($q) => $q->whereIn('book_id', $bookIds ?: [0]))->groupBy('book_id')->selectRaw('book_id, SUM(quantity) AS n')->pluck('n', 'book_id');

        return $own->map(fn ($n, $id) => max(0, (int) $n - (int) ($away[$id] ?? 0)))->filter()->all();
    }

    /* ---------------- sales ---------------- */

    /** Only what was sold at a stall ($locationId: at that one). */
    public static function salesAt($query, ?int $locationId = null)
    {
        return $query->whereIn('register_id', PosRegister::query()->select('id')->whereIn('location_id', $locationId ? [$locationId] : Location::query()->select('id')->where('is_central', false)));
    }

    /** What the person at the counter may see: the office everything, a seller their own sales at the fair. */
    public static function visible($query)
    {
        $user = auth()->user();
        if (!self::seller($user)) {
            return $query;
        }
        $query->mine((int) $user->id);

        return self::ready() ? self::salesAt($query) : $query;
    }

    private static function once(string $key, \Closure $make): mixed
    {
        $bag = request()->attributes;
        if (!$bag->has($key)) {
            $bag->set($key, $make());
        }

        return $bag->get($key);
    }
}
