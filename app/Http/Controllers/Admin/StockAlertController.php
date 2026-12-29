<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\StockAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Modules\Book\Models\Book;

/** Books running out, with the sales pace and how many to print / order. */
class StockAlertController extends Controller
{
    public function index(Request $request): View
    {
        $all = StockAlerts::list();
        $state = in_array($request->query('state'), ['out', 'low'], true) ? $request->query('state') : '';
        $q = trim((string) $request->query('q', ''));

        $rows = $all
            ->when($state !== '', fn ($c) => $c->where('state', $state))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => mb_stripos($r['book']->title, $q) !== false))
            ->values();

        return view('admin.stock-alerts.index', [
            'rows'     => $rows,
            'counts'   => ['all' => $all->count(), 'out' => $all->where('state', 'out')->count(), 'low' => $all->where('state', 'low')->count()],
            'toOrder'  => $all->sum('order'),
            'settings' => StockAlerts::settings(),
            'state'    => $state,
            'q'        => $q,
            'hasLevel' => Schema::hasColumn('books', 'reorder_level'),
            'products' => StockAlerts::products()->when($q !== '', fn ($c) => $c->filter(fn ($p) => mb_stripos($p->title, $q) !== false)),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['level' => 'required|integer|min:0|max:100000', 'cover_days' => 'required|integer|min:1|max:365']);
        StockAlerts::saveSettings((int) $data['level'], (int) $data['cover_days'], $request->user()?->id);

        return back()->with('success', 'সতর্কতার নিয়ম হালনাগাদ হয়েছে।');
    }

    /** One product's own level; empty = use the shop default. */
    public function productLevel(Request $request, int $product): RedirectResponse
    {
        $data = $request->validate(['reorder_level' => 'nullable|integer|min:0|max:100000']);
        $p = \App\Models\Product::findOrFail($product);
        $p->update(['reorder_level' => $data['reorder_level'] ?? null]);
        StockAlerts::forget();

        return back()->with('success', '“' . $p->title . '”-এর সতর্কতার সীমা হালনাগাদ হয়েছে।');
    }

    /** One book's own level; empty = use the shop default. */
    public function level(Request $request, int $book): RedirectResponse
    {
        $data = $request->validate(['reorder_level' => 'nullable|integer|min:0|max:100000']);
        $b = Book::findOrFail($book);
        $b->forceFill(['reorder_level' => $data['reorder_level'] ?? null])->save();
        StockAlerts::forget();

        return back()->with('success', '“' . $b->title . '”-এর সতর্কতার সীমা হালনাগাদ হয়েছে।');
    }
}
