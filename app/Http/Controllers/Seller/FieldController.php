<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\SellerAttendance;
use App\Models\SellerEntry;
use App\Models\SellerFair;
use App\Models\SellerRequest;
use App\Models\SellerTask;
use App\Models\SellerVisit;
use App\Support\Bn;
use App\Support\PrivateDocs;
use App\Support\SellerAsk;
use App\Support\SellerLedger;
use App\Support\SellerRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Work outside the office: attendance, leave, visits and their order, book-fair stalls, things to do. */
class FieldController extends Controller
{
    use PicksSeller;

    private const PLACE = ['nullable', 'string', 'regex:/^-?\d{1,2}\.\d{1,7},-?\d{1,3}\.\d{1,7}$/'];

    public function index(Request $request)
    {
        $seller = $this->seller($request);
        $request->validate(['day' => 'nullable|date_format:Y-m-d']);
        $day = Carbon::parse($request->query('day') ?: today());
        $visits = SellerVisit::where('user_id', $seller->id)->whereDate('visit_on', $day->toDateString())->orderBy('sort')->orderBy('id')->get();
        $stops = $visits->where('status', 'planned')->map(fn ($v) => $v->address ?: $v->place)->values();

        return view('seller.field', ['seller' => $seller, 'day' => $day, 'visits' => $visits,
            // Google Maps draws the whole day in the seller's order: up to ten stops
            'route' => $stops->isEmpty() ? null : 'https://www.google.com/maps/dir/' . $stops->take(10)->map(fn ($s) => rawurlencode($s))->implode('/'),
            'today' => SellerAttendance::where('user_id', $seller->id)->whereDate('date', today())->first(), 'attendance' => SellerLedger::attendance($seller->id, now()->format('Y-m')),
            'leaves' => SellerRequest::where('user_id', $seller->id)->where('type', 'leave')->latest('id')->limit(10)->get(),
            'tasks' => SellerTask::where('user_id', $seller->id)->where(fn ($q) => $q->whereNull('done_at')->orWhere('done_at', '>=', now()->subDays(7)))->orderByRaw('CASE WHEN done_at IS NULL THEN 0 ELSE 1 END')->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')->orderBy('due_on')->limit(100)->get(),
            'fairs' => SellerFair::where('user_id', $seller->id)->orderByDesc('from_on')->limit(10)->get()->map(fn ($f) => ['fair' => $f] + self::fairSums($f)),
            'recent' => SellerVisit::where('user_id', $seller->id)->where('status', 'done')->latest('done_at')->limit(15)->get()]);
    }

