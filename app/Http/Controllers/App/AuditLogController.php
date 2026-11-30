<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\AuditEvents;
use App\Support\AuditQuery;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * AuditLogController
 *
 * The workspace's audit log, for its Owner and Admins: what was done in it (forms, responses, zones, spaces, flag
 * groups, keys and connectors), by whom, when and from where. Sign-ins and the install's own changes are in Admin ›
 * Audit log.
 */
class AuditLogController extends Controller
{
    /** The workspace's entries, newest first. */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AuditLog::class);

        $workspace = app(CurrentWorkspace::class)->get();
        $this->entries = AuditQuery::page($request, AuditLog::query()->where('workspace_id', $workspace->id));
        $this->hasEntries = AuditLog::query()->where('workspace_id', $workspace->id)->exists();
        $this->categories = AuditEvents::categories();

        return view('app.audit.index', $this->data);
    }

    /** Registers the route. */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('audit');
    }
}
