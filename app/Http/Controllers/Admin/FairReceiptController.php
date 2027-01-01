<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FairReceipt;
use App\Models\PublisherPurchase;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\FairReceipts;
use App\Support\FairStall;
use App\Support\PosTerminal;
use App\Support\StallHandover;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Inventory\Models\Location;
use Modules\Publisher\Models\Publisher;

/** অন্য প্রকাশনীর বই: what others hand over at a stall for us to sell, what goes back, and the bill of the sold copies. */
class FairReceiptController extends Controller
{
    public function __construct(private AdminAccessService $log)
    {
    }

    public function index(int $stall): View
    {
        $place = $this->stall($stall);
        $publishers = Publisher::where('is_active', true)->where('id', '<>', PosTerminal::OWN_PUBLISHER)->orderBy('name')->pluck('name');

        return view('admin.pos.fair-receipts', [
            'stall' => $place, 'receipts' => FairReceipts::of($place->id), 'key' => old('submit_key', (string) Str::uuid()), 'publishers' => $publishers,
            'givers' => $publishers->merge(FairReceipt::distinct()->pluck('giver_name'))->unique()->values(),
        ]);
    }

    /** Books of other publishers, for the form. */
    public function books(Request $request, int $stall): JsonResponse
    {
        $this->stall($stall);
        $q = trim((string) $request->validate(['q' => 'required|string|max:100'])['q']);

        return response()->json(['books' => PosTerminal::search($q, null, 60)->where('own', false)->take(12)
            ->map(fn ($b) => ['id' => $b['id'], 'title' => $b['title'], 'author' => $b['author'], 'publisher' => $b['pub_name'], 'price' => $b['price']])->values()]);
    }

