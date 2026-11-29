<?php

namespace App\Policies;

use App\Models\FlagGroup;
use App\Models\User;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * FlagGroupPolicy
 *
 * Flag groups are shared across the workspace: everyone sees them and uses them on forms they can edit; anyone starts
 * one; its starter and the workspace's managers change or delete it.
 */
class FlagGroupPolicy
{
    use ChecksWorkspaceRole;

    /** The flags page: everyone in the workspace. */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Starting a group: anyone in the workspace. */
    public function create(User $user): bool
    {
        return true;
    }

    /** Renaming the group and changing its flags. */
    public function update(User $user, FlagGroup $group): bool
    {
        return $group->user_id === $user->id || $this->managesWorkspace($user);
    }

    /** Deleting the group (its forms' responses go unflagged). */
    public function delete(User $user, FlagGroup $group): bool
    {
        return $this->update($user, $group);
    }
}
