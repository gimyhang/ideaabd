<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a customer said about a purchase, from the bill's own link. */
class SellerFeedback extends Model
{
    protected $table = 'seller_feedbacks';   // "feedback" has no plural in English
    protected $guarded = ['id'];

    protected $casts = ['rating' => 'integer'];

    public function bill(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Bill::class)->withTrashed();
    }
}
