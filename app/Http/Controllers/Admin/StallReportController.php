<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PosRegister;
use App\Models\PosSale;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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
    public function index(Request $request): View
    {
        $stalls = PosRegister::query()->select('name')->selectRaw('MIN(created_at) as first_at, MAX(created_at) as last_at, COUNT(*) as days')
            ->groupBy('name')->orderByDesc('last_at')->get();

        $stall = (string) $request->input('stall', '');
        if ($stall !== '' && ! $stalls->contains('name', $stall)) {
            $stall = '';
        }
        $chosen = $stall !== '' ? $stalls->firstWhere('name', $stall) : null;

        $from = $this->date($request->input('from')) ?? ($chosen ? Carbon::parse($chosen->first_at)->startOfDay() : now()->startOfMonth());
        $to = $this->date($request->input('to')) ?? now();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $sales = PosSale::query()
            ->where('status', '!=', 'voided')
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($stall !== '', fn ($q) => $q->whereIn('register_id', PosRegister::where('name', $stall)->pluck('id')))
            ->orderBy('created_at')
            ->get(['id', 'created_at', 'subtotal', 'discount', 'total', 'paid_cash', 'paid_online', 'items_json']);

        $days = [];
        $books = [];
        foreach ($sales as $s) {
            $d = $s->created_at->format('Y-m-d');
            $days[$d] ??= ['date' => $s->created_at->copy()->startOfDay(), 'bills' => 0, 'copies' => 0, 'net' => 0.0, 'discount' => 0.0, 'cash' => 0.0, 'online' => 0.0];
            $copies = 0;
            foreach ((array) $s->items_json as $item) {
                $qty = (int) ($item['quantity'] ?? $item['qty'] ?? 1);
                $copies += $qty;
                $key = ! empty($item['id']) ? 'b' . $item['id'] : 't' . mb_strtolower((string) ($item['title'] ?? ''));
                $books[$key] ??= ['title' => (string) ($item['title'] ?? 'বই'), 'copies' => 0, 'amount' => 0.0];
                $books[$key]['copies'] += $qty;
                $books[$key]['amount'] += (float) ($item['total'] ?? ((float) ($item['price'] ?? 0) * $qty));
            }
            $days[$d]['bills']++;
            $days[$d]['copies'] += $copies;
            $days[$d]['net'] += (float) $s->total;
            $days[$d]['discount'] += (float) $s->discount;
            $days[$d]['cash'] += (float) $s->paid_cash;
            $days[$d]['online'] += (float) $s->paid_online;
        }
        uasort($books, fn ($a, $b) => [$b['copies'], $b['amount']] <=> [$a['copies'], $a['amount']]);

        $sum = fn ($k) => array_sum(array_column($days, $k));
        $totals = [
            'bills' => $sum('bills'), 'copies' => $sum('copies'), 'net' => $sum('net'),
            'discount' => $sum('discount'), 'cash' => $sum('cash'), 'online' => $sum('online'),
            'days' => count($days),
        ];
        $best = $days ? collect($days)->sortByDesc('net')->first() : null;

        // the stall's own stock place (set when the register was opened): what is still on its shelf
        $place = $stall !== '' ? $this->placeOf($stall) : null;
        $shelf = $place ? Inventory::with('book:id,title,price')->where('location_id', $place->id)->where('quantity', '>', 0)->orderByDesc('quantity')->get() : collect();

        return view('admin.pos.stall-report', [
            'stalls' => $stalls, 'stall' => $stall, 'from' => $from, 'to' => $to,
            'days' => array_values($days), 'books' => array_slice(array_values($books), 0, 20),
            'totals' => $totals, 'best' => $best, 'place' => $place, 'shelf' => $shelf,
        ]);
    }

    /** Everything left on a stall's shelf goes back to the central warehouse: one transfer, received at once. */
    public function returnStock(Request $request, InventoryService $service): RedirectResponse
    {
        $stall = (string) $request->validate(['stall' => 'required|string|max:150'])['stall'];
        $place = $this->placeOf($stall);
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

    /** The non-central stock place the stall's registers sold from (the latest one). */
    private function placeOf(string $stall): ?Location
    {
        if (! Schema::hasColumn('pos_registers', 'location_id')) {
            return null;
        }
        $id = PosRegister::where('name', $stall)->whereNotNull('location_id')->latest('id')->value('location_id');
        $place = $id ? Location::find($id) : null;

        return $place && ! $place->is_central ? $place : null;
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
