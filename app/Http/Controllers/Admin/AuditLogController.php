<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Workspace;
use App\Support\AuditEvents;
use App\Support\AuditQuery;
use App\Support\Workspaces;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * AuditLogController (admin)
 *
 * The install's whole audit trail, for install admins: sign-ins and account security, users and settings, and
 * everything done in the workspaces (filtered by workspace when there are several).
 */
class AuditLogController extends Controller
{
    /** Every entry, newest first. */
    public function index(Request $request): View
    {
        $this->multiple = Workspaces::multiple();
        $workspace = $this->multiple ? $request->query('workspace') : null;
        $query = AuditLog::query()->when($workspace, fn ($query) => $workspace === 'install'
            ? $query->whereNull('workspace_id')
            : $query->whereIn('workspace_id', Workspace::query()->where('hash', $workspace)->select('id')));

        $this->entries = AuditQuery::page($request, $query);
        $this->hasEntries = AuditLog::query()->exists();
        $this->categories = AuditEvents::categories();
        $this->workspaceOptions = $this->multiple
            ? ['install' => __('The install and accounts')] + Workspace::query()->orderBy('name')->pluck('name', 'hash')->all()
            : [];

        return view('admin.audit.index', $this->data);
    }

    /** Registers the route (inside the admin prefix). */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('audit');
    }
}
