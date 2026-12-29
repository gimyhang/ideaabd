<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A race between the sellers over some days. */
class SellerContest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['from_on' => 'date', 'to_on' => 'date', 'closed_at' => 'datetime', 'winner_id' => 'integer'];

    public const METRICS = ['sales' => 'বিক্রির টাকা', 'copies' => 'বিক্রীত কপি', 'collected' => 'আদায় করা টাকা'];
}
