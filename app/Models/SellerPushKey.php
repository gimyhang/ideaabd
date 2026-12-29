<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A browser that asked for push messages. */
class SellerPushKey extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer'];
}
