<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SubmissionPayload
 *
 * A response's answers, kept apart from the response (one row each, keyed by the response) so lists, counts and charts
 * of responses never carry them. Read and written through Submission::$data; queries that need the answers join it with
 * Submission::scopeWithAnswers.
 */
#[Fillable(['data'])]
class SubmissionPayload extends Model
{
    /** Keyed by its response. */
    protected $primaryKey = 'submission_id';

    /** The key is the response's, not its own. */
    public $incrementing = false;

    /** No timestamps: the response has them. */
    public $timestamps = false;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    /** Its response. */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }
}
