<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A representative's appointment letter. The row without a user holds the default wording. */
class AppointmentLetter extends Model
{
    protected $fillable = ['user_id', 'data', 'updated_by'];

    protected $casts = ['data' => 'array'];
}
