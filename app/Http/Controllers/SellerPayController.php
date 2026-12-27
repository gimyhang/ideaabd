<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\SellerPayPlan;
use App\Models\SellerPayout;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\PrivateDocs;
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
        foreach ($bills as $bill) {
            $bill->forceFill([
                'verified_at'    => $verify ? now() : null,
                'verified_by'    => $verify ? auth()->id() : null,
                'verified_total' => $verify ? $bill->total : null,
                'verified_paid'  => $verify ? $bill->paid_amount : null,
            ])->saveQuietly();
        }
        SecurityAuditService::log($verify ? 'SELLER_BILLS_VERIFIED' : 'SELLER_BILLS_UNVERIFIED',
            ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'bill_ids' => $bills->pluck('id')->all()]);

        return back()->with('success', $bills->count() . 'টি বিল ' . ($verify ? 'যাচাই করা হলো।' : 'যাচাই থেকে সরানো হলো।'));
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
            $plan = SellerPayPlan::forMonth($user->id, $data['month']);
            if (!$plan) {
                throw ValidationException::withMessages(['month' => 'ওই মাসের কোনো বেতন/কমিশন ঠিক করা নেই।']);
            }
            $earned = $plan->monthSummary($data['month'])['total'];
            $adjust = \App\Support\SellerLedger::adjustments($user->id, $data['month']);
            $due = round($earned + $adjust['reimburse'] - $adjust['advance'] - $adjust['deduction']
                - (float) SellerPayout::live()->where('user_id', $user->id)->where('month', $data['month'])->sum('amount'), 2);
            if (round((float) $data['amount'], 2) > $due) {
                throw ValidationException::withMessages(['amount' => 'ওই মাসে বাকি আছে ৳' . number_format(max(0, $due), 2) . '; এর বেশি দেওয়া যাবে না।']);
            }

            return SellerPayout::create($data + [
                'user_id' => $user->id, 'seller_name' => $user->name, 'earned' => $earned, 'created_by' => auth()->id(),
            ]);
        });
        SecurityAuditService::log('SELLER_PAYOUT_RECORDED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'payout_id' => $payout->id, 'amount' => $payout->amount]);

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
        $history = SellerPayPlan::history($user->id);
        $month = (string) $request->query('month');
        if (!isset($history[$month])) {
            $month = array_key_first($history) ?: now()->format('Y-m');
        }
        $start = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month);

        return [
            'history' => $history,
            'month'   => $month,
            'bills'   => Bill::sales()->where('seller_id', $user->id)
                ->whereBetween('created_at', [$start, $start->copy()->endOfMonth()])->latest()->get(),
            'payouts' => SellerPayout::where('user_id', $user->id)->latest('id')->limit(100)->get(),
        ];
    }
}
