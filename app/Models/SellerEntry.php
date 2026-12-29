<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a representative's money: an expense, sales cash handed to the office, an advance or a deduction.
 * Nothing is ever deleted: a wrong line is rejected or voided, with a reason. Only approved lines count.
 */
class SellerEntry extends Model
{
    public const KINDS = ['expense' => 'খরচ', 'handover' => 'নগদ জমা', 'advance' => 'অগ্রিম', 'deduction' => 'কর্তন'];
    public const CATEGORIES = [
        'expense'   => ['travel' => 'যাতায়াত', 'food' => 'খাবার', 'stall' => 'স্টল', 'packing' => 'প্যাকেট', 'other' => 'অন্যান্য'],
        'deduction' => ['absent' => 'অনুপস্থিতি', 'lost_book' => 'বই হারানো', 'mismatch' => 'হিসাব গরমিল', 'other' => 'অন্যান্য'],
    ];
    public const SOURCES = ['sales' => 'বিক্রির টাকা থেকে', 'own' => 'নিজের পকেট থেকে'];
    public const METHODS = ['cash' => 'ক্যাশ', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ (Nagad)', 'bank' => 'ব্যাংক'];
    public const STATUSES = ['pending' => 'অপেক্ষমাণ', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল', 'void' => 'বাতিল করা'];

    protected $fillable = [
        'user_id', 'kind', 'category', 'month', 'entry_date', 'amount', 'source', 'method', 'note', 'receipt_path',
        'status', 'reviewed_by', 'reviewed_at', 'review_note', 'created_by', 'fair_id',
    ];

    protected $casts = ['user_id' => 'integer', 'amount' => 'float', 'entry_date' => 'date', 'reviewed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();   // the name stays on the record after the account is deleted
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /** Sales cash that left the seller's hands: given to the office, or spent for the office. */
    public function scopeOutOfSalesCash($query)
    {
        return $query->where(fn ($q) => $q->where('kind', 'handover')->orWhere(fn ($e) => $e->where('kind', 'expense')->where('source', 'sales')));
    }

    /** What the shop's own cash pays for: advances, and what was spent from the sales cash. (Own-pocket expenses are paid back with the salary.) */
    public function scopeOutOfOffice($query)
    {
        return $query->where(fn ($q) => $q->where('kind', 'advance')->orWhere(fn ($e) => $e->where('kind', 'expense')->where('source', 'sales')));
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->kind][$this->category] ?? '';
    }
}
