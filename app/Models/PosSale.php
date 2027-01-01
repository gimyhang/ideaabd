<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSale extends Model
{
    protected $fillable = [
        'register_id',
        'receipt_no',
        'cashier_id',
        'seller_id',
        'customer_name',
        'customer_phone',
        'subtotal',
        'discount',
        'discount_percent',
        'total',
        'paid_cash',
        'paid_online',
        'tendered_amount',
        'change_amount',
        'payment_method',
        'trx_id',
        'items_json',
        'notes',
        'status',
        'voided_by',
        'voided_at',
        'void_reason',
        'client_uid',
        'is_preorder',
        'expected_on',
        'delivered_on',
        'exchange_of',
        'online_ok_at',   // the bKash, Nagad or card money was found in the account
        'online_ok_by',
    ];

    protected $casts = [
        'subtotal'         => 'decimal:2',
        'discount'         => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'total'            => 'decimal:2',
        'paid_cash'        => 'decimal:2',
        'paid_online'      => 'decimal:2',
        'tendered_amount'  => 'decimal:2',
        'change_amount'    => 'decimal:2',
        'items_json'       => 'array',
        'voided_at'        => 'datetime',
        'online_ok_at'     => 'datetime',
        'is_preorder'      => 'boolean',
    ];

    /** Separates what the cashier wrote from what the system noted beside it. */
    public const SYSTEM_NOTE = "\n[";

    public function register(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'register_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /** The representative who made the sale; empty for the office's own. */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();
    }

    /** Counter sales that stand and belong to a seller (anyone's, without an id), sold from one day to another. */
    public static function ofSellers(?int $sellerId, ?string $from = null, ?string $to = null)
    {
        return static::query()->where('status', '<>', 'voided')
            // before the database update nobody's sale is a seller's
            ->when(\App\Support\PosTerminal::sellersReady(), fn ($q) => $sellerId ? $q->where('seller_id', $sellerId) : $q->whereNotNull('seller_id'), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<', \Illuminate\Support\Carbon::parse($to)->addDay()->toDateString()));
    }

    /** A seller's own counter bills: in their name, or rung up by them with nobody's name on it. */
    public function scopeMine($q, int $id): void
    {
        $ready = \App\Support\PosTerminal::sellersReady();
        $q->where(fn ($w) => $ready
            ? $w->where('seller_id', $id)->orWhere(fn ($n) => $n->whereNull('seller_id')->where('cashier_id', $id))
            : $w->where('cashier_id', $id));
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** The customer's name when one was given, else null. */
    public function customer(): ?string
    {
        $name = trim((string) $this->customer_name);

        return $name === '' || preg_match('/^(Walk-in|ও(\x{09DF}|\x{09AF}\x{09BC})াক-ইন)/iu', $name) ? null : $name;
    }

    /** The cashier's own note, without what the system added. */
    public function note(): ?string
    {
        $note = trim(explode(self::SYSTEM_NOTE, "\n" . $this->notes, 2)[0]);

        return $note === '' || str_starts_with($note, 'অফলাইন বিল, পাঠানো') ? null : $note;
    }

    public function isVoided(): bool
    {
        return $this->status === 'voided';
    }

    public function totalItemCount(): int
    {
        if (empty($this->items_json) || !is_array($this->items_json)) {
            return 0;
        }

        return array_sum(array_column($this->items_json, 'quantity'));
    }
}
