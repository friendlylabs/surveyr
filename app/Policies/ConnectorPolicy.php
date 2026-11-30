<?php

namespace App\Policies;

use App\Models\Connector;
use App\Models\User;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * ConnectorPolicy
 *
 * Connectors send the workspace's responses elsewhere (an inbox, a spreadsheet), so only its Owner and Admins see,
 * set up, change or remove them.
 */
class ConnectorPolicy
{
    use ChecksWorkspaceRole;

    /** The connectors list. */
    public function viewAny(User $user): bool
    {
        return $this->managesWorkspace($user);
    }

    /** Setting one up. */
    public function create(User $user): bool
    {
        return $this->managesWorkspace($user);
    }

    /** Changing one, or connecting its account again. */
    public function update(User $user, Connector $connector): bool
    {
        return $this->managesWorkspace($user);
    }

    /** Removing one. */
    public function delete(User $user, Connector $connector): bool
    {
        return $this->managesWorkspace($user);
    }
}
