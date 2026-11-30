<?php

namespace Database\Factories;

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\ResearchRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResearchRecord>
 */
class ResearchRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => ResearchRecordType::Article,
            'source' => ResearchRecordSource::Manual,
            'title' => rtrim(fake()->sentence(9), '.'),
            'year' => fake()->numberBetween(2018, 2026),
            'authors' => fake()->name().', '.fake()->name(),
            'venue' => 'Jurnal '.fake()->words(2, true),
            'doi' => '10.'.fake()->numberBetween(1000, 9999).'/'.fake()->unique()->bothify('jrn.####.??##'),
            'citations' => fake()->numberBetween(0, 30),
        ];
    }

    public function ofType(ResearchRecordType $type): static
    {
        return $this->state(fn () => ['type' => $type, 'doi' => $type->isPublication() ? fake()->unique()->bothify('10.5555/x.####??') : null]);
    }

    public function verified(): static
    {
        return $this->state(fn () => ['verified_at' => now()]);
    }
}
