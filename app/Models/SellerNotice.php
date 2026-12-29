<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A line on the seller's dashboard: paid, approved, answered. Inside the site only; nothing is texted or mailed. */
class SellerNotice extends Model
{
    protected $fillable = ['user_id', 'message', 'link', 'read_at', 'batch'];

    protected $casts = ['user_id' => 'integer', 'read_at' => 'datetime'];

    /** $link: a path of this site. */
    public static function tell(int $userId, string $message, ?string $link = null): void
    {
        if (\App\Support\SellerMoney::ready() && $userId !== auth()->id()) {
            self::create(['user_id' => $userId, 'message' => mb_substr($message, 0, 500), 'link' => $link]);
            \App\Support\SellerPush::wake($userId);
        }
    }
}
