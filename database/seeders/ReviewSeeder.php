<?php

namespace Database\Seeders;

use App\Enums\ProposalStatus;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\ReviewCriterion;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Rubrik contoh blueprint untuk setiap skema, dan penugasan reviewer@ pada proposal
 * yang sudah lolos verifikasi (status Penilaian).
 */
class ReviewSeeder extends Seeder
{
    public function run(): void
    {
        foreach (GrantScheme::all() as $scheme) {
            if ($scheme->criteria()->exists()) {
                continue;
            }

            foreach (ReviewCriterion::BLUEPRINT_DEFAULTS as $position => $criterion) {
                $scheme->criteria()->create([...$criterion, 'position' => $position + 1]);
            }
        }

        $reviewer = User::where('email', 'reviewer@umkendari.ac.id')->first();
        $admin = User::where('email', 'lppm@umkendari.ac.id')->first();

        if (! $reviewer || ! $admin) {
            return;
        }

        Proposal::where('status', ProposalStatus::Review)->get()->each(function (Proposal $proposal) use ($reviewer, $admin) {
            if ($proposal->isLedBy($reviewer) || $proposal->members()->where('user_id', $reviewer->id)->exists()) {
                return;
            }

            $proposal->reviewAssignments()->firstOrCreate(
                ['reviewer_id' => $reviewer->id],
                ['assigned_by' => $admin->id],
            );
        });
    }
}
