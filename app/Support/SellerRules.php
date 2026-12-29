<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What the administrator allows a seller: limits and switches. Row 0 is for everyone; a seller's own row goes before it. */
final class SellerRules
{
    /** What can be switched off for one seller. */
    public const ABILITIES = [
        'papers'    => 'চালান ও কোটেশন করা',
        'edit'      => 'নিজের বিল বদলানো',
        'delete'    => 'নিজের বিল মোছা',
        'returns'   => 'বই ফেরত ও বদল নেওয়া',
        'backdate'  => 'আগের তারিখে বিল করা',
        'sms'       => 'ক্রেতাকে SMS পাঠানো',
        'online'    => 'অনলাইন দোকান ও ক্রেতার হয়ে অর্ডার',
        'coupons'   => 'কুপন চাওয়া',
        'assistant' => 'সহকারী রাখা',
    ];

    public const DEFAULTS = [
        'max_discount' => null, 'credit_limit' => null, 'cash_limit' => null, 'expense_limit' => null, 'low_stock' => 3,
        'sms_on' => false, 'sms_daily' => 20, 'points_per_100' => 0, 'point_value' => 0, 'payout_days' => '', 'late_after' => '10:30',
        'pay_method' => null, 'pay_number' => null,
        // the seller's own choices
        'account' => null, 'shop' => null, 'mail_report' => 'none', 'off' => [],
    ];

    public static function ready(): bool
    {
        return SchemaCache::has('seller_settings');
    }

    /** @return array<string, mixed> */
    public static function of(int $userId): array
    {
        if (!self::ready()) {
            return self::DEFAULTS;
        }
        $rows = DB::table('seller_settings')->whereIn('user_id', [0, $userId])->pluck('data', 'user_id')->map(fn ($d) => (array) json_decode((string) $d, true));
        $given = fn (int $id) => array_filter($rows[$id] ?? [], fn ($v) => $v !== null && $v !== '');

        return ($userId ? $given($userId) : []) + $given(0) + self::DEFAULTS;
    }

    /** Only what is written for this one, without the defaults. */
    public static function own(int $userId): array
    {
        return self::ready() ? (array) json_decode((string) DB::table('seller_settings')->where('user_id', $userId)->value('data'), true) : [];
    }

    public static function get(int $userId, string $key): mixed
    {
        return self::of($userId)[$key] ?? null;
    }

    public static function set(int $userId, array $values): void
    {
        DB::transaction(function () use ($userId, $values) {
            $row = DB::table('seller_settings')->where('user_id', $userId)->lockForUpdate()->first();
            $data = json_encode(array_intersect_key($values + (array) json_decode((string) $row?->data, true), self::DEFAULTS), JSON_UNESCAPED_UNICODE);
            $row ? DB::table('seller_settings')->where('id', $row->id)->update(['data' => $data, 'updated_at' => now()])
                : DB::table('seller_settings')->insert(['user_id' => $userId, 'data' => $data, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public static function may(User $user, string $ability): bool
    {
        return $user->isAdmin() || !in_array($ability, (array) self::get($user->id, 'off'), true);
    }

    public static function need(User $user, string $ability): void
    {
        abort_unless(self::may($user, $ability), 403, 'এই কাজটি অ্যাডমিন আপনার জন্য বন্ধ রেখেছেন: ' . self::ABILITIES[$ability] . '।');
    }

    /** The next day the office pays on, from days of the month such as "5,20". */
    public static function nextPayday(int $userId): ?\Illuminate\Support\Carbon
    {
        $days = array_filter(array_map('intval', preg_split('/[^\d]+/', Bn::latin((string) self::get($userId, 'payout_days')))), fn ($d) => $d >= 1 && $d <= 31);
        $best = null;
        foreach ($days as $d) {
            foreach ([today()->startOfMonth(), today()->startOfMonth()->addMonth()] as $month) {
                $day = $month->copy()->day(min($d, $month->daysInMonth));
                if ($day->gte(today()) && (!$best || $day->lt($best))) {
                    $best = $day;
                }
            }
        }

        return $best;
    }
}
