<?php

namespace Database\Factories;

use App\Models\Announcement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(5),
            'body' => fake()->paragraphs(2, true),
            'audience' => null,
            'is_pinned' => false,
            'published_at' => now()->subHour(),
            'expires_at' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => ['published_at' => null]);
    }

    /**
     * @param  list<string>  $roles
     */
    public function forRoles(array $roles): static
    {
        return $this->state(fn (array $attributes) => ['audience' => $roles]);
    }
}
