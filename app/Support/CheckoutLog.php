<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use App\Models\OrderAttempt;
use App\Services\OrderAlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Orders that did not go through, so the shop can call the buyer back. One line per phone number and half day: trying
 * five times is one lost order, not five. Kept for 60 days. Writing it never disturbs the buyer's own answer.
 */
final class CheckoutLog
{
    private const KEEP_DAYS = 60;

    public static function ready(): bool
    {
        return SchemaCache::has('order_attempts');
    }

    /** $broken: the site failed, not the buyer's form. The shop is told at once. */
    public static function refused(Request $request, string $reason, bool $broken = false): void
    {
        rescue(function () use ($request, $reason, $broken) {
            if ($broken && Cache::add('checkout:broken-told', 1, 1800)) {
                OrderAlertService::tellShop('সাইটে অর্ডার হচ্ছে না', "একজন ক্রেতা অর্ডার করতে গিয়ে আটকে গেছেন।\nকারণ: {$reason}\nফোন: " . self::text($request, 'customer_phone', 30), route('admin.ecommerce-orders'));
            }
            $phone = preg_replace('/[^\d+]/', '', self::text($request, 'customer_phone', 30));
            if (! self::ready() || (strlen($phone) < 7 && ! $request->user())) {
                return;     // nobody to call back
            }
            $row = OrderAttempt::open()->where('updated_at', '>=', now()->subHours(12))
                ->when($phone !== '', fn ($q) => $q->where('phone', $phone), fn ($q) => $q->where('user_id', $request->user()->id))->latest('id')->first() ?? new OrderAttempt;
            $row->fill([
                'phone' => $phone ?: null, 'name' => self::text($request, 'customer_name', 255) ?: null, 'address' => self::text($request, 'customer_address', 500) ?: null,
                'area' => self::text($request, 'district', 20) ?: null, 'method' => self::text($request, 'payment_method', 20) ?: null,
                'items' => self::items($request->input('cart_items')), 'reason' => mb_substr($reason, 0, 500), 'user_id' => $request->user()?->id, 'tries' => $row->exists ? $row->tries + 1 : 1,
            ])->save();
            if (random_int(1, 50) === 1) {
                OrderAttempt::where('updated_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
            }
        }, null, true);
    }

    /** They got through in the end: nobody has to call. */
    public static function solved(Order $order): void
    {
        rescue(fn () => ! self::ready() ?: OrderAttempt::open()->where(fn ($q) => $q->where('phone', $order->customer_phone)
            ->when($order->user_id, fn ($x) => $x->orWhere('user_id', $order->user_id)))->update(['order_id' => $order->id, 'handled_at' => now()]), null, true);
    }

    public static function waiting(): int
    {
        return self::ready() ? (int) rescue(fn () => OrderAttempt::open()->count(), 0, false) : 0;
    }

    private static function text(Request $request, string $key, int $max): string
    {
        $v = $request->input($key);

        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }

    /** @return array<int, array{title: string, qty: int}> */
    private static function items(mixed $json): array
    {
        $items = is_string($json) && strlen($json) < 200000 ? json_decode($json, true) : null;

        return array_values(array_map(fn ($i) => ['title' => mb_substr(is_scalar($i['title'] ?? null) ? (string) $i['title'] : '?', 0, 120), 'qty' => max(1, min(999, (int) (is_scalar($q = $i['qty'] ?? $i['quantity'] ?? 1) ? $q : 1)))],
            array_slice(array_filter(is_array($items) ? $items : [], 'is_array'), 0, 20)));
    }
}
