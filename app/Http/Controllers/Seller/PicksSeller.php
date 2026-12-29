<?php

namespace App\Http\Controllers\Seller;

use App\Models\User;
use App\Support\SellerRules;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/** Whose page it is: a seller's own, or for the administrator the one named by ?seller_id= (a hidden field in the forms). */
trait PicksSeller
{
    protected function seller(Request $request): User
    {
        abort_unless(SellerRules::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        $user = $request->user();
        if (!$user->isAdmin()) {
            return $user;
        }
        $seller = User::where(fn ($q) => $q->whereIn('role', [User::ROLE_SELLER, User::ROLE_SUB_ADMIN])->orWhere('reg_type', 'seller'))->find($request->integer('seller_id'));
        if (!$seller) {
            throw new HttpResponseException($request->isMethod('GET')
                ? response()->view('seller.pick', ['sellers' => User::where('role', User::ROLE_SELLER)->orderBy('name')->get(['id', 'name', 'phone', 'reg_status', 'is_active'])])
                : back()->with('error', 'আগে একজন সেলার বেছে নিন।'));
        }

        return $seller;
    }

    /** A month asked for in the address, or this one. Never a future month. */
    protected function month(Request $request, string $key = 'month'): string
    {
        $value = $request->query($key);
        $now = now()->format('Y-m');

        return is_string($value) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value) && $value <= $now ? $value : $now;
    }
}
