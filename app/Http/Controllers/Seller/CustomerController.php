<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SubAdmin\BillingController;
use App\Models\Bill;
use App\Models\SellerCustomer;
use App\Models\SellerFeedback;
use App\Models\User;
use App\Support\BangladeshGeo;
use App\Support\Bn;
use App\Support\SellerCustomers;
use App\Support\SellerRules;
use App\Support\SellerSms;
use App\Support\SheetReader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    use PicksSeller;

    public const VIEWS = ['' => 'সবাই', 'due' => 'বাকি আছে', 'today' => 'আজ যোগাযোগ', 'promise' => 'টাকা দেওয়ার দিন পার', 'best' => 'সেরা ক্রেতা', 'away' => 'অনেক দিন কেনেননি'];

    /** Days without a purchase after which a customer counts as gone quiet. */
    private const AWAY = 90;

    public function index(Request $request)
    {
        // as before: the administrator without a chosen seller sees everybody's customers, and ?phone= / ?name= opens one of them
        $isAdmin = $request->user()->isAdmin();
        if (($isAdmin && !$request->integer('seller_id')) || !SellerRules::ready()) {
            return app(BillingController::class)->customers($request);
        }
        $request->validate(['search' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:20', 'name' => 'nullable|string|max:255', 'group' => 'nullable|string|max:20', 'view' => 'nullable|string|max:10']);
        $seller = $this->seller($request);
        if ($request->filled('phone') || $request->filled('name')) {
            return $this->one($request, $seller, SellerCustomers::key($request->input('phone'), $request->input('name')));
        }
        $rows = $this->rows($seller, $request);
        if ($request->query('export') === 'csv') {
            return $this->csv($rows);
        }
        $page = max(1, $request->integer('page'));

        return view('seller.customers', ['seller' => $seller, 'view' => (string) $request->query('view'), 'group' => (string) $request->query('group'), 'search' => (string) $request->query('search'),
            'rows' => new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page, 30), $rows->count(), 30, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'smsNo' => SellerSms::refusal($seller), 'smsLeft' => SellerSms::left($seller)]);
    }

    /** Everybody who has bought or was entered by hand, with what they bought and owe. */
    private function rows(User $seller, Request $request)
    {
        $known = SellerCustomer::where('seller_id', $seller->id)->get()->keyBy('ckey');
        $sums = Bill::sales()->where('seller_id', $seller->id)->toBase()
            ->selectRaw(BillingController::CUSTOMER_KEY . " AS ckey, MAX(customer_name) AS name, MAX(customer_org) AS org, MAX(COALESCE(customer_phone, '')) AS phone, MAX(customer_address) AS address,
                COUNT(*) AS bills, SUM(total) AS total, SUM(due_amount) AS due, MAX(bill_date) AS last_day")
            ->groupByRaw(BillingController::CUSTOMER_KEY)->get()->keyBy('ckey');
        $rows = $sums->keys()->merge($known->keys())->unique()->map(function ($key) use ($sums, $known) {
            [$s, $k] = [$sums->get($key), $known->get($key)];

            return (object) ['key' => (string) $key, 'name' => $k?->name ?: ($s->name ?? '') ?: 'নগদ ক্রেতা', 'phone' => (string) ($k?->phone ?: ($s->phone ?? '')), 'org' => $k?->org ?: ($s->org ?? null),
                'bills' => (int) ($s->bills ?? 0), 'total' => (float) ($s->total ?? 0), 'due' => (float) ($s->due ?? 0), 'last' => isset($s->last_day) ? substr((string) $s->last_day, 0, 10) : null, 'info' => $k];
        });
        $today = today()->toDateString();
        $search = mb_strtolower(Bn::latin(trim((string) $request->query('search'))));
        $group = (string) $request->query('group');

        $rows = $rows->when($search !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower(Bn::latin("{$r->name} {$r->phone} {$r->org}")), $search)))
            ->when(isset(SellerCustomer::GROUPS[$group]), fn ($c) => $c->filter(fn ($r) => ($r->info?->group ?? 'person') === $group));

        return (match ((string) $request->query('view')) {
            'due'     => $rows->filter(fn ($r) => $r->due > 0)->sortByDesc('due'),
            'today'   => $rows->filter(fn ($r) => $r->info?->contact_on && $r->info->contact_on->toDateString() <= $today)->sortBy(fn ($r) => $r->info->contact_on),
            'promise' => $rows->filter(fn ($r) => $r->due > 0 && $r->info?->promise_on && $r->info->promise_on->toDateString() < $today)->sortBy(fn ($r) => $r->info->promise_on),
            'best'    => $rows->filter(fn ($r) => $r->total > 0)->sortByDesc('total')->take(50),
            'away'    => $rows->filter(fn ($r) => $r->last && $r->last < today()->subDays(self::AWAY)->toDateString())->sortByDesc('total'),
            default   => $rows->sortBy([['due', 'desc'], ['last', 'desc']]),
        })->values();
    }

    private function csv($rows)
    {
        $safe = fn ($v) => \App\Support\ContactInbox::csvSafe((string) $v);

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['নাম', 'ফোন', 'প্রতিষ্ঠান', 'গ্রুপ', 'এলাকা', 'বিল', 'মোট', 'বাকি', 'শেষ কেনা']);
            foreach ($rows as $r) {
                fputcsv($out, [$safe($r->name), $safe($r->phone), $safe($r->org), SellerCustomer::GROUPS[$r->info?->group ?? 'person'] ?? '', $safe($r->info?->area), $r->bills, $r->total, $r->due, $r->last]);
            }
            fclose($out);
        }, 'customers-' . date('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function one(Request $request, User $seller, string $key)
    {
        $all = SellerCustomers::bills($seller->id, $key);
        $info = SellerCustomers::find($seller->id, $key);
        $latest = (clone $all)->orderByDesc('bill_date')->orderByDesc('id')->first();
        abort_if(!$latest && !$info, 404);
        $info ??= new SellerCustomer(['ckey' => $key, 'name' => $latest->customer_name, 'phone' => $latest->customer_phone, 'org' => $latest->customer_org, 'address' => $latest->customer_address, 'group' => 'person']);

        return view('seller.customer', ['seller' => $seller, 'key' => $key, 'info' => $info,
            'bills'  => (clone $all)->orderByDesc('bill_date')->orderByDesc('id')->paginate(20)->withQueryString(),
            'sums'   => (clone $all)->toBase()->selectRaw('COUNT(*) AS bills, COALESCE(SUM(total), 0) AS total, COALESCE(SUM(paid_amount), 0) AS paid, COALESCE(SUM(due_amount), 0) AS due, MIN(bill_date) AS since')->first(),
            'limit'  => SellerCustomers::limit($seller->id, $key), 'points' => SellerCustomers::points($seller->id, $key),
            'views'  => SellerFeedback::with('bill:id,bill_no')->whereIn('bill_id', (clone $all)->select('id'))->latest('id')->limit(10)->get(),
            'others' => SellerCustomer::where('seller_id', $seller->id)->where('ckey', '<>', $key)->orderBy('name')->limit(500)->pluck('name', 'ckey')
                ->union(Bill::sales()->where('seller_id', $seller->id)->toBase()->selectRaw(BillingController::CUSTOMER_KEY . ' AS ckey, MAX(customer_name) AS name')->groupByRaw(BillingController::CUSTOMER_KEY)->limit(500)->pluck('name', 'ckey'))->except($key),
            'districts' => collect(BangladeshGeo::DIVISIONS)->flatten()->sort()->values(), 'smsNo' => SellerSms::refusal($seller)]);
    }

    public function save(Request $request)
    {
        $seller = $this->seller($request);
        $request->merge(['phone' => SellerCustomers::phone($request->input('phone'))]);
        $data = $request->validate([
            'key'          => ['nullable', 'string', 'max:191'],
            'name'         => ['required', 'string', 'max:191'], 'phone' => ['nullable', 'string', 'max:20'], 'org' => ['nullable', 'string', 'max:191'],
            'group'        => ['required', Rule::in(array_keys(SellerCustomer::GROUPS))], 'area' => ['nullable', 'string', 'max:60'], 'address' => ['nullable', 'string', 'max:500'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'promise_on' => ['nullable', 'date'], 'contact_on' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:3000'],
        ], ['name.required' => 'ক্রেতার নাম লিখুন।']);
        $was = (string) ($data['key'] ?? '');
        unset($data['key']);
        $key = SellerCustomers::key($data['phone'], $data['name']);
        $row = SellerCustomers::find($seller->id, $was) ?? new SellerCustomer(['seller_id' => $seller->id]);
        if ($key !== $was && (SellerCustomers::find($seller->id, $key) || ($was !== '' && SellerCustomers::bills($seller->id, $key)->exists()))) {
            return back()->withInput()->with('error', 'এই ফোন বা নামে আরেকজন ক্রেতা আছেন। একই মানুষ হলে “এক করুন” ব্যবহার করুন।');
        }
        if ($was !== '') {
            SellerCustomers::bills($seller->id, $was)->toBase()->update(['customer_name' => $data['name'], 'customer_phone' => $data['phone']]);   // the bills keep pointing to this customer
        }
        $row->fill($data + ['ckey' => $key, 'auto_remind' => $request->boolean('auto_remind')]);
        $row->ckey = $key;
        $row->save();

        return redirect()->route('subadmin.customers', $this->link($request, $row->phone, $row->name))->with('success', 'ক্রেতার তথ্য সংরক্ষণ হলো।');
    }

    private function link(Request $request, ?string $phone, ?string $name): array
    {
        return array_filter(['seller_id' => $request->user()->isAdmin() ? $request->integer('seller_id') : null]) + ($phone ? ['phone' => $phone] : ['name' => $name]);
    }

    public function merge(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['from' => 'required|string|max:191', 'to' => 'required|string|max:191|different:from'], ['to.required' => 'কার সঙ্গে এক করবেন বেছে নিন।', 'to.different' => 'দুটি আলাদা নাম বেছে নিন।']);
        abort_unless(SellerCustomers::find($seller->id, $data['to']) || SellerCustomers::bills($seller->id, $data['to'])->exists(), 404);
        $moved = SellerCustomers::merge($seller->id, $data['from'], $data['to']);
        $last = SellerCustomers::bills($seller->id, $data['to'])->first(['customer_phone', 'customer_name']) ?? SellerCustomers::find($seller->id, $data['to']);

        return redirect()->route('subadmin.customers', $this->link($request, $last->customer_phone ?? $last->phone, $last->customer_name ?? $last->name))->with('success', 'এক করা হলো। ' . Bn::num($moved) . 'টি বিল সরেছে।');
    }

    /** Name, phone, organisation, group, area, address, in any order when the first row names the columns. */
    public function import(Request $request)
    {
        $seller = $this->seller($request);
        $request->validate(['file' => 'required|file|max:3072|mimes:csv,txt,xlsx'], ['file.mimes' => 'Excel (.xlsx) বা CSV ফাইল দিন।', 'file.required' => 'ফাইল বেছে নিন।']);
        $rows = SheetReader::rows($request->file('file')->getRealPath());
        $names = ['name' => ['নাম', 'name', 'customer'], 'phone' => ['ফোন', 'মোবাইল', 'phone', 'mobile'], 'org' => ['প্রতিষ্ঠান', 'org'], 'group' => ['গ্রুপ', 'ধরন', 'group', 'type'], 'area' => ['এলাকা', 'জেলা', 'area', 'district'], 'address' => ['ঠিকানা', 'address']];
        $at = [];
        foreach ($rows[0] ?? [] as $i => $head) {
            foreach ($names as $field => $words) {
                if (!isset($at[$field]) && in_array($i, $at, true) === false && collect($words)->contains(fn ($w) => str_contains(mb_strtolower($head), $w))) {
                    $at[$field] = $i;
                }
            }
        }
        isset($at['name']) || isset($at['phone']) ? array_shift($rows) : $at = ['name' => 0, 'phone' => 1, 'org' => 2, 'address' => 3];
        [$added, $skipped] = [0, 0];
        foreach ($rows as $row) {
            $get = fn (string $f, int $max) => isset($at[$f]) ? mb_substr(trim((string) ($row[$at[$f]] ?? '')), 0, $max) : '';
            $phone = SellerCustomers::phone($get('phone', 30));
            // a spreadsheet drops the zero in front
            $phone = $phone && preg_match('/^1[3-9]\d{8}$/', $phone) ? '0' . $phone : $phone;
            $phone = $phone && preg_match('/^\+?\d{6,15}$/', $phone) ? $phone : null;
            $name = $get('name', 191) ?: (string) $phone;
            if ($name === '') {
                continue;
            }
            $key = SellerCustomers::key($phone, $name);
            if (SellerCustomers::find($seller->id, $key)) {
                $skipped++;
                continue;
            }
            $group = array_search($get('group', 40), SellerCustomer::GROUPS, true) ?: 'person';
            SellerCustomer::create(['seller_id' => $seller->id, 'ckey' => $key, 'name' => $name, 'phone' => $phone, 'org' => $get('org', 191) ?: null, 'group' => $group, 'area' => $get('area', 60) ?: null, 'address' => $get('address', 500) ?: null]);
            $added++;
        }

        return back()->with($added ? 'success' : 'error', Bn::num($added) . ' জন ক্রেতা যোগ হলো' . ($skipped ? ', ' . Bn::num($skipped) . ' জন আগেই ছিলেন' : '') . '।');
    }

    public function sms(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['keys' => 'required|array|max:200', 'keys.*' => 'string|max:191', 'message' => 'required|string|max:500'], ['keys.required' => 'কাকে পাঠাবেন টিক দিন।', 'message.required' => 'কী লিখবেন লিখুন।']);
        $phones = $this->rows($seller, new Request)->whereIn('key', $data['keys'])->filter(fn ($r) => preg_match('/^01[3-9]\d{8}$/', $r->phone))->unique('phone');
        if ($phones->isEmpty()) {
            return back()->withInput()->with('error', 'বাছাই করা ক্রেতাদের সঠিক ফোন নম্বর নেই।');
        }
        if ($why = SellerSms::refusal($seller, $phones->count())) {
            return back()->withInput()->with('error', $why);
        }
        $sent = SellerSms::send($seller, $phones->map(fn ($r) => [$r->phone, str_replace(['{নাম}', '{বাকি}'], [$r->name, '৳' . Bn::num($r->due)], $data['message'])])->values()->all());

        return back()->with($sent ? 'success' : 'error', Bn::num($sent) . ' জনকে SMS পাঠানো হলো' . ($sent < $phones->count() ? ', ' . Bn::num($phones->count() - $sent) . ' জনকে যায়নি' : '') . '।');
    }

    /** Every bill, payment and return of one customer in order, with the balance after each. */
    public function statement(Request $request)
    {
        $seller = $this->seller($request);
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $key = (string) $request->query('key');
        $bills = SellerCustomers::bills($seller->id, $key)->with(['collections', 'returns'])->orderBy('bill_date')->orderBy('id')->get();
        abort_if($bills->isEmpty(), 404);
        $lines = [];
        foreach ($bills as $bill) {
            $back = (float) $bill->returns->sum('amount');
            $lines[] = [$bill->bill_date->toDateString(), 0, 'বিল ' . $bill->bill_no, round((float) $bill->total + $back, 2), 0.0];
            foreach ($bill->returns as $r) {
                $lines[] = [$r->returned_on->toDateString(), 1, 'বই ফেরত · ' . $bill->bill_no, 0.0, (float) $r->amount];
            }
            foreach ($bill->collections as $c) {
                $lines[] = [$c->paid_on->toDateString(), 2, 'পরিশোধ (' . (\App\Models\SellerCollection::WORDS[$c->method ?: 'cash'] ?? $c->method_label) . ') · ' . $bill->bill_no, 0.0, (float) $c->amount];
            }
        }
        usort($lines, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $from = $request->filled('from') ? \Illuminate\Support\Carbon::parse($request->query('from'))->toDateString() : null;
        $to = $request->filled('to') ? \Illuminate\Support\Carbon::parse($request->query('to'))->toDateString() : today()->toDateString();
        $open = $balance = 0.0;
        $shown = [];
        foreach ($lines as [$day, , $text, $in, $out]) {
            if ($day > $to) {
                break;
            }
            $balance = round($balance + $in - $out, 2);
            $from && $day < $from ? $open = $balance : $shown[] = [$day, $text, $in, $out, $balance];
        }

        return view('seller.print.statement', ['seller' => $seller, 'latest' => $bills->last(), 'open' => $open, 'lines' => $shown, 'balance' => $balance, 'from' => $from, 'to' => $to]);
    }
}
