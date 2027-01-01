<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Support\Csv;
use App\Support\FairStall;
use App\Support\PosTerminal;
use App\Support\StallHandover;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Services\InventoryService;

/**
 * বইমেলা / স্টলের হিসাব: POS sales of one stall (every register opened under the same name, e.g.
 * "অমর একুশে বইমেলা ২০২৭ — স্টল ২৪১") across the days of the fair, or of all stalls together.
 * Per day: bills, copies, cash and mobile money; and which books sold most.
 */
class StallReportController extends Controller
{
    public function index(Request $request)
    {
        $stalls = $this->stalls();
        $stall = (string) $request->input('stall', '');
        $chosen = $stall !== '' ? ($stalls->firstWhere('key', $stall) ?? $stalls->first(fn ($s) => in_array($stall, $s->names, true))) : null;
        $registers = PosRegister::query()->when($chosen, fn ($q) => $this->only($q, $chosen));
        $place = $chosen?->place ? Location::find($chosen->place) : null;

        // the stall's own stock place (set when the register was opened): what is still on its shelf
        return $this->page($request, $registers, $chosen ? Carbon::parse($chosen->first_at)->startOfDay() : now()->startOfMonth(), $place && ! $place->is_central ? $place : null,
            ['stalls' => $stalls, 'stall' => $chosen?->key ?? '', 'mine' => false, 'filtered' => $chosen !== null]);
    }

    /** Every place a register was opened at, once, whatever the register was called; those without a place go by their name. */
    private function stalls(): Collection
    {
        $placed = Schema::hasColumn('pos_registers', 'location_id');
        $rows = PosRegister::query()->select($placed ? ['name', 'location_id'] : ['name'])->selectRaw('MIN(created_at) as first_at, MAX(created_at) as last_at, COUNT(*) as days')
            ->groupBy($placed ? ['name', 'location_id'] : ['name'])->orderByDesc('last_at')->toBase()->get();
        $names = $placed ? Location::whereIn('id', $rows->pluck('location_id')->filter()->unique()->all() ?: [0])->where('is_central', false)->pluck('name', 'id') : collect();

        return $rows->groupBy(fn ($r) => $names->has($r->location_id ?? 0) ? 'L' . $r->location_id : 'N' . $r->name)->map(fn ($set, $key) => (object) [
            'key' => str_starts_with((string) $key, 'L') ? (string) $key : $set[0]->name, 'place' => str_starts_with((string) $key, 'L') ? (int) $set[0]->location_id : null,
            'name' => str_starts_with((string) $key, 'L') ? $names[$set[0]->location_id] : $set[0]->name, 'names' => $set->pluck('name')->unique()->values()->all(),
            'first_at' => $set->min('first_at'), 'last_at' => $set->max('last_at'), 'days' => $set->sum('days')])->values();
    }

    private function only($query, object $stall)
    {
        if ($stall->place) {
            return $query->where('location_id', $stall->place);
        }
        $query->where('name', $stall->name);

        return Schema::hasColumn('pos_registers', 'location_id') ? $query->where(fn ($q) => $q->whereNull('location_id')->orWhereIn('location_id', Location::where('is_central', true)->select('id'))) : $query;
    }

