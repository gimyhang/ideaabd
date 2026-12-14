<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IdeaInvoice;
use App\Models\PriceTier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Wholesale / library / agent prices: one discount per kind of buyer, picked on a bill. */
class PriceTierController extends Controller
{
    public function index(): View
    {
        $tiers = PriceTier::orderBy('sort')->orderBy('discount_percent')->get();
        $used = IdeaInvoice::whereNotNull('price_tier_id')->selectRaw('price_tier_id, COUNT(*) AS n, COALESCE(SUM(grand_total), 0) AS total')
            ->groupBy('price_tier_id')->get()->keyBy('price_tier_id');

        return view('admin.price-tiers.index', compact('tiers', 'used'));
    }

    public function store(Request $request): RedirectResponse
    {
        PriceTier::create($this->data($request) + ['sort' => (int) PriceTier::max('sort') + 1]);

        return back()->with('success', 'দামের স্তর যোগ হয়েছে।');
    }

    public function update(Request $request, PriceTier $tier): RedirectResponse
    {
        $tier->update($this->data($request));

        return back()->with('success', '“' . $tier->name . '” হালনাগাদ হয়েছে।');
    }

    public function destroy(PriceTier $tier): RedirectResponse
    {
        // bills keep their prices; they only lose the label
        IdeaInvoice::where('price_tier_id', $tier->id)->update(['price_tier_id' => null]);
        $tier->delete();

        return back()->with('success', 'দামের স্তর মুছে ফেলা হয়েছে।');
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'name'             => 'required|string|max:120',
            'discount_percent' => 'required|numeric|min:0|max:100',
            'min_qty'          => 'nullable|integer|min:0|max:1000000',
            'note'             => 'nullable|string|max:255',
        ], [
            'name.required'             => 'স্তরের নাম দিন।',
            'discount_percent.required' => 'ছাড় কত শতাংশ লিখুন।',
        ]);

        return [
            'name' => trim($data['name']), 'discount_percent' => round((float) $data['discount_percent'], 2),
            'min_qty' => (int) ($data['min_qty'] ?? 0), 'note' => $data['note'] ?? null, 'is_active' => $request->boolean('is_active', true),
        ];
    }
}
