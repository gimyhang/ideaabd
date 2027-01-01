<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SellerBadge;
use App\Models\SellerContest;
use App\Models\SellerGoal;
use App\Models\SellerPayPlan;
use App\Support\FairTeam;
use App\Support\SellerScore;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Book\Models\Book;

class GoalController extends Controller
{
    use PicksSeller;

    public function index(Request $request)
    {
        $seller = $this->seller($request);
        $month = now()->format('Y-m');
        $ranking = SellerScore::ranking($month);
        $place = array_search($seller->id, array_column($ranking, 'id'), true);
        $plan = SellerPayPlan::forMonth($seller->id, $month);
        $sales = SellerScore::sales($seller->id, now()->startOfMonth()->toDateString(), today()->toDateString());
        $pay = $plan?->monthSummary($month);
        $target = (float) ($pay['target'] ?? 0);   // of the days worked
        $short = max(0.0, $target - (float) ($pay['target_base'] ?? 0));
        $team = FairTeam::forPage($seller->id);
        [$from, $to] = SellerScore::working($seller->id);
        $left = $to >= today()->toDateString() ? (int) today()->max($from)->diffInDays($to) + 1 : 0;

        return view('seller.goals', ['seller' => $seller, 'goals' => SellerScore::goals($seller->id), 'ranking' => $ranking, 'place' => $place === false ? null : $place + 1,
            'sales' => $sales, 'target' => $target, 'team' => $team, 'needPerDay' => !$team && $left && $short > 0 ? ceil($short / $left) : 0, 'forecast' => SellerScore::forecast($seller->id),
            'badges' => SellerBadge::where('user_id', $seller->id)->latest('id')->get(),
            'contests' => SellerContest::where('to_on', '>=', today()->subDays(30))->orderByDesc('to_on')->limit(10)->get()->map(fn ($c) => ['contest' => $c, 'table' => SellerScore::contest($c)])]);
    }

    public function store(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(SellerGoal::KINDS))], 'target' => 'required|numeric|min:1|max:99999999', 'book_id' => 'nullable|required_if:kind,book|integer', 'to_on' => 'nullable|required_if:kind,book|date|after_or_equal:today'],
            ['book_id.required_if' => 'তালিকা থেকে বইটি বেছে নিন।', 'to_on.required_if' => 'কবে পর্যন্ত লিখুন।', 'target.required' => 'লক্ষ্য কত লিখুন।']);
        $row = ['user_id' => $seller->id, 'kind' => $data['kind'], 'target' => $data['target'], 'created_by' => auth()->id()];
        if ($data['kind'] === 'book') {
            $book = Book::findOrFail($data['book_id']);
            $row += ['book_id' => $book->id, 'title' => mb_substr($book->title, 0, 191), 'from_on' => today(), 'to_on' => $data['to_on']];
        } else {
            SellerGoal::where('user_id', $seller->id)->where('kind', $data['kind'])->delete();   // one of each
        }
        SellerGoal::create($row);

        return back()->with('success', 'লক্ষ্য ঠিক হলো।');
    }

    public function destroy(Request $request, SellerGoal $goal)
    {
        abort_unless($goal->user_id === $this->seller($request)->id, 404);
        // a goal set by the office stays until the office takes it away
        if (!$request->user()->isAdmin() && $goal->created_by && (int) $goal->created_by !== $request->user()->id) {
            return back()->with('error', 'এই লক্ষ্য অফিস ঠিক করেছে।');
        }
        $goal->delete();

        return back()->with('success', 'লক্ষ্য মোছা হলো।');
    }

    public function certificate(Request $request, SellerBadge $badge)
    {
        abort_unless($request->user()->isAdmin() || $badge->user_id === $request->user()->id, 404);

        return view('seller.print.badge', ['badge' => $badge->load('user:id,name')]);
    }
}
