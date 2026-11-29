<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Reports\ReportData;
use Illuminate\Support\Facades\Route;

/**
 * ReportsController
 *
 * A shared report, for anyone with its link (ReportShareController turns it on): what's published, its charts over
 * each form's filtered responses as members see them, and its query answers as they stood when it was published (the
 * responses themselves never reach the page). Not indexed by search engines.
 */
class ReportsController extends Controller
{
    /** The shared report, by its link's key. */
    public function show(string $key): string
    {
        abort_unless(preg_match('/^[a-f0-9]{20}$/', $key), 404);
        $report = Report::withoutGlobalScopes()->where('share_key', $key)->whereNotNull('published_at')->firstOrFail();

        // counted in the report's own workspace, whoever is signed in
        return app(CurrentWorkspace::class)->run(Workspace::findOrFail($report->workspace_id), function () use ($report) {
            $this->report = $report;
            $this->document = $report->publishedDocument();
            $this->forms = ReportData::forms($report);
            $this->summaries = ReportData::summaries($this->document, $this->forms);
            $this->answers = $report->answers ?? [];

            return view('public.reports.show', $this->data)->render();
        });
    }

    /** Registers the route (inside the report prefix). */
    public static function routes(): void
    {
        Route::get('/{key}', [self::class, 'show'])->name('public.reports.show')->middleware('throttle:60,1');
    }
}
