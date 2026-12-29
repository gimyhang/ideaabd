<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One customer of one seller: what the bills do not say. Tied to the bills by phone, or by name when there is no phone. */
class SellerCustomer extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seller_id' => 'integer', 'credit_limit' => 'float', 'promise_on' => 'date', 'contact_on' => 'date', 'auto_remind' => 'boolean', 'reminded_at' => 'datetime'];

    public const GROUPS = ['person' => 'সাধারণ ক্রেতা', 'school' => 'স্কুল / কলেজ', 'library' => 'পাঠাগার', 'shop' => 'দোকান', 'office' => 'অফিস / সংগঠন'];
}
