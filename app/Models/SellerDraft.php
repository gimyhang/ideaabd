<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A bill form put aside. It is not a bill: no number, no stock, no money. */
class SellerDraft extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seller_id' => 'integer', 'data' => 'array'];
}
