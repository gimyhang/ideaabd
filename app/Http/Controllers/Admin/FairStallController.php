<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotice;
use App\Models\PosDevice;
use App\Models\PosPosting;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\SellerNotice;
use App\Models\User;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\FairStall;
use App\Support\PosTerminal;
use App\Support\SellerMoney;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Services\InventoryService;

/** বইমেলার স্টল: the stalls, the books lying on them, and which seller stands where on which days. */
class FairStallController extends Controller
{
    public function __construct(private AdminAccessService $log)
    {
    }

    public function index(): View
    {
        $this->ready();
        FairStall::closeStale();
        $stalls = FairStall::stalls()->withSum('inventories as units', 'quantity')->orderByDesc('is_active')->orderByDesc('id')->get();
        $open = PosRegister::where('status', 'open')->whereIn('location_id', $stalls->modelKeys())->with('user:id,name')->get()->keyBy('location_id');

        return view('admin.pos.stalls', [
            'stalls' => $stalls, 'open' => $open,
            // Idea's own books are at every stall without being sent
            'own' => array_sum(array_intersect_key(FairStall::ownFree(), PosTerminal::whereOwn(PosTerminal::shelf()->without(['category', 'authorLink', 'authors', 'publisher']))->pluck('id', 'id')->all())),
            'sales' => PosSale::query()->toBase()->join('pos_registers', 'pos_registers.id', '=', 'pos_sales.register_id')->whereDate('pos_sales.created_at', today())->where('pos_sales.status', '<>', 'voided')
                ->groupBy('pos_registers.location_id')->selectRaw('pos_registers.location_id AS place, COUNT(*) AS bills, SUM(pos_sales.total) AS net')->get()->keyBy('place'),
            'people' => PosPosting::onDay(today())->with('user:id,name')->get()->groupBy('location_id'),
            'unsent' => PosDevice::with('user:id,name')->where('unsent', '>', 0)->orderByDesc('seen_at')->get(),
            'notices' => auth()->user()->isAdmin() ? AdminNotice::latest('id')->limit(15)->get() : collect(),
            'homeless' => $this->sellers()->whereNotIn('id', PosPosting::whereDate('to_on', '>=', today())->pluck('user_id')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ready();
        $this->adminOnly();
        $stall = Location::create($this->stallData($request) + ['code' => Location::nextCode('showroom'), 'type' => 'showroom', 'is_central' => false, 'is_active' => true]);
        $this->log->log('fair_stall', "Stall '{$stall->name}' made");

        return redirect()->route('admin.pos.stalls.show', $stall)->with('success', 'স্টল তৈরি হয়েছে। আইডিয়া প্রকাশনের বই এসে গেছে। এখন সেলার বসান, অন্য প্রকাশনীর বই থাকলে পাঠান।');
    }

    public function update(Request $request, int $stall): RedirectResponse
    {
        $this->adminOnly();
        $place = $this->stall($stall);
        $active = $request->boolean('is_active');
        if (! $active && PosRegister::where('status', 'open')->where('location_id', $place->id)->exists()) {
            return back()->with('error', 'স্টলের রেজিস্টার খোলা আছে। আগে সেটি বন্ধ করুন।');
        }
        $place->forceFill($this->stallData($request) + ['is_active' => $active])->save();
        $this->log->log('fair_stall', "Stall '{$place->name}' changed");

        return back()->with('success', 'স্টলের তথ্য সংরক্ষণ হয়েছে।');
    }

    public function show(Request $request, int $stall): View
    {
        $place = $this->stall($stall);
        FairStall::closeStale();
        $central = app(InventoryService::class)->ensureCentralWarehouse();
        $here = Inventory::where('location_id', $place->id)->pluck('quantity', 'book_id');
        $away = Inventory::where('location_id', '<>', $central->id)->selectRaw('book_id, SUM(quantity) AS n')->groupBy('book_id')->pluck('n', 'book_id');
        $books = PosTerminal::shelf()->select(PosTerminal::BOOK_COLUMNS)->orderBy('title')->get()->map(fn (Book $b) => (object) [
            'id' => $b->id, 'title' => $b->title, 'author' => $b->author_name, 'code' => $b->idea_serial_no ?: $b->isbn, 'q' => PosTerminal::book($b)['q'],
            'own' => $b->is_idea_prokashon, 'pub' => $b->is_idea_prokashon ? PosTerminal::OWN_NAME : ($b->publisher?->name ?? 'অন্যান্য'),
            // what the shop has and no other place holds lies in the warehouse
            'store' => max(0, (int) $b->stock_quantity - (int) ($away[$b->id] ?? 0)), 'here' => (int) ($here[$b->id] ?? 0),
        ])->sortBy(fn ($b) => [$b->here > 0 ? 0 : 1, $b->store > 0 ? 0 : 1])->values();

        $register = PosRegister::where('status', 'open')->where('location_id', $place->id)->with('user:id,name')->latest('id')->first();

        return view('admin.pos.stall', [
            'stall' => $place, 'own' => $books->where('own', true)->sortBy(fn ($b) => $b->store + $b->here > 0 ? 0 : 1)->values(), 'books' => $books->where('own', false)->values(), 'register' => $register, 'canPost' => auth()->user()->isAdmin(),
            'postings' => PosPosting::where('location_id', $place->id)->with('user:id,name,phone')->orderByDesc('to_on')->orderBy('from_on')->limit(100)->get(),
            'sellers' => $this->sellers(),
            'registers' => PosRegister::where('location_id', $place->id)->with(['user:id,name', 'closedByUser:id,name'])->latest('id')->limit(40)->get(),
            'devices' => $register ? PosDevice::where('register_id', $register->id)->with('user:id,name')->orderByDesc('seen_at')->limit(100)->get()
                // a device of the same person that holds nothing says nothing new
                ->groupBy('user_id')->flatMap(fn ($d) => $d->filter(fn ($x) => $x->unsent > 0)->whenEmpty(fn () => $d->take(1)))->values() : collect(),
        ]);
    }

    /** Copies go from the warehouse to the stall, or come back: one challan, received at once. The shop's count does not change. */
    public function books(Request $request, int $stall, InventoryService $service): RedirectResponse
    {
        $place = $this->stall($stall);
        $data = $request->validate(['qty' => 'required|array|max:5000', 'qty.*' => 'nullable|integer|min:0|max:100000', 'way' => 'required|in:send,back'],
            ['qty.required' => 'অন্তত একটি বইয়ের কপি লিখুন।', 'qty.*.*' => 'কপির ঘরে পূর্ণ সংখ্যা লিখুন।']);
        $items = collect($data['qty'])->filter(fn ($n) => (int) $n > 0)->map(fn ($n, $id) => ['book_id' => (int) $id, 'quantity' => (int) $n])->values();
        if ($items->isEmpty()) {
            return back()->with('error', 'অন্তত একটি বইয়ের কপি লিখুন।');
        }
        $send = $data['way'] === 'send';
        $central = $service->ensureCentralWarehouse();
        try {
            $transfer = DB::transaction(function () use ($items, $send, $central, $place, $service) {
                if ($send) {
                    $this->fillWarehouse($items->pluck('book_id')->all(), $central);
                }
                $t = $service->createTransfer($send ? $central->id : $place->id, $send ? $place->id : $central->id, $items->all(), ($send ? 'স্টলে পাঠানো: ' : 'স্টল থেকে ফেরত: ') . $place->name, auth()->id());

                return $service->receiveTransfer($t->id, null, auth()->id());
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', \App\Support\SafeError::text($e));
        }

        return back()->with('success', Bn::num($items->sum('quantity')) . ' কপি ' . ($send ? 'স্টলে গেল' : 'গুদামে ফিরল') . " (চালান {$transfer->challan_no})।");
    }

    /** The warehouse row of a book is what the shop has and no other place holds; older books may lack a row or lag behind. */
    private function fillWarehouse(array $ids, Location $central): void
    {
        foreach (Book::whereIn('id', $ids)->lockForUpdate()->get(['id', 'stock_quantity']) as $book) {
            $rows = Inventory::where('book_id', $book->id)->lockForUpdate()->get();
            $missing = (int) $book->stock_quantity - (int) $rows->sum('quantity');
            if ($missing > 0) {
                app(InventoryService::class)->mirrorBookStock($book->id, $missing, 'adjustment_in', 'OpeningBalance', null, 'মোট স্টকের সঙ্গে মেলানো', auth()->id(), $central->id);
            }
        }
    }

    /** Sellers stand at this stall from one day to another. */
    public function post(Request $request, int $stall): RedirectResponse
    {
        $this->adminOnly();
        $place = $this->stall($stall);
        $data = $request->validate(['user_ids' => 'required|array|min:1|max:50', 'user_ids.*' => 'integer', 'from_on' => 'required|date', 'to_on' => 'required|date|after_or_equal:from_on', 'note' => 'nullable|string|max:150'],
            ['user_ids.required' => 'অন্তত একজন সেলার বাছুন।', 'from_on.*' => 'শুরুর তারিখ দিন।', 'to_on.*' => 'শেষ তারিখ শুরুর তারিখের আগে হবে না।']);
        $from = \Carbon\Carbon::parse($data['from_on'])->toDateString();
        $to = \Carbon\Carbon::parse($data['to_on'])->toDateString();
        $done = $no = [];
        foreach (User::whereIn('id', array_unique($data['user_ids']))->get() as $user) {
            if (! SellerMoney::maySell($user)) {
                $no[] = "{$user->name} অনুমোদিত ও চালু সেলার নন";
                continue;
            }
            $clash = DB::transaction(function () use ($user, $place, $from, $to, $data) {
                User::whereKey($user->id)->lockForUpdate()->value('id');
                if ($clash = FairStall::clash($user->id, $from, $to)) {
                    return $clash;
                }
                PosPosting::create(['location_id' => $place->id, 'user_id' => $user->id, 'from_on' => $from, 'to_on' => $to, 'note' => $data['note'] ?? null, 'created_by' => auth()->id()]);
                FairStall::giveCounter($user);

                return null;
            });
            if ($clash) {
                $no[] = "{$user->name} ওই সময়ে “{$clash->stall?->name}” স্টলে আছেন";
                continue;
            }
            $done[] = $user->name;
            SellerNotice::tell($user->id, "আপনাকে “{$place->name}” স্টলে বসানো হয়েছে: " . Bn::date($from) . ($from === $to ? '' : ' থেকে ' . Bn::date($to)) . '।', '/admin/pos');
        }
        if ($done) {
            $this->log->log('fair_posting', "Posted to '{$place->name}' {$from}..{$to}: " . implode(', ', $done));
        }

        return back()->with($done ? 'success' : 'error', trim(($done ? implode(', ', $done) . ' স্টলে বসলেন। ' : '') . ($no ? implode('। ', $no) . '।' : '')));
    }

    public function unpost(int $posting): RedirectResponse
    {
        $this->adminOnly();
        $row = PosPosting::with(['user', 'stall'])->findOrFail($posting);
        // the days already stood stay on record
        $yesterday = today()->subDay();
        $row->from_on->lt(today()) ? ($row->to_on->gt($yesterday) ? $row->update(['to_on' => $yesterday]) : $row->delete()) : $row->delete();
        $this->log->log('fair_posting', "{$row->user?->name} taken off '{$row->stall?->name}'");

        return back()->with('success', ($row->user?->name ?? 'সেলার') . '-কে স্টল থেকে সরানো হলো।');
    }

    /** The cash of a register that closed itself is counted afterwards. */
    public function count(Request $request, int $register): RedirectResponse
    {
        $this->adminOnly();
        $cash = (float) $request->validate(['closing_cash' => 'required|numeric|min:0|max:99999999'], ['closing_cash.*' => 'গুনে পাওয়া টাকা লিখুন।'])['closing_cash'];
        $done = PosRegister::whereKey($register)->where('status', 'closed')->whereNull('closing_cash')->update(['closing_cash' => $cash, 'closed_by' => auth()->id()]);
        $this->log->log('pos_register_count', "Register #{$register} counted: ৳{$cash}");

        return back()->with($done ? 'success' : 'error', $done ? 'গুনে পাওয়া টাকা লেখা হলো।' : 'এই রেজিস্টারের টাকা আগেই গোনা হয়েছে।');
    }

    /** One piece of news from the bell: read, and opened. */
    public function notice(int $notice): RedirectResponse
    {
        $this->adminOnly();
        $row = AdminNotice::findOrFail($notice);
        $row->update(['read_at' => $row->read_at ?? now()]);

        return redirect()->to($row->link && str_starts_with($row->link, '/') && ! str_starts_with($row->link, '//') ? $row->link : FairStall::link());
    }

    public function readAll(): RedirectResponse
    {
        $this->adminOnly();
        AdminNotice::whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'সব খবর পড়া হয়েছে।');
    }

    private function stallData(Request $request): array
    {
        return $request->validate(['name' => 'required|string|max:150', 'address' => 'nullable|string|max:255', 'open_from' => 'nullable|date', 'open_to' => 'nullable|date|after_or_equal:open_from'],
            ['name.required' => 'স্টলের নাম দিন।', 'open_to.after_or_equal' => 'মেলার শেষ তারিখ শুরুর আগে হবে না।']);
    }

    private function sellers()
    {
        return User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->orderBy('name')->get(['id', 'name', 'phone']);
    }

    private function stall(int $id): Location
    {
        $this->ready();

        return FairStall::stalls()->findOrFail($id);
    }

    private function adminOnly(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403, 'এই কাজটি শুধু মূল অ্যাডমিন করতে পারেন।');
    }

    private function ready(): void
    {
        abort_unless(FairStall::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
    }
}
