<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ZoneChange
 *
 * One saved batch of a zone's changes (the sheet library's ops, each naming its sheet; ZoneChanges), under the zone
 * version it made: editors' pages fetch the batches after the version they have, so they see each other's edits.
 * Kept KEEP_DAYS days; a page older than that reloads the zone instead.
 */
#[Fillable(['zone_id', 'version', 'user_id', 'ops'])]
#[Hidden(['id', 'zone_id', 'user_id'])]
class ZoneChange extends Model
{
    use Prunable;

    /** Days a batch is kept. */
    const KEEP_DAYS = 30;

    /** Only the time it was saved. */
    const UPDATED_AT = null;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'ops' => 'array',
            'version' => 'integer',
        ];
    }

    /** Its zone. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Who saved it. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Batches older than KEEP_DAYS days. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
