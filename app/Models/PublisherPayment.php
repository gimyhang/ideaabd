<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Publisher\Models\Publisher;
use App\Models\User;

class PublisherPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_id',
        'publisher_id',
        'vendor_name',
        'payment_no',
        'payment_date',
        'amount',
        'payment_method',
        'transaction_ref',
        'note',
        'recorded_by',
        'batch_no',      // rows of one payout share it
        'submit_key',    // the form it came from
        'attachment',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount'       => 'decimal:2',
    ];

    public function getPartyNameAttribute(): string
    {
        if (!empty($this->vendor_name)) return $this->vendor_name;
        if ($this->purchase && !empty($this->purchase->party_name)) return $this->purchase->party_name;
        return $this->publisher->name ?? '—';
    }

    public function purchase()
    {
        return $this->belongsTo(PublisherPurchase::class, 'purchase_id');
    }

    public function publisher()
    {
        return $this->belongsTo(Publisher::class, 'publisher_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public static function paymentMethods(): array
    {
        return [
            'cash'     => 'নগদ টাকা',
            'bank'     => 'ব্যাংক',
            'bkash'    => 'বিকাশ',
            'nagad'    => 'নগদ অ্যাপ (Nagad)',
            'rocket'   => 'রকেট',
            'cheque'   => 'চেক',
            'other'    => 'অন্যান্য',
        ];
    }

    public static function nextPaymentNo(): string
    {
        do {
            $candidate = 'PAY-' . date('Ymd') . '-' . random_int(100000, 999999);
        } while (static::query()->where('payment_no', $candidate)->exists());

        return $candidate;
    }
}
