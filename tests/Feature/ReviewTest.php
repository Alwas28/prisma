<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\ReviewRecommendation;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\ReviewCriterion;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private function reviewProposal(bool $reviewOpen = true, int $budgetLimit = 20_000_000): Proposal
    {
        $scheme = GrantScheme::factory()->create();
        foreach (ReviewCriterion::BLUEPRINT_DEFAULTS as $position => $criterion) {
            $scheme->criteria()->create([...$criterion, 'position' => $position + 1]);
        }

        $review = $reviewOpen
            ? [now()->subDay()->toDateString(), now()->addDays(10)->toDateString()]
            : [now()->addDays(5)->toDateString(), now()->addDays(10)->toDateString()];

        $call = GrantCall::factory()
            ->hasAttached($scheme, ['budget_limit' => $budgetLimit], 'schemes')
            ->withSchedule(['pengajuan' => [now()->subDays(30)->toDateString(), now()->subDays(20)->toDateString()], 'penilaian' => $review])
            ->create();

        return Proposal::factory()->complete()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'status' => ProposalStatus::Review,
            'code' => 'PDP-2027-0009',
        ]);
    }

    private function reviewer(): User
    {
        return User::factory()->withRole(Role::REVIEWER)->create();
    }

    /**
     * @return array<int, string>
     */
    private function fullScores(ReviewAssignment $assignment, int $score = 6): array
    {
        return $assignment->scores()->pluck('id')->mapWithKeys(fn ($id) => [$id => (string) $score])->all();
    }

    /**
     * @return array<int, string>
     */
    private function fullComments(ReviewAssignment $assignment): array
    {
        return $assignment->scores()->pluck('id')->mapWithKeys(fn ($id) => [$id => 'Komentar kriteria.'])->all();
    }

    public function test_admin_assigns_reviewers_but_not_team_members_or_non_reviewers(): void
    {
        $proposal = $this->reviewProposal();
        $reviewer = $this->reviewer();
        $teamReviewer = $this->reviewer();
        $proposal->members()->create(['user_id' => $teamReviewer->id, 'contribution' => 'Anggota']);
        $plainDosen = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('admin.reviews.show', ['proposal' => $proposal])
            ->set('reviewerId', (string) $teamReviewer->id)->call('assign')->assertHasErrors('reviewerId')
            ->set('reviewerId', (string) $plainDosen->id)->call('assign')->assertHasErrors('reviewerId')
            ->set('reviewerId', (string) $reviewer->id)->call('assign')->assertHasNoErrors();

        $this->assertEquals([$reviewer->id], $proposal->reviewAssignments()->pluck('reviewer_id')->all());
    }

    public function test_reviewer_must_declare_no_conflict_before_reading_the_proposal(): void
    {
        $proposal = $this->reviewProposal();
        $assignment = ReviewAssignment::factory()->for($proposal)->create();
        $reviewer = $assignment->reviewer;

        $this->actingAs($reviewer)->get(route('proposals.show', $proposal))->assertForbidden();

        Volt::test('reviews.show', ['assignment' => $assignment])
            ->assertDontSee('Baca Proposal')
            ->set('conflict', 'tidak')
            ->call('declare')
            ->assertHasNoErrors();

        $assignment->refresh();
        $this->assertSame(ReviewAssignmentStatus::InProgress, $assignment->status);
        $this->assertSame(7, $assignment->scores()->count());
        $this->assertSame(100, (int) $assignment->scores()->sum('weight'));

        $this->get(route('proposals.show', $proposal))->assertOk();
    }

    public function test_conflict_declaration_needs_a_note_and_blocks_access(): void
    {
        $proposal = $this->reviewProposal();
        $assignment = ReviewAssignment::factory()->for($proposal)->create();

        $this->actingAs($assignment->reviewer);
        Volt::test('reviews.show', ['assignment' => $assignment])
            ->set('conflict', 'ada')
            ->call('declare')
            ->assertHasErrors('conflictNote')
            ->set('conflictNote', 'Ketua pengusul adalah saudara kandung saya.')
            ->call('declare');

        $this->assertSame(ReviewAssignmentStatus::Conflict, $assignment->fresh()->status);
        $this->get(route('proposals.show', $proposal))->assertForbidden();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('admin.reviews.show', ['proposal' => $proposal])->call('unassign', $assignment->id);
        $this->assertModelMissing($assignment);
    }

    public function test_reviewer_scores_and_submits_a_locked_review(): void
    {
        $proposal = $this->reviewProposal();
        $assignment = ReviewAssignment::factory()->for($proposal)->inProgress()->create();

        $this->actingAs($assignment->reviewer);
        $component = Volt::test('reviews.show', ['assignment' => $assignment]);
        $assignment->refresh();

        $component->call('saveDraft')->assertHasNoErrors();

        $component->call('submit')
            ->assertHasErrors(['recommendation', 'generalComment']);

        $component
            ->set('scores', $this->fullScores($assignment, 6))
            ->set('comments', $this->fullComments($assignment))
            ->set('recommendation', ReviewRecommendation::Fund->value)
            ->set('recommendedAmount', '15000000')
            ->set('generalComment', 'Proposal layak dengan sedikit perbaikan metode.')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('reviews.index'));

        $assignment->refresh();
        $this->assertSame(ReviewAssignmentStatus::Submitted, $assignment->status);
        $this->assertSame('600.00', $assignment->total_score);
        $this->assertSame(ReviewRecommendation::Fund, $assignment->recommendation);
        $this->assertFalse($assignment->reviewer->can('score', $assignment));
    }

    public function test_recommended_amount_can_not_exceed_the_scheme_budget_limit(): void
    {
        $proposal = $this->reviewProposal(budgetLimit: 10_000_000);
        $assignment = ReviewAssignment::factory()->for($proposal)->inProgress()->create();

        $this->actingAs($assignment->reviewer);
        $component = Volt::test('reviews.show', ['assignment' => $assignment]);
        $assignment->refresh();

        $component
            ->set('scores', $this->fullScores($assignment))
            ->set('comments', $this->fullComments($assignment))
            ->set('recommendation', ReviewRecommendation::FundWithRevision->value)
            ->set('recommendedAmount', '12000000')
            ->set('generalComment', 'Komentar umum.')
            ->call('submit')
            ->assertHasErrors(['recommendedAmount' => 'max']);
    }

    public function test_scoring_is_only_allowed_during_the_review_stage_and_for_the_assigned_reviewer(): void
    {
        $proposal = $this->reviewProposal(reviewOpen: false);
        $assignment = ReviewAssignment::factory()->for($proposal)->inProgress()->create();

        $this->actingAs($assignment->reviewer);
        Volt::test('reviews.show', ['assignment' => $assignment])
            ->assertSee('Penilaian hanya dapat diisi selama tahap penilaian')
            ->call('saveDraft')
            ->assertForbidden();

        $this->actingAs($this->reviewer())->get(route('reviews.show', $assignment))->assertForbidden();
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())->get(route('reviews.index'))->assertForbidden();
    }

    public function test_admin_reopens_a_submitted_review_with_a_reason(): void
    {
        $proposal = $this->reviewProposal();
        $assignment = ReviewAssignment::factory()->for($proposal)->create([
            'status' => ReviewAssignmentStatus::Submitted,
        ]);
        $assignment->forceFill(['submitted_at' => now(), 'total_score' => 500])->save();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('admin.reviews.show', ['proposal' => $proposal])
            ->call('unassign', $assignment->id)
            ->assertForbidden();

        Volt::test('admin.reviews.show', ['proposal' => $proposal])
            ->call('confirmReopen', $assignment->id)
            ->call('reopen')
            ->assertHasErrors('reopenReason')
            ->set('reopenReason', 'Skor kriteria metodologi salah input.')
            ->call('reopen')
            ->assertHasNoErrors();

        $assignment->refresh();
        $this->assertSame(ReviewAssignmentStatus::InProgress, $assignment->status);
        $this->assertNull($assignment->submitted_at);
        $this->assertSame('Skor kriteria metodologi salah input.', $assignment->reopen_reason);
        $this->assertTrue($assignment->reviewer->can('score', $assignment));
    }

    public function test_rubric_changes_do_not_alter_existing_review_scores(): void
    {
        $proposal = $this->reviewProposal();
        $assignment = ReviewAssignment::factory()->for($proposal)->inProgress()->create();

        $this->actingAs($assignment->reviewer);
        Volt::test('reviews.show', ['assignment' => $assignment]);

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $first = $proposal->scheme->criteria()->first();
        Volt::test('admin.schemes.rubric', ['scheme' => $proposal->scheme])
            ->call('edit', $first->id)
            ->set('name', 'Nama baru')
            ->set('weight', '30')
            ->call('save');

        $snapshot = $assignment->scores()->where('review_criterion_id', $first->id)->sole();
        $this->assertSame('Urgensi dan rumusan masalah', $snapshot->criterion_name);
        $this->assertSame(15, $snapshot->weight);
        $this->assertFalse($proposal->scheme->fresh()->hasValidRubric(), 'Total bobot kini 115%.');
    }

    public function test_reviewer_can_not_start_scoring_when_the_rubric_is_incomplete(): void
    {
        $proposal = $this->reviewProposal();
        $proposal->scheme->criteria()->first()->delete();
        $assignment = ReviewAssignment::factory()->for($proposal)->create();

        $this->actingAs($assignment->reviewer);
        Volt::test('reviews.show', ['assignment' => $assignment])
            ->set('conflict', 'tidak')
            ->call('declare')
            ->assertSee('Rubrik penilaian skema ini belum siap');

        $this->assertSame(0, $assignment->scores()->count());
    }

    public function test_admin_recap_shows_average_score(): void
    {
        $proposal = $this->reviewProposal();
        foreach ([600, 500] as $total) {
            ReviewAssignment::factory()->for($proposal)->create(['status' => ReviewAssignmentStatus::Submitted])
                ->forceFill(['total_score' => $total, 'recommendation' => ReviewRecommendation::Fund, 'submitted_at' => now()])->save();
        }

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())
            ->get(route('admin.reviews', ['pembukaan' => $proposal->grant_call_id]))
            ->assertOk()
            ->assertSee($proposal->title)
            ->assertSee('550,0')
            ->assertSee('2× Layak Didanai');
    }
}
