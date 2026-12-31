<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\SellerMoney;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop counter (POS) for a seller: open only while the administrator keeps the account approved and active,
 * and without what belongs to the office (settings, whose bill it is, the stall accounts of everybody).
 */
class SellerAtCounter
{
    private const OFFICE_ONLY = ['admin.pos.settings', 'admin.pos.seller', 'admin.pos.stall-report', 'admin.pos.stall-report.return'];

    /** For the menus: pages of the counter that answer a seller with 403 are not offered to them. */
    public static function shut(User $user, string $route): bool
    {
        return $user->role === User::ROLE_SELLER && in_array($route, self::OFFICE_ONLY, true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->role === User::ROLE_SELLER) {
            abort_unless(SellerMoney::maySell($user), 403, 'অ্যাডমিন অনুমোদন দিলে কাউন্টার খুলবে।');
            abort_if($request->routeIs(...self::OFFICE_ONLY), 403, 'এই কাজটি শুধু অফিস করতে পারে।');
        }

        return $next($request);
    }
}
