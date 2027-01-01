<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\SellerAttendance;
use App\Models\SellerEntry;
use App\Models\SellerCollection;
use App\Models\SellerMonthClose;
use App\Models\SellerNotice;
use App\Models\SellerRequest;
use App\Models\SellerStockEntry;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\CashFigures;
use App\Support\PrivateDocs;
use App\Support\Bn;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use App\Support\SellerPayments;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Book\Models\Book;

/**
 * Income and expense of the representatives. A representative sees their own page and sends in expenses and cash
 * handovers; they count only after the administrator approves. Everything else is the administrator's.
 */
class SellerLedgerController extends Controller
{
    /** the report may cover this many months at once */
    private const MAX_MONTHS = 12;

    /* ---------------- the administrator: everyone ---------------- */

    public function index(Request $request)
    {
        $this->admin();
        if (!SellerLedger::ready()) {
            return view('admin.seller-ledger.index', ['ready' => false]);
        }
        $to = $this->monthFrom($request->query('to'));
        $from = min($this->monthFrom($request->query('from') ?: $to), $to);
        $months = [];
        for ($d = Carbon::createFromFormat('!Y-m', $to); count($months) < self::MAX_MONTHS && $d->format('Y-m') >= $from; $d->subMonthNoOverflow()) {
            $months[] = $d->format('Y-m');
        }
        $from = end($months);
        $until = min(Carbon::createFromFormat('!Y-m', $to)->endOfMonth(), now());

        $rows = [];
        $totals = array_fill_keys(array_merge(SellerLedger::SUMS, ['cash']), 0.0);
        $office = SellerLedger::officePeople();
        foreach (SellerLedger::sellers()->concat($office) as $seller) {
            $isOffice = $office->contains('id', $seller->id);
            $row = array_fill_keys(SellerLedger::SUMS, 0.0);
            foreach (SellerLedger::months($seller->id, $months) as $figures) {
                foreach (SellerLedger::SUMS as $key) {
                    $row[$key] += $figures[$key];
                }
            }
            // money taken in by the office itself is not in a seller's hands
            $row['cash'] = $isOffice ? 0.0 : SellerLedger::cashInHand($seller->id, $until);
            foreach ($row as $key => $value) {
                $totals[$key] += $value;
            }
            $rows[] = ['seller' => $seller, 'office' => $isOffice, 'held' => $isOffice ? 0.0 : SellerLedger::cashInHand($seller->id, now()->subDay())] + $row;
        }

        if ($request->query('export') === 'csv') {
            return $this->csv($rows, $from, $to);
        }

        return view('admin.seller-ledger.index', [
            'ready'      => true,
            'main'       => $this->toMain($from . '-01', $until->toDateString()),
            'rows'       => $rows,
            'totals'     => $totals,
            'from'       => $from,
            'to'         => $to,
            'pending'    => SellerEntry::with('user:id,name')->where('status', 'pending')->orderBy('entry_date')->limit(100)->get(),
            // bKash, Nagad, card and bank money to tick; cash is confirmed by itself when it is handed over
            'unverified' => SellerCollection::payments()->toBase()->whereNull('confirmed_at')->whereNotNull('method')->where('method', '<>', 'cash')
                ->selectRaw('seller_id, COUNT(DISTINCT bill_id) AS bills')->groupBy('seller_id')->pluck('bills', 'seller_id'),
            'requests'   => SellerRequest::with('user:id,name')->where('status', 'open')->whereIn('type', SellerRequest::PAY)->oldest('id')->limit(100)->get(),
            'maxDiscount' => SellerMoney::maxDiscount(),
            'closes'     => SellerMonthClose::orderByDesc('month')->limit(24)->get(),
        ]);
    }

