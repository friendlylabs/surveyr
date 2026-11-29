<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;
use App\Policies\Concerns\ChecksWorkspaceRole;
use Illuminate\Support\Facades\Gate;

/**
 * ReportPolicy
 *
 * A report shows its forms' responses, so reading it takes being able to see every one of them (FormPolicy@view).
 * Its starter, and whoever can edit all its forms, edit it; its starter and the workspace's managers delete it.
 */
class ReportPolicy
{
    use ChecksWorkspaceRole;

    /** The reports list: everyone (it shows the reports they can read). */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Reading the report: every form it draws on is one the user can see (one with none, its starter). */
    public function view(User $user, Report $report): bool
    {
        if ($this->managesWorkspace($user)) {
            return true;
        }
        $forms = $report->forms;

        return $forms->isEmpty()
            ? $report->user_id === $user->id
            : $forms->every(fn ($form) => Gate::forUser($user)->allows('view', $form));
    }

    /** Starting a report: anyone in the workspace. */
    public function create(User $user): bool
    {
        return true;
    }

    /** Editing the draft, its forms, filters and queries, publishing and the public link. */
    public function update(User $user, Report $report): bool
    {
        if (! $this->view($user, $report)) {
            return false;
        }

        return $this->managesWorkspace($user)
            || $report->user_id === $user->id
            || ($report->forms->isNotEmpty() && $report->forms->every(fn ($form) => Gate::forUser($user)->allows('update', $form)));
    }

    /** Deleting the report (its forms and responses are untouched). */
    public function delete(User $user, Report $report): bool
    {
        return $this->managesWorkspace($user) || ($report->user_id === $user->id && $this->view($user, $report));
    }
}
