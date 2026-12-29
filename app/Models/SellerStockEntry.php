<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Books put into a representative's care, brought back, or lost. It does not move the warehouse stock. */
class SellerStockEntry extends Model
{
    public const TYPES = ['issue' => 'ইস্যু', 'return' => 'ফেরত', 'lost' => 'হারানো / নষ্ট'];

    protected $fillable = [
        'user_id', 'book_id', 'title', 'type', 'quantity', 'entry_date', 'note', 'created_by', 'voided_at', 'voided_by', 'void_reason', 'received_at',
    ];

    protected $casts = ['user_id' => 'integer', 'book_id' => 'integer', 'quantity' => 'integer', 'entry_date' => 'date', 'voided_at' => 'datetime', 'received_at' => 'datetime'];

    public function scopeLive($query)
    {
        return $query->whereNull('voided_at');
    }
}