    /**
     * Each seller beside the shop's main account. The two sides are added up in different ways (seller by seller here, day
     * by day in App\Support\CashFigures), so a difference means something is wrong.
     */
    private function toMain(string $from, string $to): array
    {
        $rows = CashFigures::bySeller($from, $to);
        $names = User::withTrashed()->whereIn('id', array_keys($rows))->pluck('name', 'id');
        $sum = array_fill_keys(['sales', 'received', 'office', 'waiting', 'paid', 'costs'], 0.0);
        foreach ($rows as $id => $row) {
            $rows[$id]['name'] = $names[$id] ?? 'সেলার লেখা নেই';
            foreach ($sum as $key => $_) {
                $sum[$key] = round($sum[$key] + $row[$key], 2);
            }
        }
        $cash = CashFigures::totals(CashFigures::daily($from, $to));
        $main = ['office' => $cash['in_by']['bills'] ?? 0.0, 'paid' => $cash['out_by']['sellers'] ?? 0.0, 'costs' => $cash['out_by']['seller_costs'] ?? 0.0,
            'waiting' => CashFigures::withSellers($from, $to)];
        uasort($rows, fn ($a, $b) => $b['sales'] <=> $a['sales']);

        return ['rows' => $rows, 'sum' => $sum, 'main' => $main,
            'same' => ! array_filter($main, fn ($v, $k) => abs($v - $sum[$k]) > 0.01, ARRAY_FILTER_USE_BOTH),
            // bills that are left out of the main account because the same sale is in another book
            'twice' => Bill::sales()->dated($from, $to)->whereNotIn('id', Bill::once()->select('id'))->with('seller:id,name,deleted_at')->orderByDesc('bill_date')->limit(100)->get(),
            'both' => SellerLedger::sellers()->filter(fn ($u) => SellerPayments::employees($u)->isNotEmpty())->pluck('name')];
    }

