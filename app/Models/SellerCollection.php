<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One amount of money a seller brought in: on what day, how, and whether the office has it yet. Commission is counted
 * on confirmed lines, in commission_month. App\Support\SellerMoney is the only writer.
 *
 * kinds: payment (on a bill), order (an online order), pos (a sale at the shop's counter), and for months that are already closed: sale_drop (the sale
 * figure went down) and sales_back (commission on the sale is taken back).
 */
class SellerCollection extends Model
{
    public const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'card' => 'Card', 'bank' => 'Bank'];

    /** The same on the screen; the printed bill keeps the English names. */
    public const WORDS = ['cash' => 'নগদ টাকা', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ (Nagad)', 'card' => 'কার্ড', 'bank' => 'ব্যাংক'];

    protected $fillable = ['seller_id', 'bill_id', 'order_id', 'pos_sale_id', 'kind', 'method', 'amount', 'paid_on', 'note', 'confirmed_at',
        'confirmed_by', 'commission_month', 'created_by'];

    protected $casts = ['seller_id' => 'integer', 'bill_id' => 'integer', 'order_id' => 'integer', 'pos_sale_id' => 'integer', 'amount' => 'float',
        'paid_on' => 'date', 'confirmed_at' => 'datetime'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopePayments($query)
    {
        return $query->where('kind', 'payment');
    }

    public function scopeCash($query)
    {
        return $query->where(fn ($q) => $q->where('method', 'cash')->orWhereNull('method'));
    }

    /** Money received from one day to another, both included. */
    public function scopeBetween($query, string $from, string $to)
    {
        // the day after with "<": SQLite keeps a time on the date, MySQL does not
        return $query->where('paid_on', '>=', $from)->where('paid_on', '<', \Illuminate\Support\Carbon::parse($to)->addDay()->toDateString());
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->method ?: 'cash'] ?? ucfirst((string) $this->method);
    }
}
