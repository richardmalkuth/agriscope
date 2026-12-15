<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function viewWorkflow(User $user, Organization $organization, string $workflow): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && isset(Organization::WORKFLOWS[$workflow])
            && in_array($workflow, $organization->enabled_workflows, true)
            && ($user->hasSystemAccess() || $user->can($workflow.'.view'));
    }

    public function viewProductionHistory(User $user, Organization $organization): bool
    {
        return $this->viewWorkflow($user, $organization, 'production')
            && ($user->hasSystemAccess() || $user->organizations()->whereKey($organization->id)->wherePivot('portal_only', false)->exists());
    }

    public function exportWeeklyProduction(User $user, Organization $organization): bool
    {
        return $this->viewProductionHistory($user, $organization) && ($user->hasSystemAccess() || $user->can('production.export'));
    }

    public function viewOperationalIssues(User $user, Organization $organization): bool
    {
        return $this->viewWorkflow($user, $organization, 'inspection')
            && ($user->hasSystemAccess() || $user->organizations()->whereKey($organization->id)->wherePivot('portal_only', false)->exists());
    }

    public function publishWeeklyInspections(User $user, Organization $organization): bool
    {
        return $this->viewOperationalIssues($user, $organization)
            && ($user->hasSystemAccess() || $user->can('inspection.manage-tasks'));
    }

    public function reviewCorrectiveTasks(User $user, Organization $organization): bool
    {
        return $this->viewOperationalIssues($user, $organization)
            && ($user->hasSystemAccess() || $user->can('inspection.manage-tasks'));
    }

    public function previewInspectionUpload(User $user, Organization $organization): bool
    {
        return $this->viewOperationalIssues($user, $organization)
            && ($user->hasSystemAccess() || $user->can('inspection.upload'));
    }

    public function viewFeedbackInbox(User $user, Organization $organization): bool
    {
        return $this->viewWorkflow($user, $organization, 'customer-feedback')
            && ($user->hasSystemAccess() || $user->organizations()->whereKey($organization->id)->wherePivot('portal_only', false)->exists());
    }

    public function respondToFeedback(User $user, Organization $organization): bool
    {
        return $this->viewFeedbackInbox($user, $organization) && ($user->hasSystemAccess() || $user->can('customer-feedback.respond'));
    }

    public function enterWeeklyProduction(User $user, Organization $organization): bool
    {
        return $this->viewProductionHistory($user, $organization)
            && ($user->hasSystemAccess() || $user->can('production.enter'));
    }

    public function manageProductCatalog(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && ($user->hasSystemAccess() || $user->hasRole('Organization Administrator'));
    }

    public function manageCustomers(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && ($user->hasSystemAccess() || $user->can('customers.manage'));
    }

    public function manageOperationalSites(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && ($user->hasSystemAccess() || $user->can('operational-sites.manage'));
    }

    public function reviewAccess(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && $user->hasSystemAccess();
    }

    public function viewAudit(User $user, Organization $organization): bool
    {
        return getPermissionsTeamId() === $organization->getKey()
            && ($user->hasSystemAccess() || $user->can('audit.view'));
    }
}
