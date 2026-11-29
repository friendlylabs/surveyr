<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Zone;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * ZonePolicy
 *
 * Zones are shared across the workspace (their data is public through the link anyway): everyone sees them and anyone
 * starts one. Its owner, its editors and the workspace's managers change its data; its owner and the managers decide
 * who edits it, whether the link is on, and delete it.
 */
class ZonePolicy
{
    use ChecksWorkspaceRole;

    /** The zones list: everyone in the workspace. */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Opening the zone: everyone in the workspace. */
    public function view(User $user, Zone $zone): bool
    {
        return true;
    }

    /** Starting a zone: anyone in the workspace. */
    public function create(User $user): bool
    {
        return true;
    }

    /** Changing its name, sheets, columns and rows. */
    public function update(User $user, Zone $zone): bool
    {
        return $this->manage($user, $zone) || $zone->isEditor($user);
    }

    /** Who edits it and whether the public link is on. */
    public function manage(User $user, Zone $zone): bool
    {
        return $zone->user_id === $user->id || $this->managesWorkspace($user);
    }

    /** Deleting the zone (forms using its link lose their choices). */
    public function delete(User $user, Zone $zone): bool
    {
        return $this->manage($user, $zone);
    }
}
