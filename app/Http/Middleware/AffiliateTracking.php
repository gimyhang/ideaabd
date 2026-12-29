<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Cookie;

class AffiliateTracking
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->has('ref')) {
            // the partner's code (or, in older links, their user number); anything else is ignored
            $partner = rescue(fn () => \App\Models\Affiliate::fromRef($request->query('ref')), null, false);
            if ($partner && Cookie::get('ref_id') !== $partner->affiliate_code) {
                Cookie::queue('ref_id', $partner->affiliate_code, 43200);   // 30 days
            }
        }

        return $response;
    }
}
