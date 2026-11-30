<?php

namespace Database\Factories;

use App\Models\HelpArticle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<HelpArticle>
 */
class HelpArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->sentence(5), '.');

        return [
            'category' => fake()->randomElement(array_keys(HelpArticle::CATEGORIES)),
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(1, 99999),
            'summary' => fake()->sentence(12),
            'body' => "## Langkah\n\n1. ".fake()->sentence()."\n2. ".fake()->sentence(),
            'audience' => null,
            'sort_order' => 0,
            'is_published' => true,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['is_published' => false]);
    }

    /**
     * @param  list<string>  $roles
     */
    public function forRoles(array $roles): static
    {
        return $this->state(fn () => ['audience' => $roles]);
    }
}
