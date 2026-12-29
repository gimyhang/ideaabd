<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How many people opened a seller's link on a day. book_id 0: the shop itself. */
class SellerLinkHit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seller_id' => 'integer', 'day' => 'date', 'hits' => 'integer'];
}
