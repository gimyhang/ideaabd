<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\Models\Location;

/** Which seller stands at which stall, from one day to another. */
class PosPosting extends Model
{
    protected $fillable = ['location_id', 'user_id', 'from_on', 'to_on', 'note', 'created_by'];

    protected $casts = ['location_id' => 'integer', 'user_id' => 'integer', 'from_on' => 'date', 'to_on' => 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function stall(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function scopeOnDay($q, $day): void
    {
        $day = \Illuminate\Support\Carbon::parse($day)->toDateString();
        $q->whereDate('from_on', '<=', $day)->whereDate('to_on', '>=', $day);
    }
}
