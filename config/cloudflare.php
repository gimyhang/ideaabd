<?php

/**
 * Cloudflare (see App\Support\Cloudflare).
 *
 * CLOUDFLARE_ONLY=true refuses every visitor who reaches the server directly instead of through Cloudflare,
 * so an attacker who finds the server's real IP cannot go around Cloudflare's protection.
 * Turn it on ONLY after the domain's DNS records show the orange cloud (Proxied) in Cloudflare and the site
 * opens normally; with it on and Cloudflare off, visitors get "Access denied". To undo: set it back to false
 * and run `php artisan config:clear`.
 */
return [
    'only' => (bool) env('CLOUDFLARE_ONLY', false),
];