    public function store(Request $request, int $stall): RedirectResponse
    {
        $place = $this->stall($stall);
        $latin = fn ($v) => is_scalar($v) ? str_replace([',', '৳', '%', ' '], '', Bn::latin((string) $v)) : $v;
        $request->merge(['commission' => $latin($request->input('commission')), 'giver_phone' => is_scalar($request->input('giver_phone')) ? trim(Bn::latin((string) $request->input('giver_phone'))) ?: null : null,
            'items' => array_values(array_map(fn ($i) => is_array($i) ? ['price' => $latin($i['price'] ?? null) ?: null, 'quantity' => $latin($i['quantity'] ?? null)] + $i : $i, (array) $request->input('items')))]);
        $data = $request->validate([
            'giver_name' => 'required|string|max:150', 'giver_phone' => ['nullable', 'regex:/^[0-9+\- ]{6,20}$/'], 'received_on' => 'required|date|before_or_equal:today', 'commission' => 'required|numeric|min:0|max:100',
            'note' => 'nullable|string|max:250', 'submit_key' => 'required|string|max:64',
            'items' => 'required|array|min:1|max:150', 'items.*.book_id' => 'nullable|integer', 'items.*.title' => 'required_without:items.*.book_id|nullable|string|max:255', 'items.*.author' => 'nullable|string|max:150',
            'items.*.publisher' => 'nullable|string|max:150', 'items.*.price' => 'nullable|numeric|min:0|max:999999', 'items.*.quantity' => 'required|integer|min:1|max:100000',
        ], [
            'giver_name.required' => 'কে বই দিলেন লিখুন।', 'giver_phone.regex' => 'মোবাইল নম্বরটি ঠিক নেই।', 'received_on.*' => 'গ্রহণের তারিখ আজ বা আগের হতে হবে।', 'commission.*' => 'কমিশন ০ থেকে ১০০-এর মধ্যে লিখুন।',
            'items.required' => 'অন্তত একটি বই যোগ করুন।', 'items.max' => 'এক চালানে ১৫০টি বই পর্যন্ত লেখা যায়।', 'items.*.title.*' => 'নতুন বইয়ের নাম লিখুন।', 'items.*.quantity.*' => 'প্রতিটি বইয়ের কপি লিখুন।', 'items.*.price.*' => 'দামের ঘরে টাকার অঙ্ক লিখুন।',
        ]);
        if ($done = FairReceipt::where('submit_key', $data['submit_key'])->first()) {
            return redirect()->route('admin.pos.stalls.receipts.show', $done)->with('success', 'চালানটি আগেই সংরক্ষণ হয়েছে।');
        }
        try {
            $receipt = FairReceipts::receive($place, $data, $data['items']);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $copies = (int) $receipt->items()->sum('quantity');
        $this->log->log('fair_receipt', "{$receipt->receipt_no}: {$copies} copies taken from '{$receipt->giver_name}' at '{$place->name}', commission {$receipt->commission}%");
        StallHandover::sent($place, $receipt->items()->pluck('quantity', 'book_id')->all());

        return redirect()->route('admin.pos.stalls.receipts.show', $receipt)->with('success', Bn::num($copies) . ' কপি স্টলে যোগ হয়েছে। সেলার এখনই বিক্রি করতে পারবেন।');
    }

    public function show(int $receipt): View
    {
        $row = $this->receipt($receipt);

        return view('admin.pos.fair-receipt', ['receipt' => FairReceipts::one($row)->load('creator:id,name'), 'stall' => $row->stall]);
    }

    public function giveBack(Request $request, int $receipt): RedirectResponse
    {
        $row = $this->receipt($receipt);
        $request->merge(['back' => array_map(fn ($v) => is_scalar($v) ? trim(Bn::latin((string) $v)) : $v, (array) $request->input('back'))]);
        $data = $request->validate(['back' => 'required|array', 'back.*' => 'nullable|integer|min:0|max:100000', 'seen' => 'required|array', 'seen.*' => 'integer'], ['back.*.*' => 'ফেরতের ঘরে পূর্ণ সংখ্যা লিখুন।']);

        return $this->attempt(function () use ($row, $data) {
            $n = FairReceipts::giveBack($row, $data['back'], $data['seen']);
            if (!$n) {
                throw new \DomainException('কত কপি ফেরত দিলেন লিখুন।');
            }
            $this->log->log('fair_receipt', "{$row->receipt_no}: {$n} copies given back to '{$row->giver_name}'");

            return back()->with('success', Bn::num($n) . ' কপি ফেরত লেখা হয়েছে।');
        });
    }

    public function bill(int $receipt): RedirectResponse
    {
        $row = $this->receipt($receipt);

        return $this->attempt(function () use ($row) {
            $bill = FairReceipts::bill($row);
            $this->log->log('fair_receipt', "{$row->receipt_no}: bill {$bill->purchase_no}, ৳{$bill->grand_total}", PublisherPurchase::class, $bill->id);

            return back()->with('success', 'বিল ' . $bill->purchase_no . ' তৈরি হয়েছে: ' . Bn::tk($bill->grand_total) . '।');
        });
    }

    public function destroy(int $receipt): RedirectResponse
    {
        $row = $this->receipt($receipt);

        return $this->attempt(function () use ($row) {
            FairReceipts::remove($row);
            $this->log->log('fair_receipt', "{$row->receipt_no} of '{$row->giver_name}' deleted");

            return redirect()->route('admin.pos.stalls.receipts', $row->location_id)->with('success', 'চালান মোছা হয়েছে, কপিগুলো স্টক থেকে বাদ গেছে।');
        });
    }

    private function attempt(\Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function receipt(int $id): FairReceipt
    {
        $this->allowed();

        return FairReceipt::with('stall')->findOrFail($id);
    }

    private function stall(int $id): Location
    {
        $this->allowed();

        return FairStall::stalls()->findOrFail($id);
    }

    private function allowed(): void
    {
        abort_unless(FairReceipts::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        abort_unless(auth()->user()->isAdmin(), 403, 'এই কাজটি শুধু মূল অ্যাডমিন করতে পারেন।');
    }
}
