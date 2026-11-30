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
            'code' => fake()->unique()->bothify('DEMO-####??'),
            'description' => fake()->words(3, true),
            'grade' => fake()->randomElement(['A', 'B']),
        ];
    }
}
