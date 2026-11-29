<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * ReportShareController
 *
 * A report's public link (Public\ReportsController shows it): turned on with a new key, so a link turned off and on
 * again is a new one, and turned off. Only a published report is shared; readers of the link see what's published,
 * with the query answers saved at publishing.
 */
class ReportShareController extends Controller
{
    /** Turns the public link on, with a new key. */
    public function store(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        abort_unless($report->published_at, 422, __('Publish the report before sharing it.'));

        $report->share_key = bin2hex(random_bytes(10));
        $report->save();
        $this->redirect = self::back($request, $report);

        return $this->jsonSuccess(__('Public link turned on'));
    }

    /** Turns the public link off; the link stops working. */
    public function destroy(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);

        $report->share_key = null;
        $report->save();
        $this->redirect = self::back($request, $report);

        return $this->jsonSuccess(__('Public link turned off'));
    }

    /** Back to the page the dialog was opened on: the editor (return=edit) or the report. */
    private static function back(Request $request, Report $report): string
    {
        return route($request->input('return') === 'edit' ? 'reports.edit' : 'reports.show', $report);
    }

    /** Registers the routes (inside the reports prefix). */
    public static function routes(): void
    {
        Route::post('/{report}/share', [self::class, 'store'])->name('reports.share');
        Route::post('/{report}/share/delete', [self::class, 'destroy'])->name('reports.share.destroy');
    }
}
