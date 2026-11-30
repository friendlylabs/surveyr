<?php

namespace App\Http\Middleware;

use App\Models\Integration;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ResolveApiWorkspace
 *
 * For the API, after auth:sanctum: sets the workspace the token works in (App\Support\CurrentWorkspace), so every
 * query and route binding stays inside it. A personal token works in its person's workspace (as the app does, through
 * ResolveCurrentWorkspace); an integration key in the workspace it was made in. A disabled person's tokens stop working.
 */
class ResolveApiWorkspace
{
    /** Takes the request's CurrentWorkspace holder and the app's workspace resolver. */
    public function __construct(private CurrentWorkspace $currentWorkspace, private ResolveCurrentWorkspace $appWorkspace) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $owner = $request->user();

        if ($owner instanceof User) {
            abort_if($owner->isDisabled(), 403, __('This account is disabled. Ask an admin to enable it.'));

            return $this->appWorkspace->handle($request, $next);
        }

        if ($owner instanceof Integration) {
            $this->currentWorkspace->set($owner->workspace);

            return $next($request);
        }

        // a token without a known owner never reaches workspace data
        abort(401, __('Unauthenticated'));
    }
}
