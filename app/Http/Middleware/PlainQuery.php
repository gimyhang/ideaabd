<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The filters in an address are single words. `?status[]=x`, typed by hand or by a scanner, reached code that expects
 * text and ended in an error page. Lists nobody on this site sends are dropped here, before any page reads them; so is
 * a page number no list can have. Payment answers and order tracking are treated the same for posted fields.
 */
class PlainQuery
{
    /** The lists our own pages do send in an address. */
    private const LISTS = [
        'ids', 'selected_ids', 'merge_ids', 'bill_ids', 'keys', 'columns', 'brand', 'genres', 'books', 'buckets', 'ips', 'files', 'items', 'prices',
        'author_ids', 'author_names', 'author_categories', 'board_role', 'grants', 'denies', 'selected',
    ];

    /** One phone, one code, one reason: never a list, whichever form sends it. */
    private const SINGLE = ['code', 'customer_phone', 'phone', 'kind', 'member', 'number', 'reason', 'own_bin', 'deductor_bin'];

    private const PLAIN_POSTS = ['payment/*', 'api/payment/*', 'track-order', 'track-order/*'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->query->all() as $name => $value) {
            if (is_array($value) ? ! in_array($name, self::LISTS, true) : ! mb_check_encoding((string) $value, 'UTF-8')) {
                $request->query->remove($name);
            }
        }
        foreach (['page', 'per_page'] as $name) {
            $value = $request->query->all()[$name] ?? null;
            if ($value !== null && (! preg_match('/^\d{1,6}$/', (string) (is_array($value) ? '' : $value)))) {
                $request->query->remove($name);
            }
        }
        if (! $request->isMethodSafe()) {
            $all = $request->is(self::PLAIN_POSTS);
            foreach ([$request->request, $request->isJson() ? $request->json() : null] as $bag) {
                foreach ($bag?->all() ?? [] as $name => $value) {
                    if (is_array($value) && ($all || in_array($name, self::SINGLE, true))) {
                        $bag->remove($name);
                    }
                }
            }
        }

        return $next($request);
    }
}
