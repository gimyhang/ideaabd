<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone or computer at the counter: when it was last heard of and how many bills still wait on it. */
class PosDevice extends Model
{
    public $timestamps = false;

    protected $fillable = ['device', 'user_id', 'register_id', 'unsent', 'amount', 'oldest_at', 'seen_at'];

    protected $casts = ['user_id' => 'integer', 'register_id' => 'integer', 'unsent' => 'integer', 'amount' => 'float', 'oldest_at' => 'datetime', 'seen_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
