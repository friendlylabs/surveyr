<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasHash;
use Database\Factories\ZoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Zone
 *
 * A shared set of data sheets (ZoneSheet) forms pull their choices from, through the zone's public link
 * (Public\ZonesController, in legacy's format; App\Support\Zones\ZoneFeed). Everyone in the workspace sees it; its
 * owner, its editors and the workspace's managers change it (ZonePolicy). `version` goes up on every change, so the
 * published file and the link's ETag follow it.
 */
#[Fillable(['name', 'description', 'is_public'])]
#[Hidden(['id', 'workspace_id', 'user_id', 'legacy_key'])]
class Zone extends Model
{
    /** @use HasFactory<ZoneFactory> */
    use BelongsToWorkspace, HasFactory, HasHash;

    /** Defaults, as the columns have them, so a new zone has them before it's read back. */
    protected $attributes = [
        'is_public' => true,
        'version' => 1,
    ];

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'version' => 'integer',
        ];
    }

    /** Its owner. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Who else edits it. */
    public function editors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'zone_user')->withTimestamps();
    }

    /** Its sheets, in tab order. */
    public function sheets(): HasMany
    {
        return $this->hasMany(ZoneSheet::class)->orderBy('position')->orderBy('id');
    }

    /** Every row of every sheet. */
    public function rows(): HasManyThrough
    {
        return $this->hasManyThrough(ZoneRow::class, ZoneSheet::class, 'zone_id', 'sheet_id');
    }

    /** The forms reading it through its public link, one record per form and sheet (ZoneReferences). */
    public function formReferences(): HasMany
    {
        return $this->hasMany(FormZone::class);
    }

    /** True when the user is one of its editors. */
    public function isEditor(User $user): bool
    {
        return $this->editors()->whereKey($user->id)->exists();
    }

    /** The zone with the public link's code: its hash, or (for links from legacy forms) md5 of its legacy id. */
    public static function findByCode(string $code): ?self
    {
        $column = match (true) {
            (bool) preg_match('/^[a-f0-9]{20}$/', $code) => 'hash',
            (bool) preg_match('/^[a-f0-9]{32}$/', $code) => 'legacy_key',
            default => null,
        };

        return $column ? static::withoutGlobalScopes()->where($column, $code)->first() : null;
    }

    /** The public link forms use for choices. */
    public function publicUrl(?string $sheet = null): string
    {
        return route('zones.public', array_filter(['code' => $this->hash, 'sheet' => $sheet]));
    }

    /** Marks a change: the version goes up, so the published file is rebuilt on its next read. */
    public function touchVersion(): void
    {
        $this->increment('version');
    }
}
