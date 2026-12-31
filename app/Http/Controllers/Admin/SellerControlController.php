<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Seller\PicksSeller;
use App\Models\Bill;
use App\Models\SellerAssistant;
use App\Models\SellerBadge;
use App\Models\SellerClearance;
use App\Models\SellerContest;
use App\Models\SellerDocument;
use App\Models\SellerEntry;
use App\Models\SellerGuide;
use App\Models\SellerMessage;
use App\Models\SellerNotice;
use App\Models\SellerPayPlan;
use App\Models\SellerRequest;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\Bn;
use App\Support\SellerAlerts;
use App\Support\SellerLedger;
use App\Support\SellerReport;
use App\Support\SellerRules;
use App\Support\SellerScore;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The administrator's side of the seller panel: answers, limits, races, messages, comparison and the last account. Nobody else. */
class SellerControlController extends Controller
{
    use PicksSeller;

    private function admin(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(SellerRules::ready(), 503, 'ডাটাবেস আপডেট দরকার (php artisan migrate)।');
    }

    private function sellers()
    {
        return User::where('role', User::ROLE_SELLER)->orderBy('name')->get(['id', 'name', 'phone', 'is_active', 'reg_status']);
    }

    private function one(User $user): void
    {
        $this->admin();
        abort_unless(\App\Support\AccountRole::has($user, 'seller'), 404);
    }

    public function index(Request $request)
    {
        $this->admin();
        $sellers = $this->sellers();

        return view('admin.seller-control.index', ['sellers' => $sellers, 'rules' => SellerRules::of(0), 'own' => SellerRules::own(0),
            'asks' => SellerRequest::with('user:id,name')->where('status', 'open')->oldest('id')->limit(100)->get(),
            'unusual' => SellerAlerts::unusual(30),
            'assistants' => SellerAssistant::with(['user:id,name,phone', 'seller:id,name'])->orderByRaw('CASE WHEN approved_at IS NULL THEN 0 ELSE 1 END')->latest('id')->limit(100)->get(),
            'contests' => SellerContest::latest('id')->limit(10)->get()->map(fn ($c) => ['contest' => $c, 'top' => array_slice(SellerScore::contest($c), 0, 3)]),
            'guides' => SellerGuide::orderBy('sort')->orderBy('id')->get(),
            'documents' => SellerDocument::with('user:id,name')->where('expires_on', '<=', today()->addDays(30)->toDateString() . ' 23:59:59')->orderBy('expires_on')->limit(50)->get(),
            'chats' => SellerMessage::toBase()->selectRaw('seller_id, MAX(id) AS last_id, SUM(CASE WHEN from_office = 0 AND read_at IS NULL THEN 1 ELSE 0 END) AS waiting')->groupBy('seller_id')->orderByDesc('waiting')->orderByDesc('last_id')->limit(50)->get(),
            'batches' => SellerNotice::toBase()->whereNotNull('batch')->selectRaw('batch, MAX(message) AS message, MAX(created_at) AS at, COUNT(*) AS n, SUM(CASE WHEN read_at IS NOT NULL THEN 1 ELSE 0 END) AS seen')->groupBy('batch')->orderByDesc('at')->limit(10)->get()]);
    }

    /* ---------------- limits ---------------- */

    /** Empty means "as for everybody" on a seller's page and "no limit" on the common one. */
    private function limits(Request $request, bool $common): array
    {
        $data = $request->validate([
            'max_discount' => 'nullable|numeric|min:0|max:100', 'credit_limit' => 'nullable|numeric|min:0|max:99999999', 'cash_limit' => 'nullable|numeric|min:0|max:99999999', 'expense_limit' => 'nullable|numeric|min:0|max:99999999',
            'low_stock' => 'nullable|integer|min:0|max:1000', 'sms_daily' => 'nullable|integer|min:0|max:1000', 'payout_days' => ['nullable', 'string', 'max:40', 'regex:/^[\d০-৯, ]+$/u'], 'late_after' => 'nullable|date_format:H:i',
            'points_per_100' => 'nullable|numeric|min:0|max:100', 'point_value' => 'nullable|numeric|min:0|max:100', 'pay_method' => 'nullable|in:bkash,nagad,bank', 'pay_number' => 'nullable|string|max:40',
        ], ['payout_days.regex' => 'মাসের তারিখ কমা দিয়ে লিখুন, যেমন ৫, ২০।']);

        return $common ? array_diff_key($data, ['max_discount' => 1]) + ['sms_on' => $request->boolean('sms_on')]
            : array_intersect_key($data, array_flip(['max_discount', 'credit_limit', 'cash_limit', 'expense_limit', 'low_stock', 'sms_daily', 'payout_days', 'late_after', 'pay_method', 'pay_number']));
    }

