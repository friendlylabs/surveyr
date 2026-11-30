<?php

namespace App\Http\Middleware;

use App\Models\ApiRequest;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * LogApiRequest
 *
 * Notes each API call made with a token (ApiRequest), once the response has gone: the token and its owner, the method,
 * path, status, address and how long it took. Calls without a token (refused before auth) aren't kept.
 */
class LogApiRequest
{
    /** Takes the request's CurrentWorkspace holder. */
    public function __construct(private CurrentWorkspace $currentWorkspace) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('api_started_at', microtime(true));

        return $next($request);
    }

    /** Writes the request down after the response is sent. */
    public function terminate(Request $request, Response $response): void
    {
        $owner = $request->user();
        $token = $owner?->currentAccessToken();
        if (! $owner || ! $token) {
            return;
        }

        ApiRequest::create([
            'workspace_id' => $this->currentWorkspace->id(),
            'tokenable_type' => $owner->getMorphClass(),
            'tokenable_id' => $owner->getKey(),
            'token_id' => $token->getKey(),
            'method' => $request->method(),
            'path' => Str::limit('/'.$request->path(), 250, ''),
            'status' => $response->getStatusCode(),
            'ip_address' => $request->ip(),
            'duration_ms' => (int) round((microtime(true) - $request->attributes->get('api_started_at', microtime(true))) * 1000),
        ]);
    }
}
