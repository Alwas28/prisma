<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\GrantScheme;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GrantScheme>
 */
class GrantSchemeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => 'Skema '.fake()->words(3, true),
            'activity_type' => fake()->randomElement(ActivityType::cases()),
            'description' => fake()->optional()->sentence(),
            'duration_months' => 12,
            'max_members' => 3,
            'requires_tkt' => false,
            'requirements' => null,
            'is_active' => true,
        ];
    }
}