    public function saveCommon(Request $request)
    {
        $this->admin();
        SellerRules::set(0, $data = $this->limits($request, true));
        SecurityAuditService::log('SELLER_RULES_COMMON', ['staff_id' => auth()->id()] + $data);

        return back()->with('success', 'সব সেলারের নিয়ম সংরক্ষণ হলো।');
    }

    public function show(User $user)
    {
        $this->one($user);

        return view('admin.seller-control.seller', ['seller' => $user, 'own' => SellerRules::own($user->id), 'common' => SellerRules::of(0), 'rules' => SellerRules::of($user->id),
            'badges' => SellerBadge::where('user_id', $user->id)->latest('id')->get(), 'clearances' => SellerClearance::where('user_id', $user->id)->latest('id')->get(), 'final' => $this->final($user)]);
    }

    public function save(Request $request, User $user)
    {
        $this->one($user);
        $may = $request->validate(['may' => 'nullable|array', 'may.*' => Rule::in(array_keys(SellerRules::ABILITIES))])['may'] ?? [];
        SellerRules::set($user->id, $data = $this->limits($request, false) + ['off' => array_values(array_diff(array_keys(SellerRules::ABILITIES), $may))]);
        SecurityAuditService::log('SELLER_RULES', ['staff_id' => auth()->id(), 'seller_id' => $user->id] + $data);

        return back()->with('success', $user->name . ': সীমা ও অনুমতি সংরক্ষণ হলো।');
    }

    public function assistant(Request $request, SellerAssistant $assistant)
    {
        $this->admin();
        $yes = $request->validate(['action' => 'required|in:approve,block'])['action'] === 'approve';
        $assistant->update(['approved_at' => $yes ? now() : null, 'approved_by' => auth()->id()]);
        SecurityAuditService::log($yes ? 'SELLER_ASSISTANT_APPROVED' : 'SELLER_ASSISTANT_BLOCKED', ['staff_id' => auth()->id(), 'assistant_id' => $assistant->user_id, 'seller_id' => $assistant->seller_id]);
        SellerNotice::tell($assistant->seller_id, 'সহকারী ' . ($assistant->user?->name ?? '') . ': ' . ($yes ? 'অনুমোদন হয়েছে।' : 'বন্ধ করা হয়েছে।'), '/seller/office');

        return back()->with('success', $yes ? 'সহকারী অনুমোদন হলো।' : 'সহকারীর প্রবেশ বন্ধ হলো।');
    }

    /* ---------------- everybody at once ---------------- */

    public function broadcast(Request $request)
    {
        $this->admin();
        $data = $request->validate(['message' => 'required|string|max:500', 'link' => ['nullable', 'string', 'max:255', 'regex:~^/[^/\\\\]~'], 'to' => 'nullable|array', 'to.*' => 'integer'],
            ['message.required' => 'নোটিশ লিখুন।', 'link.regex' => 'সাইটের ভেতরের ঠিকানা দিন, যেমন /books।']);
        $batch = Str::random(12);
        $n = 0;
        foreach ($this->sellers()->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->when(!empty($data['to']), fn ($c) => $c->whereIn('id', $data['to'])) as $s) {
            SellerNotice::create(['user_id' => $s->id, 'message' => $data['message'], 'link' => $data['link'] ?? null, 'batch' => $batch]);
            \App\Support\SellerPush::wake($s->id);
            $n++;
        }

        return back()->with($n ? 'success' : 'error', $n ? Bn::num($n) . ' জন সেলারকে নোটিশ গেল।' : 'কোনো সক্রিয় সেলার নেই।');
    }

