<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A paper that runs out: trade licence, contract, NID … */
class SellerDocument extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'expires_on' => 'date', 'warned_at' => 'datetime'];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
