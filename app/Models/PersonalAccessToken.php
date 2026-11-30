<?php

namespace App\Models;

use App\Models\Concerns\HasHash;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * PersonalAccessToken
 *
 * An API token (Sanctum): a person's personal token, an integration key's, or the Collect app's on one of a person's
 * devices (kind app, made by signing in there; named after the device). It gets a public hash like every record a page
 * shows (HasHash), so revoking one posts its hash, never its id; the token itself is stored hashed by Sanctum and shown
 * once, when it's made, as a plain key with no id in it (HasApiKeys). Sanctum uses this model (AppServiceProvider).
 */
class PersonalAccessToken extends SanctumToken
{
    use HasHash;

    /** An API token or key someone made. */
    const KIND_TOKEN = 'token';

    /** The Collect app, signed in on a device. */
    const KIND_APP = 'app';

    /** Mass assignable. */
    protected $fillable = ['name', 'kind', 'token', 'abilities', 'expires_at'];

    /** Never in arrays or JSON. */
    protected $hidden = ['id', 'token', 'tokenable_type', 'tokenable_id'];

    /** The token a plain key is for, found by the key's hash alone (keys carry no id, HasApiKeys). */
    public static function findToken($token): ?static
    {
        return static::where('token', hash('sha256', (string) $token))->first();
    }

    /** Tokens of one kind. */
    public function scopeOfKind(Builder $query, string $kind): void
    {
        $query->where('kind', $kind);
    }
}
