<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasApiKeys;
use App\Models\Concerns\HasHash;
use App\Support\Api\Abilities;
use Database\Factories\IntegrationFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laravel\Sanctum\NewAccessToken;

/**
 * Integration
 *
 * An integration key: an API key a workspace's admins make for a system rather than a person, so it keeps working
 * when its maker leaves. It holds one Sanctum token (issueToken makes it, rotateToken gives it a new secret), carrying its abilities
 * (App\Support\Api\Abilities), and reaches every form of the workspace or only those chosen (forms()). On the API it
 * is the request's user, in its own workspace (ResolveApiWorkspace).
 */
#[Fillable(['name', 'description', 'abilities', 'all_forms'])]
#[Hidden(['id', 'workspace_id', 'user_id'])]
class Integration extends Model implements AuthenticatableContract
{
    /** @use HasFactory<IntegrationFactory> */
    use Authenticatable, BelongsToWorkspace, HasApiKeys, HasFactory, HasHash;

    /** Longest name. */
    const NAME_MAX = 80;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'all_forms' => 'boolean',
        ];
    }

    /** Who made it. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The forms it reaches when it doesn't reach them all. */
    public function forms(): BelongsToMany
    {
        return $this->belongsToMany(Form::class, 'integration_forms');
    }

    /**
     * Makes its token, ending the one before: the plain key is in the result, shown once.
     *
     * @param  ?\DateTimeInterface  $expiresAt  when the key stops working; null for never
     */
    public function issueToken(?\DateTimeInterface $expiresAt = null): NewAccessToken
    {
        $this->tokens()->delete();

        return $this->createToken($this->name, Abilities::clean($this->abilities ?? []), $expiresAt);
    }

    /**
     * Gives its token a new secret in place, for as long as the old one was made to last: the old secret stops at once;
     * the token keeps its record, name and abilities. Returns the new plain key, shown once.
     */
    public function rotateToken(): string
    {
        $token = $this->tokens()->first();
        if (! $token) {
            return $this->issueToken()->plainTextToken;
        }

        $plain = $this->generateTokenString();
        $lifetime = $token->expires_at ? (int) $token->created_at->diffInSeconds($token->expires_at) : null;
        $token->forceFill([
            'token' => hash('sha256', $plain),
            'created_at' => now(),
            'expires_at' => $lifetime ? now()->addSeconds($lifetime) : null,
            'last_used_at' => null,
        ])->save();

        return $plain;
    }

    /** The forms it may reach, as a query of this workspace's forms. */
    public function reachableForms(): Builder
    {
        return Form::query()->unless($this->all_forms, fn (Builder $query) => $query->whereIn('forms.id', $this->forms()->select('forms.id')));
    }

    /** No password: it signs in by its token only. */
    public function getAuthPassword(): string
    {
        return '';
    }
}
