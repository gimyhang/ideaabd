<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Affiliate extends Model
{
    public const DEFAULT_RATE = 5.0;

    /** The least that can be asked for at once. */
    public const MIN_PAYOUT = 200;

    protected $fillable = [
        'user_id',
        'affiliate_code',
        'commission_rate',
        'balance',
        'total_earned',
        'total_paid',
        'payout_method',
        'payout_details',
        'status',
    ];

    protected $casts = [
        'commission_rate' => 'decimal:2',
        'balance'         => 'decimal:2',
        'total_earned'    => 'decimal:2',
        'total_paid'      => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();   // the name stays on the record after the account is deleted
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(AffiliateReferral::class);
    }

    /** The active partner behind a ?ref= value: the code the admin gave, or (older links) the user's number. */
    public static function fromRef(mixed $ref): ?self
    {
        $ref = is_string($ref) || is_int($ref) ? trim((string) $ref) : '';
        if ($ref === '' || mb_strlen($ref) > 30) {
            return null;
        }
        $partner = static::where('affiliate_code', strtoupper($ref))->first();
        if (! $partner && ctype_digit($ref)) {
            $partner = static::where('user_id', (int) $ref)->first();
        }

        return $partner && $partner->status === 'active' ? $partner : null;
    }

    /** The partner record of a user, made on the spot for someone credited before partner records were kept. */
    public static function forUser(int $userId): ?self
    {
        return static::where('user_id', $userId)->first()
            ?? (User::whereKey($userId)->exists() ? static::create([
                'user_id' => $userId, 'affiliate_code' => 'IDEA' . $userId, 'commission_rate' => self::DEFAULT_RATE,
                'balance' => (float) User::whereKey($userId)->value('affiliate_balance'),
                'total_earned' => (float) User::whereKey($userId)->value('affiliate_balance'), 'total_paid' => 0, 'status' => 'active',
            ]) : null);
    }

    /** Commission earned (+) or taken back (-). The user's own column is kept equal: account deletion checks it. */
    public function move(float $amount): void
    {
        static::whereKey($this->id)->toBase()->update([
            'balance' => DB::raw('balance + (' . sprintf('%.2F', $amount) . ')'),
            'total_earned' => DB::raw('total_earned + (' . sprintf('%.2F', $amount) . ')'),
        ]);
        $this->mirror();
    }

    public function pay(float $amount): bool
    {
        $done = static::whereKey($this->id)->where('balance', '>=', $amount)->toBase()->update([
            'balance' => DB::raw('balance - (' . sprintf('%.2F', $amount) . ')'),
            'total_paid' => DB::raw('total_paid + (' . sprintf('%.2F', $amount) . ')'),
        ]);
        $this->mirror();

        return $done === 1;
    }

    private function mirror(): void
    {
        $this->refresh();
        User::whereKey($this->user_id)->toBase()->update(['affiliate_balance' => $this->balance]);
    }
}