    /** A seller's own stall: the whole stall's days, books and drawer, and of the sellers only themselves. */
    public function mine(Request $request)
    {
        $user = auth()->user();
        if (! FairStall::seller($user)) {
            return redirect()->route('admin.pos.stall-report');
        }
        abort_unless(FairStall::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $posting = FairStall::mine();
        if (! $posting) {
            return response()->view('admin.pos.no-stall', ['next' => FairStall::next((int) $user->id)]);
        }
        $first = PosRegister::where('location_id', $posting->location_id)->min('created_at');

        return $this->page($request, PosRegister::where('location_id', $posting->location_id), $first ? Carbon::parse($first)->startOfDay() : now()->startOfMonth(), $posting->stall,
            ['stalls' => collect(), 'stall' => $posting->stall->name, 'mine' => true, 'filtered' => true]);
    }

    /** The seller has counted what came to their stall. */
    public function take(Request $request): RedirectResponse
    {
        $posting = FairStall::mine();
        abort_unless($posting && StallHandover::ready(), 403, 'আজ আপনাকে কোনো স্টলে বসানো নেই। অ্যাডমিনকে জানান।');
        $request->merge(['got' => array_map(fn ($v) => is_scalar($v) ? trim(\App\Support\Bn::latin((string) $v)) : $v, (array) $request->input('got'))]);
        $data = $request->validate(['delivery' => 'required|integer', 'got' => 'required|array', 'got.*' => 'required|integer|min:0|max:100000', 'seen' => 'required|array', 'seen.*' => 'integer', 'note' => 'nullable|string|max:250'], ['got.*.*' => 'প্রতিটি বইয়ে কত কপি পেলেন লিখুন।']);
        $row = \App\Models\StallDelivery::where('location_id', $posting->location_id)->find($data['delivery']);
        try {
            $ok = $row ? StallHandover::take($row, $data['got'], $data['seen'], $data['note'] ?? null, (int) auth()->id()) : throw new \DomainException('এর মধ্যে তালিকা বদলেছে। আবার দেখুন।');
        } catch (\DomainException $e) {
            return redirect()->route('admin.pos.my-stall')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.pos.my-stall')->with('success', $ok ? 'সব কপি বুঝে নিয়েছেন।' : 'লেখা হয়েছে। অ্যাডমিন মিলিয়ে দেবেন।');
    }

    /** The accounts of the chosen registers between two days, on the page or as a file for Excel. */
    private function page(Request $request, $registers, Carbon $start, ?Location $place, array $view)
    {
        $from = $this->date($request->input('from')) ?? $start;
        $to = $this->date($request->input('to')) ?? now();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $span = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $within = PosSale::query()->whereBetween('created_at', $span)->when($view['filtered'], fn ($q) => $q->whereIn('register_id', (clone $registers)->select('id')));
        $me = $view['mine'] ? (int) auth()->id() : null;
        $sellers = PosTerminal::sellersReady();
        $file = 'stall-' . $from->format('Ymd') . '-' . $to->format('Ymd');

        if ($request->input('export') === 'bills') {
            $rows = (clone $within)->when($me, fn ($q) => $q->mine($me))->with(array_merge(['register:id,name', 'cashier:id,name'], $sellers ? ['seller:id,name'] : []))->orderBy('created_at');

            return Csv::download("{$file}-bills.csv", ['তারিখ', 'সময়', 'রসিদ', 'স্টল', 'সেলার', 'ক্যাশিয়ার', 'গ্রাহক', 'মোবাইল', 'বই', 'কপি', 'ছাড়ের আগে', 'ছাড়', 'মোট', 'নগদ', 'অনলাইন', 'মাধ্যম', 'TrxID', 'অবস্থা', 'নোট'],
                $rows->lazy(300)->map(fn (PosSale $s) => [$s->created_at->format('Y-m-d'), $s->created_at->format('H:i'), $s->receipt_no, $s->register?->name, $s->seller?->name ?? 'অফিস', $s->cashier?->name, $s->customer(), Csv::phone($s->customer_phone),
                    collect((array) $s->items_json)->map(fn ($i) => ($i['title'] ?? '') . ' x' . ($i['quantity'] ?? 1))->implode('; '), $s->totalItemCount(), Csv::n($s->subtotal), Csv::n($s->discount), Csv::n($s->total), Csv::n($s->paid_cash), Csv::n($s->paid_online),
                    PosTerminal::methodLabel($s->payment_method), $s->trx_id, $s->isVoided() ? 'বাতিল' : ($s->is_preorder ? ($s->delivered_on ? 'প্রি-অর্ডার, দেওয়া হয়েছে' : 'প্রি-অর্ডার') : ''), $s->note()]));
        }

        $days = [];
        $books = [];
        $people = [];
        $sales = (clone $within)->where('status', '!=', 'voided')->orderBy('created_at')
            ->select(array_merge(['id', 'created_at', 'cashier_id', 'subtotal', 'discount', 'total', 'paid_cash', 'paid_online', 'items_json'], $sellers ? ['seller_id'] : []));
        foreach ($sales->cursor() as $s) {
            $d = $s->created_at->format('Y-m-d');
            $days[$d] ??= ['date' => $s->created_at->copy()->startOfDay(), 'bills' => 0, 'copies' => 0, 'net' => 0.0, 'discount' => 0.0, 'cash' => 0.0, 'online' => 0.0];
            $copies = 0;
            foreach ((array) $s->items_json as $item) {
                $qty = (int) ($item['quantity'] ?? $item['qty'] ?? 1);
                $copies += $qty;
                $key = ! empty($item['id']) ? 'b' . $item['id'] : 't' . mb_strtolower((string) ($item['title'] ?? ''));
                $books[$key] ??= ['title' => (string) ($item['title'] ?? 'বই'), 'copies' => 0, 'amount' => 0.0, 'loose' => empty($item['id'])];
                $books[$key]['copies'] += $qty;
                $books[$key]['amount'] += (float) ($item['total'] ?? ((float) ($item['price'] ?? 0) * $qty));
            }
            $days[$d]['bills']++;
            $days[$d]['copies'] += $copies;
            $days[$d]['net'] += (float) $s->total;
            $days[$d]['discount'] += (float) $s->discount;
            $days[$d]['cash'] += (float) $s->paid_cash;
            $days[$d]['online'] += (float) $s->paid_online;
            $who = (int) ($s->seller_id ?? 0) ?: ($me && (int) $s->cashier_id === $me ? $me : 0);
            $people[$who] ??= ['bills' => 0, 'copies' => 0, 'net' => 0.0];
            $people[$who]['bills']++;
            $people[$who]['copies'] += $copies;
            $people[$who]['net'] += (float) $s->total;
        }
        uasort($books, fn ($a, $b) => [$b['copies'], $b['amount']] <=> [$a['copies'], $a['amount']]);

        if ($request->input('export') === 'books') {
            $left = $place ? Inventory::where('location_id', $place->id)->pluck('quantity', 'book_id') : collect();

            return Csv::download("{$file}-books.csv", ['বই', 'বিক্রি (কপি)', 'টাকা', 'স্টলে বাকি'],
                collect($books)->map(fn ($b, $key) => [$b['title'], $b['copies'], Csv::n($b['amount']), $b['loose'] ? '' : (int) ($left[(int) substr($key, 1)] ?? 0)]));
        }

        $sum = fn ($k) => array_sum(array_column($days, $k));
        $names = \App\Models\User::withTrashed()->whereIn('id', array_keys($people))->pluck('name', 'id');
        $people = collect($people)->map(fn ($p, $id) => $p + ['name' => $id ? ($names[$id] ?? '#' . $id) : 'অফিসের বিক্রি', 'id' => $id])
            ->when($me, fn ($c) => $c->only([$me]))->sortByDesc('net')->values();
        $voids = (clone $within)->where('status', 'voided');
        $left = $place ? array_filter(\App\Support\FairStall::shelf($place->id), fn ($n) => $n > 0) : [];
        $shelf = \Modules\Book\Models\Book::withoutGlobalScopes()->whereIn('id', array_keys($left))->get(['id', 'title', 'price'])
            ->map(fn ($b) => (object) ['book_id' => $b->id, 'book' => $b, 'quantity' => $left[$b->id]])->sortByDesc('quantity')->values();

        return view('admin.pos.stall-report', $view + [
            'from' => $from, 'to' => $to, 'people' => $people, 'team' => $place ? \App\Support\FairTeam::of($place) : null,
            'days' => array_values($days), 'books' => array_slice(array_values($books), 0, 20),
            'totals' => ['bills' => $sum('bills'), 'copies' => $sum('copies'), 'net' => $sum('net'), 'discount' => $sum('discount'), 'cash' => $sum('cash'), 'online' => $sum('online'), 'days' => count($days)],
            'voids' => ['bills' => (clone $voids)->count(), 'net' => (float) (clone $voids)->sum('total')],
            'best' => $days ? collect($days)->sortByDesc('net')->first() : null, 'place' => $place, 'arrived' => $view['mine'] && $place ? StallHandover::waiting($place->id) : null, 'copies' => $place && FairStall::ready() && $place->type !== 'warehouse' ? FairStall::copies($place) : null, 'shelf' => $shelf, 'sent' => $place && Inventory::where('location_id', $place->id)->where('quantity', '>', 0)->exists(),
            'drawers' => $this->drawers((clone $registers)->whereBetween('created_at', $span)),
        ]);
    }

    /** Every time a register was open: who, how much should be in it and how much was counted. */
    private function drawers($registers): Collection
    {
        return $registers->with(['user:id,name', 'closedByUser:id,name'])->latest('id')->limit(200)->get()->map(fn (PosRegister $r) => (object) [
            'id' => $r->id, 'name' => $r->name, 'opened' => $r->created_at, 'closed' => $r->closed_at, 'by' => $r->user?->name, 'closer' => $r->auto_closed ? 'নিজে বন্ধ' : $r->closedByUser?->name, 'open' => $r->isOpen(),
            'expected' => (float) $r->current_cash, 'counted' => $r->closing_cash === null ? null : (float) $r->closing_cash,
            'diff' => $r->closing_cash === null ? null : round((float) $r->closing_cash - (float) $r->current_cash, 2)]);
    }

    /** Everything left on a stall's shelf goes back to the central warehouse: one transfer, received at once. */
    public function returnStock(Request $request, InventoryService $service): RedirectResponse
    {
        $stall = (string) $request->validate(['stall' => 'required|string|max:150'])['stall'];
        $chosen = $this->stalls()->first(fn ($s) => $s->key === $stall) ?? $this->stalls()->first(fn ($s) => in_array($stall, $s->names, true));
        $place = $chosen?->place ? Location::find($chosen->place) : null;
        $stall = $chosen?->name ?? $stall;
        if (! $place) {
            return back()->with('error', 'এই স্টলের আলাদা স্টক-লোকেশন নেই।');
        }
        $items = Inventory::where('location_id', $place->id)->where('quantity', '>', 0)->get(['book_id', 'quantity'])
            ->map(fn ($i) => ['book_id' => (int) $i->book_id, 'quantity' => (int) $i->quantity])->values()->all();
        if (! $items) {
            return back()->with('error', 'স্টলে ফেরত পাঠানোর মতো কোনো বই নেই।');
        }

        try {
            $central = $service->ensureCentralWarehouse();
            $transfer = $service->createTransfer($place->id, $central->id, $items, "স্টল বন্ধ: {$stall} — বাকি বই গুদামে ফেরত", auth()->id());
            $service->receiveTransfer($transfer->id, null, auth()->id());
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\SafeError::text($e));
        }

        $copies = array_sum(array_column($items, 'quantity'));

        return back()->with('success', "{$copies} কপি বই {$central->name}-এ ফেরত গেছে (চালান {$transfer->challan_no})।");
    }

    private function date($v): ?Carbon
    {
        try {
            return $v ? Carbon::parse($v) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
