<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** A price for a kind of buyer (library, wholesaler, agent): a discount off the printed price. */
class PriceTier extends Model
{
    protected $fillable = ['name', 'discount_percent', 'min_qty', 'note', 'is_active', 'sort'];

    protected $casts = ['discount_percent' => 'float', 'min_qty' => 'integer', 'is_active' => 'boolean', 'sort' => 'integer'];

    /** Active tiers in order, for the bill form. Empty before the migration has run. */
    public static function forForms(): Collection
    {
        if (!Schema::hasTable('price_tiers')) {
            return collect();
        }

        return static::where('is_active', true)->orderBy('sort')->orderBy('discount_percent')->get(['id', 'name', 'discount_percent', 'min_qty']);
    }

    /** The tier an admin has given this buyer, if it is switched on. */
    public static function of(?User $user): ?self
    {
        return $user?->price_tier_id ? rescue(fn () => static::where('is_active', true)->find($user->price_tier_id), null, false) : null;
    }

    /** The unit price for a printed price, rounded to the poisha. */
    public function priceFor(float $listPrice): float
    {
        return round($listPrice * (1 - $this->discount_percent / 100), 2);
    }
}
