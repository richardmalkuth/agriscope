<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function viewAudit(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && $user->can('audit.view');
    }
}
