<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\SellerCustomer;
use Illuminate\Support\Facades\DB;

/** The customers of a seller: the bills say who they are, seller_customers keeps what is known about them. */
final class SellerCustomers
{
    public static function ready(): bool
    {
        return SchemaCache::has('seller_customers');
    }

    public static function key(?string $phone, ?string $name): string
    {
        return mb_substr(trim((string) $phone) !== '' ? trim((string) $phone) : trim((string) $name), 0, 191);
    }

    /** One form for a phone number, as the bills keep it. */
    public static function phone(?string $phone): ?string
    {
        return preg_replace('/^(?:\+?88)(?=01\d{9}$)/', '', preg_replace('/[\s\-()]+/', '', Bn::latin((string) $phone))) ?: null;
    }

    /** The sales to one customer. */
    public static function bills(int $sellerId, string $key)
    {
        return Bill::sales()->where('seller_id', $sellerId)->where(fn ($q) => $q->where('customer_phone', $key)
            ->orWhere(fn ($w) => $w->where('customer_name', $key)->where(fn ($p) => $p->whereNull('customer_phone')->orWhere('customer_phone', ''))));
    }

    public static function find(int $sellerId, string $key): ?SellerCustomer
    {
        return self::ready() && $key !== '' ? SellerCustomer::where('seller_id', $sellerId)->where('ckey', $key)->first() : null;
    }

    public static function due(int $sellerId, string $key, ?int $without = null): float
    {
        return $key === '' ? 0.0 : (float) self::bills($sellerId, $key)->when($without, fn ($q) => $q->where('id', '<>', $without))->sum('due_amount');
    }

    /** The most this customer may owe, or null when there is no limit. */
    public static function limit(int $sellerId, string $key): ?float
    {
        $limit = self::find($sellerId, $key)?->credit_limit ?? SellerRules::get($sellerId, 'credit_limit');

        return is_numeric($limit) ? (float) $limit : null;
    }

    /** @return array{earned:int, used:int, left:int, value:float} */
    public static function points(int $sellerId, string $key): array
    {
        $rules = SellerRules::of($sellerId);
        $rate = (float) $rules['points_per_100'];
        $sum = $key === '' || $rate <= 0 ? null : self::bills($sellerId, $key)->toBase()->selectRaw('COALESCE(SUM(paid_amount), 0) AS paid, COALESCE(SUM(points_used), 0) AS used')->first();
        $earned = (int) floor((float) ($sum->paid ?? 0) / 100 * $rate);
        $used = (int) ($sum->used ?? 0);

        return ['earned' => $earned, 'used' => $used, 'left' => max(0, $earned - $used), 'value' => (float) $rules['point_value']];
    }

    /** Puts everything of one customer under another. Money and stock do not change, only whose bills they are. */
    public static function merge(int $sellerId, string $from, string $to): int
    {
        return DB::transaction(function () use ($sellerId, $from, $to) {
            $target = self::find($sellerId, $to);
            $last = self::bills($sellerId, $to)->latest('id')->first(['customer_name', 'customer_phone', 'customer_org']);
            $name = $target?->name ?: $last?->customer_name ?: $to;
            $phone = $target?->phone ?: $last?->customer_phone;
            $moved = Bill::withTrashed()->where('seller_id', $sellerId)->where(fn ($q) => $q->where('customer_phone', $from)
                ->orWhere(fn ($w) => $w->where('customer_name', $from)->where(fn ($p) => $p->whereNull('customer_phone')->orWhere('customer_phone', ''))))
                ->toBase()->update(['customer_name' => $name, 'customer_phone' => $phone]);
            if ($old = self::find($sellerId, $from)) {
                $target ??= new SellerCustomer(['seller_id' => $sellerId, 'ckey' => $to, 'name' => $name, 'phone' => $phone]);
                foreach (['org', 'area', 'address', 'credit_limit', 'promise_on', 'contact_on'] as $field) {
                    $target->{$field} ??= $old->{$field};
                }
                $target->note = trim($target->note . "\n" . $old->note) ?: null;
                $target->save();
                $old->delete();
            }

            return $moved;
        });
    }
}
