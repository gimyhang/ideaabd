<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Books left with a shop on consignment (see the migration for the flow). */
class Consignment extends Model
{
    protected $fillable = ['consignment_no', 'party_name', 'party_phone', 'party_address', 'sent_date', 'commission_percent', 'status', 'note', 'created_by'];

    protected $casts = ['sent_date' => 'date', 'commission_percent' => 'float'];

    public function items(): HasMany
    {
        return $this->hasMany(ConsignmentItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ConsignmentEvent::class)->latest('event_date')->latest('id');
    }

    /** CSG-20261213-001 */
    public static function nextNumber(): string
    {
        $base = 'CSG-' . now()->format('Ymd') . '-';
        $last = static::where('consignment_no', 'like', $base . '%')->pluck('consignment_no')
            ->map(fn ($n) => (int) substr($n, strlen($base)))->max() ?? 0;

        return $base . str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    /** What the shop pays for one copy: list price less the commission. */
    public function netPrice(float $unitPrice): float
    {
        return round($unitPrice * (1 - $this->commission_percent / 100), 2);
    }

    /** Copies still with the shop, their value at list price, and what was billed so far. */
    public function summary(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $sent = $items->sum('qty_sent');
        $sold = $items->sum('qty_sold');
        $returned = $items->sum('qty_returned');
        $left = $items->sum(fn ($i) => $i->left());

        return [
            'sent' => $sent, 'sold' => $sold, 'returned' => $returned, 'left' => $left,
            'left_value' => round($items->sum(fn ($i) => $i->left() * (float) $i->unit_price), 2),
            'sold_net' => round($items->sum(fn ($i) => $i->qty_sold * $this->netPrice((float) $i->unit_price)), 2),
        ];
    }
}
