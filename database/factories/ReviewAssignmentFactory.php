<?php

namespace Database\Factories;

use App\Enums\ReviewAssignmentStatus;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReviewAssignment>
 */
class ReviewAssignmentFactory extends Factory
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
            'reviewer_id' => User::factory()->withRole(Role::REVIEWER),
            'assigned_by' => User::factory(),
            'status' => ReviewAssignmentStatus::Assigned,
        ];
    }

    /**
     * Reviewer sudah menyatakan bebas konflik.
     */
    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReviewAssignmentStatus::InProgress,
        ])->afterCreating(fn (ReviewAssignment $assignment) => $assignment->forceFill(['declared_at' => now()])->save());
    }
}
