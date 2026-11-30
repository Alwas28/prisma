<?php

namespace Database\Factories;

use App\Models\GrantPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GrantPeriod>
 */
class GrantPeriodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'year' => fake()->unique()->numberBetween(2020, 2060),
            'description' => fake()->optional()->sentence(),
        ];
    }
}
