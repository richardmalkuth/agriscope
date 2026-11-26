<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $permission = Permission::findOrCreate('audit.view', 'web');
        $previousTeam = getPermissionsTeamId();
        try {
            foreach (['Daybreak Fruit Cooperative', 'Cloudbank Growers'] as $name) {
                $organization = Organization::query()->firstOrCreate(['name' => $name]);
                setPermissionsTeamId($organization->getKey());
                Role::findOrCreate('Operations Manager', 'web')->givePermissionTo($permission);
                Role::findOrCreate('Viewer', 'web');
            }
        } finally {
            setPermissionsTeamId($previousTeam);
        }
    }
}
