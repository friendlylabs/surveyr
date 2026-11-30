<?php

namespace App\Models\Concerns;

use App\Models\PersonalAccessToken;
use DateTimeInterface;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;

/**
 * HasApiKeys
 *
 * Sanctum's API tokens, issued as a plain key ("surveyr_…") without Sanctum's "{id}|" prefix; the key is found by its
 * hash alone (PersonalAccessToken::findToken).
 */
trait HasApiKeys
{
    use HasApiTokens;

    /**
     * Makes a token; the plain key is in the result, shown once.
     *
     * @param  list<string>  $abilities
     * @param  string  $kind  PersonalAccessToken::KIND_TOKEN, or KIND_APP for the Collect app on a device
     */
    public function createToken(string $name, array $abilities = ['*'], ?DateTimeInterface $expiresAt = null, string $kind = PersonalAccessToken::KIND_TOKEN): NewAccessToken
    {
        $plainTextToken = $this->generateTokenString();

        $token = $this->tokens()->create([
            'name' => $name,
            'kind' => $kind,
            'token' => hash('sha256', $plainTextToken),
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        return new NewAccessToken($token, $plainTextToken);
    }
}
