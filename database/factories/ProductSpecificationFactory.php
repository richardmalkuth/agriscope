<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\ProductSpecification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductSpecification>
 */
class ProductSpecificationFactory extends Factory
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
            'brand' => fake()->unique()->bothify('Demo ####??'),
            'pack_type' => 'HP', 'packs_per_box' => 6, 'nominal_box_weight_kg' => 13,
            'grade' => fake()->randomElement(['A', 'B']),
        ];
    }
}
