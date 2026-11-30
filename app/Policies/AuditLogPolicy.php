<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksWorkspaceRole;

/**
 * AuditLogPolicy
 *
 * A workspace's audit trail shows what everyone in it did, so only its Owner and Admins see it. Install admins see
 * the whole install's under Admin (the admin gate).
 */
class AuditLogPolicy
{
    use ChecksWorkspaceRole;

    /** The workspace's audit log. */
    public function viewAny(User $user): bool
    {
        return $this->managesWorkspace($user);
    }
}
