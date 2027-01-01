<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One publisher or category that went into another of the same name (App\Support\SameNames). */
class NameMerge extends Model
{
    protected $fillable = ['kind', 'from_id', 'from_name', 'from_slug', 'to_id', 'moved', 'filled', 'merged_by', 'undone_at'];

    protected $casts = ['from_id' => 'integer', 'to_id' => 'integer', 'moved' => 'array', 'filled' => 'array', 'undone_at' => 'datetime'];
}
