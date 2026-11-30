<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * AuditQuery
 *
 * The audit log's list, newest first, narrowed by the page's filters: a search over who, what and the event, the kind
 * (security, admin, data), and (install admins) the workspace.
 *   AuditQuery::page($request, AuditLog::query()->where('workspace_id', $id))
 */
class AuditQuery
{
    /** Entries on a page. */
    const PER_PAGE = 50;

    /**
     * A page of the entries, filtered.
     *
     * @param  Builder<AuditLog>  $query
     */
    public static function page(Request $request, Builder $query): LengthAwarePaginator
    {
        $search = trim((string) $request->query('q'));
        $category = $request->query('category');

        return $query
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $events = array_keys(array_filter(AuditEvents::all(), fn (array $event) => str_contains(mb_strtolower($event[1]), mb_strtolower($search))));
                $query->where(fn (Builder $query) => $query->where('actor_name', 'like', $like)->orWhere('subject_label', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)->orWhereIn('event', $events));
            })
            ->when(array_key_exists((string) $category, AuditEvents::categories()), fn (Builder $query) => $query->whereIn('event', AuditEvents::of($category)))
            ->with('workspace:id,name')
            ->latest('created_at')->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }
}
