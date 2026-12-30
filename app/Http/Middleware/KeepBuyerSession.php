<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The card gateway sends the buyer back with a form post from its own site. Browsers leave our cookies out of such a
 * request, so a new, empty session would be started and its cookie would replace the buyer's: signed out, and their
 * order no longer theirs. The answer to such a request therefore carries no session cookie.
 */
class KeepBuyerSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->is('payment/sslcommerz/*') && ! $request->is('payment/sslcommerz/create') && ! $request->cookies->has(config('session.cookie'))) {
            foreach ($response->headers->getCookies() as $c) {
                if (in_array($c->getName(), [config('session.cookie'), 'XSRF-TOKEN'], true)) {
                    $response->headers->removeCookie($c->getName(), $c->getPath(), $c->getDomain());
                }
            }
        }

        return $response;
    }
}
