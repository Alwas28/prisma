<?php

namespace Database\Factories;

use App\Enums\MonitoringMethod;
use App\Enums\MonitoringStatus;
use App\Models\MonitoringVisit;
use App\Models\Proposal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitoringVisit>
 */
class MonitoringVisitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'proposal_id' => Proposal::factory(),
            'scheduled_at' => now()->addWeek()->setTime(9, 0),
            'method' => MonitoringMethod::SiteVisit,
            'location' => 'Lokasi kegiatan',
            'status' => MonitoringStatus::Scheduled,
        ];
    }
}
