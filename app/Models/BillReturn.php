<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Books that came back on a bill, what they took off it and what the customer got back. */
class BillReturn extends Model
{
    protected $fillable = ['bill_id', 'seller_id', 'items', 'amount', 'refund', 'reason', 'returned_on', 'created_by'];

    protected $casts = ['items' => 'array', 'amount' => 'float', 'refund' => 'float', 'returned_on' => 'date'];
}