    /** @return array{bills:int, sales:float, spent:float, left:float} */
    public static function fairSums(SellerFair $f): array
    {
        $s = Bill::sales()->where('fair_id', $f->id)->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total), 0) AS total')->first();
        $spent = (float) SellerEntry::where('fair_id', $f->id)->whereIn('status', ['pending', 'approved'])->where('kind', 'expense')->sum('amount');

        return ['bills' => (int) $s->n, 'sales' => (float) $s->total, 'spent' => $spent, 'left' => round((float) $s->total - $spent - $f->rent, 2)];
    }

    /** Present today, from the phone. Once a day; the administrator can still correct it. */
    public function checkIn(Request $request)
    {
        $seller = $this->seller($request);
        $place = $request->validate(['place' => self::PLACE])['place'] ?? null;
        if (SellerLedger::closed(now()->format('Y-m'))) {
            return back()->with('error', 'এই মাসের হিসাব বন্ধ।');
        }
        if (SellerAttendance::where('user_id', $seller->id)->whereDate('date', today())->exists()) {
            return back()->with('error', 'আজকের হাজিরা আগেই দেওয়া হয়েছে।');
        }
        $late = now()->format('H:i') > (string) SellerRules::get($seller->id, 'late_after');
        try {
            SellerAttendance::create(['user_id' => $seller->id, 'date' => today(), 'status' => $late ? 'late' : 'present', 'marked_by' => auth()->id(), 'checked_at' => now(), 'place' => $place]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return back()->with('error', 'আজকের হাজিরা আগেই দেওয়া হয়েছে।');
        }

        return back()->with('success', 'হাজিরা হলো: ' . Bn::digits(now()->format('h:i')) . ($late ? ' (দেরি)' : '') . ($place ? '' : '। জায়গার তথ্য পাওয়া যায়নি।'));
    }

    public function leave(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['from' => 'required|date|after_or_equal:' . today()->subDays(7)->toDateString(), 'to' => 'required|date|after_or_equal:from', 'message' => 'required|string|max:500'],
            ['message.required' => 'ছুটির কারণ লিখুন।', 'to.after_or_equal' => 'শেষ দিন শুরুর আগে হতে পারে না।']);
        if (Carbon::parse($data['from'])->diffInDays($data['to']) > 60) {
            return back()->with('error', 'একবারে সর্বোচ্চ ৬০ দিনের ছুটি চাওয়া যায়।');
        }
        SellerAsk::open($seller, 'leave', ['from' => Carbon::parse($data['from'])->toDateString(), 'to' => Carbon::parse($data['to'])->toDateString()], null, $data['message']);

        return back()->with('success', 'ছুটির আবেদন পাঠানো হলো।');
    }

    public function visit(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['place' => 'required|string|max:191', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:255', 'visit_on' => 'required|date|after_or_equal:' . today()->subDays(30)->toDateString() . '|before:' . today()->addYear()->toDateString(), 'note' => 'nullable|string|max:1000'],
            ['place.required' => 'কোথায় যাবেন লিখুন।']);
        $last = SellerVisit::where('user_id', $seller->id)->whereDate('visit_on', $data['visit_on'])->max('sort');
        SellerVisit::create($data + ['user_id' => $seller->id, 'sort' => (int) $last + 1]);

        return back()->with('success', 'তালিকায় যোগ হলো।');
    }

    /** Been there (with a picture and the place), did not go, moved up, or taken off. */
    public function visitUpdate(Request $request, SellerVisit $visit)
    {
        abort_unless($visit->user_id === $this->seller($request)->id, 404);
        $data = $request->validate(['action' => 'required|in:done,missed,up,delete', 'note' => 'nullable|string|max:1000', 'photo' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:10240', 'location' => self::PLACE]);
        if ($data['action'] === 'delete') {
            if ($visit->status === 'done') {
                return back()->with('error', 'যে ভিজিট হয়ে গেছে তা মোছা যায় না।');
            }
            $visit->delete();

            return back()->with('success', 'তালিকা থেকে সরানো হলো।');
        }
        if ($data['action'] === 'up') {
            $all = SellerVisit::where('user_id', $visit->user_id)->whereDate('visit_on', $visit->visit_on)->orderBy('sort')->orderBy('id')->get()->values();
            $at = $all->search(fn ($v) => $v->id === $visit->id);
            $order = $all->pluck('id')->all();
            if ($at > 0) {
                [$order[$at - 1], $order[$at]] = [$order[$at], $order[$at - 1]];
            }
            foreach ($order as $i => $id) {
                SellerVisit::whereKey($id)->update(['sort' => $i + 1]);
            }

            return back();
        }
        $visit->update(['status' => $data['action'], 'done_at' => now(), 'note' => $data['note'] ?? $visit->note, 'location' => $data['location'] ?? $visit->location,
            'photo_path' => $request->hasFile('photo') ? PrivateDocs::store($request->file('photo'), 'documents/nid/seller-visits') : $visit->photo_path]);

        return back()->with('success', $data['action'] === 'done' ? 'ভিজিট লেখা হলো।' : 'হয়নি লেখা হলো।');
    }

    public function photo(Request $request, SellerVisit $visit)
    {
        abort_unless(($request->user()->isAdmin() || $visit->user_id === $request->user()->id) && $visit->photo_path, 404);

        return PrivateDocs::response($visit->photo_path);
    }

    public function task(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['title' => 'required|string|max:255', 'due_on' => 'nullable|date'], ['title.required' => 'কাজটি লিখুন।']);
        SellerTask::create($data + ['user_id' => $seller->id, 'created_by' => auth()->id()]);
        \App\Models\SellerNotice::tell($seller->id, 'নতুন কাজ: ' . $data['title'], '/seller/field');

        return back()->with('success', 'কাজ যোগ হলো।');
    }

    public function taskUpdate(Request $request, SellerTask $task)
    {
        abort_unless($task->user_id === $this->seller($request)->id, 404);
        if ($request->input('action') === 'delete') {
            if (!$request->user()->isAdmin() && $task->created_by && (int) $task->created_by !== $request->user()->id) {
                return back()->with('error', 'এই কাজ অফিস দিয়েছে। শেষ হলে টিক দিন।');
            }
            $task->delete();
        } else {
            $task->update(['done_at' => $task->done_at ? null : now()]);
        }

        return back();
    }

    public function fair(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['name' => 'required|string|max:191', 'place' => 'nullable|string|max:191', 'stall' => 'nullable|string|max:60', 'from_on' => 'required|date', 'to_on' => 'required|date|after_or_equal:from_on', 'rent' => 'nullable|numeric|min:0|max:99999999'],
            ['name.required' => 'মেলার নাম লিখুন।', 'to_on.after_or_equal' => 'শেষ দিন শুরুর আগে হতে পারে না।']);
        SellerFair::create(['rent' => $data['rent'] ?? 0, 'user_id' => $seller->id] + $data);

        return back()->with('success', 'মেলা যোগ হলো। মেলার দিনে বিল করার সময় মেলাটি বেছে নিন।');
    }

    /** An expense of the stall. It waits for the administrator like every other. */
    public function fairExpense(Request $request, SellerFair $fair)
    {
        $seller = $this->seller($request);
        abort_unless($fair->user_id === $seller->id, 404);
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:9999999', 'source' => 'required|in:sales,own', 'note' => 'required|string|max:255'], ['note.required' => 'কিসের খরচ লিখুন।']);
        $month = now()->format('Y-m');
        if (SellerLedger::closed($month)) {
            return back()->with('error', 'এই মাসের হিসাব বন্ধ।');
        }
        if ($why = SellerLedger::overExpense($seller->id, $month, (float) $data['amount'])) {
            return back()->with('error', $why);
        }
        SellerEntry::create(['user_id' => $seller->id, 'kind' => 'expense', 'category' => 'stall', 'month' => $month, 'entry_date' => today(), 'amount' => round((float) $data['amount'], 2), 'source' => $data['source'],
            'note' => $fair->name . ': ' . $data['note'], 'status' => 'pending', 'created_by' => auth()->id(), 'fair_id' => $fair->id]);

        return back()->with('success', 'খরচ লেখা হলো। অ্যাডমিন অনুমোদন দিলে হিসাবে বসবে।');
    }
}
