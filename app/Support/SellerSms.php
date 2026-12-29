<?php

namespace App\Support;

use App\Models\User;
use App\Services\SecurityAuditService;
use App\Services\SmsService;
use Illuminate\Support\Facades\Cache;

/** SMS a seller sends to their own customers. It costs the shop money: off until the administrator turns it on, and counted per day. */
final class SellerSms
{
    /** Why it cannot be sent, or null. */
    public static function refusal(User $seller, int $count = 1): ?string
    {
        $rules = SellerRules::of($seller->id);
        if (!$rules['sms_on']) {
            return 'সেলারদের SMS অ্যাডমিন এখনো চালু করেননি। WhatsApp-এ পাঠান, অথবা অ্যাডমিনকে বলুন।';
        }
        if (!SellerRules::may($seller, 'sms')) {
            return 'SMS পাঠানোর অনুমতি অ্যাডমিন বন্ধ রেখেছেন।';
        }
        $left = self::left($seller);

        return $count > $left ? 'আজ আর ' . Bn::num($left) . 'টি SMS পাঠানো যাবে (দিনে ' . Bn::num($rules['sms_daily']) . 'টি)।' : null;
    }

    public static function left(User $seller): int
    {
        return max(0, (int) SellerRules::get($seller->id, 'sms_daily') - (int) Cache::get(self::key($seller), 0));
    }

    /** @param array<int, array{0:string,1:string}> $messages [phone, text] @return int how many the gateway took */
    public static function send(User $seller, array $messages): int
    {
        $sent = 0;
        foreach ($messages as [$phone, $text]) {
            if (self::left($seller) < 1) {
                break;
            }
            Cache::put(self::key($seller), (int) Cache::get(self::key($seller), 0) + 1, now()->endOfDay());
            try {
                $sent += !empty(SmsService::send($phone, $text)['success']) ? 1 : 0;
            } catch (\Throwable $e) {
                report($e);
            }
        }
        SecurityAuditService::log('SELLER_SMS', ['seller_id' => $seller->id, 'asked' => count($messages), 'sent' => $sent]);

        return $sent;
    }

    private static function key(User $seller): string
    {
        return 'seller_sms_' . $seller->id . '_' . now()->format('Ymd');
    }
}
