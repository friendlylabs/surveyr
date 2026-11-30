<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * ApiRequest
 *
 * One call to the API (LogApiRequest): which token made it, for whom, what it asked for and how it went. Kept KEEP_DAYS
 * days for the keys' activity, then pruned (routes/console.php).
 */
#[Fillable(['workspace_id', 'tokenable_type', 'tokenable_id', 'token_id', 'method', 'path', 'status', 'ip_address', 'duration_ms'])]
class ApiRequest extends Model
{
    use MassPrunable;

    /** Days a request is kept. */
    const KEEP_DAYS = 14;

    /** Only when it was made. */
    const UPDATED_AT = null;

    /** The user or integration whose token made it. */
    public function tokenable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Requests older than KEEP_DAYS. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
