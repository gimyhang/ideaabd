<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\FairStall;
use App\Support\SellerMoney;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop counter (POS) for a seller: open only while the administrator keeps the account approved and active,
 * and without what belongs to the office (settings, whose bill it is, the stall accounts of everybody). They sell only at the
 * stall the administrator has posted them to today.
 */
class SellerAtCounter
{
    private const OFFICE_ONLY = ['admin.pos.settings', 'admin.pos.seller', 'admin.pos.stall-report', 'admin.pos.stall-report.return', 'admin.pos.stalls.*', 'admin.pos.register.use'];

    /** Nothing of these without a stall; bills already made can still be sent, looked at and printed. */
    private const AT_A_STALL = ['admin.pos.search', 'admin.pos.offline-catalog', 'admin.pos.customers.search', 'admin.pos.checkout', 'admin.pos.exchange', 'admin.pos.deliver', 'admin.pos.shift-report', 'admin.pos.register.*'];

    /** For the menus: pages of the counter that answer a seller with 403 are not offered to them. */
    public static function shut(User $user, string $route): bool
    {
        return $user->role === User::ROLE_SELLER && \Illuminate\Support\Str::is(self::OFFICE_ONLY, $route);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->role === User::ROLE_SELLER) {
            abort_unless(SellerMoney::maySell($user), 403, 'অ্যাডমিন অনুমোদন দিলে কাউন্টার খুলবে।');
            abort_if($request->routeIs(...self::OFFICE_ONLY), 403, 'এই কাজটি শুধু অফিস করতে পারে।');
            abort_if($request->routeIs(...self::AT_A_STALL) && FairStall::homeless($user), 403, 'আজ আপনাকে কোনো স্টলে বসানো নেই। অ্যাডমিনকে জানান।');
        }

        return $next($request);
    }
}
