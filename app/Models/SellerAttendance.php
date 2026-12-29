<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerAttendance extends Model
{
    public const STATUSES = ['present' => 'উপস্থিত', 'late' => 'দেরি', 'absent' => 'অনুপস্থিত', 'leave' => 'ছুটি'];

    protected $fillable = ['user_id', 'date', 'status', 'note', 'marked_by', 'checked_at', 'place'];

    protected $casts = ['user_id' => 'integer', 'date' => 'date', 'checked_at' => 'datetime'];
}
