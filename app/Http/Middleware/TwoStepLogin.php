<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Support\TwoStep;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Whoever switched on the second step sees nothing of the account until the code is given, however they signed in. */
class TwoStepLogin
{
    private const OPEN = ['two-step.show', 'two-step.check', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! TwoStep::on($user) || $request->routeIs(self::OPEN) || ! $request->hasSession()
            || $request->session()->has(ImpersonationController::SESSION_KEY) || TwoStep::passed($request, $user)) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => 'লগইনের দ্বিতীয় ধাপ বাকি। পাতাটি আবার খুলুন।', 'redirect' => route('two-step.show')], 423);
        }
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('two-step.show');
    }
}
