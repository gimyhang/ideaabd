<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The filters of the online-order list; the CSV export uses the same ones, so it holds what the page showed. */
final class OrderFilters
{
    public const AREAS = ['dhaka' => 'ঢাকা সিটি', 'dhaka_sub' => 'ঢাকার আশপাশ', 'outside' => 'ঢাকার বাইরে'];

    public const KINDS = ['book' => 'বই', 'ebook' => 'ই-বুক', 'electronics' => 'ইলেকট্রনিক্স', 'stationery' => 'স্টেশনারি', 'appliance' => 'যন্ত্রপাতি', 'grocery' => 'গ্রোসারি'];

    private const MFS = ['bkash', 'nagad', 'rocket', 'cellfin', 'upay'];

    /** @param string[] $tokens search words */
    public static function apply(Builder $q, Request $r, array $tokens): Builder
    {
        $get = fn (string $k) => $r->string($k)->trim()->value();
        $received = SchemaCache::hasColumn('orders', 'paid_amount') ? 'COALESCE(paid_amount, 0)' : '0';
        foreach ($tokens as $token) {
            $like = '%' . ltrim($token, '#') . '%';
            $q->where(function ($w) use ($like) {
                foreach (['order_number', 'customer_name', 'customer_phone', 'payment_phone', 'transaction_id', 'payment_id', 'gift_recipient_name', 'customer_address', 'tracking_code', 'items'] as $column) {
                    $w->orWhere($column, 'like', $like);
                }
                $w->orWhereHas('book', fn ($b) => $b->where('title', 'like', $like));
            });
        }
        $status = $get('status');
        $payment = $get('payment');
        $when = $get('date_filter');
        $kind = $get('kind');

        return $q
            ->when($status === 'trash', fn ($x) => $x->onlyTrashed())
            ->when($status === 'return', fn ($x) => $x->where('return_status', 'asked'))
            ->when(! in_array($status, ['', 'all', 'trash', 'return'], true), fn ($x) => $x->where('status', $status))
            ->when(ctype_digit($get('customer')), fn ($x) => $x->where('user_id', (int) $get('customer')))
            ->when($payment === 'paid', fn ($x) => $x->where('payment_status', 'paid'))
            ->when($payment === 'refunded', fn ($x) => $x->where('payment_status', 'refunded'))
            ->when($payment === 'partial', fn ($x) => $x->whereNotIn('payment_status', ['paid', 'refunded'])->whereRaw("{$received} > 0"))
            ->when($payment === 'due', fn ($x) => $x->counted()->where('payment_status', '!=', 'paid')->whereRaw("{$received} <= 0"))
            ->when($payment === 'verify', fn ($x) => $x->counted()->where('payment_status', '!=', 'paid')->whereRaw("{$received} <= 0")
                ->whereIn('payment_method', [...self::MFS, 'bank'])->whereNotNull('transaction_id')->where('transaction_id', '!=', ''))
            ->when($when === 'today', fn ($x) => $x->whereDate('created_at', today()))
            ->when($when === 'this_week', fn ($x) => $x->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]))
            ->when($when === 'this_month', fn ($x) => $x->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]))
            ->when(self::day($get('from')), fn ($x, $d) => $x->whereDate('created_at', '>=', $d))
            ->when(self::day($get('to')), fn ($x, $d) => $x->whereDate('created_at', '<=', $d))
            ->when(isset(self::AREAS[$get('area')]), fn ($x) => $x->where('district', $get('area')))
            ->when(isset(self::KINDS[$kind]), fn ($x) => $x->where(function ($w) use ($kind) {
                // MySQL writes a space after the colon in a JSON column, SQLite keeps the text as it came
                $w->where('items', 'like', '%"kind":"' . $kind . '"%')->orWhere('items', 'like', '%"kind": "' . $kind . '"%');
                if (in_array($kind, ['book', 'ebook'], true)) {
                    $w->orWhere('items', 'like', '%"type":"' . $kind . '"%')->orWhere('items', 'like', '%"type": "' . $kind . '"%');
                }
                if ($kind === 'book') {
                    $w->orWhere(fn ($o) => $o->whereNull('items')->whereNotNull('book_id'));
                }
            }));
    }

    /** Is anything besides the status tab chosen? */
    public static function active(Request $r): bool
    {
        return collect(['search', 'payment', 'date_filter', 'from', 'to', 'area', 'kind', 'customer'])->contains(fn ($k) => $r->filled($k));
    }

    private static function day(string $v): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }
}
