<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place to go to, or one that was visited. The planned ones of a day, in order, are the route. */
class SellerVisit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'visit_on' => 'date', 'done_at' => 'datetime'];

    public const STATUSES = ['planned' => 'যেতে হবে', 'done' => 'গিয়েছি', 'missed' => 'হয়নি'];
}
