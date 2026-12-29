<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a seller aims at in a day, a week, or for one book. */
class SellerGoal extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'target' => 'float', 'from_on' => 'date', 'to_on' => 'date'];

    public const KINDS = ['day' => 'দিনের লক্ষ্য', 'week' => 'সপ্তাহের লক্ষ্য', 'book' => 'বইয়ের লক্ষ্য'];
}
