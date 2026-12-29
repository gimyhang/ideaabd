<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Bn;
use App\Support\OrderEffects;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code', 'note', 'type', 'value', 'max_discount', 'min_order', 'starts_at', 'ends_at',
        'usage_limit', 'per_customer', 'applies_to', 'item_ids', 'customer_phone', 'is_active', 'seller_id',
    ];

    protected $casts = [
        'value' => 'float', 'max_discount' => 'float', 'min_order' => 'float',
        'starts_at' => 'datetime', 'ends_at' => 'datetime', 'item_ids' => 'array', 'is_active' => 'boolean',
    ];

    public const APPLIES = [
        'all' => 'সব কিছুতে', 'book' => 'শুধু বই', 'ebook' => 'শুধু ই-বুক', 'electronics' => 'শুধু ইলেকট্রনিকস',
        'stationery' => 'শুধু স্টেশনারি', 'appliance' => 'শুধু হোম অ্যাপ্লায়েন্স', 'grocery' => 'শুধু গ্রোসারি',
    ];

    public static function clean(?string $code): string
    {
        return mb_strtoupper(trim((string) $code));
    }

    /** Orders that hold this coupon; a cancelled or deleted order gives its use back. */
    public function uses(?string $phone = null): int
    {
        return Order::where('coupon_code', $this->code)->whereNotIn('status', OrderEffects::DEAD)
            ->when($phone, fn ($q) => $q->where('customer_phone', $phone))->count()
            + (\App\Support\SchemaCache::hasColumn('bills', 'coupon_code') ? Bill::where('coupon_code', $this->code)->when($phone, fn ($q) => $q->where('customer_phone', $phone))->count() : 0);
    }

    /**
     * @param  array<int, array{kind:string,id:int,total:float}>  $lines  kind: book, ebook or the product family
     * @return array{ok:bool, message?:string, code?:string, type?:string, rate?:float, discount?:float}
     */
    public function check(array $lines, float $subtotal, ?string $phone = null): array
    {
        $no = fn (string $why) => ['ok' => false, 'message' => $why];
        if (! $this->is_active) {
            return $no('এই কুপনটি এখন চালু নেই।');
        }
        if ($this->starts_at?->isFuture()) {
            return $no('এই কুপন ' . Bn::num($this->starts_at->format('d/m/Y')) . ' থেকে চলবে।');
        }
        if ($this->ends_at?->isPast()) {
            return $no('এই কুপনের মেয়াদ শেষ হয়ে গেছে।');
        }
        if ($this->customer_phone && $phone !== null && $phone !== $this->customer_phone) {
            return $no('এই কুপনটি অন্য একজন গ্রাহকের জন্য।');
        }
        if ($subtotal < $this->min_order) {
            return $no('এই কুপনের জন্য অন্তত ৳' . Bn::num(round($this->min_order)) . '-এর অর্ডার লাগবে।');
        }
        if ($this->usage_limit && $this->uses() >= $this->usage_limit) {
            return $no('এই কুপন সবাই মিলে শেষ করে ফেলেছেন।');
        }
        if ($this->per_customer && $phone && $this->uses($phone) >= $this->per_customer) {
            return $no('এই কুপন আপনি আগেই ব্যবহার করেছেন।');
        }
        $only = array_map('intval', $this->item_ids ?: []);
        $base = 0.0;
        foreach ($lines as $l) {
            if (($this->applies_to === 'all' || $l['kind'] === $this->applies_to) && (! $only || in_array((int) $l['id'], $only, true))) {
                $base += $l['total'];
            }
        }
        if ($base <= 0) {
            return $no('কার্টের কোনো পণ্যে এই কুপন চলে না।');
        }
        $off = $this->type === 'fixed' ? $this->value : round($base * $this->value / 100);
        if ($this->max_discount) {
            $off = min($off, $this->max_discount);
        }

        return ['ok' => true, 'code' => $this->code, 'type' => $this->type === 'fixed' ? 'fixed' : 'percent', 'rate' => $this->value, 'discount' => min($base, $off)];
    }
}
