<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One payment of salary or commission to a seller, for one month. */
class SellerPayout extends Model
{
    public const METHODS = ['cash' => 'ক্যাশ', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ (Nagad)', 'bank' => 'ব্যাংক'];

    protected $fillable = [
        'user_id', 'seller_name', 'month', 'amount', 'earned', 'method', 'reference', 'note', 'paid_on',
        'created_by', 'client_uid', 'receipt_code', 'voided_at', 'voided_by', 'void_reason',
    ];

    protected $casts = [
        'user_id'   => 'integer',
        'amount'    => 'float',
        'earned'    => 'float',
        'paid_on'   => 'date',
        'voided_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();   // the name stays on the record after the account is deleted
    }

    /** Who wrote it down. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function scopeLive($query)
    {
        return $query->whereNull('voided_at');
    }

    /** SEL-…; receipts printed before that keep their PAY-… number (employees' slips begin with PAY- too). */
    public function getReceiptNoAttribute(): string
    {
        return $this->receipt_code ?: 'PAY-' . str_replace('-', '', $this->month) . '-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
