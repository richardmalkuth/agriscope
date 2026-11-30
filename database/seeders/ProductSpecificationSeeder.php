<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;

class ProductSpecificationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $organization = Organization::whereName('Daybreak Fruit Cooperative')->first();
        $organization?->productSpecifications()->updateOrCreate(['code' => 'DEMO-BAN-01'], [
            'description' => 'Demo banana cluster pack',
            'grade' => 'A',
            'pack_type' => 'CP',
            'packs_per_box' => 12,
        ]);
    }
}
