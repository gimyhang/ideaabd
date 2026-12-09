<?php

namespace App\Http\Controllers;

use App\Support\ShortLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /p/12, /e/3, /w/7, /a/41, /l/120 → the item's page (see App\Support\ShortLink). */
class ShortLinkController extends Controller
{
    public function go(Request $request, string $prefix, string $id): RedirectResponse
    {
        $target = ShortLink::target($prefix, (int) $id);
        abort_unless($target, 404);
        $query = $request->getQueryString();

        return redirect($target . ($query ? '?' . $query : ''), 301);
    }
}
