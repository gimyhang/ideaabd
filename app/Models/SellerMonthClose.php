<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A month whose figures are settled: they are read from the snapshot and nothing more is written into it. */
class SellerMonthClose extends Model
{
    protected $fillable = ['month', 'snapshot', 'closed_by'];

    protected $casts = ['snapshot' => 'array'];
}
