<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * ReportForm
 *
 * A form a report draws on: its place among the report's forms, the name SurveyQL queries know it by (alias) and the
 * filters its charts and queries use (App\Support\SubmissionFilters: from, to, rules).
 */
class ReportForm extends Pivot
{
    /** The table. */
    protected $table = 'report_forms';

    /** Has its own id. */
    public $incrementing = true;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'position' => 'integer',
        ];
    }
}
