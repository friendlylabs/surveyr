<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasHash;
use App\Support\Reports\Document;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Report
 *
 * A written document over one or more forms (ReportForm, in order): sections of text and of charts
 * (App\Support\Reports\Document). Its editors change the draft; Publish copies the draft to what readers see, with
 * the answers of its SurveyQL queries at that moment (the public link shows those, so no responses leave the app).
 * Anyone who can see all its forms reads it; see ReportPolicy for the rest.
 */
#[Fillable(['title', 'description'])]
#[Hidden(['id', 'workspace_id', 'user_id', 'share_key'])]
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use BelongsToWorkspace, HasFactory, HasHash;

    /** Most forms a report draws on. */
    const MAX_FORMS = 10;

    /** Stores the documents complete, so their sections and charts keep their ids from one request to the next. */
    protected static function booted(): void
    {
        static::saving(function (Report $report) {
            $report->draft = Document::normalise($report->draft);
            if ($report->content !== null) {
                $report->content = Document::normalise($report->content);
            }
        });
    }

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'content' => 'array',
            'queries' => 'array',
            'answers' => 'array',
            'look' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /** Who started it. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The forms it draws on, in order, each with its SurveyQL name and filters. */
    public function forms(): BelongsToMany
    {
        return $this->belongsToMany(Form::class, 'report_forms')
            ->using(ReportForm::class)
            ->withPivot(['id', 'alias', 'filters', 'position'])
            ->withTimestamps()
            ->orderByPivot('position')
            ->orderByPivot('id');
    }

    /** Reports the user can read: none of their forms out of the user's sight, and one with no forms only its starter's. */
    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        return $query
            ->whereDoesntHave('forms', fn (Builder $forms) => $forms->whereNotIn('forms.id', Form::query()->visibleTo($user)->select('forms.id')))
            ->where(fn (Builder $query) => $query->has('forms')->orWhere('reports.user_id', $user->id));
    }

    /** The draft, complete (an empty document when there is none). */
    public function draftDocument(): array
    {
        return Document::normalise($this->draft);
    }

    /** What readers see, complete; null until it's published. */
    public function publishedDocument(): ?array
    {
        return $this->published_at ? Document::normalise($this->content) : null;
    }

    /** Whether the draft has changes readers don't see yet. */
    public function hasUnpublishedChanges(): bool
    {
        return ! $this->published_at || Document::normalise($this->draft) != Document::normalise($this->content);
    }

    /** The named SurveyQL expressions, complete. */
    public function queryList(): array
    {
        return Document::normaliseQueries($this->queries);
    }
}
