<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the conversation between a seller and the office. */
class SellerMessage extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seller_id' => 'integer', 'from_office' => 'boolean', 'read_at' => 'datetime'];

    public function sender(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }
}
