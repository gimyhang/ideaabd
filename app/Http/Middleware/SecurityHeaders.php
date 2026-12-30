<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /** Pages about one person: kept out of every search index. */
    public const PRIVATE_PATHS = [
        'admin', 'admin/*', 'seller', 'seller/*', 'subadmin/*', 'publisher/*', 'author/*', 'portal/*',
        'my-account', 'my-account/*', 'account/*', 'profile', 'profile/*', 'cart', 'cart/*', 'checkout', 'checkout/*',
        'login', 'login/*', 'password/*', 'logout', 'otp/*',
        'card/*', 'coupon/*', 'v/*', 'rsu/card/*', 'rsu/pdf/*', 'rsu/coupon/*', 'rsu/verify/*',
        'event/card/*', 'event/coupon/*', 'event/verify/*', 'event/attend/*', 'event/registration/*',
        'event-registration/*', 'event-confirmed/*', 'pathagar/slip/*', 'pathagar/acknowledgment/*',
        'invoices/view/*', 'seller-appointment', 'appointment-verify/*', 'track-order', 'track-order/*', 'orders/*', 'order/*', 'reviews',
        'b/*', 'books/*/quick-view', 'shop/*/quick-view', 'products/quick-view/*',
        'my-ebooks', 'my-ebooks/*', 'ebooks/*/read', 'ebooks/*/stream', 'ebooks/*/download', 'storage/documents/*',
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        /** @var Response $response */
        $response = $next($request);

        // Prevent clickjacking
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // Prevent MIME sniffing
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // The old browser filter could itself be used to break a page: switched off, the CSP below does this work
        $response->headers->set('X-XSS-Protection', '0');

        // A page opened from here (or that opened this one) gets no handle on this window
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        // Referrer policy — never leak the full admin URL to third parties
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Permissions Policy (formerly Feature-Policy) — restrict features.
        // Staff pages may use the camera (taking a book-cover photo); only this site, never embedded third parties.
        // camera=() here used to block the camera on every page, so "take photo" could never open it.
        $camera = $request->is('admin', 'admin/*', 'seller', 'seller/*', 'subadmin/*', 'publisher/*', 'author/*') ? 'camera=(self)' : 'camera=()';
        $place = $request->is('seller/field*') ? 'geolocation=(self)' : 'geolocation=()';   // a representative's own check-in and visits
        $response->headers->set('Permissions-Policy', "{$place}, microphone=(), {$camera}, payment=(), usb=()");

        // Personal pages (accounts, cards, invoices, orders, login/register) never appear in any search engine,
        // even when someone links to them. Author, publisher and book pages stay fully indexable.
        if ($request->is(self::PRIVATE_PATHS)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        // Admin pages must never be cached by a shared proxy or the back button.
        if ($request->is('admin', 'admin/*', 'seller', 'seller/*', 'subadmin/*', 'portal/*', 'my-account', 'my-account/*', 'account/*', 'profile', 'profile/*', 'login/second-step')
            || ($request->user() && $request->is('publisher/*', 'author/*'))) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        // CSP: allow CDN fonts/icons, Bangla webfonts (fonts.maateen.me), Google AMP, Google Translate, Google AdSense & Ads.
        if (app()->environment('production')) {
            $cdn = 'cdnjs.cloudflare.com cdn.jsdelivr.net fonts.maateen.me cdn.ampproject.org';
            $googleTranslate = 'translate.google.com translate.googleapis.com translate-pa.googleapis.com';
            $googleAds = 'pagead2.googlesyndication.com googleads.g.doubleclick.net tpc.googlesyndication.com adservice.google.com ep2.adtrafficquality.google www.google.com www.googletagservices.com';
            // The admin panel shows no advertisement and no translator: their servers may run nothing there
            if ($request->is('admin', 'admin/*')) {
                $googleTranslate = $googleAds = '';
            }
            $csp = implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' {$cdn} {$googleTranslate} {$googleAds}",
                // blob: — the e-book reader (epub.js) hands a book's own stylesheets, fonts and pages to the page as
                // blob: addresses; without it a book loses its layout and embedded fonts (symbols become boxes).
                "style-src 'self' 'unsafe-inline' blob: fonts.googleapis.com {$cdn} {$googleTranslate} {$googleAds}",
                "img-src 'self' data: blob: https: {$googleTranslate} {$googleAds}",
                "font-src 'self' data: blob: fonts.gstatic.com {$cdn}",
                "connect-src 'self' blob: fonts.googleapis.com fonts.gstatic.com {$cdn} {$googleTranslate} {$googleAds}",
                "frame-src 'self' blob: {$googleTranslate} {$googleAds}" . ($request->is('seller/office*') ? ' www.youtube-nocookie.com' : ''),
                // PDF.js renders pages in a worker (cdnjs, or a blob: copy of it)
                "worker-src 'self' blob: cdnjs.cloudflare.com",
                "frame-ancestors 'self'",
                "form-action 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                'upgrade-insecure-requests',
            ]) . ';';
            $privatePrint = $request->routeIs('appointment.mine', 'appointment.verify', 'admin.registrations.appointment-print', 'admin.registrations.appointment.preview', 'admin.registrations.appointment.old', 'admin.registrations.print', 'admin.registrations.document-preview', 'admin.registrations.document');
            if (! $privatePrint || ! $response->headers->has('Content-Security-Policy')) {
                $response->headers->set('Content-Security-Policy', $csp);
            }

            // Enforce HSTS
            $response->headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains; preload');
        }

        return $response;
    }
}
