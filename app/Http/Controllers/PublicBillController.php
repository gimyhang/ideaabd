<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\BillLog;
use App\Models\SellerFeedback;
use App\Models\SellerNotice;
use App\Support\Bn;
use App\Support\SellerRules;
use Illuminate\Http\Request;

/** The customer's side of a bill: opened with its secret link, no account needed. Read, say it is paid, give an opinion. */
class PublicBillController extends Controller
{
    private function bill(string $token): Bill
    {
        abort_unless(SellerRules::ready(), 404);

        return Bill::with('seller:id,name,phone')->where('public_token', $token)->firstOrFail();
    }

    public function show(string $token)
    {
        $bill = $this->bill($token);
        $rules = SellerRules::of((int) $bill->seller_id);
        $gateway = \App\Support\CartPricing::settings();

        return response()->view('frontend.pages.bill', ['bill' => $bill, 'feedback' => SellerFeedback::where('bill_id', $bill->id)->first(),
            // the shop's own number unless the administrator gave this seller another
            'payTo' => $rules['pay_number'] ? [[$rules['pay_method'] ?: 'bkash', $rules['pay_number']]]
                : array_values(array_filter([['bkash', $gateway['bkash_number'] ?? ''], ['nagad', $gateway['nagad_number'] ?? '']], fn ($p) => $p[1] !== '')),
        ])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    /** Only a message to the seller: no money is written until somebody has checked it. */
    public function claim(Request $request, string $token)
    {
        $bill = $this->bill($token);
        abort_unless($bill->isSale() && $bill->due_amount > 0, 404);
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:99999999', 'method' => 'required|in:bkash,nagad,bank', 'trx' => ['required', 'string', 'regex:/^[A-Za-z0-9]{6,30}$/']],
            ['trx.regex' => 'লেনদেন নম্বর (TrxID) ঠিকভাবে লিখুন।']);
        $trx = strtoupper($data['trx']);
        if (BillLog::where('bill_id', $bill->id)->where('action', 'claimed')->where('detail', 'like', "%{$trx}%")->exists()) {
            return back()->with('success', 'এই লেনদেন নম্বর আগেই পেয়েছি। মিলিয়ে দেখা হচ্ছে।');
        }
        $text = '৳' . Bn::num($data['amount'], 2) . ' · ' . (\App\Models\SellerPayout::METHODS[$data['method']]) . ' · ' . $trx;
        BillLog::add($bill, 'claimed', $text);
        SellerNotice::tell((int) $bill->seller_id, "বিল {$bill->bill_no}: ক্রেতা জানিয়েছেন টাকা দিয়েছেন — {$text}। মিলিয়ে “টাকা নিন” চাপুন।", '/seller/bills/' . $bill->id);

        return back()->with('success', 'ধন্যবাদ। বিক্রেতাকে জানানো হলো; মিলিয়ে দেখে বিলে লেখা হবে।');
    }

    public function feedback(Request $request, string $token)
    {
        $bill = $this->bill($token);
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:1000'], ['rating.required' => 'কত তারা দেবেন বেছে নিন।']);
        SellerFeedback::updateOrCreate(['bill_id' => $bill->id], $data + ['seller_id' => $bill->seller_id]);
        if ($data['rating'] <= 2) {
            SellerNotice::tell((int) $bill->seller_id, "বিল {$bill->bill_no}: একজন ক্রেতা সন্তুষ্ট নন। মতামত দেখুন।", '/seller/bills/' . $bill->id);
        }

        return back()->with('success', 'মতামতের জন্য ধন্যবাদ।');
    }
}
