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
        // Laravel empties the view factory when a view fails, and the page around this part would lose its open section with
        // it. So this part is drawn by a factory of its own.
        $own = clone app('view');
        $own->share('__env', $own);
        try {
            return $own->make('admin.partials.seller-office', ['seller' => $seller])->render();
        } catch (\Throwable $e) {
            report($e);

            return '<div class="alert alert-warning">সেলারের বিল ও বেতনের অংশটি এখন দেখানো যাচ্ছে না।'
                . (\App\Services\DatabaseUpdater::pending() ? ' ডাটাবেস আপডেট বাকি আছে; সেটি হয়ে গেলে পাতাটি আবার খুলুন।' : ' বাকি তথ্য নিচে ঠিক আছে।')
                . (auth()->user()?->isAdmin() ? '<div class="small mt-1" dir="ltr">' . e(class_basename($e->getPrevious() ?? $e) . ': ' . mb_substr($e->getMessage(), 0, 200)) . '</div>' : '') . '</div>';
        }
    }
}
