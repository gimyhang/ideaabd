<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\AdminDashboardSetting;
use App\Models\SellerNotice;
use App\Models\SellerPayPlan;
use App\Models\SellerRequest;
use App\Services\SecurityAuditService;
use App\Support\Bn;
use App\Support\SellerAsk;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use App\Support\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Between a seller and the office: requests and their answers, notices, the seller's own shop link, and the discount limit. */
class SellerDeskController extends Controller
{
    /** The seller asks to be paid, or objects to a month's figures. */
    public function ask(Request $request)
    {
        abort_unless(SellerLedger::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $user = $request->user();
        $data = $request->validate([
            'type'    => ['required', Rule::in(SellerRequest::PAY)],
            'month'   => ['required', 'date_format:Y-m', 'before_or_equal:' . now()->format('Y-m')],
            'amount'  => ['nullable', 'required_if:type,payout', 'numeric', 'min:1', 'max:99999999'],
            'message' => ['nullable', 'required_if:type,objection', 'string', 'max:1000'],
        ], ['amount.required_if' => 'কত টাকা চান লিখুন।', 'message.required_if' => 'আপত্তির কারণ লিখুন।']);

        if ($data['type'] === 'payout') {
            $due = (float) (SellerPayPlan::history($user->id)[$data['month']]['due_now'] ?? 0);
            if ((float) $data['amount'] > round($due, 2)) {
                throw ValidationException::withMessages(['amount' => 'ওই মাসে এখন পর্যন্ত পাওনা ৳' . Bn::num(max(0, $due), 2) . '।']);
            }
        }
        if (SellerRequest::where('user_id', $user->id)->where('type', $data['type'])->where('month', $data['month'])->where('status', 'open')->exists()) {
            return back()->with('error', 'এই মাসের জন্য আপনার একটি আবেদন আগেই অপেক্ষমাণ আছে।');
        }
        $ask = SellerRequest::create(['user_id' => $user->id, 'amount' => $data['type'] === 'payout' ? $data['amount'] : null] + $data);
        SecurityAuditService::log('SELLER_REQUEST', ['seller_id' => $user->id, 'request_id' => $ask->id, 'type' => $ask->type]);

        return back()->with('success', 'অফিসে পাঠানো হলো। উত্তর এলে ড্যাশবোর্ডে দেখবেন।');
    }

    public function readNotices(Request $request)
    {
        SellerNotice::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    /** The administrator's answer. */
    public function answer(Request $request, SellerRequest $sellerRequest)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $data = $request->validate([
            'status' => ['required', 'in:done,rejected'],
            'reply'  => ['nullable', 'required_if:status,rejected', 'string', 'max:500'],
        ], ['reply.required_if' => 'কেন গ্রহণ করা হলো না লিখুন।']);
        if ($sellerRequest->type === 'payout' && $sellerRequest->status === 'open' && $data['status'] === 'done') {
            // money asked for is answered by paying it: that closes the request and leaves a receipt
            return redirect()->route('admin.registrations.pay', [$sellerRequest->user_id, 'month' => $sellerRequest->month, 'ask' => $sellerRequest->id])
                ->with('error', 'টাকা দেওয়ার হিসাব এখানে লিখুন। লিখলেই আবেদনটি নিজে নিজে শেষ হবে।');
        }
        $given = $request->validate(['given' => ['nullable', 'array'], 'given.*' => ['nullable', 'integer', 'min:0', 'max:100000']])['given'] ?? [];
        $changed = DB::transaction(function () use ($sellerRequest, $data, $given) {
            $ask = SellerRequest::lockForUpdate()->find($sellerRequest->id);
            if ($ask?->status !== 'open') {
                return false;
            }
            if ($data['status'] === 'done' && !in_array($ask->type, SellerRequest::PAY, true)) {
                SellerAsk::apply($ask, $given);
            }

            return $ask->fill($data + ['handled_by' => auth()->id(), 'handled_at' => now()])->save();
        });
        if (!$changed) {
            return back()->with('error', 'এই আবেদনের উত্তর আগেই দেওয়া হয়েছে।');
        }
        $sellerRequest->refresh();
        SecurityAuditService::log('SELLER_REQUEST_ANSWERED', ['staff_id' => auth()->id(), 'request_id' => $sellerRequest->id, 'status' => $data['status']]);
        SellerNotice::tell($sellerRequest->user_id, SellerRequest::TYPES[$sellerRequest->type] . ' (' . Bn::digits($sellerRequest->month) . '): '
            . SellerRequest::STATUSES[$data['status']] . (($data['reply'] ?? '') !== '' ? ' — ' . $data['reply'] : ''), SellerAsk::page($sellerRequest));

        return back()->with('success', 'উত্তর পাঠানো হলো।');
    }

    /** The most a seller may take off the printed price. */
    public function saveDiscountLimit(Request $request)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $data = $request->validate(['seller_max_discount' => ['required', 'numeric', 'min:0', 'max:100']]);
        AdminDashboardSetting::updateOrCreate(['key' => 'seller_max_discount'],
            ['value' => (float) $data['seller_max_discount'], 'description' => 'Most a seller may take off the printed price (%)', 'updated_by' => auth()->id()]);
        SiteSetting::clearCache();
        SecurityAuditService::log('SELLER_DISCOUNT_LIMIT', ['staff_id' => auth()->id(), 'percent' => $data['seller_max_discount']]);

        return back()->with('success', 'সেলারদের সর্বোচ্চ ছাড় ' . Bn::digits(rtrim(rtrim(number_format((float) $data['seller_max_discount'], 2), '0'), '.')) . '% ঠিক করা হলো।');
    }

    /** A seller's shop link: remembers for 30 days who sent the visitor, then shows the books. */
    public function shopLink(Request $request, string $code)
    {
        // ?book= sends the visitor straight to one book
        $book = $request->integer('book') ? \Modules\Book\Models\Book::where('is_active', true)->find($request->integer('book')) : null;
        $to = $book ? redirect()->route('book.show', $book->slug ?: $book->id) : redirect()->route('book.index');
        if (SellerMoney::ready() && $seller = SellerMoney::fromCode($code)) {
            ShopController::hit($request, $seller->id, $book?->id ?? 0);
            $to->withCookie(cookie('seller_ref', SellerMoney::code($seller), 60 * 24 * 30));
        }

        return $to;
    }
}
