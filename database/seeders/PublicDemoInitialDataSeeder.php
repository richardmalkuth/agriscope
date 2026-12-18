<?php

namespace Database\Seeders;

use App\Models\OperationalSiteType;
use App\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PublicDemoInitialDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $json = file_get_contents(__DIR__.'/public-demo-sites.json');
        if ($json === false) {
            throw new RuntimeException('The fictional demo site catalog is unavailable.');
        }
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->callWith(PublicDemoOrganizationSeeder::class, ['withStarterFarm' => false]);
        $organization = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
        DB::transaction(function () use ($organization, $data): void {
            $growers = [];
            foreach ($data['growers'] as $row) {
                $growers[$row['code']] = $organization->growers()->withTrashed()->firstOrCreate(
                    ['code' => $row['code']], ['name' => $row['name']],
                );
            }
            $types = OperationalSiteType::whereIn('name', ['Farm', 'Packing Facility'])->pluck('id', 'name');
            $sites = [];
            foreach ($data['sites'] as $row) {
                $sites[$row['code']] = $organization->operationalSites()->withTrashed()->firstOrCreate(
                    ['code' => $row['code'], 'operational_site_type_id' => $types[$row['type']], 'grower_id' => $row['grower'] === null ? null : $growers[$row['grower']]->id],
                    ['name' => $row['name'], 'box_farm_code' => $row['box_code']],
                );
            }
            foreach ($data['assignments'] as $row) {
                $farm = $sites[$row['farm']];
                $facility = $sites[$row['facility']];
                DB::table('farm_facility_assignments')->insertOrIgnore([
                    'organization_id' => $organization->id,
                    'grower_id' => $farm->grower_id, 'farm_id' => $farm->id, 'facility_id' => $facility->id,
                    'packing_house_code' => $facility->code, 'production_ph_code' => $farm->box_farm_code,
                ]);
            }
            foreach ($data['sub_farms'] as $row) {
                $sites[$row['farm']]->subFarms()->withTrashed()->firstOrCreate(['code' => $row['code']], ['name' => $row['name']]);
            }
        });
    }
}
