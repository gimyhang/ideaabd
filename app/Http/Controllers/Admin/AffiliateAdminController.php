<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliateReferral;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AffiliateAdminController extends Controller
{
    public function index(): View
    {
        $affiliates = Affiliate::with('user')->withCount('referrals')->latest()->paginate(20);
        $recentReferrals = AffiliateReferral::with(['affiliate.user', 'order'])->latest()->take(20)->get();

        $totalAffiliatesCount = Affiliate::count();
        $totalCommissionPaid = (float) Affiliate::sum('total_paid');
        $totalPendingBalance = (float) Affiliate::sum('balance');

        return view('admin.affiliates.index', compact(
            'affiliates',
            'recentReferrals',
            'totalAffiliatesCount',
            'totalCommissionPaid',
            'totalPendingBalance'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        // the admin knows a phone or an e-mail, hardly ever an account number
        if ($request->filled('member')) {
            $who = trim((string) $request->input('member'));
            $phone = \App\Support\PhoneNormalizer::toLocal(\App\Support\Bn::latin($who));
            $id = str_contains($who, '@') ? User::where('email', $who)->value('id') : ($phone ? User::where('phone', $phone)->value('id') : null);
            $request->merge(['user_id' => $id ?? (ctype_digit($who) && strlen($who) < 9 ? $who : null)]);
        }
        $validated = $request->validate([
            'user_id'         => 'required|exists:users,id|unique:affiliates,user_id',
            'affiliate_code'  => 'required|string|max:30|unique:affiliates,affiliate_code',
            'commission_rate' => 'required|numeric|min:0.5|max:50',
            'payout_method'   => 'nullable|string',
            'payout_details'  => 'nullable|string',
        ], ['user_id.required' => 'এই ফোন বা ই-মেইলে কোনো সদস্য নেই।', 'user_id.exists' => 'এমন সদস্য নেই।', 'user_id.unique' => 'এই সদস্য আগেই পার্টনার।']);

        Affiliate::create([
            'user_id'         => $validated['user_id'],
            'affiliate_code'  => strtoupper(Str::slug($validated['affiliate_code'])),
            'commission_rate' => $validated['commission_rate'],
            'balance'         => 0.00,
            'total_earned'    => 0.00,
            'total_paid'      => 0.00,
            'payout_method'   => $validated['payout_method'] ?? 'bkash',
            'payout_details'  => $validated['payout_details'] ?? null,
            'status'          => 'active',
        ]);

        return redirect()->route('admin.affiliates.index')->with('success', 'নতুন ইনফ্লুয়েন্সার / অ্যাফিলিয়েট পার্টনার সফলভাবে যুক্ত হয়েছে।');
    }

    /** Rate, payout account, or pause a partner: a paused partner's link earns nothing, what was earned stays. */
    public function update(Request $request, Affiliate $affiliate): RedirectResponse
    {
        $data = $request->validate([
            'commission_rate' => 'required|numeric|min:0.5|max:50',
            'payout_method'   => 'nullable|string|max:30',
            'payout_details'  => 'nullable|string|max:255',
            'status'          => 'required|in:active,inactive',
        ]);
        $affiliate->update($data);

        return back()->with('success', $data['status'] === 'active' ? 'পার্টনারের তথ্য সেভ হয়েছে।' : 'পার্টনার বন্ধ রাখা হয়েছে; তার লিংকে আর কমিশন হবে না।');
    }

    public function recordPayout(Request $request, Affiliate $affiliate): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $amount = (float)$validated['amount'];

        if (! $affiliate->pay($amount)) {
            return redirect()->back()->with('error', 'পে-আউট ব্যালেন্সের চেয়ে বেশি হতে পারে না।');
        }

        return redirect()->route('admin.affiliates.index')->with('success', "৳{$amount} টাকার কমিশন সফলভাবে পরিশোধিত হিসেবে মার্ক করা হয়েছে।");
    }
}
