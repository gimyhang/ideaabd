<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something to do, set by the seller or by the office. */
class SellerTask extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'due_on' => 'date', 'done_at' => 'datetime'];
}
