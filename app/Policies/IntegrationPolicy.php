<?php

namespace App\Policies;

use App\Models\Integration;
use App\Models\User;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * IntegrationPolicy
 *
 * Integration keys reach the workspace's data without a person behind them, so only its Owner and Admins see, make,
 * change or revoke them.
 */
class IntegrationPolicy
{
    use ChecksWorkspaceRole;

    /** The keys list. */
    public function viewAny(User $user): bool
    {
        return $this->managesWorkspace($user);
    }

    /** Making a key. */
    public function create(User $user): bool
    {
        return $this->managesWorkspace($user);
    }

    /** Changing a key's name, abilities or forms, or rotating it. */
    public function update(User $user, Integration $integration): bool
    {
        return $this->managesWorkspace($user);
    }

    /** Revoking a key. */
    public function delete(User $user, Integration $integration): bool
    {
        return $this->managesWorkspace($user);
    }
}
