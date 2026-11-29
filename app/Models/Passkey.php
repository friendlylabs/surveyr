<?php

namespace App\Models;

use App\Models\Concerns\HasHash;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Laravel\Passkeys\Passkey as BasePasskey;

/**
 * Passkey
 *
 * A passkey a user signs in with (laravel/passkeys' model, registered in FortifyServiceProvider), with a public hash
 * like every other record, so removing one posts /profile/passkeys/{hash}/delete rather than its id.
 */
#[Hidden(['id', 'user_id', 'credential'])]
class Passkey extends BasePasskey
{
    use HasHash;
}
