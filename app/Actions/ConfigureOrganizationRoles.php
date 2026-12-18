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
            $encoder = [$entry, 'production.view', $upload, $work, 'inspection.view'];
            $manager = [...$encoder, $manageTasks, $export, $respond, ...$workflowPermissions];
            Role::findOrCreate('Encoder', 'web')->syncPermissions($encoder);
            Role::findOrCreate('Manager', 'web')->syncPermissions($manager);
            Role::findOrCreate(Customer::ROLE, 'web')->syncPermissions([]);
            $admin = Role::findOrCreate('Organization Administrator', 'web')->syncPermissions([
                ...$manager, $audit, Permission::findOrCreate('customers.manage', 'web'), Permission::findOrCreate('operational-sites.manage', 'web'),
            ]);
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
