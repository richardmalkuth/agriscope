<?php

namespace Database\Seeders;

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(ConfigureOrganizationRoles $configureRoles): void
    {
        foreach (['Daybreak Fruit Cooperative', 'Cloudbank Growers'] as $name) {
            $organization = Organization::query()->firstOrCreate(['name' => $name]);
            $configureRoles->handle($organization);
        }
    }
}