    public function contest(Request $request)
    {
        $this->admin();
        $data = $request->validate(['title' => 'required|string|max:191', 'metric' => ['required', Rule::in(array_keys(SellerContest::METRICS))], 'book_id' => 'nullable|integer|exists:books,id', 'from_on' => 'required|date', 'to_on' => 'required|date|after_or_equal:from_on', 'prize' => 'nullable|string|max:255'],
            ['title.required' => 'প্রতিযোগিতার নাম লিখুন।', 'to_on.after_or_equal' => 'শেষ দিন শুরুর আগে হতে পারে না।']);
        SellerContest::create($data + ['created_by' => auth()->id()]);

        return back()->with('success', 'প্রতিযোগিতা শুরু হলো। শেষ দিনের পরে বিজয়ী নিজে নিজে ঠিক হবে।');
    }

    public function contestDelete(SellerContest $contest)
    {
        $this->admin();
        $contest->delete();

        return back()->with('success', 'প্রতিযোগিতা মোছা হলো।');
    }

    public function guide(Request $request)
    {
        $this->admin();
        $data = $request->validate(['id' => 'nullable|integer', 'title' => 'required|string|max:191', 'video_url' => 'nullable|url:https|max:500', 'body' => 'nullable|string|max:10000', 'sort' => 'nullable|integer|min:0|max:1000'], ['title.required' => 'শিরোনাম লিখুন।']);
        if (empty($data['video_url']) && empty($data['body'])) {
            return back()->withInput()->with('error', 'ভিডিওর ঠিকানা বা লেখা, অন্তত একটি দিন।');
        }
        $id = $data['id'] ?? null;
        unset($data['id']);
        SellerGuide::updateOrCreate(['id' => $id], ['sort' => $data['sort'] ?? 0, 'is_active' => true] + $data);

        return back()->with('success', 'প্রশিক্ষণ সংরক্ষণ হলো।');
    }

    public function guideDelete(SellerGuide $guide)
    {
        $this->admin();
        $guide->delete();

        return back()->with('success', 'মোছা হলো।');
    }

    public function badge(Request $request, User $user)
    {
        $this->one($user);
        $data = $request->validate(['title' => 'required|string|max:191', 'reason' => 'nullable|string|max:255'], ['title.required' => 'ব্যাজের নাম লিখুন।']);
        SellerBadge::create($data + ['user_id' => $user->id, 'kind' => 'custom', 'period' => now()->format('Y-m'), 'given_by' => auth()->id()]);
        SellerNotice::tell($user->id, 'আপনি একটি ব্যাজ পেয়েছেন: ' . $data['title'], '/seller/goals');

        return back()->with('success', 'ব্যাজ দেওয়া হলো।');
    }

    public function badgeDelete(SellerBadge $badge)
    {
        $this->admin();
        $badge->delete();

        return back()->with('success', 'ব্যাজ সরানো হলো।');
    }

    /* ---------------- two sellers side by side ---------------- */

    public function compare(Request $request)
    {
        $this->admin();
        $sellers = $this->sellers();
        $month = $this->month($request);
        $range = [$month . '-01', Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString()];
        $sides = [];
        foreach (['a', 'b'] as $side) {
            if ($s = $sellers->firstWhere('id', $request->integer($side))) {
                $books = SellerReport::books($s->id, ...$range);
                $sides[$side] = ['seller' => $s, 'top' => array_slice($books, 0, 5), 'figures' => SellerReport::sums($s->id, ...$range) + ['copies' => array_sum(array_column($books, 'qty')), 'books' => count($books),
                    'customers' => (int) Bill::sales()->where('seller_id', $s->id)->inMonth($month)->toBase()->selectRaw('COUNT(DISTINCT ' . \App\Http\Controllers\SubAdmin\BillingController::CUSTOMER_KEY . ') AS n')->value('n'),
                    'online' => ($sum = SellerLedger::month($s->id, $month))['online'], 'pos' => $sum['pos'], 'cash' => SellerLedger::cashInHand($s->id), 'present' => SellerLedger::attendance($s->id, $month)['present']]];
            }
        }

        return view('admin.seller-control.compare', ['sellers' => $sellers, 'month' => $month, 'sides' => $sides]);
    }

