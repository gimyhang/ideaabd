<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'order_number',
        'user_id',
        'customer_name',
        'customer_phone',
        'customer_email',
        'customer_address',
        'district',
        'thana',
        'post_code',
        'house_road',
        'is_gift',
        'gift_recipient_name',
        'gift_recipient_phone',
        'gift_recipient_address',
        'gift_message',
        'book_id',
        'items',
        'quantity',
        'unit_price',
        'shipping_cost',
        'discount_amount',
        'gift_wrap_fee',
        'total_amount',
        'payment_method',
        'payment_status',
        'paid_amount',
        'payment_id',
        'transaction_id',
        'payment_phone',
        'status',
        'courier_name',
        'tracking_code',
        'admin_notes',
        'points_earned',
        'points_used',
        'affiliate_id',
        'commission_amount',
        'seller_id',
        'cancel_reason',
        'coupon_code',
        'return_reason',
        'return_requested_at',
        'return_status',
        'delivery_slot',
    ];

    protected $casts = [
        'items' => 'array',
        'is_gift' => 'boolean',
        'quantity' => 'integer',
        'unit_price' => 'float',
        'shipping_cost' => 'float',
        'discount_amount' => 'float',
        'gift_wrap_fee' => 'float',
        'total_amount' => 'float',
        'paid_amount' => 'float',
        'points_earned' => 'integer',
        'points_used' => 'integer',
        'commission_amount' => 'float',
        'return_requested_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($order) {
            try {
                \App\Support\SellerMoney::attachSeller($order);
                \App\Support\SellerMoney::attachByCoupon($order);
            } catch (\Throwable $e) {
                report($e);   // a seller's commission must never stop a customer's order
            }
            if (empty($order->order_number)) {
                $order->order_number = static::generateOrderNumber();
            }
            if (empty($order->quantity)) {
                $order->quantity = 1;
            }
        });

        // A new order must show up for the admins straight away: refresh the bell count now and
        // email the shop once the customer's page has been sent (so checkout is not slowed down).
        static::created(function (Order $order) {
            try {
                \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');
            } catch (\Throwable) {
            }
            if (!app()->runningUnitTests()) {
                $id = $order->id;
                dispatch(function () use ($id) {
                    \App\Services\OrderAlertService::notifyAdmins($id);
                })->afterResponse();
            }
        });

        // "paid" means the whole bill was received; any other status keeps what was recorded (App\Support\OrderPayment)
        static::saving(function (Order $order) {
            if ($order->isDirty('payment_status') && $order->payment_status === 'paid' && \App\Support\SchemaCache::hasColumn('orders', 'paid_amount')) {
                $order->paid_amount = max((float) $order->paid_amount, (float) $order->total_amount);
            }
        });

        // stock, points, commission, royalty and e-book access follow the order (App\Support\OrderEffects)
        static::saved(fn (Order $order) => \App\Support\OrderEffects::sync($order));
        static::deleted(function (Order $order) {
            if (! $order->isForceDeleting()) {
                \App\Support\OrderEffects::sync($order);
                \App\Support\SellerMoney::releaseOrder($order);
            }
        });
        static::restored(function (Order $order) {
            \App\Support\OrderEffects::sync($order);
            \App\Support\SellerMoney::syncOrder($order);
        });

        static::saved(function (Order $order) {
            try {
                \App\Support\SellerMoney::syncOrder($order);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public static function generateOrderNumber(): string
    {
        $year = date('Y');
        $prefix = "IDP-{$year}-";
        $len = strlen($prefix) + 1;

        $maxSeq = (int) static::withTrashed()->where('order_number', 'like', "{$prefix}%")
            ->selectRaw("MAX(CAST(SUBSTRING(order_number, {$len}) AS UNSIGNED)) as max_seq")
            ->value('max_seq');

        $nextNumber = $maxSeq >= 1001 ? ($maxSeq + 1) : 1001;

        return $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * What was ordered, one row per item: [title, format, qty, price, type, id].
     * Orders placed before the `items` column existed are read back from the "অর্ডার আইটেম: …" note.
     *
     * @return array<int, array{title:string, format:?string, qty:int, price:?float, type:?string, id:?int}>
     */
    public function lineItems(): array
    {
        if (is_array($this->items) && $this->items !== []) {
            return array_map(fn ($i) => [
                'title'  => (string) ($i['title'] ?? 'পণ্য'),
                'format' => $i['format'] ?? null,
                'qty'    => (int) ($i['qty'] ?? 1),
                'price'  => isset($i['price']) ? (float) $i['price'] : null,
                'type'   => $i['type'] ?? null,
                'id'     => isset($i['id']) ? (int) $i['id'] : null,
            ], $this->items);
        }

        if (preg_match('/অর্ডার আইটেম:\s*([^|]+)/u', (string) $this->admin_notes, $m)) {
            $out = [];
            // Each item ends with "(xN)"; titles themselves may contain commas.
            preg_match_all('/\s*(.+?)\s*\(x(\d+)\)\s*(?:,|$)/u', trim($m[1]), $parts, PREG_SET_ORDER);
            foreach ($parts as $part) {
                $title = trim(preg_replace('/\s*\[EBOOK_ID:\d+\]/u', '', $part[1]));
                if ($title === '') {
                    continue;
                }
                $out[] = ['title' => $title, 'format' => str_contains($title, 'হার্ডকভার') ? 'hardcover' : null, 'qty' => (int) $part[2], 'price' => null, 'type' => str_contains($title, 'ই-বুক') ? 'ebook' : null, 'id' => null];
            }
            if ($out) {
                return $out;
            }
        }

        return $this->book
            ? [['title' => $this->book->title, 'format' => null, 'qty' => (int) ($this->quantity ?: 1), 'price' => (float) $this->unit_price, 'type' => 'book', 'id' => $this->book_id]]
            : [];
    }

    /** A buyer's orders: placed while signed in, or as a guest from the phone number they have since verified. */
    public function scopeOwnedBy($q, User $user)
    {
        $phone = $user->phone_verified_at ? \App\Support\PhoneNormalizer::toLocal($user->phone) : '';

        return $q->where(fn ($w) => $w->where('user_id', $user->id)
            ->when($phone !== '', fn ($x) => $x->orWhere(fn ($g) => $g->whereNull('user_id')->where('customer_phone', $phone))));
    }

    /** The buyer may call it off until the shop has started on it, as long as no money has been taken. */
    public function canBeCancelledByBuyer(): bool
    {
        return $this->status === 'pending' && in_array($this->payment_status, ['pending', 'unpaid'], true)
            && (float) $this->paid_amount <= 0 && ! $this->transaction_id;
    }

    /** Seven days after it arrived, for things that travel in a parcel. */
    public function canAskForReturn(): bool
    {
        return $this->status === 'delivered' && ! $this->return_status && $this->updated_at?->gt(now()->subDays(7))
            && collect($this->lineItems())->contains(fn ($l) => $l['type'] !== 'ebook');
    }

    public function book()
    {
        return $this->belongsTo(\Modules\Book\Models\Book::class, 'book_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** The sales representative whose customer this is. */
    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();
    }

    public function affiliate()
    {
        return $this->belongsTo(User::class, 'affiliate_id');
    }

    public function getInvoiceNoAttribute(): string
    {
        return $this->order_number ?? ('IDP-' . date('Y') . '-' . str_pad((string)$this->id, 4, '0', STR_PAD_LEFT));
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'অপেক্ষমান (Pending)',
            'processing' => 'প্রক্রিয়াধীন (Processing)',
            'confirmed' => 'নিশ্চিত (Confirmed)',
            'shipped' => 'শিপিংয়ে পাঠানো (Shipped)',
            'delivered' => 'ডেলিভারি সম্পন্ন (Delivered)',
            'cancelled' => 'বাতিল (Cancelled)',
            'returned' => 'ফেরত (Returned)',
            default => ucfirst($this->status),
        };
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'warning',
            'processing' => 'info',
            'confirmed' => 'primary',
            'shipped' => 'indigo',
            'delivered' => 'success',
            'cancelled' => 'danger',
            'returned' => 'secondary',
            default => 'light',
        };
    }

    public function getPaymentMethodLabelAttribute(): string
    {
        return match ($this->payment_method) {
            'cod' => 'ক্যাশ অন ডেলিভারি (COD)',
            'bkash' => 'বিকাশ (bKash)',
            'nagad' => 'নগদ (Nagad)',
            'rocket' => 'রকেট (Rocket)',
            'cellfin' => 'সেলফিন (Cellfin)',
            'upay' => 'উপায় (Upay)',
            'bank' => 'ব্যাংক ট্রান্সফার (Bank)',
            'card', 'sslcommerz' => 'কার্ড / অনলাইন',
            default => strtoupper($this->payment_method ?? 'COD'),
        };
    }

    public function getPaymentStatusLabelAttribute(): string
    {
        return match ($this->payment_status) {
            'paid' => 'পরিশোধিত',
            'partial' => 'আংশিক পরিশোধ',
            'unpaid', 'pending' => 'বকেয়া / প্রদেয়',
            default => ucfirst($this->payment_status),
        };
    }

    /** Money received so far (a "paid" order counts in full). */
    public function amountPaid(): float
    {
        if ($this->payment_status === 'paid') {
            return (float) $this->total_amount;
        }

        return min((float) $this->total_amount, max(0.0, (float) ($this->paid_amount ?? 0)));
    }

    public function amountDue(): float
    {
        return max(0.0, round((float) $this->total_amount - $this->amountPaid(), 2));
    }

    /** Short Bengali word for the order list. */
    public function statusWord(): string
    {
        return \App\Support\OrderPayment::STATUS_WORDS[$this->status] ?? (string) $this->status;
    }

    public function getDistrictLabelAttribute(): string
    {
        return match ($this->district) {
            'dhaka' => 'ঢাকা সিটি',
            'dhaka_sub' => 'ঢাকা উপশহর / সাভার / গাজীপুর',
            'outside' => 'ঢাকার বাইরে সমগ্র বাংলাদেশ',
            default => $this->district ?? 'নির্দিষ্ট নয়',
        };
    }

    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->house_road,
            $this->customer_address,
            $this->thana ? "থানা/উপজেলা: {$this->thana}" : null,
            $this->post_code ? "পোস্ট: {$this->post_code}" : null,
            $this->district_label,
        ]);

        return implode(', ', $parts);
    }
}
