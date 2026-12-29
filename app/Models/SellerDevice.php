<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One sign-in of a seller. Ending it turns that browser out at its next step. */
class SellerDevice extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['user_id' => 'integer', 'seen_at' => 'datetime', 'ended_at' => 'datetime'];

    /** "Chrome · Android" */
    public function getLabelAttribute(): string
    {
        $a = (string) $this->agent;
        $find = function (array $map) use ($a) {
            foreach ($map as $needle => $name) {
                if (stripos($a, $needle) !== false) {
                    return $name;
                }
            }

            return null;
        };

        return implode(' · ', array_filter([
            $find(['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari']),
            $find(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux']),
        ])) ?: 'অজানা ডিভাইস';
    }
}
