<?php

namespace App\Models;

use App\Models\Concerns\HasHash;
use App\Support\AuditEvents;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AuditLog
 *
 * One entry in the audit trail (App\Support\Audit records them): an event (AuditEvents), who did it (a person, an
 * integration key, or the system), what it was done to, what changed, and from where. Names are kept as they were then,
 * so an entry still reads after its person or record is gone. Never changed once written; pruned after the install's
 * retention (Admin › Settings › General, KEEP_DAYS by default; model:prune). A workspace's entries are its own; one
 * without a workspace is about the install or an account (sign-ins, users, settings), seen by install admins only.
 */
#[Hidden(['id', 'workspace_id', 'actor_id', 'subject_id'])]
class AuditLog extends Model
{
    use HasHash, MassPrunable;

    /** Kept this many days unless an admin chose otherwise. */
    const KEEP_DAYS = 365;

    /** The retention choices, in days (null: forever). */
    const RETENTIONS = [90, 365, 730, null];

    /** Written once: no updated_at. */
    const UPDATED_AT = null;

    /** Everything but the id is set by Audit::record. */
    protected $guarded = ['id'];

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** The workspace it happened in, if any. */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** How many days entries are kept; null for forever. */
    public static function keepDays(): ?int
    {
        $days = Settings::get('audit.keep_days', self::KEEP_DAYS);
        if ($days === 'forever') {
            return null;
        }

        return in_array($days, self::RETENTIONS, true) ? $days : self::KEEP_DAYS;
    }

    /** Entries past the retention (none when it's forever). */
    public function prunable(): Builder
    {
        $days = self::keepDays();

        return $days === null ? static::query()->whereRaw('1 = 0') : static::query()->where('created_at', '<', now()->subDays($days));
    }

    /** The event's kind: security, admin or data. */
    public function category(): string
    {
        return AuditEvents::category($this->event);
    }

    /** The event as people read it. */
    public function label(): string
    {
        return AuditEvents::label($this->event);
    }
}
