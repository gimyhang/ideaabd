<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A second person who writes bills for a seller, signing in with an account of their own. Works only while the seller keeps
 * it on, the administrator has approved it, and the seller's own account is approved and active.
 */
class SellerAssistant extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seller_id' => 'integer', 'user_id' => 'integer', 'abilities' => 'array', 'is_active' => 'boolean', 'approved_at' => 'datetime'];

    public const ABILITIES = ['bill' => 'বিল করা', 'collect' => 'টাকা নেওয়া', 'customers' => 'ক্রেতার তালিকা দেখা', 'stock' => 'স্টক দেখা'];
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function seller(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();
    }
}
