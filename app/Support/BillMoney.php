<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Bill;
use App\Models\BillLog;
use App\Models\IdeaInvoice;
use App\Models\Order;
use App\Models\SellerCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Money received on a seller's bill, written the same way from the bill, the seller pages and the accounting page. */
final class BillMoney
{
    /**
     * @param array{amount?: float|string|null, method?: string|null, paid_on?: mixed, note?: string|null} $data without an amount: all that is due
     * @return float what was added; zero when nothing was due
     */
    public static function receive(Bill $bill, array $data = [], string $by = ''): float
    {
        return DB::transaction(function () use ($bill, $data, $by) {
            $bill = Bill::lockForUpdate()->findOrFail($bill->id);   // two clicks must not record it twice
            if (! $bill->isSale()) {
                throw ValidationException::withMessages(['amount' => "{$bill->type_label} #{$bill->bill_no} বিল নয়, তাই এতে পেমেন্ট নেওয়া যায় না।"]);
            }
            $due = round((float) $bill->total - (float) $bill->paid_amount, 2);
            if ($due <= 0) {
                return 0.0;
            }
            $amount = round((float) ($data['amount'] ?? $due), 2);
            if ($amount > $due) {
                throw ValidationException::withMessages(['amount' => 'বাকি আছে মাত্র ৳' . number_format($due, 2) . '।']);
            }
            $day = Carbon::parse($data['paid_on'] ?? now())->startOfDay();
            if ($bill->bill_date && $day->lt($bill->bill_date->copy()->startOfDay())) {
                throw ValidationException::withMessages(['paid_on' => 'পেমেন্টের তারিখ বিলের আগের হতে পারে না।']);
            }
            if (SellerLedger::closed($day->format('Y-m'))) {
                throw ValidationException::withMessages(['paid_on' => 'এই মাসের হিসাব বন্ধ।']);
            }
            $method = self::method($data['method'] ?? ($bill->payment_method ?: 'cash'));
            $bill->payment = ['method' => $method, 'paid_on' => $day, 'note' => $data['note'] ?? null];
            $paid = round((float) $bill->paid_amount + $amount, 2);
            $bill->update(['paid_amount' => $paid] + self::settled($paid, (float) $bill->total));
            BillLog::add($bill, 'paid', '৳' . number_format($amount, 2) . ' · ' . SellerCollection::METHODS[$method] . ' · ' . $day->format('d M Y') . $by);

            return $amount;
        });
    }

    /** The way of paying as the seller pages write it, from whatever another page calls it. */
    public static function method(?string $name): string
    {
        $name = strtolower(trim((string) $name));
        foreach (['bkash' => 'bkash', 'বিকাশ' => 'bkash', 'nagad' => 'nagad', 'card' => 'card', 'কার্ড' => 'card', 'bank' => 'bank', 'cheque' => 'bank', 'check' => 'bank', 'ব্যাংক' => 'bank'] as $word => $key) {
            if (str_contains($name, $word)) {
                return $key;
            }
        }

        return isset(SellerCollection::METHODS[$name]) ? $name : 'cash';
    }

    /** What is due and the word for it. */
    public static function settled(float $paid, float $total): array
    {
        $due = max(0.0, round($total - $paid, 2));

        return ['due_amount' => $due, 'payment_status' => $due < 0.005 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')];
    }

    /** Why a bill with this reference would count the same sale a second time, or null. */
    public static function alreadyCounted(?string $reference): ?string
    {
        $reference = trim((string) $reference);
        if ($reference === '') {
            return null;
        }
        if (SchemaCache::has('orders') && Order::counted()->where('order_number', ltrim($reference, '# '))->exists()) {
            return "{$reference} একটি অনলাইন অর্ডার, এর বিক্রি আগেই হিসাবে আছে। আলাদা বিল করলে একই টাকা দুবার ধরা হবে। শুধু কাগজ লাগলে চালান করুন।";
        }
        if (SchemaCache::has('idea_invoices') && IdeaInvoice::whereIn('type', ['invoice', 'challan'])->where('invoice_no', ltrim($reference, '# '))->exists()) {
            return "{$reference} নম্বরের বিল অফিসের হিসাবে আগেই আছে। আলাদা বিল করলে একই টাকা দুবার ধরা হবে।";
        }

        if (SchemaCache::has('pos_sales') && \App\Models\PosSale::where('status', '<>', 'voided')->where('receipt_no', ltrim($reference, '# '))->exists()) {
            return "{$reference} কাউন্টারের বিল, এর বিক্রি আগেই হিসাবে আছে। আলাদা বিল করলে একই টাকা দুবার ধরা হবে।";
        }

        return null;
    }
}
