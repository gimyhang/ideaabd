<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A training note or video for the sellers, written by the office. */
class SellerGuide extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'sort' => 'integer'];

    /** The address of the video inside a page: YouTube only. */
    public function embedUrl(): ?string
    {
        return preg_match('~^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/)|youtu\.be/)([\w-]{11})~', (string) $this->video_url, $m)
            ? 'https://www.youtube-nocookie.com/embed/' . $m[1] : null;
    }
}
