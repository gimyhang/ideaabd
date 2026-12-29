<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The cart of a signed-in buyer, so it is there on their other device too (and can be reminded about). */
class SavedCart extends Model
{
    protected $fillable = ['user_id', 'items', 'reminded_at'];

    protected $casts = ['items' => 'array', 'reminded_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
