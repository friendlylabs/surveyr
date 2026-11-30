<?php

namespace App\Http\Resources\Api\V2;

use App\Models\Integration;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * TokenOwnerResource
 *
 * The owner of the request's token (a User for a personal token, an Integration for an integration key), with the
 * workspace it works in and the token's name, abilities and expiry. Records are named by their hash.
 *
 * @mixin User|Integration
 */
class TokenOwnerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $this->currentAccessToken();
        $workspace = app(CurrentWorkspace::class)->get();
        $integration = $this->resource instanceof Integration;

        return [
            'type' => $integration ? 'integration' : 'user',
            'id' => $this->hash,
            'name' => $this->name,
            'email' => $this->when(! $integration, fn () => $this->email),
            // an integration key reaches every form, or only these
            'forms' => $this->when($integration, fn () => $this->all_forms ? 'all' : $this->forms->pluck('hash')->all()),
            'workspace' => $workspace ? ['id' => $workspace->hash, 'name' => $workspace->name] : null,
            'token' => [
                'name' => $token?->name,
                'abilities' => $token?->abilities ?? [],
                'expires_at' => $token?->expires_at?->toIso8601String(),
            ],
        ];
    }
}
