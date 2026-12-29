<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The cash counted at the end of a day against what the books say. */
class SellerDayClose extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'day' => 'date', 'expected' => 'float', 'counted' => 'float', 'notes' => 'array'];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
