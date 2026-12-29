<?php

namespace Modules\Review\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $fillable = [
        'user_id',
        'book_id',
        'ebook_id',
        'blog_post_id',
        'product_id',
        'reviewer_name',      // guests: without these three a guest's review was kept with no name
        'reviewer_email',
        'reviewer_phone',
        'rating',
        'title',
        'comment',
        'is_approved',
    ];

    /** Contact details of a reviewer are for the admin only, never part of a JSON answer. */
    protected $hidden = ['reviewer_email', 'reviewer_phone'];

    protected $casts = [
        'rating' => 'integer',
        'is_approved' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}