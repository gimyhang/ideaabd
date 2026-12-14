<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsignmentEvent extends Model
{
    protected $fillable = ['consignment_id', 'type', 'event_date', 'lines', 'amount', 'invoice_id', 'note', 'created_by'];

    protected $casts = ['event_date' => 'date', 'lines' => 'array', 'amount' => 'float'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(IdeaInvoice::class, 'invoice_id');
    }

    public function label(): string
    {
        return ['sent' => 'পাঠানো', 'sold' => 'বিক্রি', 'returned' => 'ফেরত'][$this->type] ?? $this->type;
    }
}
