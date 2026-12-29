<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CurrencyRate;
use App\Services\CurrencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class AdminCurrencyController extends Controller
{
    public function __construct(private readonly CurrencyService $currencyService)
    {
    }

    public function index(): View
    {
        $this->currencyService->getActiveCurrencies();
        $currencies = CurrencyRate::orderBy('is_default', 'desc')->orderBy('code')->get();

        return view('admin.currencies.index', compact('currencies'));
    }

    public function update(Request $request, CurrencyRate $currency): RedirectResponse
    {
        $validated = $request->validate([
            'name'                 => 'required|string|max:50',
            'symbol'               => 'required|string|max:10',
            'exchange_rate_to_bdt' => 'required|numeric|min:0.0001',
            'is_active'            => 'nullable|boolean',
        ]);

        $currency->update([
            'name'                 => $validated['name'],
            'symbol'               => $validated['symbol'],
            'exchange_rate_to_bdt' => $validated['exchange_rate_to_bdt'],
            'is_active'            => $request->boolean('is_active', true),
            'last_synced_at'       => now(),
        ]);

        Cache::forget('active_currencies_list');

        return redirect()->route('admin.currencies.index')->with('success', "মুদ্রা {$currency->code} সফলভাবে আপডেট করা হয়েছে।");
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code'                 => 'required|string|max:10|unique:currency_rates,code',
            'name'                 => 'required|string|max:50',
            'symbol'               => 'required|string|max:10',
            'exchange_rate_to_bdt' => 'required|numeric|min:0.0001',
            'is_active'            => 'nullable|boolean',
        ]);

        CurrencyRate::create([
            'code'                 => strtoupper($validated['code']),
            'name'                 => $validated['name'],
            'symbol'               => $validated['symbol'],
            'exchange_rate_to_bdt' => $validated['exchange_rate_to_bdt'],
            'is_active'            => $request->boolean('is_active', true),
            'is_default'           => false,
            'last_synced_at'       => now(),
        ]);

        Cache::forget('active_currencies_list');

        return redirect()->route('admin.currencies.index')->with('success', "নতুন মুদ্রা '{$validated['code']}' যোগ করা হয়েছে।");
    }

    /** A currency nobody uses any more; the base currency stays. */
    public function destroy(CurrencyRate $currency): RedirectResponse
    {
        if ($currency->is_default || $currency->code === 'BDT') {
            return back()->with('error', 'টাকা (BDT) মূল মুদ্রা, এটি মোছা যায় না।');
        }
        $currency->delete();
        Cache::forget('active_currencies_list');

        return back()->with('success', "{$currency->code} মুছে ফেলা হয়েছে।");
    }

    /** Asks an open rate service for today's rates; nothing changes when it cannot be reached. */
    public function syncRates(): RedirectResponse
    {
        $rates = rescue(fn () => Http::timeout(8)->acceptJson()->get('https://open.er-api.com/v6/latest/USD')->throw()->json('rates'), null, false);
        $bdt = (float) ($rates['BDT'] ?? 0);
        if ($bdt <= 0) {
            return back()->with('error', 'আজকের দর আনা যায়নি। আগের দরই চলছে; একটু পরে আবার চেষ্টা করুন, বা হাতে বসান।');
        }
        $done = 0;
        foreach (CurrencyRate::where('code', '!=', 'BDT')->get() as $c) {
            $per = (float) ($rates[$c->code] ?? 0);
            if ($per > 0) {
                $c->update(['exchange_rate_to_bdt' => round($bdt / $per, 4), 'last_synced_at' => now()]);
                $done++;
            }
        }
        Cache::forget('active_currencies_list');

        return back()->with('success', \App\Support\Bn::num($done) . 'টি মুদ্রার আজকের দর বসানো হয়েছে।');
    }
}
