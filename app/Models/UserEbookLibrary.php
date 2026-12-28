<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Ebook\Models\Ebook;

class UserEbookLibrary extends Model
{
    use HasFactory;

    protected $table = 'user_ebook_library';

    protected $fillable = [
        'user_id',
        'ebook_id',
        'order_id',
        'access_type',
        'last_read_page',
        'progress_percent',
        'bookmarks_data',
        'last_cfi',
        'highlights_data',
        'offline_devices',
        'read_at',
        'print_count',
        'is_active',
    ];

    protected $casts = [
        'last_read_page'   => 'integer',
        'progress_percent' => 'integer',
        'bookmarks_data'   => 'array',
        'highlights_data'  => 'array',
        'offline_devices'  => 'array',
        'read_at'          => 'integer',
        'print_count'      => 'integer',
        'is_active'        => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();   // the name stays on the record after the account is deleted
    }

    public function ebook(): BelongsTo
    {
        return $this->belongsTo(Ebook::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
