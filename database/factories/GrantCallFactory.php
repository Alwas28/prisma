<?php

namespace Database\Factories;

use App\Enums\GrantStage;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GrantCall>
 */
class GrantCallFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'grant_period_id' => GrantPeriod::factory(),
            'name' => 'Pembukaan Hibah '.fake()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'is_published' => true,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_published' => false,
        ]);
    }

    /**
     * Jadwalkan tahapan dengan rentang tanggal ['stage' => ['Y-m-d', 'Y-m-d']].
     *
     * @param  array<string, array{0: string, 1: string}>  $schedule
     */
    public function withSchedule(array $schedule): static
    {
        return $this->afterCreating(function (GrantCall $call) use ($schedule) {
            foreach ($schedule as $stage => [$start, $end]) {
                $call->stages()->create([
                    'stage' => GrantStage::from($stage),
                    'start_date' => $start,
                    'end_date' => $end,
                ]);
            }
        });
    }
}
