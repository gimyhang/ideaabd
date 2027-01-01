<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A seller asking to be paid, or saying a month's figures are wrong. The administrator answers. */
class SellerRequest extends Model
{
    public const TYPES = ['payout' => 'টাকা চাওয়া', 'objection' => 'হিসাবে আপত্তি', 'advance' => 'অগ্রিম চাওয়া', 'account' => 'পেমেন্ট অ্যাকাউন্ট যাচাই', 'leave' => 'ছুটির আবেদন',
        'discount' => 'বেশি ছাড়ের অনুমতি', 'coupon' => 'কুপন চালু', 'stock_need' => 'বইয়ের চাহিদা', 'stock_return' => 'অফিসে বই ফেরত', 'stock_lost' => 'নষ্ট / হারানো বই',
        'stock_transfer' => 'আরেক সেলারকে বই', 'stock_count' => 'স্টক গোনা', 'pos_void' => 'কাউন্টারের বিল বাতিল'];

    /** Shown on the pay page; the others have pages of their own. */
    public const PAY = ['payout', 'objection'];
    public const STATUSES = ['open' => 'অপেক্ষমাণ', 'done' => 'সমাধান হয়েছে', 'rejected' => 'গ্রহণ করা হয়নি'];

    protected $fillable = ['user_id', 'type', 'month', 'amount', 'message', 'status', 'reply', 'handled_by', 'handled_at', 'data', 'payout_id'];

    protected $casts = ['user_id' => 'integer', 'amount' => 'float', 'handled_at' => 'datetime', 'data' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
