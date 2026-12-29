<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone tried to order and could not. App\Support\CheckoutLog writes it; the office calls them. */
class OrderAttempt extends Model
{
    protected $fillable = ['phone', 'name', 'address', 'area', 'method', 'items', 'reason', 'tries', 'user_id', 'order_id', 'handled_at', 'handled_by'];

    protected $casts = ['items' => 'array', 'tries' => 'integer', 'handled_at' => 'datetime'];

    /** Nobody has called them and they have not ordered since. */
    public function scopeOpen($query)
    {
        return $query->whereNull('handled_at');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
