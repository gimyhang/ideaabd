<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StallDeliveryItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['stall_delivery_id', 'book_id', 'title', 'sent', 'got'];

    protected $casts = ['book_id' => 'integer', 'sent' => 'integer', 'got' => 'integer'];
}
