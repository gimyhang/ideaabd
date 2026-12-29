<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\DatabaseUpdater;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * New code is copied to the live server without touching the database (see .cpanel.yml: the terminal reaches another
 * one). The first page an administrator opens afterwards starts the waiting updates, once the page has been sent.
 */
class ApplyDatabaseUpdates
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin', 'admin/*') && ! app()->runningUnitTests() && $request->user()?->isAdmin()) {
            DatabaseUpdater::runSoon($request->user()->name);
        }

        return $next($request);
    }
}
