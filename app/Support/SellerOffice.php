<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/**
 * The seller's bills and pay on an administrator's page about that person. When this part cannot be read, the rest of the
 * page (approve, documents, details) still opens and the part says what is wrong.
 */
final class SellerOffice
{
    public static function html(User $seller): string
    {
        try {
            return view('admin.partials.seller-office', ['seller' => $seller])->render();
        } catch (\Throwable $e) {
            report($e);

            return '<div class="alert alert-warning">সেলারের বিল ও বেতনের অংশটি এখন দেখানো যাচ্ছে না।'
                . (\App\Services\DatabaseUpdater::pending() ? ' ডাটাবেস আপডেট বাকি আছে; সেটি হয়ে গেলে পাতাটি আবার খুলুন।' : ' বাকি তথ্য নিচে ঠিক আছে।') . '</div>';
        }
    }
}
