<?php

namespace Database\Factories;

use App\Models\TktInstrument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TktInstrument>
 */
class TktInstrumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'TKT-'.strtoupper(fake()->unique()->lexify('????')),
            'version' => 1,
            'name' => 'Instrumen TKT '.fake()->word(),
            'field' => 'Umum',
            'description' => null,
            'passing_threshold' => 80,
            'is_active' => false,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
        ]);
    }

    /**
     * Tambahkan indikator berbobot 1 untuk level 1 sampai $upToLevel.
     */
    public function withIndicators(int $perLevel = 2, int $upToLevel = 9): static
    {
        return $this->afterCreating(function (TktInstrument $instrument) use ($perLevel, $upToLevel) {
            foreach (range(1, $upToLevel) as $level) {
                foreach (range(1, $perLevel) as $position) {
                    $instrument->indicators()->create([
                        'level' => $level,
                        'position' => $position,
                        'statement' => "Indikator {$position} level {$level}",
                    ]);
                }
            }
        });
    }
}
