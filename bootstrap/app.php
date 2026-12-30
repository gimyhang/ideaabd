<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Reverse proxies whose X-Forwarded-* headers are believed: Cloudflare's servers plus this machine and its
        // private network (see App\Support\Cloudflare). Anyone else's X-Forwarded-For is ignored, so a visitor cannot
        // fake an IP to dodge blocks and rate limits. TRUSTED_PROXIES in .env (comma separated IPs/CIDRs) replaces the list.
        $middleware->trustProxies(at: \App\Support\Cloudflare::trustedProxies());

        $middleware->validateCsrfTokens(except: [
            'payment/bkash/callback',
            'payment/nagad/callback',
            'payment/sslcommerz/success',
            'payment/sslcommerz/fail',
            'payment/sslcommerz/cancel',
            'payment/sslcommerz/ipn',
            'auth/captcha/*',
        ]);
        
        // Appended (not prepended) so TrustProxies has already worked out the real visitor IP.
        $middleware->append(\App\Http\Middleware\AbuseGuard::class);

        $middleware->web(prepend: [
            \App\Http\Middleware\KeepBuyerSession::class,
            \App\Http\Middleware\PlainQuery::class,
            \App\Http\Middleware\AbuseGuard::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\MaintenanceGuard::class,
            \Modules\SEO\Http\Middleware\SeoRedirectMiddleware::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\TwoStepLogin::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\AffiliateTracking::class,
            \App\Http\Middleware\TrackVisitor::class,
            \App\Http\Middleware\BlockWhileImpersonating::class,
            \App\Http\Middleware\ApplyDatabaseUpdates::class,
            // serves finished guest pages from cache (session and locale are known by now); sits above the
            // minifier so the cached copy is already minified and a hit skips that work
            \App\Http\Middleware\GuestPageCache::class,
            \App\Http\Middleware\MinifyHtmlResponse::class,
        ]);

        $middleware->api(append: [\App\Http\Middleware\SecurityHeaders::class]);

        $middleware->alias([
            'role'       => \App\Http\Middleware\RoleMiddleware::class,
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
            'seller.desk' => \App\Http\Middleware\SellerDesk::class,
            'portal.approved' => \App\Http\Middleware\EnsurePortalApproved::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['g.bkash.password', 'g.bkash.app_key', 'g.bkash.app_secret', 'g.sslcommerz.store_passwd']);
        // Gracefully handle expired CSRF session tokens from mobile browsers/PWA
        $exceptions->render(function (TokenMismatchException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'আপনার ব্রাউজার সেশনের মেয়াদ শেষ হয়েছিল। অনুগ্রহ করে পুনরায় চেষ্টা করুন।'
                ], 419);
            }
            return redirect()->back()
                ->withInput($request->except('password', 'password_confirmation', '_token'))
                ->with('error', 'আপনার ব্রাউজার সেশনের মেয়াদ শেষ হয়েছিল। অনুগ্রহ করে পুনরায় লগইন বা সাবমিট করুন।');
        });

        // A page of the new code met the old tables: start the update and say so, instead of a bare error 500
        $exceptions->render(function (\Throwable $e, $request) {
            for ($cause = $e; $cause && ! $cause instanceof \Illuminate\Database\QueryException; $cause = $cause->getPrevious());
            try {
                if (! $cause || ! \App\Services\DatabaseUpdater::isMissingTable($cause) || ! $request->user()?->isAdmin() || \App\Services\DatabaseUpdater::pending() === []) {
                    return null;
                }
                \App\Services\DatabaseUpdater::runSoon($request->user()->name);
                $status = \App\Services\DatabaseUpdater::status();
                $failed = ($status['state'] ?? null) === 'failed' ? (string) $status['output'] : null;

                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => 'ডাটাবেস আপডেট চলছে। একটু পর আবার চেষ্টা করুন।'], 503)
                    : response()->view('errors.database-updating', ['failed' => $failed], 503);
            } catch (\Throwable) {
                return null;
            }
        });

        // Track and log 404 broken links for SEO monitoring & 301 redirection
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, $request) {
            if ($request->is('admin*') || $request->is('api*')) {
                return null;
            }
            // 1. A 301 rule for this address (set from the broken-link monitor or the redirect manager).
            //    Unknown addresses match no route, so the web-group redirect middleware never sees them:
            //    the rule has to be applied here, otherwise "Fix" never takes effect.
            try {
                if ($request->isMethodSafe() && class_exists(\Modules\SEO\Models\SeoRedirect::class) && \App\Support\SchemaCache::has('seo_redirects')) {
                    $rule = \Modules\SEO\Models\SeoRedirect::findForPath('/' . ltrim($request->getPathInfo(), '/'));
                    if ($rule) {
                        return $rule->toResponse($request);
                    }
                }
            } catch (\Throwable) {}

            // 2. Otherwise record the miss for the monitor.
            try {
                if (class_exists(\Modules\SEO\Models\SeoBrokenLink::class) && \App\Support\SchemaCache::has('seo_broken_links')) {
                    \Modules\SEO\Models\SeoBrokenLink::logHit(
                        $request->fullUrl(),
                        $request->header('referer'),
                        $request->userAgent(),
                        $request->ip()
                    );
                }
            } catch (\Throwable) {}

            return null;
        });
    })->create();