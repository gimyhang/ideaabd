<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\SellerBadge;
use App\Models\SellerDayClose;
use App\Models\SellerEntry;
use App\Models\SellerPayout;
use App\Models\SellerPayPlan;
use App\Models\SellerRequest;
use App\Support\Bn;
use App\Support\SellerAsk;
use App\Support\SellerLedger;
use App\Support\SellerRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Modules\Book\Models\Book;

/** A seller's own money beyond the month's sum: rates, advance, payout account, closing the day, pay slip and yearly certificate. */
class MoneyController extends Controller
{
    use PicksSeller;

    public const NOTES = [1000, 500, 200, 100, 50, 20, 10, 5, 2, 1];

    public function index(Request $request)
    {
        $seller = $this->seller($request);
        $history = SellerPayPlan::history($seller->id);
        $now = $history[now()->format('Y-m')] ?? null;
        $plan = $now['plan'] ?? null;
        $rates = (array) ($plan?->rates ?? []);
        $rules = SellerRules::of($seller->id);
        $month = now()->format('Y-m');

        return view('seller.money', ['team' => \App\Support\FairTeam::forPage($seller->id), 'seller' => $seller, 'history' => $history, 'now' => $now, 'plan' => $plan, 'rules' => $rules,
            'bookRates' => $rates['books'] ?? [], 'categoryRates' => $rates['categories'] ?? [], 'tiers' => collect($rates['tiers'] ?? [])->sortBy(fn ($t) => $t[0])->values(),
            'bookNames' => Book::withoutGlobalScopes()->whereIn('id', array_keys($rates['books'] ?? []) ?: [0])->pluck('title', 'id'),
            'categoryNames' => \Illuminate\Support\Facades\DB::table('categories')->whereIn('id', array_keys($rates['categories'] ?? []) ?: [0])->pluck('name', 'id'),
            'cash' => SellerLedger::cashInHand($seller->id), 'payday' => SellerRules::nextPayday($seller->id),
            'spent' => (float) SellerEntry::where('user_id', $seller->id)->where('kind', 'expense')->where('month', $month)->whereIn('status', ['pending', 'approved'])->sum('amount'),
            'closes' => SellerDayClose::where('user_id', $seller->id)->orderByDesc('day')->limit(15)->get(),
            'asks' => SellerRequest::where('user_id', $seller->id)->whereIn('type', ['advance', 'account'])->latest('id')->limit(10)->get(),
            'years' => collect(array_keys($history))->map(fn ($m) => substr($m, 0, 4))->unique()->values()]);
    }

    public function advance(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:9999999', 'method' => ['required', Rule::in(array_keys(SellerEntry::METHODS))], 'message' => 'required|string|max:500'],
            ['amount.required' => 'কত টাকা লাগবে লিখুন।', 'message.required' => 'কেন লাগবে লিখুন।']);
        if (SellerRequest::where('user_id', $seller->id)->where('type', 'advance')->where('status', 'open')->exists()) {
            return back()->with('error', 'অগ্রিমের একটি আবেদন আগেই অপেক্ষমাণ আছে।');
        }
        SellerAsk::open($seller, 'advance', ['method' => $data['method']], round((float) $data['amount'], 2), $data['message']);

        return back()->with('success', 'অগ্রিমের আবেদন পাঠানো হলো।');
    }

    public function account(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['method' => ['required', Rule::in(['bkash', 'nagad', 'bank'])], 'number' => 'required|string|max:40|regex:/^[0-9০-৯A-Za-z \-]+$/u', 'name' => 'required|string|max:120', 'bank' => 'nullable|string|max:120'],
            ['number.required' => 'অ্যাকাউন্ট নম্বর লিখুন।', 'number.regex' => 'অ্যাকাউন্ট নম্বরে শুধু সংখ্যা ও অক্ষর দিন।', 'name.required' => 'অ্যাকাউন্টটি কার নামে লিখুন।']);
        $number = Bn::latin(trim($data['number']));
        if ($data['method'] !== 'bank' && !preg_match('/^01[3-9]\d{8}$/', $number = (string) \App\Support\SellerCustomers::phone($number))) {
            return back()->withInput()->with('error', 'সঠিক ১১ সংখ্যার মোবাইল নম্বর দিন।');
        }
        SellerRequest::where('user_id', $seller->id)->where('type', 'account')->where('status', 'open')->update(['status' => 'rejected', 'reply' => 'নতুন তথ্য দেওয়া হয়েছে', 'handled_at' => now()]);
        SellerAsk::open($seller, 'account', ['method' => $data['method'], 'number' => $number, 'name' => $data['name'] . (!empty($data['bank']) ? ' · ' . $data['bank'] : '')]);

        return back()->with('success', 'অ্যাকাউন্ট যাচাইয়ের জন্য পাঠানো হলো। যাচাই না হওয়া পর্যন্ত আগেরটিই থাকবে।');
    }

    public function closeDay(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['notes' => 'nullable|array', 'notes.*' => 'nullable|integer|min:0|max:100000', 'counted' => 'nullable|numeric|min:0|max:99999999', 'note' => 'nullable|string|max:255']);
        $notes = array_filter(array_intersect_key(array_map('intval', $data['notes'] ?? []), array_flip(self::NOTES)));
        $counted = $notes ? array_sum(array_map(fn ($n, $each) => $n * $each, $notes, array_keys($notes))) : ($data['counted'] ?? null);
        if ($counted === null) {
            return back()->with('error', 'টাকা গুনে নোটের সংখ্যা বা মোট টাকা লিখুন।');
        }
        $expected = SellerLedger::cashInHand($seller->id);
        $row = SellerDayClose::where('user_id', $seller->id)->whereDate('day', today())->first() ?? new SellerDayClose(['user_id' => $seller->id, 'day' => today()]);
        $row->fill(['expected' => $expected, 'counted' => $counted, 'notes' => $notes ?: null, 'note' => $data['note'] ?? null])->save();
        $gap = round($counted - $expected, 2);

        return back()->with($gap == 0.0 ? 'success' : 'warning', $gap == 0.0 ? 'আজকের ক্যাশ মিলেছে।' : 'খাতায় ৳' . Bn::num($expected, 2) . ', হাতে ৳' . Bn::num($counted, 2) . '। ' . ($gap > 0 ? 'বেশি' : 'কম') . ' ৳' . Bn::num(abs($gap), 2) . '।');
    }

    public function slip(Request $request)
    {
        $seller = $this->seller($request);
        $month = $this->month($request);
        $row = SellerPayPlan::history($seller->id)[$month] ?? abort(404);

        return view('seller.print.slip', ['seller' => $seller, 'month' => $month, 'row' => $row, 'rules' => SellerRules::of($seller->id),
            'payouts' => SellerPayout::live()->where('user_id', $seller->id)->where('month', $month)->orderBy('paid_on')->get()]);
    }

    /** What the shop paid this seller in a calendar year. */
    public function certificate(Request $request)
    {
        $seller = $this->seller($request);
        $year = (int) $request->query('year', now()->year);
        $months = array_filter(SellerPayPlan::history($seller->id), fn ($m) => str_starts_with($m, $year . '-'), ARRAY_FILTER_USE_KEY);
        abort_if(!$months, 404);

        return view('seller.print.income', ['seller' => $seller, 'year' => $year, 'months' => array_reverse($months, true),
            'paid' => (float) SellerPayout::live()->where('user_id', $seller->id)->whereYear('paid_on', $year)->sum('amount')]);
    }
}
