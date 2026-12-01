<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PreventChangesInDemo
 *
 * On a demo install (surveyr.demo, SURVEYR_DEMO) turns away every request that would change something, so what it
 * guards can be looked at but not changed: the install's settings, its users, and the signed-in account's profile,
 * password, two-factor, passkeys and sessions (a demo's visitors share one account). Reads pass through.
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

        abort(403, __('This can\'t be changed on the demo.'));
    }
}
