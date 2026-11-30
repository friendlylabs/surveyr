<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V2\TokenOwnerResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * MeController
 *
 * Who the token belongs to: the person (a personal token) or the integration key, the workspace it works in and what
 * the token may do. A quick way to check a token works.
 */
#[Group('Me', 'Who a token belongs to and what it may do.', weight: 1)]
class MeController extends Controller
{
    /**
     * Get the token's owner.
     *
     * Who the token belongs to, where it works and what it may do. A quick way to check a token works.
     */
    public function show(Request $request): TokenOwnerResource
    {
        return new TokenOwnerResource($request->user());
    }

    /** Registers the route. */
    public static function routes(): void
    {
        Route::get('/me', [self::class, 'show'])->name('me');
    }
}
