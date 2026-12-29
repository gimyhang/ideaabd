<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who did what to a bill, and when. Written only; never changed or deleted. */
class BillLog extends Model
{
    public const ACTIONS = ['created' => 'Created', 'edited' => 'Edited', 'deleted' => 'Deleted', 'paid' => 'Payment received',
        'undone' => 'Payment undone', 'returned' => 'Books returned', 'verified' => 'Verified', 'unverified' => 'Verification removed', 'exchanged' => 'Books exchanged',
        'shared' => 'Link sent', 'claimed' => 'Customer says it is paid'];

    protected $fillable = ['bill_id', 'user_id', 'action', 'detail'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public static function add(Bill $bill, string $action, string $detail = ''): void
    {
        if (!\App\Support\SellerMoney::ready()) {
            return;
        }
        self::create(['bill_id' => $bill->id, 'user_id' => auth()->id(), 'action' => $action, 'detail' => mb_substr($detail, 0, 1000)]);
        \App\Services\SecurityAuditService::log('SELLER_BILL_' . strtoupper($action),
            ['staff_id' => auth()->id(), 'seller_id' => $bill->seller_id, 'bill_id' => $bill->id, 'bill_no' => $bill->bill_no, 'detail' => $detail]);
    }
}
