<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasHash;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

/**
 * Submission
 *
 * One response to a form, as sent by the public form (Public\FormsController): the answers keyed by question name, as
 * SurveyJS gives them (kept apart in SubmissionPayload, read and written as $submission->data; queries that need them
 * join it with withAnswers()), and a little about how they came in (meta). collected_by is the staff member who filled it in
 * for someone (signed in, in the form's workspace); null when the respondent filled it in themselves. ip_address is
 * where it was sent from, shown to the form's team only. number is its place in the form (1, 2, 3 ...), shown as its
 * reference (RSP-12). Responses are archived out of the list, not deleted; only purging the form's responses deletes
 * them. Shown as "responses" in the app.
 */
#[Fillable(['data', 'meta'])]
#[Hidden(['id', 'workspace_id', 'form_id', 'collected_by', 'ip_address', 'flagged_by'])]
class Submission extends Model
{
    /** @use HasFactory<SubmissionFactory> */
    use BelongsToWorkspace, HasFactory, HasHash;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'number' => 'integer',
            'archived_at' => 'datetime',
            'flagged_at' => 'datetime',
        ];
    }

    /** @var array<array-key, mixed>|null answers set and not yet saved to the payload */
    private ?array $pendingData = null;

    /**
     * Numbers a new response after the form's last one (saved in a transaction that locks the form's row, so two at once
     * don't clash), and saves answers set on it to its payload once it's saved.
     */
    protected static function booted(): void
    {
        static::creating(function (Submission $submission) {
            $submission->number ??= (int) static::withoutGlobalScopes()->where('form_id', $submission->form_id)->max('number') + 1;
        });
        static::saved(function (Submission $submission) {
            if ($submission->pendingData === null) {
                return;
            }
            $payload = SubmissionPayload::query()->updateOrCreate(['submission_id' => $submission->getKey()], ['data' => $submission->pendingData]);
            $submission->setRelation('payload', $payload);
            unset($submission->attributes['data']);
            $submission->pendingData = null;
        });
    }

    /**
     * The answers: set ones not yet saved, else those joined in by withAnswers(), else its payload's (loaded once). Set,
     * they're saved to the payload with the response.
     */
    protected function data(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                if ($this->pendingData !== null) {
                    return $this->pendingData;
                }
                if (array_key_exists('data', $attributes)) {
                    $decoded = is_string($attributes['data']) ? json_decode($attributes['data'], true) : $attributes['data'];

                    return is_array($decoded) ? $decoded : [];
                }

                return $this->payload?->data ?? [];
            },
            set: function (mixed $value) {
                $this->pendingData = is_array($value) ? $value : (array) json_decode((string) $value, true);

                return [];
            },
        )->withoutObjectCaching();
    }

    /** Its answers, in their own table. */
    public function payload(): HasOne
    {
        return $this->hasOne(SubmissionPayload::class);
    }

    /** Brings each response's answers in with it (a join), for queries that filter on, search or show them. */
    public function scopeWithAnswers(Builder $query): void
    {
        $base = $query->getQuery();
        if (collect($base->joins)->contains(fn ($join) => $join->table === 'submission_payloads')) {
            return;
        }
        $query->leftJoin('submission_payloads', 'submission_payloads.submission_id', '=', 'submissions.id');
        if ($base->columns === null) {
            $query->select('submissions.*');
        }
        $query->addSelect('submission_payloads.data');
    }

    /** How people refer to it: RSP-12. */
    protected function reference(): Attribute
    {
        return Attribute::get(fn () => 'RSP-'.$this->number);
    }

    /** Responses in the list (not archived). */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** Archived responses. */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    /** The staff member who collected it, if one did. */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /** The files sent with it, kept in storage. */
    public function uploads(): HasMany
    {
        return $this->hasMany(Upload::class)->withoutGlobalScopes();
    }

    /**
     * Its answers with each "upload:{hash}" of its own files swapped for a signed link to the file, good until
     * $expires (webhooks, the API). Load uploads first when doing many.
     *
     * @return array<array-key, mixed>
     */
    public function dataWithFileLinks(\DateTimeInterface $expires): array
    {
        $data = $this->data ?? [];
        $uploads = $this->uploads->keyBy('hash');
        array_walk_recursive($data, function (mixed &$value) use ($uploads, $expires) {
            $hash = Upload::hashFrom($value);
            if ($hash && $uploads->has($hash)) {
                $value = URL::temporarySignedRoute('files.upload', $expires, ['upload' => $hash]);
            }
        });

        return $data;
    }

    /** Who set its flag last. */
    public function flagger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flagged_by');
    }

    /** The form answered. */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * One file of a question's answer, or null when there's no such file or it isn't one of the response's uploads. A
     * file question's or recording's answer is [{name, type, content}]; a signature pad's is the reference itself (index
     * 0). Either way the content refers to an upload kept in storage ("upload:{hash}").
     *
     * @return array{name: string, type: string, upload: Upload}|null
     */
    public function file(string $question, int $index): ?array
    {
        $answer = $this->data[$question] ?? null;
        $file = is_string($answer) ? ($index === 0 ? ['content' => $answer] : null) : (is_array($answer) ? ($answer[$index] ?? null) : null);
        if (! is_array($file)) {
            return null;
        }

        $upload = ($hash = Upload::hashFrom($file['content'] ?? null)) !== null ? $this->uploads()->where('hash', $hash)->first() : null;

        return $upload ? ['name' => $upload->name, 'type' => $upload->type, 'upload' => $upload] : null;
    }
}