    private function csv(array $rows, string $from, string $to)
    {
        $columns = ['sales' => 'বিক্রি', 'online' => 'অনলাইন অর্ডার', 'pos' => 'কাউন্টার', 'collected' => 'আদায়', 'due' => 'ক্রেতার বকেয়া', 'expense' => 'খরচ', 'earned' => 'বেতন-কমিশন',
            'advance' => 'অগ্রিম', 'deduction' => 'কর্তন', 'paid' => 'পরিশোধ', 'payable' => 'সেলার পাবেন', 'cash' => 'হাতে নগদ',
            'cost' => 'বইয়ের ক্রয়মূল্য', 'profit' => 'নিট লাভ'];
        SecurityAuditService::log('SELLER_LEDGER_EXPORT', ['staff_id' => auth()->id(), 'from' => $from, 'to' => $to]);

        return response()->streamDownload(function () use ($rows, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_merge(['সেলার'], array_values($columns)));
            foreach ($rows as $row) {
                $name = $row['seller']->name . ($row['office'] ? ' (অফিস)' : '');
                // a name must not be read as a formula by a spreadsheet
                $name = preg_match('/^[=+\-@\t\r]/', $name) ? "'" . $name : $name;
                fputcsv($out, array_merge([$name], array_map(fn ($k) => round($row[$k], 2), array_keys($columns))));
            }
            fclose($out);
        }, "seller-ledger-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function close(Request $request)
    {
        $this->admin();
        $month = $request->validate(['month' => ['required', 'date_format:Y-m', 'before:' . now()->format('Y-m')]],
            ['month.before' => 'চলতি মাস শেষ হওয়ার আগে বন্ধ করা যাবে না।'])['month'];
        if (SellerLedger::closed($month)) {
            return back()->with('error', 'মাসটি আগেই বন্ধ করা হয়েছে।');
        }
        $waiting = SellerEntry::where('month', $month)->where('status', 'pending')->count();
        if ($waiting) {
            return back()->with('error', "ওই মাসে {$waiting}টি জমা/খরচ অপেক্ষমাণ। আগে অনুমোদন বা বাতিল করুন।");
        }
        $left = SellerLedger::sellers()->filter(function ($seller) use ($month) {
            $days = SellerLedger::attendance($seller->id, $month);

            return $days['suggested'] >= 1 || $days['allowance'] >= 1;
        });
        if ($left->isNotEmpty() && !$request->boolean('skip_attendance')) {
            return back()->withInput()->with('attendance_left', true)->with('error', 'হাজিরার কর্তন বা ভাতা এখনও হিসাবে যোগ হয়নি: ' . $left->pluck('name')->implode(', ') . '। আয়-ব্যয় পাতা থেকে যোগ করুন, অথবা বাদ দিয়েই বন্ধ করতে ঘরে টিক দিন।');
        }
        $held = SellerLedger::sellers()->filter(function ($seller) use ($month) {
            $pay = \App\Models\SellerPayPlan::forMonth($seller->id, $month)?->monthSummary($month);

            return $pay && ($pay['expected'] >= 1 || ($pay['held'] >= 1 && $pay['team_target'] > 0));
        });
        if ($held->isNotEmpty() && !$request->boolean('skip_held')) {
            return back()->withInput()->with('held_left', true)->with('error', 'কমিশন আটকে আছে: ' . $held->pluck('name')->implode(', ') . '। টাকা মেলানো, প্রি-অর্ডার দেওয়া বা সবার মিলে টার্গেট বাকি। এখন বন্ধ করলে পরে যা পূরণ হবে তা চলতি মাসে যোগ হবে। তবু বন্ধ করতে ঘরে টিক দিন।');
        }
        $snapshot = [];
        foreach (SellerLedger::sellers() as $seller) {
            SellerMoney::settle($seller->id);
            $plan = \App\Models\SellerPayPlan::forMonth($seller->id, $month);
            $snapshot[$seller->id] = ['figures' => SellerLedger::month($seller->id, $month), 'pay' => $plan?->monthSummary($month)];
        }
        SellerMonthClose::create(['month' => $month, 'snapshot' => $snapshot, 'closed_by' => auth()->id()]);
        SecurityAuditService::log('SELLER_MONTH_CLOSED', ['staff_id' => auth()->id(), 'month' => $month]);

        return back()->with('success', 'মাসের হিসাব বন্ধ করা হলো।');
    }

    public function reopen(Request $request)
    {
        $this->admin();
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'max:255']],
            ['reason.required' => 'খোলার কারণ লিখুন।']);
        if (SellerMonthClose::where('month', $data['month'])->delete()) {
            SecurityAuditService::log('SELLER_MONTH_REOPENED', ['staff_id' => auth()->id()] + $data);
        }

        return back()->with('success', 'মাসের হিসাব আবার খোলা হলো।');
    }

    /* ---------------- the administrator: one representative ---------------- */

    public function show(Request $request, User $user)
    {
        $this->adminAndSeller($user);
        abort_unless(SellerLedger::ready(), 404);

        return view('admin.seller-ledger.show', ['seller' => $user] + $this->data($request, $user));
    }

    public function entry(Request $request, User $user)
    {
        $this->adminAndSeller($user);
        $data = $this->validateEntry($request, array_keys(SellerEntry::KINDS));
        // the administrator's own lines need no second approval
        $entry = $this->record($request, $user, $data, 'approved');
        \App\Services\AdminDashboardService::forgetMoney();
        SellerNotice::tell($user->id, SellerEntry::KINDS[$entry->kind] . ' ৳' . Bn::num($entry->amount, 2) . ' আপনার হিসাবে যোগ হয়েছে।', '/seller/ledger?month=' . $entry->month);

        return back()->with('success', SellerEntry::KINDS[$entry->kind] . ' হিসাবে যোগ হলো।' . $this->confirmed(SellerMoney::settle($user->id)));
    }

    public function review(Request $request, User $user, SellerEntry $entry)
    {
        $this->adminAndSeller($user);
        abort_unless($entry->user_id === $user->id, 404);
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,void'],
            'reason' => ['nullable', 'required_unless:action,approve', 'string', 'max:255'],
        ], ['reason.required_unless' => 'কারণ লিখুন।']);
        $this->open($entry->month);

        [$was, $now] = ['approve' => ['pending', 'approved'], 'reject' => ['pending', 'rejected'], 'void' => ['approved', 'void']][$data['action']];
        // only from the state the button was offered for, so two clicks or two tabs cannot undo each other
        $done = SellerEntry::whereKey($entry->id)->where('status', $was)
            ->update(['status' => $now, 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $data['reason'] ?? null]);
        if (!$done) {
            return back()->with('error', 'হিসাবটি এর মধ্যে বদলে গেছে। পাতাটি আবার দেখুন।');
        }
        SecurityAuditService::log('SELLER_ENTRY_' . strtoupper($now), ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'entry_id' => $entry->id]);

        // cash handed over confirms the sales it came from, and a voided handover takes that back
        $money = $this->confirmed(SellerMoney::settle($user->id));
        \App\Services\AdminDashboardService::forgetMoney();
        SellerNotice::tell($user->id, SellerEntry::KINDS[$entry->kind] . ' ৳' . Bn::num($entry->amount, 2) . ': ' . SellerEntry::STATUSES[$now]
            . (($data['reason'] ?? '') !== '' ? ' — ' . $data['reason'] : '') . '।' . $money, '/seller/ledger?month=' . $entry->month);

        return back()->with('success', ['approved' => 'অনুমোদন দেওয়া হলো।', 'rejected' => 'বাতিল করা হলো।', 'void' => 'হিসাব থেকে সরানো হলো।'][$now] . $money);
    }

    private function confirmed(float $amount): string
    {
        return $amount > 0 ? ' ৳' . Bn::num($amount, 2) . ' বিক্রির টাকা নিশ্চিত হয়ে কমিশনের হিসাবে গেল।' : '';
    }

    public function stock(Request $request, User $user)
    {
        $this->adminAndSeller($user);
        $data = $request->validate([
            'book'       => ['required', 'string', 'max:300'],
            'type'       => ['required', Rule::in(array_keys(SellerStockEntry::TYPES))],
            'quantity'   => ['required', 'integer', 'min:1', 'max:100000'],
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'note'       => ['nullable', 'string', 'max:255'],
        ], ['book.required' => 'বই বেছে নিন।']);
        $this->open(Carbon::parse($data['entry_date'])->format('Y-m'));

        // the box offers "id — title"; a bare title is accepted when exactly one book has it
        $typed = trim($data['book']);
        $book = preg_match('/^(\d+)\s*—/u', $typed, $m) ? Book::find((int) $m[1]) : null;
        if (!$book) {
            $same = Book::where('title', $typed)->limit(2)->get();
            $book = $same->count() === 1 ? $same->first() : null;
        }
        if (!$book) {
            throw ValidationException::withMessages(['book' => 'তালিকা থেকে বইটি বেছে নিন।']);
        }
        if ($data['type'] !== 'issue') {
            $held = SellerLedger::stock($user->id)[$book->id]['remaining'] ?? 0;
            if ($data['quantity'] > $held) {
                throw ValidationException::withMessages(['quantity' => 'সেলারের হাতে এই বইয়ের ' . max(0, $held) . ' কপি আছে।']);
            }
        }
        SellerStockEntry::create(['user_id' => $user->id, 'book_id' => $book->id, 'title' => $book->title, 'created_by' => auth()->id()]
            + array_diff_key($data, ['book' => 1]));
        SecurityAuditService::log('SELLER_STOCK_' . strtoupper($data['type']), ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'book_id' => $book->id, 'quantity' => $data['quantity']]);

        return back()->with('success', 'বইয়ের হিসাব যোগ হলো।');
    }

    public function voidStock(Request $request, User $user, SellerStockEntry $stockEntry)
    {
        $this->adminAndSeller($user);
        abort_unless($stockEntry->user_id === $user->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'কারণ লিখুন।']);
        $this->open($stockEntry->entry_date->format('Y-m'));
        if (!$stockEntry->voided_at) {
            $stockEntry->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $data['reason']]);
            SecurityAuditService::log('SELLER_STOCK_VOID', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'stock_entry_id' => $stockEntry->id]);
        }

        return back()->with('success', 'বইয়ের হিসাবটি বাতিল হলো।');
    }

    public function attendance(Request $request, User $user)
    {
        $this->adminAndSeller($user);
        $data = $request->validate([
            'date'   => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', Rule::in(array_keys(SellerAttendance::STATUSES))],
            'note'   => ['nullable', 'string', 'max:255'],
        ]);
        $day = Carbon::parse($data['date'])->startOfDay();
        $this->open($day->format('Y-m'));
        $row = SellerAttendance::where('user_id', $user->id)->whereDate('date', $day->toDateString())->first()
            ?? new SellerAttendance(['user_id' => $user->id, 'date' => $day]);
        $row->fill(['status' => $data['status'], 'note' => $data['note'] ?? null, 'marked_by' => auth()->id()])->save();

        return back()->with('success', 'হাজিরা সংরক্ষণ হলো।');
    }

    public function receipt(User $user, SellerEntry $entry)
    {
        $this->adminAndSeller($user);

        return $this->file($user, $entry);
    }

    /* ---------------- the representative: their own ---------------- */

    public function mine(Request $request)
    {
        abort_unless(SellerLedger::ready(), 404);

        return view('seller.ledger', ['seller' => $request->user()] + $this->data($request, $request->user()));
    }

    public function submit(Request $request)
    {
        abort_unless(SellerLedger::ready(), 404);
        $data = $this->validateEntry($request, ['expense', 'handover']);
        if ($data['kind'] === 'expense' && $why = SellerLedger::overExpense($request->user()->id, $data['month'], (float) $data['amount'])) {
            throw ValidationException::withMessages(['amount' => $why]);
        }
        $this->record($request, $request->user(), $data, 'pending');

        return back()->with('success', 'জমা হলো। অ্যাডমিন অনুমোদন দিলে হিসাবে যোগ হবে।');
    }

    public function myReceipt(SellerEntry $entry)
    {
        return $this->file(auth()->user(), $entry);
    }

    /* ---------------- shared ---------------- */

    private function file(User $user, SellerEntry $entry)
    {
        abort_unless($entry->user_id === $user->id && $entry->receipt_path, 404);

        return PrivateDocs::response($entry->receipt_path);
    }

    private function validateEntry(Request $request, array $kinds): array
    {
        $kind = (string) $request->input('kind');
        $data = $request->validate([
            'kind'       => ['required', Rule::in($kinds)],
            'category'   => [Rule::requiredIf(isset(SellerEntry::CATEGORIES[$kind])), 'nullable', Rule::in(array_keys(SellerEntry::CATEGORIES[$kind] ?? []))],
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'month'      => ['nullable', 'date_format:Y-m'],
            'amount'     => ['required', 'numeric', 'min:1', 'max:99999999'],
            'source'     => [Rule::requiredIf($kind === 'expense'), 'nullable', Rule::in(array_keys(SellerEntry::SOURCES))],
            'method'     => [Rule::requiredIf(in_array($kind, ['handover', 'advance'], true)), 'nullable', Rule::in(array_keys(SellerEntry::METHODS))],
            'note'       => [Rule::requiredIf($kind === 'deduction'), 'nullable', 'string', 'max:500'],
            'receipt'    => ['nullable', ...explode('|', PrivateDocs::RULE)],
        ], ['required' => ':attribute দিন।'], [
            'category' => 'ধরন', 'entry_date' => 'তারিখ', 'amount' => 'টাকার অঙ্ক', 'source' => 'টাকা কোথা থেকে', 'method' => 'মাধ্যম', 'note' => 'কারণ / বিবরণ',
        ]);
        // only an advance or a deduction may be set against another month than its date
        $own = Carbon::parse($data['entry_date'])->format('Y-m');
        $data['month'] = in_array($data['kind'], ['advance', 'deduction'], true) && !empty($data['month']) ? $data['month'] : $own;
        $this->open($data['month']);
        $this->open($own);

        return $data;
    }

    private function record(Request $request, User $user, array $data, string $status): SellerEntry
    {
        $kind = $data['kind'];
        $entry = SellerEntry::create([
            'user_id'      => $user->id,
            'kind'         => $kind,
            'category'     => isset(SellerEntry::CATEGORIES[$kind]) ? $data['category'] : null,
            'month'        => $data['month'],
            'entry_date'   => $data['entry_date'],
            'amount'       => round((float) $data['amount'], 2),
            'source'       => $kind === 'expense' ? $data['source'] : null,
            'method'       => in_array($kind, ['handover', 'advance'], true) ? $data['method'] : null,
            'note'         => $data['note'] ?? null,
            'receipt_path' => $request->hasFile('receipt') ? PrivateDocs::store($request->file('receipt'), 'documents/nid/seller-receipts') : null,
            'status'       => $status,
            'reviewed_by'  => $status === 'approved' ? auth()->id() : null,
            'reviewed_at'  => $status === 'approved' ? now() : null,
            'created_by'   => auth()->id(),
        ]);
        SecurityAuditService::log('SELLER_ENTRY_ADDED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'entry_id' => $entry->id, 'kind' => $kind, 'amount' => $entry->amount]);

        return $entry;
    }

    private function data(Request $request, User $user): array
    {
        $month = $this->monthFrom($request->query('month'));
        $start = Carbon::createFromFormat('!Y-m', $month);

        return [
            'month'      => $month,
            'figures'    => SellerLedger::month($user->id, $month),
            'cash'       => SellerLedger::cashInHand($user->id),
            'closed'     => (bool) SellerLedger::closed($month),
            'entries'    => SellerEntry::where('user_id', $user->id)
                ->where(fn ($q) => $q->where('month', $month)->orWhere('status', 'pending'))->orderByDesc('entry_date')->orderByDesc('id')->get(),
            'stock'      => SellerLedger::stock($user->id),
            'stockLog'   => SellerStockEntry::where('user_id', $user->id)->whereBetween('entry_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString() . ' 23:59:59'])
                ->latest('id')->limit(200)->get(),
            'attendance' => SellerLedger::attendance($user->id, $month),
        ];
    }

    /** A month asked for in the address, or this one. Never a future month. */
    private function monthFrom(mixed $value): string
    {
        $now = now()->format('Y-m');

        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) && $value <= $now ? $value : $now;
    }

    private function open(string $month): void
    {
        if (SellerLedger::closed($month)) {
            throw ValidationException::withMessages(['entry_date' => 'ওই মাসের হিসাব বন্ধ করা হয়েছে।']);
        }
    }

    private function admin(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
    }

    private function adminAndSeller(User $user): void
    {
        $this->admin();
        abort_unless(\App\Support\AccountRole::has($user, 'seller'), 404);
    }
}