    /* ---------------- leaving ---------------- */

    /** What stands open between the shop and a seller today. */
    private function final(User $user): array
    {
        $history = SellerPayPlan::history($user->id);
        $stock = array_filter(SellerLedger::stock($user->id), fn ($r) => $r['remaining'] > 0);

        return ['cash' => SellerLedger::cashInHand($user->id), 'copies' => array_sum(array_column($stock, 'remaining')), 'titles' => array_values(array_map(fn ($r) => $r['title'] . ' × ' . $r['remaining'], $stock)),
            'payable' => round(array_sum(array_column($history, 'due')), 2), 'earned' => round(array_sum(array_column($history, 'total')), 2), 'paid' => round(array_sum(array_column($history, 'paid')), 2),
            'customers_due' => (float) Bill::sales()->where('seller_id', $user->id)->sum('due_amount'), 'sales' => (float) Bill::sales()->where('seller_id', $user->id)->sum('total'),
            'pending' => SellerRequest::where('user_id', $user->id)->where('status', 'open')->count() + SellerEntry::where('user_id', $user->id)->where('status', 'pending')->count()];
    }

    public function clear(Request $request, User $user)
    {
        $this->one($user);
        $data = $request->validate(['left_on' => 'required|date|before_or_equal:today', 'note' => 'nullable|string|max:500', 'close' => 'nullable|boolean', 'dues_seen' => 'nullable|boolean']);
        $clearance = DB::transaction(function () use ($user, $data) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $f = $this->final($user);
            $open = array_filter([
                abs($f['cash']) > 0.5 ? 'হাতে নগদ ৳' . Bn::num($f['cash']) : null, $f['copies'] > 0 ? 'হাতে বই ' . Bn::num($f['copies']) . ' কপি' : null,
                abs($f['payable']) > 0.5 ? 'বেতন-কমিশনের বাকি ৳' . Bn::num($f['payable']) : null, $f['pending'] ? Bn::num($f['pending']) . 'টি আবেদন অপেক্ষমাণ' : null,
                $f['customers_due'] > 0 && empty($data['dues_seen']) ? 'ক্রেতাদের বাকি ৳' . Bn::num($f['customers_due']) . ' (অফিস বুঝে নিয়েছে টিক দিন)' : null,
            ]);
            if ($open) {
                throw ValidationException::withMessages(['left_on' => 'ছাড়পত্রের আগে মেটাতে হবে: ' . implode(', ', $open) . '।']);
            }
            $row = SellerClearance::create(['user_id' => $user->id, 'number' => 'CLR-' . now()->format('ymd') . '-' . strtoupper(Str::random(4)), 'left_on' => $data['left_on'], 'figures' => $f, 'note' => $data['note'] ?? null, 'created_by' => auth()->id()]);
            if (!empty($data['close'])) {
                $user->forceFill(['is_active' => false, 'session_invalidated_at' => now(), 'remember_token' => null])->save();
                SellerAssistant::where('seller_id', $user->id)->update(['approved_at' => null]);
            }

            return $row;
        });
        SecurityAuditService::log('SELLER_CLEARANCE', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'number' => $clearance->number, 'closed' => !empty($data['close'])]);

        return back()->with('success', "ছাড়পত্র {$clearance->number} তৈরি হলো।" . (!empty($data['close']) ? ' অ্যাকাউন্ট বন্ধ করা হয়েছে।' : ''));
    }

    public function clearance(SellerClearance $clearance)
    {
        $this->admin();

        return view('seller.print.clearance', ['clearance' => $clearance->load('user')]);
    }
}
