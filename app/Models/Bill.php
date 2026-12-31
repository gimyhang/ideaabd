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
        'special_discount_type',
        'special_discount_value',
        'created_by',
        'client_uid',
        'source_bill_id',
        'fair_id',
        'coupon_code',
        'points_used',
        'allowed_off',
        'is_preorder',
        'expected_on',
        'delivered_on',
    ];

    /** How the money being recorded by the next save came in: method, paid_on, note. Not a column. */
    public array $payment = [];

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
        'allowed_off' => 'float',
        'points_used' => 'integer',
        'stock_taken' => 'array',
        'verified_at' => 'datetime',
        'is_preorder' => 'boolean',
        'expected_on' => 'date',
        'delivered_on' => 'date',
    ];

    /** Invoices only: a challan is a delivery note and a quotation is an offer, neither is money earned. */
    public function scopeSales($query)
    {
        return $query->where(fn ($q) => $q->where('type', 'invoice')->orWhereNull('type'));
    }

    /** Sales that are in no other book: a bill written for an online order, or for an office invoice, is that one's sale. */
    public function scopeOnce($query)
    {
        $query->sales();
        $other = fn ($numbers) => $query->where(fn ($q) => $q->whereNull('bills.reference_no')->orWhere('bills.reference_no', '')->orWhereNotIn('bills.reference_no', $numbers));
        if (\App\Support\SchemaCache::has('orders')) {
            $other(Order::counted()->whereNotNull('order_number')->select('order_number'));
        }
        if (\App\Support\SchemaCache::has('idea_invoices')) {
            $other(IdeaInvoice::whereIn('type', ['invoice', 'challan'])->whereNotNull('invoice_no')->select('invoice_no'));
        }

        return $query;
    }

    public function isSale(): bool
    {
        return in_array($this->type, [null, '', 'invoice'], true);
    }

    /** Bills dated from one day to another, both included. */
    public function scopeDated($query, string $from, string $to)
    {
        // the day after with "<": SQLite keeps a time on the date, MySQL does not
        return $query->where('bill_date', '>=', $from)->where('bill_date', '<', \Illuminate\Support\Carbon::parse($to)->addDay()->toDateString());
    }

    public function scopeInMonth($query, string $month)
    {
        return $query->dated($month . '-01', \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString());
    }

    /** The part of the total that is not VAT: commission is not paid on VAT. */
    public function netShare(): float
    {
        $total = (float) $this->total;

        return $total > 0 ? max(0.0, ($total - (float) $this->tax) / $total) : 1.0;
    }

    public function collections(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SellerCollection::class)->where('kind', 'payment');
    }

    public function returns(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BillReturn::class);
    }

    public function logs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BillLog::class);
    }

    /**
     * Why this person may not change or delete the bill, or null when they may. The administrator is held back only by a
     * closed month; a seller also by money the office has confirmed.
     */
    public function lockedFor(User $user, bool $delete = false): ?string
    {
        if (\App\Support\SellerLedger::closed((string) $this->bill_date?->format('Y-m')) || ($this->commission_month && \App\Support\SellerLedger::closed($this->commission_month))) {
            return 'এই মাসের হিসাব বন্ধ করা হয়েছে।';
        }
        if ($user->isAdmin() || !$this->isSale()) {
            return null;
        }
        if ($this->verified_at || (\App\Support\SellerMoney::ready() && $this->collections()->whereNotNull('confirmed_at')->exists())) {
            return 'অফিস এই বিল যাচাই করেছে। এখন শুধু অ্যাডমিন বদলাতে পারেন।';
        }
        if ($delete && (float) $this->paid_amount > 0) {
            return 'এই বিলে টাকা নেওয়া হয়েছে। আগে পেমেন্ট বাতিল করুন, অথবা অ্যাডমিনকে জানান।';
        }

        if (!\App\Support\SellerRules::may($user, $delete ? 'delete' : 'edit')) {
            return $delete ? 'বিল মোছার অনুমতি অ্যাডমিন আপনার জন্য বন্ধ রেখেছেন।' : 'বিল বদলানোর অনুমতি অ্যাডমিন আপনার জন্য বন্ধ রেখেছেন।';
        }

        return null;
    }

    /** The page the customer opens without an account. The address cannot be guessed. */
    public function publicUrl(): string
    {
        if (!$this->public_token) {
            $this->forceFill(['public_token' => \Illuminate\Support\Str::random(40)])->saveQuietly();
        }

        return route('bill.public', $this->public_token);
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

        // money lines, stock and commission follow the bill, whoever changes it
        static::saved(fn (self $bill) => \App\Support\SellerMoney::syncBill($bill, $bill->getOriginal('id') === null ? null : (float) $bill->getOriginal('total')));
        static::deleted(fn (self $bill) => \App\Support\SellerMoney::syncBill($bill, (float) $bill->total));
    }
}
