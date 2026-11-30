<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\ReviewRecommendation;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DecisionTest extends TestCase
{
    use RefreshDatabase;

    private GrantScheme $scheme;

    /**
     * Pembukaan dengan tahap penilaian & pengumuman sedang berlangsung.
     */
    private function decisionCall(?int $quota = 5, bool $announcementOpen = true): GrantCall
    {
        $this->scheme = GrantScheme::factory()->create(['code' => 'PDP']);
        $announcement = $announcementOpen
            ? [now()->subDay()->toDateString(), now()->addDays(3)->toDateString()]
            : [now()->addDays(5)->toDateString(), now()->addDays(6)->toDateString()];

        return GrantCall::factory()
            ->hasAttached($this->scheme, ['budget_limit' => 10_000_000, 'quota' => $quota], 'schemes')
            ->withSchedule([
                'pengajuan' => [now()->subDays(40)->toDateString(), now()->subDays(30)->toDateString()],
                'penilaian' => [now()->subDays(10)->toDateString(), now()->addDays(2)->toDateString()],
                'pengumuman' => $announcement,
            ])
            ->create();
    }

    private function reviewedProposal(GrantCall $call, bool $withReview = true): Proposal
    {
        $proposal = Proposal::factory()->complete()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $this->scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'status' => ProposalStatus::Review,
            'code' => 'PDP-2027-'.fake()->unique()->numerify('####'),
        ]);

        if ($withReview) {
            ReviewAssignment::factory()->for($proposal)->create(['status' => ReviewAssignmentStatus::Submitted])
                ->forceFill([
                    'total_score' => 550, 'submitted_at' => now(), 'recommendation' => ReviewRecommendation::Fund,
                    'recommended_amount' => 9_000_000, 'general_comment' => 'Metodologi sudah tepat.',
                ])->save();
        }

        return $proposal;
    }

    private function pimpinan(): User
    {
        return User::factory()->withRole(Role::PIMPINAN)->create();
    }

    public function test_pimpinan_approves_with_amount_and_result_stays_hidden_until_published(): void
    {
        $call = $this->decisionCall();
        $proposal = $this->reviewedProposal($call);
        $pimpinan = $this->pimpinan();

        $this->actingAs($pimpinan);
        Volt::test('decisions.show', ['call' => $call])
            ->call('openDecision', $proposal->id, 'approve')
            ->assertSet('amount', '9000000')
            ->set('amount', '12000000')
            ->call('decide')
            ->assertHasErrors(['amount' => 'max'])
            ->set('amount', '9500000')
            ->call('decide')
            ->assertHasNoErrors();

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Approved, $proposal->status);
        $this->assertSame('9500000.00', $proposal->approved_amount);
        $this->assertTrue($proposal->decider->is($pimpinan));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'decision.approved',
            'user_id' => $pimpinan->id,
            'auditable_type' => $proposal->getMorphClass(),
            'auditable_id' => $proposal->id,
        ]);

        $leader = $proposal->leader;
        $this->assertSame(ProposalStatus::Review, $proposal->statusFor($leader));
        $this->actingAs($leader)->get(route('proposals.show', $proposal))->assertOk()->assertDontSee('Hasil Seleksi');
        $this->get(route('proposals.implementation', $proposal))->assertNotFound();
    }

    public function test_decision_requires_a_submitted_review_and_rejection_requires_a_note(): void
    {
        $call = $this->decisionCall();
        $unreviewed = $this->reviewedProposal($call, withReview: false);
        $reviewed = $this->reviewedProposal($call);

        $this->actingAs($this->pimpinan());
        Volt::test('decisions.show', ['call' => $call])
            ->call('openDecision', $unreviewed->id, 'approve')
            ->call('decide')
            ->assertHasErrors('decision');

        Volt::test('decisions.show', ['call' => $call])
            ->call('openDecision', $reviewed->id, 'reject')
            ->call('decide')
            ->assertHasErrors(['note' => 'required'])
            ->set('note', 'Kebaruan kurang.')
            ->call('decide');

        $this->assertSame(ProposalStatus::Review, $unreviewed->fresh()->status);
        $this->assertSame(ProposalStatus::Rejected, $reviewed->fresh()->status);
        $this->assertNull($reviewed->fresh()->approved_amount);
    }

    public function test_scheme_quota_limits_approvals(): void
    {
        $call = $this->decisionCall(quota: 1);
        $first = $this->reviewedProposal($call);
        $second = $this->reviewedProposal($call);

        $this->actingAs($this->pimpinan());
        $component = Volt::test('decisions.show', ['call' => $call]);
        $component->call('openDecision', $first->id, 'approve')->call('decide')->assertHasNoErrors();
        $component->call('openDecision', $second->id, 'approve')->call('decide')->assertHasErrors('decision');

        $this->assertSame(ProposalStatus::Review, $second->fresh()->status);

        $component->call('undo', $first->id);
        $this->assertSame(ProposalStatus::Review, $first->fresh()->status);
        $this->assertNull($first->fresh()->approved_amount);
    }

    public function test_only_pimpinan_decides_and_dosen_can_not_open_decisions(): void
    {
        $call = $this->decisionCall();
        $proposal = $this->reviewedProposal($call);

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('decisions.show', ['call' => $call])
            ->assertOk()
            ->call('openDecision', $proposal->id, 'approve')
            ->assertForbidden();

        $this->actingAs($proposal->leader)->get(route('decisions.show', $call))->assertForbidden();
    }

    public function test_publishing_reveals_results_and_locks_decisions(): void
    {
        $call = $this->decisionCall();
        $approved = $this->reviewedProposal($call);
        $pending = $this->reviewedProposal($call);
        $pimpinan = $this->pimpinan();

        $this->actingAs($pimpinan);
        $component = Volt::test('decisions.show', ['call' => $call]);
        $component->call('openDecision', $approved->id, 'approve')->call('decide');

        Volt::test('decisions.show', ['call' => $call])->call('publish')->assertForbidden();

        $component = Volt::test('decisions.show', ['call' => $call]);
        $component->call('openDecision', $pending->id, 'reject')->set('note', 'Belum layak.')->call('decide');
        $component->call('publish')->assertHasNoErrors();

        $this->assertTrue($call->fresh()->hasPublishedResults());
        $this->assertFalse($pimpinan->can('decide', $approved->fresh()));

        $this->actingAs($approved->leader)
            ->get(route('proposals.show', $approved))
            ->assertSee('Hasil Seleksi: Didanai')
            ->assertSee('Reviewer 1')
            ->assertSee('Metodologi sudah tepat.')
            ->assertDontSee($approved->reviewAssignments()->first()->reviewer->name);

        $this->actingAs($pending->leader)->get(route('proposals.show', $pending))->assertSee('Tidak Didanai')->assertSee('Belum layak.');
    }

    public function test_results_can_only_be_published_during_the_announcement_stage(): void
    {
        $call = $this->decisionCall(announcementOpen: false);
        $proposal = $this->reviewedProposal($call);

        $this->actingAs($this->pimpinan());
        Volt::test('decisions.show', ['call' => $call])
            ->call('openDecision', $proposal->id, 'approve')->call('decide')
            ->call('publish')->assertForbidden();

        $this->travel(30)->days();
        $this->assertFalse($call->fresh()->isDecisionWindowOpen());
    }
}
