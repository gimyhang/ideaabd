<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Models\SellerAssistant;
use App\Models\SellerDevice;
use App\Models\User;
use App\Support\AccountRole;
use App\Support\SellerMoney;
use App\Support\SellerRules;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * At the door of the seller panel, before the approval check.
 *
 *  - An assistant signs in with an account of their own and works on the seller's books, on a short list of pages only.
 *    For that one request the seller is the user, so every ownership and approval check that follows is about the seller.
 *  - A device the seller has turned out is signed out here.
 */
class SellerDesk
{
    /** ability => route names. Anything not listed is closed to an assistant. */
    private const ASSISTANT_MAY = [
        'bill'      => ['subadmin.quick', 'subadmin.books', 'subadmin.token', 'subadmin.books.search', 'subadmin.books.offline', 'subadmin.bills.create', 'subadmin.bills.store', 'subadmin.bills.estimate',
                        'subadmin.bills.index', 'subadmin.bills.show', 'subadmin.bills.receipt', 'subadmin.drafts.store', 'subadmin.drafts.destroy'],
        'collect'   => ['subadmin.bills.quick-pay', 'subadmin.bills.index', 'subadmin.bills.show', 'subadmin.bills.receipt'],
        'customers' => ['subadmin.customers'],
        'stock'     => ['subadmin.stock'],
    ];

    /** For the views: may the person at the desk open this page? Always yes for a seller and the administrator. */
    public static function open(string $route): bool
    {
        $may = request()->attributes->get('seller_assistant_may');

        return $may === null || in_array($route, $may, true);
    }

    /** Where a seller's assistant starts working, for the link on their account page; null for everybody else. */
    public static function home(User $user): ?string
    {
        $help = SellerRules::ready() ? SellerAssistant::where('user_id', $user->id)->where('is_active', true)->whereNotNull('approved_at')->first() : null;
        foreach (['bill' => 'subadmin.quick', 'collect' => 'subadmin.bills.index', 'customers' => 'subadmin.customers', 'stock' => 'subadmin.stock'] as $ability => $route) {
            if (in_array($ability, (array) $help?->abilities, true)) {
                return route($route);
            }
        }

        return null;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || $user->isAdmin()) {
            return $next($request);
        }
        $this->finishApproval($user);
        if (!SellerRules::ready()) {
            return $next($request);
        }

        $help = $user->role !== User::ROLE_SELLER && $user->role !== User::ROLE_SUB_ADMIN ? SellerAssistant::where('user_id', $user->id)->first() : null;
        if (!$help) {
            return $this->device($request, $user) ?? $next($request);
        }

        $seller = User::find($help->seller_id);
        $open = $help->is_active && $help->approved_at && $user->is_active && $seller && SellerMoney::maySell($seller) && SellerRules::may($seller, 'assistant');
        abort_unless($open, 403, 'সহকারীর অ্যাকাউন্ট এখন চালু নেই। সেলার বা অ্যাডমিনকে জানান।');

        $may = array_merge(...array_values(array_intersect_key(self::ASSISTANT_MAY, array_flip((array) $help->abilities)) ?: [[]]));
        $route = (string) $request->route()?->getName();
        if (!in_array($route, $may, true)) {
            if ($route === 'subadmin.dashboard' && in_array('subadmin.quick', $may, true)) {
                return redirect()->route('subadmin.quick');
            }
            abort(403, 'সহকারী এই পাতা খুলতে পারেন না।');
        }

        $request->attributes->set('seller_assistant', $user);
        $request->attributes->set('seller_assistant_may', $may);
        Auth::setUser($seller);
        try {
            return $next($request);
        } finally {
            Auth::setUser($user);   // the session stays the assistant's
        }
    }

    /**
     * An administrator approved this account as a seller, but its role column was left at "customer" (older pages changed
     * only one of the two columns). The account page called such a person a seller while every seller page answered 403.
     * Only an approval signed by an administrator counts; a waiting, rejected or switched-off account is not touched.
     */
    private function finishApproval(User $user): void
    {
        if (AccountRole::key($user->role) === 'buyer' && $user->reg_type === 'seller' && $user->approved_by && $user->custom_role_id === null && $user->isApproved()) {
            AccountRole::grant($user, 'seller', true);
            $user->save();
        }
    }

    private function device(Request $request, User $user): ?Response
    {
        if ($user->role !== User::ROLE_SELLER || !$request->hasSession() || $request->session()->has(ImpersonationController::SESSION_KEY)) {
            return null;
        }
        $id = $request->session()->get('seller_device');
        $row = $id ? SellerDevice::where('user_id', $user->id)->find($id) : null;
        if ($row?->ended_at) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => 'এই ডিভাইস থেকে লগআউট করা হয়েছে।'], 401)
                : redirect()->route('login')->withErrors(['email' => 'এই ডিভাইস থেকে লগআউট করা হয়েছে। আবার লগইন করুন।']);
        }
        if (!$row) {
            $row = SellerDevice::create(['user_id' => $user->id, 'ip' => $request->ip(), 'agent' => mb_substr((string) $request->userAgent(), 0, 255), 'seen_at' => now()]);
            $request->session()->put('seller_device', $row->id);
        } elseif ($row->seen_at?->lt(now()->subMinutes(10))) {
            $row->update(['seen_at' => now(), 'ip' => $request->ip()]);
        }

        return null;
    }
}
