<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PreventChangesInDemo
 *
 * On a demo install (surveyr.demo, SURVEYR_DEMO) turns away every request that would change something, so the
 * routes it guards (the install's settings) can be looked at but not saved or tested. Reads pass through.
 */
class PreventChangesInDemo
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('surveyr.demo') || $request->isMethodSafe()) {
            return $next($request);
        }

        abort(403, __('Settings can\'t be changed on the demo.'));
    }
}
