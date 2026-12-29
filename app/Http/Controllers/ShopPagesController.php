<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use App\Services\OrderAlertService;
use App\Support\CartPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Book\Models\Category;

/** Shop pages with a form or live figures: reading club, book request, wholesale, delivery rules, children's books. */
class ShopPagesController extends Controller
{
    public function club(Request $request): View
    {
        $mine = $request->user()
            ? UserSubscription::with('plan')->where('user_id', $request->user()->id)->whereIn('status', ['active', 'pending'])
                ->latest('id')->get()->first(fn ($s) => $s->status === 'pending' || $s->isActive())
            : null;

        return view('frontend.pages.club', [
            'plans' => SubscriptionPlan::where('is_active', true)->orderBy('price_bdt')->get(),
            'wallets' => CartPricing::wallets(), 'mine' => $mine,
        ]);
    }

    /** The money is sent first; the membership starts when an admin has seen it arrive. */
    public function joinClub(Request $request): RedirectResponse
    {
        $wallets = CartPricing::wallets();
        $data = $request->validate([
            'plan_id' => 'required|integer', 'payment_method' => 'required|in:' . implode(',', array_keys($wallets)),
            'transaction_id' => ['required', 'string', 'regex:/^[A-Za-z0-9]{6,30}$/'],
        ], ['transaction_id.*' => 'টাকা পাঠানোর পর পাওয়া TrxID ঠিকভাবে লিখুন।', 'payment_method.*' => 'কোন মাধ্যমে টাকা পাঠিয়েছেন বেছে নিন।']);
        $plan = SubscriptionPlan::where('is_active', true)->findOrFail($data['plan_id']);
        $trx = strtoupper($data['transaction_id']);
        if (UserSubscription::where('user_id', $request->user()->id)->where('status', 'pending')->exists()) {
            return back()->with('info', 'আপনার আগের আবেদনটি দেখা হচ্ছে।');
        }
        if (UserSubscription::where('transaction_id', $trx)->exists()) {
            return back()->withInput()->with('error', 'এই TrxID আগেই ব্যবহার হয়েছে। নম্বরটি মিলিয়ে দেখুন।');
        }
        UserSubscription::create([
            'user_id' => $request->user()->id, 'plan_id' => $plan->id, 'starts_at' => now(), 'expires_at' => now(), 'status' => 'pending',
            'payment_method' => $data['payment_method'], 'transaction_id' => $trx, 'amount_paid' => $plan->price_bdt, 'currency' => 'BDT', 'auto_renew' => false,
        ]);
        OrderAlertService::tellShop('পাঠক ক্লাবে নতুন আবেদন', "প্ল্যান: {$plan->name}\nটাকা: ৳" . number_format((float) $plan->price_bdt) . "\nTrxID: {$trx}", route('admin.subscriptions.index', ['status' => 'pending']));

        return redirect()->route('club')->with('success', 'আবেদন পেয়েছি। টাকা মিলিয়ে দেখে সদস্যপদ চালু করা হবে।');
    }

    public function wholesale(): View
    {
        return view('frontend.pages.wholesale', ['tiers' => \App\Models\PriceTier::forForms()]);
    }

    public function shipping(): View
    {
        return view('frontend.pages.shipping', ['s' => CartPricing::settings()]);
    }

    /** Children's books live in an ordinary book category. */
    public function kids(): RedirectResponse
    {
        $cat = Category::where('is_active', true)->where(fn ($q) => $q->where('name', 'like', '%শিশু%')->orWhere('slug', 'like', '%shishu%')->orWhere('slug', 'like', '%kid%'))
            ->withCount(['books' => fn ($q) => $q->where('is_active', true)])->orderByDesc('books_count')->first();

        return redirect()->route('book.index', $cat ? ['category' => $cat->slug ?: $cat->id] : ['search' => 'শিশু']);
    }
}
