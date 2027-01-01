<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One book of a fair receipt. */
class FairReceiptItem extends Model
{
    protected $fillable = ['fair_receipt_id', 'book_id', 'title', 'price', 'net', 'quantity', 'returned'];

    protected $casts = ['fair_receipt_id' => 'integer', 'book_id' => 'integer', 'price' => 'float', 'net' => 'float', 'quantity' => 'integer', 'returned' => 'integer'];
}
