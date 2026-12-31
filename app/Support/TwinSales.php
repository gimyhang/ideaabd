<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\IdeaInvoice;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sales that seem to be in the books twice: a bill copied to get a second print, a challan written beside its bill, or a
 * bill typed by hand for an online order. Only pointed out; which one goes is the administrator's to say.
 */
final class TwinSales
{
    /** two papers of one sale are written close together */
    private const DAYS = 30;

    /** @return Collection<int, array{why: string, amount: float, papers: list<array{no: string, kind: string, date: string, paid: float, url: string}>}> */
    public static function find(int $limit = 50): Collection
    {
        $books = IdeaInvoice::whereIn('type', ['invoice', 'challan'])->where('grand_total', '>', 0)->latest('id')->limit(3000)
            ->get(['id', 'invoice_no', 'type', 'reference_no', 'customer_name', 'customer_phone', 'items', 'grand_total', 'previous_due', 'paid_amount', 'invoice_date']);
        $out = collect();
        $paper = fn (IdeaInvoice $i) => ['no' => (string) $i->invoice_no, 'kind' => $i->type === 'challan' ? 'চালান' : 'বিল', 'date' => (string) $i->invoice_date?->toDateString(),
            'paid' => (float) $i->paid_amount, 'url' => route('admin.accounting.invoices.show', $i->id)];
        $own = fn (IdeaInvoice $i) => round((float) $i->grand_total - (float) $i->previous_due, 2);

        $same = $books->groupBy(fn ($i) => CustomerDues::key($i->customer_name, $i->customer_phone) . '|' . $own($i) . '|'
            . md5((string) json_encode(collect($i->items)->map(fn ($l) => [trim((string) ($l['title'] ?? '')), (float) ($l['quantity'] ?? 1)])->sort()->values())));
        foreach ($same as $group) {
            $group = $group->sortBy('invoice_date')->values();
            if ($group->count() < 2 || !$group[0]->invoice_date || $group[0]->invoice_date->diffInDays($group->last()->invoice_date) > self::DAYS) {
                continue;
            }
            $kinds = $group->pluck('type')->unique();
            $out->push(['why' => $kinds->count() > 1 ? 'একই বইয়ের বিল ও চালান দুটোই বিক্রি হিসেবে ধরা' : 'একই গ্রাহকের একই বিল একাধিকবার', 'name' => $group[0]->customer_name,
                'amount' => $own($group[0]) * ($group->count() - 1), 'papers' => $group->map($paper)->all()]);
        }

        // a hand-written bill of an online order that does not name the order
        $orders = Order::counted()->where('total_amount', '>', 0)->latest('id')->limit(3000)->get(['id', 'order_number', 'customer_phone', 'total_amount', 'paid_amount', 'payment_status', 'status', 'created_at'])
            ->groupBy(fn ($o) => PhoneNormalizer::toLocal((string) $o->customer_phone) . '|' . round((float) $o->total_amount, 2));
        $numbers = $books->pluck('reference_no')->filter()->flip();
        foreach ($books as $i) {
            $phone = PhoneNormalizer::toLocal((string) $i->customer_phone);
            foreach ($phone ? $orders->get($phone . '|' . $own($i), []) : [] as $o) {
                if ($i->reference_no === $o->order_number || $numbers->has($o->order_number) || !$i->invoice_date || abs($i->invoice_date->diffInDays(Carbon::parse($o->created_at)->startOfDay())) > self::DAYS) {
                    continue;
                }
                $out->push(['why' => 'অনলাইন অর্ডারের জন্য হাতে আলাদা বিল', 'name' => $i->customer_name, 'amount' => $own($i), 'papers' => [
                    ['no' => (string) $o->order_number, 'kind' => 'অনলাইন অর্ডার', 'date' => $o->created_at->toDateString(), 'paid' => $o->amountPaid(), 'url' => route('admin.ecommerce-orders.show', $o->id)], $paper($i)]]);
            }
        }

        return $out->sortByDesc('amount')->take($limit)->values();
    }
}
