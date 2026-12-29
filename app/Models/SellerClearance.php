<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The final account of a seller who left, as it was on that day. */
class SellerClearance extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'left_on' => 'date', 'figures' => 'array'];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
