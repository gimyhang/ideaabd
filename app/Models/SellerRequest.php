<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A seller asking to be paid, or saying a month's figures are wrong. The administrator answers. */
class SellerRequest extends Model
{
    public const TYPES = ['payout' => 'টাকা চাওয়া', 'objection' => 'হিসাবে আপত্তি'];
    public const STATUSES = ['open' => 'অপেক্ষমাণ', 'done' => 'সমাধান হয়েছে', 'rejected' => 'গ্রহণ করা হয়নি'];

    protected $fillable = ['user_id', 'type', 'month', 'amount', 'message', 'status', 'reply', 'handled_by', 'handled_at'];

    protected $casts = ['user_id' => 'integer', 'amount' => 'float', 'handled_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
