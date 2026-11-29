<?php

namespace Database\Factories;

use App\Models\Grower;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Grower>
 */
class GrowerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'code' => fake()->unique()->bothify('G-####??'),
            'organization_id' => Organization::factory(),
        ];
    }
}
