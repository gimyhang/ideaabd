<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A stall at a book fair: bills and expenses are marked with it. */
class SellerFair extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'from_on' => 'date', 'to_on' => 'date', 'rent' => 'float'];
}
