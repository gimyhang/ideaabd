<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bill extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'bill_no',
        'type',
        'subject',
        'reference_no',
        'seller_id',
        'customer_id',
        'customer_name',
        'customer_org',
        'customer_designation',
        'customer_phone',
        'customer_email',
        'customer_address',
        'items',
        'subtotal',
        'discount',
        'tax',
        'total',
        'paid_amount',
        'due_amount',
        'bill_date',
        'payment_method',
        'payment_status',
        'notes',
        'terms_conditions',
    ];

    protected $casts = [
        'seller_id'   => 'integer',   // ownership checks compare it strictly with auth()->id()
        'items'       => 'array',
        'bill_date'   => 'date',
        'subtotal'    => 'decimal:2',
        'discount'    => 'decimal:2',
        'tax'         => 'decimal:2',
        'total'       => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_amount'  => 'decimal:2',
    ];

    /** Invoices only: a challan is a delivery note and a quotation is an offer, neither is money earned. */
    public function scopeSales($query)
    {
        return $query->where(fn ($q) => $q->where('type', 'invoice')->orWhereNull('type'));
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();   // the name stays on the record after the account is deleted
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'challan'   => 'Challan',
            'quotation' => 'Quotation',
            default     => 'Invoice',
        };
    }

    public function getTypeBadgeClassAttribute(): string
    {
        return match ($this->type) {
            'challan'   => 'bg-info-subtle text-info border-info-subtle',
            'quotation' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
            default     => 'bg-primary-subtle text-primary border-primary-subtle',
        };
    }

    protected static function booted(): void
    {
        static::creating(function (self $bill) {
            if (empty($bill->bill_no)) {
                $prefix = match($bill->type) {
                    'challan'   => 'CH',
                    'quotation' => 'QUO',
                    default     => 'BILL',
                };
                // 6 random characters, checked against every bill (deleted ones too) so two bills can never share a number
                do {
                    $number = $prefix . '-' . date('Ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(6));
                } while (static::withTrashed()->where('bill_no', $number)->exists());
                $bill->bill_no = $number;
            }
            if (empty($bill->bill_date)) {
                $bill->bill_date = now();
            }
        });
    }
}
