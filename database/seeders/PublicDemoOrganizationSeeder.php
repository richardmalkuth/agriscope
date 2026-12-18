<?php

namespace Database\Seeders;

use App\Actions\ConfigureOrganizationRoles;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PublicDemoOrganizationSeeder extends Seeder
{
    public function run(ConfigureOrganizationRoles $roles, bool $withStarterFarm = true): void
    {
        DB::transaction(function () use ($roles, $withStarterFarm) {
            $org = Organization::where('demo_key', Organization::PUBLIC_DEMO)->first() ?? new Organization;
            if (! $org->exists) {
                $org->forceFill(['demo_key' => Organization::PUBLIC_DEMO, 'name' => 'AgriScope Demo', 'enabled_workflows' => ['production', 'inspection']])->save();
            }
            $roles->handle($org);
            $status = Artisan::call('catalog:import', [
                'file' => __DIR__.'/public-demo-catalog.csv',
                '--organization' => (string) $org->id,
                '--apply' => true,
            ]);
            if ($status !== 0) {
                throw new RuntimeException('Public demo catalog import failed: '.Artisan::output());
            }

            if (! $withStarterFarm || ! $org->wasRecentlyCreated) {
                return;
            }

            $grower = $org->growers()->firstOrCreate(['code' => 'CANOPY'], ['name' => 'Canopy Grove Cooperative']);
            $org->operationalSites()->firstOrCreate([
                'code' => '047',
                'operational_site_type_id' => OperationalSiteType::whereName('Farm')->soleValue('id'),
                'grower_id' => $grower->id,
            ], ['name' => 'Canopy Grove Farm', 'box_farm_code' => '047']);
        });
    }
}
