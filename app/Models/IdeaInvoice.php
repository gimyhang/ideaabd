<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class IdeaInvoice extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'invoice_no',
        'access_token',
        'type',
        'proposal_status',
        'sales_category',
        'subject',
        'reference_no',
        'customer_name',
        'customer_designation',
        'customer_org',
        'customer_email',
        'customer_phone',
        'customer_address',
        'invoice_date',
        'due_date',
        'valid_until',
        'items',
        'subtotal',
        'discount',
        'tax',
        'tax_meta',
        'previous_due',
        'grand_total',
        'paid_amount',
        'due_amount',
        'payment_method',
        'installment_count',
        'installment_notes',
        'stock_tracked',
        'price_tier_id',
        'stock_moves',
        'payment_status',
        'notes',
        'terms_conditions',
        'emailed_at',
        'email_logs',
        'created_by',
        'is_preorder',
        'expected_on',
        'delivered_on',
    ];

    /** First line of the printed note, matching how VAT/Tax was applied on this document. */
    public function getVatNoteAttribute(): string
    {
        $m = $this->tax_meta ?? null;
        $custom = trim((string) ($m['note'] ?? ''));
        if ($custom !== '') {
            return $custom;
        }
        $mode = $m['mode'] ?? ((float) $this->tax > 0 ? 'manual' : 'none');

        return self::autoVatNote($mode, (float) ($m['vat_rate'] ?? 0), (float) ($m['tax_rate'] ?? 0), (float) $this->tax);
    }

    /** Suggested note for a VAT mode. Kept in step with autoNote() in invoices/_tax.blade.php. */
    public static function autoVatNote(string $mode, float $vatRate, float $taxRate, float $amount = 0): string
    {
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $rates = collect([
            $vatRate > 0 ? 'VAT ' . $pct($vatRate) . '%' : null,
            $taxRate > 0 ? 'Tax ' . $pct($taxRate) . '%' : null,
        ])->filter()->implode(', ');

        return match (true) {
            $mode === 'inclusive' && $rates !== '' => "1. Prices are inclusive of {$rates}.",
            $mode === 'exclusive' && $rates !== '' => "1. {$rates} added as shown.",
            $mode === 'manual' && $amount > 0 => '1. VAT / Tax added as shown.',
            default => '1. VAT not included unless specified.',
        };
    }

    public function getCategoryLabelAttribute(): string
    {
        return match($this->sales_category) {
            'stationery'     => 'স্টেশনারী বিক্রয় (Stationery)',
            'printing_goods' => 'প্রিন্টিং ও সেবা (Printing Goods & Services)',
            'pvc_banner'     => 'পিভিসি ও ব্যানার প্রিন্টিং (PVC & Banner)',
            'other'          => 'অন্যান্য ও বিবিধ (Other Sales)',
            default          => 'বই বিক্রয় (Books)',
        };
    }

    public function getCategoryBadgeAttribute(): array
    {
        return match($this->sales_category) {
            'stationery'     => ['bg' => 'bg-info-subtle text-info border-info-subtle', 'label' => 'স্টেশনারী'],
            'printing_goods' => ['bg' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle', 'label' => 'প্রিন্টিং গুডস'],
            'pvc_banner'     => ['bg' => 'bg-danger-subtle text-danger border-danger-subtle', 'label' => 'পিভিসি/ব্যানার'],
            'other'          => ['bg' => 'bg-secondary-subtle text-secondary border-secondary-subtle', 'label' => 'অন্যান্য'],
            default          => ['bg' => 'bg-primary-subtle text-primary border-primary-subtle', 'label' => 'বই বিক্রয়'],
        };
    }

    protected $casts = [
        'items'        => 'array',
        'stock_tracked' => 'boolean',
        'stock_moves'  => 'array',
        'tax_meta'     => 'array',
        'email_logs'   => 'array',
        'invoice_date' => 'date',
        'due_date'     => 'date',
        'valid_until'  => 'date',
        'emailed_at'   => 'datetime',
        'is_preorder'  => 'boolean',
        'expected_on'  => 'date',
        'delivered_on' => 'date',
        'subtotal'     => 'decimal:2',
        'discount'     => 'decimal:2',
        'tax'          => 'decimal:2',
        'previous_due' => 'decimal:2',
        'grand_total'  => 'decimal:2',
        'paid_amount'  => 'decimal:2',
        'due_amount'   => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function ($invoice) {
            if (empty($invoice->access_token)) {
                $invoice->access_token = \Illuminate\Support\Str::random(32);
            }
        });
        static::saved(fn () => \App\Support\CustomerDues::forget());
        static::deleted(fn () => \App\Support\CustomerDues::forget());
    }

    public static function ensureColumnsExist(): void
    {
        try {
            if (\App\Support\SchemaCache::has('idea_invoices')) {
                $existing = array_flip( array_map('strtolower', \Illuminate\Support\Facades\Schema::getColumnListing('idea_invoices')) );
                \Illuminate\Support\Facades\Schema::table('idea_invoices', function (\Illuminate\Database\Schema\Blueprint $table) use ($existing) {
                    if (!isset($existing['due_date'])) {
                        $table->date('due_date')->nullable();
                    }
                    if (!isset($existing['tax_meta'])) {
                        $table->json('tax_meta')->nullable();
                    }
                    if (!isset($existing['installment_count'])) {
                        $table->integer('installment_count')->nullable()->default(1);
                    }
                    if (!isset($existing['installment_notes'])) {
                        $table->text('installment_notes')->nullable();
                    }
                    if (!isset($existing['customer_email'])) {
                        $table->string('customer_email', 255)->nullable();
                    }
                    if (!isset($existing['customer_designation'])) {
                        $table->string('customer_designation', 150)->nullable();
                    }
                    if (!isset($existing['access_token'])) {
                        $table->string('access_token', 64)->nullable();
                    }
                    if (!isset($existing['emailed_at'])) {
                        $table->timestamp('emailed_at')->nullable();
                    }
                    if (!isset($existing['customer_org'])) {
                        $table->string('customer_org', 255)->nullable();
                    }
                    if (!isset($existing['subject'])) {
                        $table->string('subject', 255)->nullable();
                    }
                    if (!isset($existing['reference_no'])) {
                        $table->string('reference_no', 100)->nullable();
                    }
                    if (!isset($existing['valid_until'])) {
                        $table->date('valid_until')->nullable();
                    }
                    if (!isset($existing['terms_conditions'])) {
                        $table->text('terms_conditions')->nullable();
                    }
                    if (!isset($existing['email_logs'])) {
                        $table->json('email_logs')->nullable();
                    }
                    if (!isset($existing['previous_due'])) {
                        $table->decimal('previous_due', 12, 2)->default(0)->nullable();
                    }
                });
            }
        } catch (\Throwable $e) {
            // Ignore if already added or restricted
        }
    }

    public function getPublicUrlAttribute(): string
    {
        return route('invoices.public.show', $this->ensureAccessToken());
    }

    /** The random token behind the public link; documents made before tokens existed get one now. */
    public function ensureAccessToken(): string
    {
        if (empty($this->access_token) || strlen((string) $this->access_token) < 20) {
            $this->forceFill(['access_token' => \Illuminate\Support\Str::random(32)]);
            if ($this->exists) {
                $this->saveQuietly();
            }
        }

        return (string) $this->access_token;
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'challan'   => 'ডেলিভারি চালান',
            'quotation' => 'কোটেশন / প্রফর্মা',
            'tender'    => 'দরপত্র / প্রস্তাবনা',
            default     => 'বিল / ক্যাশ মেমো',
        };
    }

    public function getTypeBadgeClassAttribute(): string
    {
        return match ($this->type) {
            'challan'   => 'bg-info-subtle text-dark border-info',
            'quotation' => 'bg-warning-subtle text-dark border-warning',
            'tender'    => 'bg-purple-subtle text-purple border-purple',
            default     => 'bg-success-subtle text-success border-success',
        };
    }

    public function getEffectiveProposalStatusAttribute(): ?string
    {
        if (!in_array($this->type, ['quotation', 'tender'], true)) {
            return $this->proposal_status;
        }

        $status = $this->proposal_status ?: 'draft';
        if (in_array($status, ['draft', 'sent'], true) && $this->valid_until?->isBefore(today())) {
            return 'expired';
        }

        return $status;
    }

    public function getProposalStatusLabelAttribute(): string
    {
        return match ($this->effective_proposal_status) {
            'sent' => 'Sent',
            'accepted' => 'Accepted',
            'rejected' => 'Rejected',
            'expired' => 'Expired',
            'converted' => 'Converted',
            default => 'Draft',
        };
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getCreatorNameAttribute(): string
    {
        return $this->creator?->name ?? 'Admin / Authority';
    }

    public function getCreatorDesignationAttribute(): string
    {
        return $this->creator?->designation ?? 'বিল প্রস্তুতকারী / হিসাব কর্মকর্তা';
    }

    public function getCreatorDesignationEnAttribute(): string
    {
        return $this->creator?->designation_en ?? 'Authorized Signatory / Billing Officer';
    }

    public function payments(): HasMany
    {
        return $this->hasMany(IdeaInvoicePayment::class, 'invoice_id')->orderBy('payment_date', 'asc')->orderBy('id', 'asc');
    }

    public function accountingEntries(): HasMany
    {
        return $this->hasMany(IdeaAccountingEntry::class, 'invoice_id');
    }

    /**
     * Recalculate paid amount, due amount and payment status from payments.
     */
    public function recalculatePayments(): void
    {
        // Payment rows are the single source of truth for what has been collected.
        $totalPaid = round((float) $this->payments()->sum('amount'), 2);

        if (!in_array($this->type, ['invoice', 'challan'], true)) {
            $totalPaid = 0.0;
        }

        $grandTotal = round((float) ($this->grand_total ?? 0), 2);
        $due = round(max(0, $grandTotal - $totalPaid), 2);
        $before = round((float) $this->getRawOriginal('paid_amount'), 2);

        // "previous due" on this customer's papers: what was settled on one bill is not asked for again on another
        $this->paid_amount = $totalPaid;
        if ($this->exists && in_array($this->type, ['invoice', 'challan'], true)) {
            if ($this->isDirty()) {
                $this->saveQuietly();
            }
            $due = \App\Support\CustomerDues::refresh($this) ?? $due;
        }
        $status = \App\Support\CustomerDues::status($grandTotal, $totalPaid, $due);

        $this->paid_amount = $totalPaid;
        $this->due_amount = $due;
        $this->payment_status = $status;
        $this->save();
        \App\Support\CustomerDues::forget();
        \App\Support\OrderInvoiceLink::invoicePaid($this, round($totalPaid - $before, 2));
    }

    /** Amount still collectable on this document. */
    public function remainingDue(): float
    {
        $left = round(max(0, (float) $this->grand_total - (float) $this->payments()->sum('amount')), 2);

        return (float) $this->previous_due > 0 || (float) $this->due_amount < $left ? min($left, $this->exists ? (float) (\App\Support\CustomerDues::refresh($this) ?? $left) : $left) : $left;
    }

    public function acceptsPayments(): bool
    {
        return in_array($this->type, ['invoice', 'challan'], true);
    }

    public static function numberPrefix(string $type, string $category): string
    {
        return match ($category) {
            'stationery'     => 'IDEA-STN-',
            'printing_goods' => 'IDEA-PRT-',
            'pvc_banner'     => 'IDEA-PVC-',
            'other'          => 'IDEA-OTH-',
            default          => match ($type) {
                'challan'   => 'IDEA-CHL-',
                'quotation' => 'IDEA-QUO-',
                'tender'    => 'IDEA-TND-',
                default     => 'IDEA-INV-',
            },
        };
    }

    /** Next free document number, counting soft-deleted rows so numbers are never reused. */
    public static function nextNumber(string $type = 'invoice', string $category = 'books'): string
    {
        $base = self::numberPrefix($type, $category) . date('Ymd') . '-';

        $last = static::withTrashed()
            ->where('invoice_no', 'like', $base . '%')
            ->pluck('invoice_no')
            ->map(fn ($no) => (int) substr((string) $no, strlen($base)))
            ->max() ?? 0;

        do {
            $candidate = $base . str_pad((string) (++$last), 3, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('invoice_no', $candidate)->exists());

        return $candidate;
    }

    public static function reserveNextNumber(string $type = 'invoice', string $category = 'books'): string
    {
        $base = self::numberPrefix($type, $category) . now()->format('Ymd') . '-';
        $key = substr($base, 0, 80);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($base, $key) {
            \Illuminate\Support\Facades\DB::table('idea_invoice_number_sequences')->insertOrIgnore([
                'sequence_key' => $key,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = \Illuminate\Support\Facades\DB::table('idea_invoice_number_sequences')
                ->where('sequence_key', $key)
                ->lockForUpdate()
                ->first();

            if (!$sequence) {
                throw new \RuntimeException('Could not reserve a document number sequence.');
            }

            $existingMax = static::withTrashed()
                ->where('invoice_no', 'like', $base . '%')
                ->pluck('invoice_no')
                ->map(fn ($no) => (int) substr((string) $no, strlen($base)))
                ->max() ?? 0;
            $next = max((int) $sequence->last_number, $existingMax) + 1;

            do {
                $candidate = $base . str_pad((string) $next++, 3, '0', STR_PAD_LEFT);
            } while (static::withTrashed()->where('invoice_no', $candidate)->exists());

            \Illuminate\Support\Facades\DB::table('idea_invoice_number_sequences')
                ->where('sequence_key', $key)
                ->update(['last_number' => $next - 1, 'updated_at' => now()]);

            return $candidate;
        });
    }

    public function incomeCategory(): string
    {
        return match ($this->sales_category) {
            'stationery'     => 'স্টেশনারী বিক্রয় (Stationery Sales)',
            'printing_goods' => 'মুদ্রণ ও প্রকাশনা সেবা (Printing & Publication)',
            'pvc_banner'     => 'পিভিসি ও ব্যানার প্রিন্টিং (PVC & Banner)',
            'other'          => 'অন্যান্য আয় (Other Income)',
            default          => $this->type === 'challan'
                ? 'পাইকারি বিক্রয় ও চালান (Wholesale Sales)'
                : 'বই বিক্রয় (Book Sales)',
        };
    }

    /**
     * Remove a document together with its payments and income entries.
     */
    /**
     * Make the stock match this document: a tracked bill / challan holds its books out of stock,
     * anything else (quotation, untracked, deleted) holds none. Only the difference from what was
     * taken before is moved, so saving twice never takes twice.
     */
    public function syncStock(bool $release = false): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn($this->getTable(), 'stock_moves')) {
            return;
        }
        $want = [];
        if (!$release && $this->stock_tracked && in_array($this->type, ['invoice', 'challan'], true)) {
            foreach ((array) $this->items as $item) {
                $id = (int) ($item['book_id'] ?? 0);
                $qty = (int) round((float) ($item['quantity'] ?? 0));
                if ($id > 0 && $qty > 0) {
                    $want[$id] = ($want[$id] ?? 0) + $qty;
                }
            }
        }
        $had = array_map('intval', (array) ($this->stock_moves ?? []));
        foreach (array_unique(array_merge(array_keys($want), array_keys($had))) as $id) {
            $diff = ($want[$id] ?? 0) - ($had[$id] ?? 0);
            if ($diff !== 0) {
                \App\Support\BookStock::move((int) $id, -$diff, $diff > 0 ? 'sale_out' : 'adjustment_in', 'IdeaInvoice', $this->id, $this->type_label . ' #' . $this->invoice_no);
            }
        }
        $this->forceFill(['stock_moves' => $want ?: null])->saveQuietly();
    }

    public function deleteWithLedger(): void
    {
        $this->syncStock(true);
        $this->clearPayments();
        $this->delete();
        \App\Support\CustomerDues::refresh($this);
    }

    /** Takes away every payment with its income entry and money receipt. */
    public function clearPayments(): void
    {
        $this->payments()->get()->each->deleteWithLedger();
        IdeaAccountingEntry::where('invoice_id', $this->id)->delete();
    }

    /**
     * Determine if the due date is overdue.
     */
    public function getIsOverdueAttribute(): bool
    {
        if ($this->due_amount <= 0 || !$this->due_date) {
            return false;
        }
        return $this->due_date->isPast() && !$this->due_date->isToday();
    }

    /**
     * Days remaining or overdue.
     */
    public function getDueDaysLeftAttribute(): ?int
    {
        if (!$this->due_date) {
            return null;
        }
        return (int) now()->startOfDay()->diffInDays($this->due_date->startOfDay(), false);
    }
}
