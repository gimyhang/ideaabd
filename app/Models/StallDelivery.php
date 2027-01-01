<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\Models\Location;

/** Copies sent to a stall, until the seller there has counted them (App\Support\StallHandover). */
class StallDelivery extends Model
{
    protected $fillable = ['location_id', 'status', 'note', 'sent_by', 'taken_by', 'taken_at', 'settled_by'];

    protected $casts = ['location_id' => 'integer', 'taken_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(StallDeliveryItem::class);
    }

    public function stall(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by')->withTrashed();
    }
}
