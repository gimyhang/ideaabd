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
use App\Support\SellerPayments;
use App\Support\SellerProfile;
use App\Support\SellerRules;
use Illuminate\Http\Request;

/**
 * Salary and commission: month history, bill verification, payments and receipts.
 * Everything that writes is the administrator's; a seller only reads their own.
 */
class SellerPayController extends Controller
{
    public function manage(Request $request, User $user)
    {
        $this->adminAndSeller($user);

        return view('admin.registrations.seller-pay', ['seller' => $user, 'account' => (array) SellerRules::get($user->id, 'account'),
            'cash' => SellerLedger::cashInHand($user->id), 'main' => \App\Support\CashFigures::bySeller(null, null, $user->id)[$user->id] ?? null,
            'asEmployee' => SellerPayments::employees($user)] + $this->data($request, $user));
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
        \App\Services\AdminDashboardService::forgetMoney();

        return back()->with($done ? 'success' : 'error', Bn::num(count($done)) . 'টি বিল ' . ($verify ? 'যাচাই করা হলো।' : 'যাচাই থেকে সরানো হলো।')
            . ($locked ? ' ' . Bn::num($locked) . 'টি বন্ধ করা মাসের, তাই বদলানো যায়নি।' : ''));
    }

    public function pay(Request $request, User $user)
    {
        $this->adminAndSeller($user);
        $data = $request->validate(self::paidRules() + ['client_uid' => ['nullable', 'string', 'max:40', 'regex:/^[\w-]{8,40}$/']]);
        abort_unless(SellerPayments::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $payout = SellerPayments::pay($user, ['ahead' => $request->boolean('ahead'), 'also_employee' => $request->boolean('also_employee')] + $data);

        return redirect()->route('admin.registrations.pay', [$user, 'month' => $payout->month])->with('success', "পরিশোধ লেখা হলো, রসিদ {$payout->receipt_no}।")->with('new_receipt', $payout->id);
    }

    /** Method, number, date and note of a payment, while its month is open. */
    public function correct(Request $request, User $user, SellerPayout $payout)
    {
        $this->adminAndSeller($user);
        abort_unless($payout->user_id === $user->id, 404);
        SellerPayments::correct($payout, $request->validate(array_diff_key(self::paidRules(), ['month' => 1, 'amount' => 1])));

        return back()->with('success', "রসিদ {$payout->receipt_no} সংশোধন হলো।");
    }

    public function void(Request $request, User $user, SellerPayout $payout)
    {
        $this->adminAndSeller($user);
        abort_unless($payout->user_id === $user->id, 404);
        $data = $request->validate(['void_reason' => ['required', 'string', 'max:255']], ['void_reason.required' => 'বাতিলের কারণ লিখুন।']);
        $done = SellerPayments::void($payout, $data['void_reason']);

        return back()->with($done ? 'success' : 'error', "রসিদ {$payout->receipt_no} " . ($done ? 'বাতিল করা হলো।' : 'আগেই বাতিল করা হয়েছে।'));
    }

    /** Every payment of a seller, cancelled ones too. */
    public function payoutsCsv(User $user)
    {
        $this->adminAndSeller($user);
        SecurityAuditService::log('SELLER_PAYOUT_EXPORT', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

        return response()->streamDownload(function () use ($user) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // text must not be read as a formula by a spreadsheet
            $text = fn (?string $v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
            fputcsv($out, ['রসিদ', 'মাস', 'তারিখ', 'মাধ্যম', 'লেনদেন নম্বর', 'টাকা', 'মন্তব্য', 'যিনি লিখেছেন', 'বাতিলের কারণ']);
            foreach (SellerPayout::with('creator:id,name,deleted_at')->where('user_id', $user->id)->orderBy('id')->lazy(200) as $p) {
                fputcsv($out, [$p->receipt_no, $p->month, $p->paid_on->toDateString(), SellerPayout::METHODS[$p->method] ?? $p->method, $text($p->reference), $p->voided_at ? 0 : $p->amount,
                    $text($p->note), $text($p->creator?->name), $text($p->void_reason)]);
            }
            fclose($out);
        }, "seller-{$user->id}-payments.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function paidRules(): array
    {
        return [
            'month'     => ['required', 'date_format:Y-m', 'before_or_equal:' . now()->format('Y-m')],
            'amount'    => ['required', 'numeric', 'min:1', 'max:99999999'],
            'method'    => ['required', 'in:' . implode(',', array_keys(SellerPayout::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note'      => ['nullable', 'string', 'max:500'],
            'paid_on'   => ['required', 'date', 'before_or_equal:today'],
        ];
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
            'payouts'  => SellerPayout::with('creator:id,name,deleted_at')->where('user_id', $user->id)->latest('id')->paginate(15, ['*'], 'pp')->withQueryString()->fragment('payouts'),
            'requests' => SellerRequest::where('user_id', $user->id)->whereIn('type', SellerRequest::PAY)->latest('id')->limit(20)->get(),
            'closed'   => (bool) SellerLedger::closed($month),
        ];
    }
}
