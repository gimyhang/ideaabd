<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\BillLog;
use App\Models\SellerNotice;
use App\Models\SellerPayPlan;
use App\Models\SellerPayout;
use App\Models\SellerRequest;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\Bn;
use App\Support\PrivateDocs;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use App\Support\SellerProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Salary and commission: month history, bill verification, payments and receipts.
 * Everything that writes is the administrator's; a seller only reads their own.
 */
class SellerPayController extends Controller
{
    public function manage(Request $request, User $user)
    {
        $this->adminAndSeller($user);

        return view('admin.registrations.seller-pay', ['seller' => $user] + $this->data($request, $user));
    }

    public function mine(Request $request)
    {
        $user = auth()->user();

        return view('seller.pay', ['seller' => $user] + $this->data($request, $user));
    }

    public function verify(Request $request, User $user)
    {
        $this->adminAndSeller($user);
        $data = $request->validate([
            'bill_ids'   => ['required', 'array', 'max:500'],
            'bill_ids.*' => ['integer'],
            'action'     => ['required', 'in:verify,unverify'],
        ], ['bill_ids.required' => 'অন্তত একটি বিল বেছে নিন।']);

        $bills = Bill::sales()->where('seller_id', $user->id)->whereIn('id', $data['bill_ids'])->get();
        $verify = $data['action'] === 'verify';
        $done = [];
        foreach ($bills as $bill) {
            if (SellerMoney::verify($bill, $verify)) {
                BillLog::add($bill, $data['action'] === 'verify' ? 'verified' : 'unverified', '৳' . number_format((float) $bill->paid_amount, 2));
                $done[] = $bill->bill_no;
            }
        }
        if ($done) {
            SellerNotice::tell($user->id, Bn::num(count($done)) . 'টি বিল ' . ($verify ? 'যাচাই হয়েছে, কমিশনের হিসাবে যোগ হলো।' : 'যাচাই থেকে সরানো হয়েছে।'), '/seller/pay');
        }
        $locked = $bills->count() - count($done);

        return back()->with($done ? 'success' : 'error', count($done) . 'টি বিল ' . ($verify ? 'যাচাই করা হলো।' : 'যাচাই থেকে সরানো হলো।')
            . ($locked ? " {$locked}টি বন্ধ করা মাসের, তাই বদলানো যায়নি।" : ''));
    }

    public function pay(Request $request, User $user)
    {
        $this->adminAndSeller($user);
        $data = $request->validate([
            'month'     => ['required', 'date_format:Y-m', 'before_or_equal:' . now()->format('Y-m')],
            'amount'    => ['required', 'numeric', 'min:1', 'max:99999999'],
            'method'    => ['required', 'in:' . implode(',', array_keys(SellerPayout::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note'      => ['nullable', 'string', 'max:500'],
            'paid_on'   => ['required', 'date', 'before_or_equal:today'],
        ]);

        $payout = DB::transaction(function () use ($data, $user) {
            User::whereKey($user->id)->lockForUpdate()->first();   // two clicks must not pay twice
            $row = SellerPayPlan::history($user->id)[$data['month']] ?? null;
            if (!$row) {
                throw ValidationException::withMessages(['month' => 'ওই মাসের কোনো বেতন/কমিশন ঠিক করা নেই।']);
            }
            $earned = $row['total'];
            if (round((float) $data['amount'], 2) > $row['due']) {
                throw ValidationException::withMessages(['amount' => 'ওই মাসে বাকি আছে ৳' . number_format(max(0, $row['due']), 2) . '; এর বেশি দেওয়া যাবে না।']);
            }

            return SellerPayout::create($data + [
                'user_id' => $user->id, 'seller_name' => $user->name, 'earned' => $earned, 'created_by' => auth()->id(),
            ]);
        });
        SecurityAuditService::log('SELLER_PAYOUT_RECORDED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'payout_id' => $payout->id, 'amount' => $payout->amount]);
        SellerNotice::tell($user->id, 'আপনাকে ৳' . Bn::num($payout->amount, 2) . " দেওয়া হয়েছে (রসিদ {$payout->receipt_no})।", '/seller/pay?month=' . $payout->month);

        return back()->with('success', "পরিশোধ লেখা হলো — রসিদ {$payout->receipt_no}।");
    }

    public function void(Request $request, User $user, SellerPayout $payout)
    {
        $this->adminAndSeller($user);
        abort_unless($payout->user_id === $user->id, 404);
        $data = $request->validate(['void_reason' => ['required', 'string', 'max:255']], ['void_reason.required' => 'বাতিলের কারণ লিখুন।']);

        if (!$payout->voided_at) {
            $payout->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $data['void_reason']]);
            SecurityAuditService::log('SELLER_PAYOUT_VOIDED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'payout_id' => $payout->id]);
            SellerNotice::tell($user->id, "রসিদ {$payout->receipt_no} বাতিল করা হয়েছে: {$data['void_reason']}", '/seller/pay?month=' . $payout->month);
        }

        return back()->with('success', "রসিদ {$payout->receipt_no} বাতিল করা হলো।");
    }

    public function receipt(User $user, SellerPayout $payout)
    {
        $this->adminAndSeller($user);
        abort_unless($payout->user_id === $user->id, 404);

        return view('seller.pay-receipt', ['payout' => $payout, 'seller' => $user]);
    }

    public function myReceipt(SellerPayout $payout)
    {
        abort_unless($payout->user_id === auth()->id(), 404);

        return view('seller.pay-receipt', ['payout' => $payout, 'seller' => auth()->user()]);
    }

    /** A seller's licence or guarantor NID copy. Staff who may open identity papers only. */
    public function document(User $user, string $key)
    {
        abort_unless(auth()->user()->hasPermission('users.manage') && isset(SellerProfile::FILES[$key]), 403);
        $stored = $user->reg_data[$key] ?? null;
        abort_unless(is_string($stored), 404);
        $response = PrivateDocs::response($stored);
        SecurityAuditService::log('REGISTRATION_DOCUMENT_OPEN', ['staff_id' => auth()->id(), 'applicant_id' => $user->id, 'document' => $key]);

        return $response;
    }

    private function adminAndSeller(User $user): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless($user->role === User::ROLE_SELLER || $user->reg_type === 'seller', 404);
    }

    private function data(Request $request, User $user): array
    {
        abort_unless(SellerLedger::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $history = SellerPayPlan::history($user->id);
        $month = (string) $request->query('month');
        if (!isset($history[$month])) {
            $month = array_key_first($history) ?: now()->format('Y-m');
        }

        return [
            'history'  => $history,
            'month'    => $month,
            'lines'    => isset($history[$month]) ? $history[$month]['plan']->monthLines($month) : [],
            'bills'    => Bill::sales()->where('seller_id', $user->id)
                ->where(fn ($q) => $q->where(fn ($m) => $m->inMonth($month))
                    // money of another month's bill that came in, or is counted, in this one
                    ->orWhereHas('collections', fn ($c) => $c->where('commission_month', $month)))
                ->withSum(['collections as confirmed_sum' => fn ($q) => $q->whereNotNull('confirmed_at')], 'amount')
                ->orderByDesc('bill_date')->orderByDesc('id')->get(),
            'payouts'  => SellerPayout::where('user_id', $user->id)->latest('id')->limit(100)->get(),
            'requests' => SellerRequest::where('user_id', $user->id)->whereIn('type', SellerRequest::PAY)->latest('id')->limit(20)->get(),
            'closed'   => (bool) SellerLedger::closed($month),
        ];
    }
}
