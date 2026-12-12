<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ConfigureOrganizationRoles
{
    public function handle(Organization $organization, ?User $firstAdministrator = null): void
    {
        $previousTeam = getPermissionsTeamId();
        try {
            setPermissionsTeamId($organization->id);
            $audit = Permission::findOrCreate('audit.view', 'web');
            $review = Permission::findOrCreate('access-requests.review', 'web');
            $workflowPermissions = [];
            foreach (array_keys(Organization::WORKFLOWS) as $workflow) {
                $workflowPermissions[] = Permission::findOrCreate($workflow.'.view', 'web');
            }
            $work = Permission::findOrCreate('inspection.work', 'web');
            $upload = Permission::findOrCreate('inspection.upload', 'web');
            $manageTasks = Permission::findOrCreate('inspection.manage-tasks', 'web');
            $export = Permission::findOrCreate('production.export', 'web');
            $respond = Permission::findOrCreate('customer-feedback.respond', 'web');
            $entry = Permission::findOrCreate('production.enter', 'web');
            Role::findOrCreate('Data Encoder', 'web')->givePermissionTo($entry, 'production.view', $work, 'inspection.view');
            Role::findOrCreate('Operations Manager', 'web')->givePermissionTo($upload, $manageTasks, $work, $export, $respond, $entry, $audit, ...$workflowPermissions);
            if ($organization->isPublicDemo()) {
                Role::findOrCreate(Organization::COORDINATOR_ROLE, 'web')->syncPermissions([$upload, 'inspection.view', 'production.view']);
            }
            Role::findOrCreate('Viewer', 'web');
            foreach (Customer::PORTAL_ROLES as $role) {
                Role::findOrCreate($role, 'web');
            }
            $admin = Role::findOrCreate('Organization Administrator', 'web')->givePermissionTo($upload, $work, $export, $respond, $entry, $review, $audit, Permission::findOrCreate('customers.manage', 'web'), Permission::findOrCreate('operational-sites.manage', 'web'), ...$workflowPermissions);
            if ($firstAdministrator) {
                $firstAdministrator->organizations()->attach($organization);
                $firstAdministrator->unsetRelation('roles')->assignRole($admin);
            }
        } finally {
            $firstAdministrator?->unsetRelation('roles')->unsetRelation('permissions');
            setPermissionsTeamId($previousTeam);
        }
    }
}
