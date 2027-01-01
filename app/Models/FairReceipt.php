<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\Models\Location;

/** Books somebody handed over at a fair stall for us to sell. The figures come from App\Support\FairReceipts. */
class FairReceipt extends Model
{
    protected $fillable = ['receipt_no', 'location_id', 'publisher_id', 'giver_name', 'giver_phone', 'commission', 'received_on', 'note', 'submit_key', 'created_by'];

    protected $casts = ['location_id' => 'integer', 'publisher_id' => 'integer', 'commission' => 'float', 'received_on' => 'date'];

    public function items(): HasMany
    {
        return $this->hasMany(FairReceiptItem::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(PublisherPurchase::class);
    }

    public function stall(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
