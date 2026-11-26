<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function reviewAccess(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && ($user->hasSystemAccess() || $user->can('access-requests.review'));
    }

    public function viewAudit(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && ($user->hasSystemAccess() || $user->can('audit.view'));
    }
}
