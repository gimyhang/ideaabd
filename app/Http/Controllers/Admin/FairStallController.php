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
use App\Support\FairTeam;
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
            'stalls' => $stalls, 'open' => $open, 'teams' => $stalls->mapWithKeys(fn ($s) => [$s->id => FairTeam::of($s)])->filter(),
            'sales' => PosSale::query()->toBase()->join('pos_registers', 'pos_registers.id', '=', 'pos_sales.register_id')->whereDate('pos_sales.created_at', today())->where('pos_sales.status', '<>', 'voided')
                ->groupBy('pos_registers.location_id')->selectRaw('pos_registers.location_id AS place, COUNT(*) AS bills, SUM(pos_sales.total) AS net')->get()->keyBy('place'),
            'people' => PosPosting::onDay(today())->with('user:id,name')->get()->groupBy('location_id'),
            'unsent' => PosDevice::with('user:id,name')->where('unsent', '>', 0)->orderByDesc('seen_at')->get(),
            'notices' => auth()->user()->isAdmin() ? AdminNotice::latest('id')->limit(15)->get() : collect(),
            'waiting' => $this->waiting(),
            'homeless' => $this->sellers()->whereNotIn('id', PosPosting::whereDate('to_on', '>=', today())->pluck('user_id')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ready();
        $this->adminOnly();
        $stall = Location::create($this->stallData($request) + ['code' => Location::nextCode('showroom'), 'type' => 'showroom', 'is_central' => false, 'is_active' => true]);
        $this->log->log('fair_stall', "Stall '{$stall->name}' made");

        return redirect()->route('admin.pos.stalls.show', $stall)->with('success', 'স্টল তৈরি হয়েছে। এখন সেলার বসান আর বইমেলায় কত কপি পাঠালেন লিখুন।');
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
        $this->log->log('fair_stall', "Stall '{$place->name}' changed" . ($place->wasChanged('team_target') ? ', target ' . ($place->team_target ?: 'none') : ''));

        if ($place->wasChanged(['team_target', 'team_with', 'open_from', 'open_to']) && ($place->wasChanged(['team_target', 'team_with']) || FairTeam::of($place))) {
            $place->wasChanged(['team_target', 'team_with']) ? FairTeam::changed($place) : FairTeam::tell($place->id);
        }

        return back()->with('success', 'স্টলের তথ্য সংরক্ষণ হয়েছে।');
    }

    public function show(Request $request, int $stall): View
    {
        $place = $this->stall($stall);
        FairStall::closeStale();
        $central = app(InventoryService::class)->ensureCentralWarehouse();
        $here = Inventory::where('location_id', $place->id)->pluck('quantity', 'book_id');
        $away = Inventory::where('location_id', '<>', $central->id)->selectRaw('book_id, SUM(quantity) AS n')->groupBy('book_id')->pluck('n', 'book_id');
        $sold = FairStall::sold($place->id, $place->open_from ? substr((string) $place->open_from, 0, 10) : null);
        $books = PosTerminal::shelf()->select(PosTerminal::BOOK_COLUMNS)->orderBy('title')->get()->map(fn (Book $b) => (object) (array_intersect_key(PosTerminal::book($b), ['author' => 1, 'q' => 1, 'cover' => 1]) + [
            'id' => $b->id, 'title' => $b->title, 'code' => $b->idea_serial_no ?: $b->isbn, 'sold' => $sold[$b->id] ?? 0,
            'own' => $b->is_idea_prokashon, 'pub' => $b->is_idea_prokashon ? PosTerminal::OWN_NAME : ($b->publisher?->name ?? 'অন্যান্য'),
            // what the shop has and no other place holds lies in the warehouse
            'store' => max(0, (int) $b->stock_quantity - (int) ($away[$b->id] ?? 0)), 'here' => (int) ($here[$b->id] ?? 0),
        ]))->sortBy(fn ($b) => [$b->here > 0 ? 0 : 1, $b->store > 0 ? 0 : 1])->values();

        $register = PosRegister::where('status', 'open')->where('location_id', $place->id)->with('user:id,name')->latest('id')->first();

        $team = FairTeam::of($place);
        $shares = $team ? FairTeam::people($team) : [];

        return view('admin.pos.stall', [
            'team' => $team, 'teamReady' => FairTeam::ready(), 'shares' => $shares, 'names' => $shares ? User::withTrashed()->whereIn('id', array_keys($shares))->pluck('name', 'id') : collect(),
            'stall' => $place, 'own' => $books->where('own', true)->values(), 'books' => $books->where('own', false)->values(), 'register' => $register, 'canPost' => auth()->user()->isAdmin(),
            'postings' => PosPosting::where('location_id', $place->id)->with('user:id,name,phone')->orderByDesc('to_on')->orderBy('from_on')->limit(100)->get(),
            'sellers' => $this->sellers(), 'waiting' => $this->waiting(),
            'others' => FairTeam::shares() ? FairStall::stalls()->whereKeyNot($place->id)->whereNull('team_with')->orderBy('name')->pluck('name', 'id') : collect(),
            'online' => SellerMoney::onlineChecked() && auth()->user()->isAdmin() ? FairStall::salesAt(PosSale::query(), $place->id)->where('status', '<>', 'voided')->where('paid_online', '>', 0)->whereNull('online_ok_at')->with('seller:id,name')->oldest('id')->limit(300)->get() : collect(),
            'registers' => PosRegister::where('location_id', $place->id)->with(['user:id,name', 'closedByUser:id,name'])->latest('id')->limit(40)->get(),
            'devices' => $register ? PosDevice::where('register_id', $register->id)->with('user:id,name')->orderByDesc('seen_at')->limit(100)->get()
                // a device of the same person that holds nothing says nothing new
                ->groupBy('user_id')->flatMap(fn ($d) => $d->filter(fn ($x) => $x->unsent > 0)->whenEmpty(fn () => $d->take(1)))->values() : collect(),
        ]);
    }

    /**
     * The copies at the stall, as the administrator writes them: set[book] is the new number, was[book] the one the page showed.
     * Only the difference moves, so a copy sold in the meantime stays sold. It comes from the online stock or goes back to it:
     * the shop's count does not change.
     */
    public function books(Request $request, int $stall, InventoryService $service): RedirectResponse
    {
        $place = $this->stall($stall);
        $plain = fn ($list) => array_map(fn ($v) => is_scalar($v) ? trim(Bn::latin((string) $v)) : $v, (array) $list);
        $request->merge(['set' => $plain($request->input('set')), 'was' => $plain($request->input('was'))]);
        $data = $request->validate(['set' => 'required|array|max:5000', 'set.*' => 'nullable|integer|min:0|max:100000', 'was' => 'array|max:5000', 'was.*' => 'nullable|integer|min:0'],
            ['set.required' => 'কোনো বইয়ের সংখ্যা বদলানো হয়নি।', 'set.*.*' => 'কপির ঘরে পূর্ণ সংখ্যা লিখুন।']);
        $central = $service->ensureCentralWarehouse();
        try {
            [$sent, $back] = DB::transaction(function () use ($data, $central, $place, $service) {
                $ids = array_keys(array_filter($data['set'], fn ($n) => $n !== null));
                $books = Book::whereIn('id', $ids)->lockForUpdate()->get(['id', 'title', 'stock_quantity'])->keyBy('id');
                $here = Inventory::where('location_id', $place->id)->whereIn('book_id', $ids)->lockForUpdate()->pluck('quantity', 'book_id');
                $away = Inventory::where('location_id', '<>', $central->id)->whereIn('book_id', $ids)->groupBy('book_id')->selectRaw('book_id, SUM(quantity) AS n')->pluck('n', 'book_id');
                $send = $return = $short = [];
                foreach ($books as $id => $book) {
                    $now = (int) ($here[$id] ?? 0);
                    $move = (int) $data['set'][$id] - (int) ($data['was'][$id] ?? $now);
                    $free = max(0, (int) $book->stock_quantity - (int) ($away[$id] ?? 0));
                    if ($move > $free) {
                        $short[] = "‘{$book->title}’ আর " . Bn::num($free) . ' কপি পাঠানো যায়';
                    } elseif ($move > 0) {
                        $send[] = ['book_id' => $id, 'quantity' => $move];
                    } elseif ($move < 0 && $now > 0) {
                        $return[] = ['book_id' => $id, 'quantity' => min(-$move, $now)];
                    }
                }
                if ($short) {
                    throw new \DomainException('অনলাইন স্টকে এত কপি নেই: ' . implode(', ', array_slice($short, 0, 5)) . (count($short) > 5 ? ' …' : '') . '। আগে বইয়ের মোট স্টক বাড়ান।');
                }
                if ($send) {
                    $this->fillWarehouse(array_column($send, 'book_id'), $central);
                    $service->receiveTransfer($service->createTransfer($central->id, $place->id, $send, 'স্টলে পাঠানো: ' . $place->name, auth()->id())->id, null, auth()->id());
                }
                if ($return) {
                    $service->receiveTransfer($service->createTransfer($place->id, $central->id, $return, 'স্টল থেকে ফেরত: ' . $place->name, auth()->id())->id, null, auth()->id());
                }

                return [array_sum(array_column($send, 'quantity')), array_sum(array_column($return, 'quantity'))];
            });
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', \App\Support\SafeError::text($e));
        }
        if (! $sent && ! $back) {
            return back()->with('error', 'কোনো বইয়ের সংখ্যা বদলানো হয়নি।');
        }

        return redirect()->to(route('admin.pos.stalls.show', $place->id) . '#stallBooks')->with('success', 'সংরক্ষণ হয়েছে: '
            . implode(', ', array_filter([$sent ? 'বইমেলায় গেল ' . Bn::num($sent) . ' কপি' : '', $back ? 'ফিরল ' . Bn::num($back) . ' কপি' : ''])) . '। সেলার এখন এই সংখ্যাই দেখবেন।');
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

    /** The bKash, Nagad or card money of these bills was found in the account: now they bring their commission. */
    public function match(Request $request, int $stall): RedirectResponse
    {
        $this->adminOnly();
        $place = $this->stall($stall);
        abort_unless(SellerMoney::onlineChecked(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $ids = $request->validate(['sale_ids' => 'required|array|min:1|max:500', 'sale_ids.*' => 'integer'], ['sale_ids.required' => 'যে বিলের টাকা পেয়েছেন সেগুলো বাছুন।'])['sale_ids'];
        $n = 0;
        $sum = 0.0;
        DB::transaction(function () use ($ids, $place, &$n, &$sum) {
            foreach (FairStall::salesAt(PosSale::query(), $place->id)->whereIn('id', $ids)->where('status', '<>', 'voided')->where('paid_online', '>', 0)->whereNull('online_ok_at')->lockForUpdate()->get() as $sale) {
                $sale->update(['online_ok_at' => now(), 'online_ok_by' => auth()->id()]);
                SellerMoney::syncPos($sale);
                $n++;
                $sum += (float) $sale->paid_online;
            }
        });
        if ($n) {
            $this->log->log('pos_online_matched', "{$n} counter bills matched at '{$place->name}': ৳{$sum}");
        }

        return back()->with($n ? 'success' : 'error', $n ? Bn::num($n) . 'টি বিলের ' . Bn::tk($sum) . ' মেলানো হলো।' : 'মেলানোর মতো কোনো বিল পাওয়া যায়নি।');
    }

    /** The whole fair on one page, for print or Excel: who sold what, what each is paid, the drawers and the books. */
    public function settlement(Request $request, int $stall)
    {
        $this->adminOnly();
        $place = $this->stall($stall);
        $all = FairTeam::settlement($place);
        if (! $all) {
            return redirect()->route('admin.pos.stalls.show', $place)->with('error', 'আগে মেলার শুরু ও শেষ তারিখ লিখুন।');
        }
        $columns = ['bills' => 'বিল', 'copies' => 'কপি', 'sales' => 'বিক্রি', 'cash' => 'নগদ', 'online' => 'অনলাইন', 'unmatched' => 'মেলানো বাকি', 'salary' => 'সম্মানী', 'commission' => 'কমিশন', 'held' => 'টার্গেটের অপেক্ষায়', 'bonus' => 'বোনাস', 'adjust' => 'সমন্বয়', 'paid' => 'পরিশোধ', 'due' => 'বাকি'];
        if ($request->input('export') === 'csv') {
            return \App\Support\Csv::download('fair-' . $all['from'] . '-' . $all['to'] . '.csv', array_merge(['সেলার'], array_values($columns)),
                array_map(fn ($p) => array_merge([$p['name']], array_map(fn ($k) => is_int($p[$k]) ? $p[$k] : \App\Support\Csv::n($p[$k]), array_keys($columns))), $all['people']));
        }

        return view('admin.pos.settlement', $all + ['stall' => $place, 'team' => FairTeam::of($place), 'columns' => $columns]);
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

    /** The seller starts today instead of on the day written before. */
    public function startNow(int $posting): RedirectResponse
    {
        $this->ready();
        $this->adminOnly();
        $row = PosPosting::with(['user', 'stall'])->findOrFail($posting);
        if ($row->from_on->lte(today())) {
            return back()->with('error', 'এই দায়িত্ব আগেই শুরু হয়েছে।');
        }
        if (! $row->user || ! SellerMoney::maySell($row->user)) {
            return back()->with('error', ($row->user?->name ?? 'সেলার') . ' অনুমোদিত ও চালু সেলার নন।');
        }
        $clash = DB::transaction(function () use ($row) {
            User::whereKey($row->user_id)->lockForUpdate()->value('id');
            if ($clash = FairStall::clash($row->user_id, today()->toDateString(), $row->to_on->toDateString(), $row->id)) {
                return $clash;
            }
            $row->update(['from_on' => today()]);

            return null;
        });
        if ($clash) {
            return back()->with('error', "{$row->user->name} ওই সময়ে “{$clash->stall?->name}” স্টলে আছেন।");
        }
        $this->log->log('fair_posting', "{$row->user->name} starts today at '{$row->stall?->name}'");
        SellerNotice::tell($row->user_id, "“{$row->stall?->name}” স্টলে আপনার দায়িত্ব আজ থেকে শুরু।", '/admin/pos');

        return back()->with('success', "{$row->user->name} আজ থেকেই বিক্রি করতে পারবেন।");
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
        $team = FairTeam::ready() && $request->has('team_target');
        $request->merge(['team_target' => is_string($request->input('team_target')) ? str_replace([',', ' ', '৳'], '', Bn::latin($request->input('team_target'))) : null]);
        $days = (float) $request->input('team_target') > 0 ? 'required' : 'nullable';   // the target runs over the days of the fair
        $data = $request->validate(['name' => 'required|string|max:150', 'address' => 'nullable|string|max:255', 'open_from' => $days . '|date', 'open_to' => $days . '|date|after_or_equal:open_from'] + ($team ? ['team_target' => 'nullable|numeric|min:0|max:999999999', 'team_with' => 'nullable|integer'] : []),
            ['name.required' => 'স্টলের নাম দিন।', 'open_from.required' => 'টার্গেট দিলে মেলা শুরুর তারিখও দিন।', 'open_to.required' => 'টার্গেট দিলে মেলা শেষের তারিখও দিন।', 'open_to.after_or_equal' => 'মেলার শেষ তারিখ শুরুর আগে হবে না।', 'team_target.*' => 'টার্গেটের ঘরে টাকার অঙ্ক লিখুন।']);
        if ($team) {
            $data['team_target'] = (float) ($data['team_target'] ?? 0) > 0 ? (float) $data['team_target'] : null;
            // joined to another stall: that one's target and days count for both
            $with = FairTeam::shares() ? FairStall::stalls()->whereKeyNot((int) $request->route('stall'))->whereNull('team_with')->find((int) ($data['team_with'] ?? 0)) : null;
            unset($data['team_with']);
            if (FairTeam::shares()) {
                if ($with && Location::where('team_with', (int) $request->route('stall'))->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['team_with' => 'এই স্টলের টার্গেটে আরেকটি স্টল যুক্ত আছে। আগে সেটি আলাদা করুন।']);
                }
                $data['team_with'] = $with?->id;
                $data['team_target'] = $with ? null : $data['team_target'];
            }
        }

        return $data;
    }

    /** Seller applicants the office has not decided on: they cannot be put at a stall yet. */
    private function waiting()
    {
        return auth()->user()->isAdmin() ? User::where('reg_type', 'seller')->where('reg_status', User::STATUS_PENDING)->where('is_active', true)->latest('id')->limit(20)->get(['id', 'name']) : collect();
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
