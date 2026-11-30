<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasHash;
use Database\Factories\ConnectorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Connector
 *
 * A ready-made integration a workspace's admins set up (Integrations › Connectors), following every form of the
 * workspace or only those chosen (forms()):
 *   - digest: an email to chosen members each day or week, with the new responses to the forms they may see
 *     (settings: frequency, weekday, hour, recipients; App\Support\Connectors\Digests)
 *   - sheets: each response copied as a row into a Google spreadsheet, a tab per form (settings: the spreadsheet and
 *     the Google account; secrets: its refresh token; App\Support\Connectors\GoogleSheets)
 * `error` says why the last run failed, until one works again.
 */
#[Fillable(['type', 'name', 'all_forms', 'settings'])]
#[Hidden(['id', 'workspace_id', 'user_id', 'secrets'])]
class Connector extends Model
{
    /** @use HasFactory<ConnectorFactory> */
    use BelongsToWorkspace, HasFactory, HasHash;

    /** An email digest of new responses. */
    const DIGEST = 'digest';

    /** Responses copied into a Google spreadsheet. */
    const SHEETS = 'sheets';

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'all_forms' => 'boolean',
            'settings' => 'array',
            'secrets' => 'encrypted:array',
            'last_run_at' => 'datetime',
        ];
    }

    /** Who made it. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The forms it follows when it doesn't follow them all, each with its state (a sheet tab and its columns). */
    public function forms(): BelongsToMany
    {
        return $this->belongsToMany(Form::class, 'connector_forms')->withPivot('state');
    }

    /** The forms it follows, as a query of its workspace's forms. */
    public function followedForms(): Builder
    {
        return Form::withoutGlobalScopes()->where('forms.workspace_id', $this->workspace_id)
            ->unless($this->all_forms, fn (Builder $query) => $query->whereIn('forms.id', $this->forms()->select('forms.id')));
    }

    /** Whether it follows the form. */
    public function follows(Form $form): bool
    {
        return $form->workspace_id === $this->workspace_id && ($this->all_forms || $this->forms()->whereKey($form->id)->exists());
    }

    /** A setting of its type's. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    /** Notes a run: it worked (the error clears), or why it didn't. */
    public function ran(?string $error = null): void
    {
        $this->forceFill(['last_run_at' => now(), 'error' => $error ? mb_substr($error, 0, 500) : null])->save();
    }

    /** Connectors of one type. */
    public function scopeOfType(Builder $query, string $type): void
    {
        $query->where('type', $type);
    }
}
