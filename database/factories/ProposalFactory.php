<?php

namespace Database\Factories;

use App\Enums\BudgetCategory;
use App\Enums\GrantStage;
use App\Enums\ProposalDocumentType;
use App\Enums\ProposalSection;
use App\Enums\ProposalStatus;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Proposal>
 */
class ProposalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'grant_call_id' => GrantCall::factory(),
            'grant_scheme_id' => GrantScheme::factory(),
            'leader_id' => User::factory(),
            'title' => 'Penelitian '.fake()->sentence(6),
            'summary' => null,
            'keywords' => null,
            'field_of_study' => null,
            'duration_months' => null,
        ];
    }

    /**
     * Pembukaan hibah dengan tahap pengajuan yang sedang berlangsung, dan skema terlampir dengan pagu.
     */
    public function inOpenCall(float $budgetLimit = 20_000_000): static
    {
        return $this->afterCreating(function (Proposal $proposal) use ($budgetLimit) {
            $call = $proposal->call;
            $call->update(['is_published' => true]);
            $call->stages()->updateOrCreate(['stage' => GrantStage::Submission], [
                'start_date' => now()->subDays(5)->toDateString(),
                'end_date' => now()->addDays(10)->toDateString(),
            ]);
            $call->schemes()->syncWithoutDetaching([$proposal->grant_scheme_id => ['budget_limit' => $budgetLimit]]);
        });
    }

    /**
     * Proposal yang seluruh isiannya lengkap dan siap diajukan.
     */
    public function complete(): static
    {
        return $this->state(fn (array $attributes) => [
            'summary' => fake()->paragraph(),
            'keywords' => 'pendidikan, teknologi, inovasi',
            'field_of_study' => 'Teknik Informatika',
            'duration_months' => 8,
            'partner' => 'Desa Mitra',
            'tkt_initial' => 2,
            'tkt_target' => 4,
        ])->afterCreating(function (Proposal $proposal) {
            foreach (ProposalSection::cases() as $section) {
                $proposal->sections()->create([
                    'section_key' => $section,
                    'content' => str_repeat("Isi {$section->label()} yang cukup panjang. ", 6),
                ]);
            }

            $proposal->budgetItems()->create([
                'category' => BudgetCategory::Materials,
                'description' => 'Bahan penelitian',
                'volume' => 2,
                'unit' => 'paket',
                'unit_cost' => 1_500_000,
            ]);

            foreach ([ProposalDocumentType::FullProposal, ProposalDocumentType::OriginalityStatement, ProposalDocumentType::PartnerAgreement] as $type) {
                $proposal->documents()->create([
                    'type' => $type,
                    'path' => "proposals/{$proposal->id}/{$type->value}.pdf",
                    'original_name' => "{$type->value}.pdf",
                    'size' => 1024,
                    'uploaded_by' => $proposal->leader_id,
                ]);
            }
        });
    }

    public function submitted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProposalStatus::Submitted,
            'submitted_at' => now(),
        ]);
    }
}
