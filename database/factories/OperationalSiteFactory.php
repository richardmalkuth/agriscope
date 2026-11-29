<?php

namespace Database\Factories;

use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationalSite>
 */
class OperationalSiteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'operational_site_type_id' => fn (): int => OperationalSiteType::whereName('Farm')->sole()->id,
            'grower_id' => fn (array $attributes): int => Grower::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'code' => fake()->unique()->bothify('F-####??'),
            'name' => fake()->company().' Farm',
        ];
    }
}
