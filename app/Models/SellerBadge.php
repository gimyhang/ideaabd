<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An honour given to a seller. It can be printed as a certificate. */
class SellerBadge extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer'];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
