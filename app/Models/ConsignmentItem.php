<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsignmentItem extends Model
{
    protected $fillable = ['consignment_id', 'book_id', 'title', 'unit_price', 'qty_sent', 'qty_sold', 'qty_returned'];

    protected $casts = ['unit_price' => 'float', 'qty_sent' => 'integer', 'qty_sold' => 'integer', 'qty_returned' => 'integer'];

    public function consignment(): BelongsTo
    {
        return $this->belongsTo(Consignment::class);
    }

    /** Copies still on the shop's shelf. */
    public function left(): int
    {
        return max(0, $this->qty_sent - $this->qty_sold - $this->qty_returned);
    }
}
