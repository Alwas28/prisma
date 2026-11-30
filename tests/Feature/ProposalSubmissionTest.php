<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\ProposalStatus;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProposalSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function openCall(GrantScheme $scheme, int $budgetLimit = 20_000_000): GrantCall
    {
        return GrantCall::factory()
            ->hasAttached($scheme, ['budget_limit' => $budgetLimit, 'quota' => 10], 'schemes')
            ->withSchedule(['pengajuan' => [now()->subDays(3)->toDateString(), now()->addDays(10)->toDateString()]])
            ->create();
    }

    private function draftFor(User $leader, array $attributes = []): Proposal
    {
        return Proposal::factory()->inOpenCall()->create(['leader_id' => $leader->id, ...$attributes]);
    }

    public function test_dosen_sees_open_calls_and_can_start_a_proposal(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $scheme = GrantScheme::factory()->create(['code' => 'PDP', 'duration_months' => 8]);
        $call = $this->openCall($scheme);

        $this->actingAs($dosen)->get(route('grants.open'))->assertOk()->assertSee($call->name)->assertSee('PDP');

        Volt::test('grants.open')
            ->call('startProposal', $call->id, $scheme->id)
            ->set('title', 'Judul proposal penelitian yang cukup panjang')
            ->call('createProposal')
            ->assertHasNoErrors();

        $proposal = Proposal::sole();
        $this->assertTrue($proposal->isLedBy($dosen));
        $this->assertSame(ProposalStatus::Draft, $proposal->status);
        $this->assertSame(8, $proposal->duration_months);
    }

    public function test_dosen_can_lead_only_one_proposal_per_call(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $scheme = GrantScheme::factory()->create();
        $call = $this->openCall($scheme);
        Proposal::factory()->create(['grant_call_id' => $call->id, 'grant_scheme_id' => $scheme->id, 'leader_id' => $dosen->id]);

        $this->actingAs($dosen);
        Volt::test('grants.open')
            ->call('startProposal', $call->id, $scheme->id)
            ->set('title', 'Judul proposal kedua yang cukup panjang')
            ->call('createProposal')
            ->assertHasErrors('title');

        $this->assertSame(1, Proposal::count());
    }

    public function test_proposal_can_not_be_started_outside_the_submission_window(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $scheme = GrantScheme::factory()->create();
        $closed = GrantCall::factory()
            ->hasAttached($scheme, ['budget_limit' => 10_000_000], 'schemes')
            ->withSchedule(['pengajuan' => [now()->subDays(20)->toDateString(), now()->subDay()->toDateString()]])
            ->create();

        $this->actingAs($dosen);
        Volt::test('grants.open')->call('startProposal', $closed->id, $scheme->id)->assertForbidden();
    }

    public function test_non_dosen_can_not_start_a_proposal(): void
    {
        $reviewer = User::factory()->withRole(Role::REVIEWER)->create();
        $scheme = GrantScheme::factory()->create();
        $call = $this->openCall($scheme);

        $this->actingAs($reviewer);
        Volt::test('grants.open')->call('startProposal', $call->id, $scheme->id)->assertForbidden();
    }

    public function test_identity_duration_can_not_exceed_the_scheme(): void
    {
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = $this->draftFor($leader, ['grant_scheme_id' => GrantScheme::factory()->create(['duration_months' => 6])->id]);

        $this->actingAs($leader);
        Volt::test('proposals.steps.identity', ['proposal' => $proposal])
            ->set('summary', 'Ringkasan')
            ->set('keywords', 'a, b')
            ->set('field_of_study', 'Informatika')
            ->set('duration_months', '9')
            ->call('save')
            ->assertHasErrors(['duration_months' => 'max']);
    }

    public function test_leader_invites_members_within_the_scheme_limit_and_member_accepts(): void
    {
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $memberA = User::factory()->withRole(Role::DOSEN)->create();
        $memberB = User::factory()->withRole(Role::DOSEN)->create();
        $notDosen = User::factory()->withRole(Role::AUDITOR)->create();
        $proposal = $this->draftFor($leader, ['grant_scheme_id' => GrantScheme::factory()->create(['max_members' => 1])->id]);

        $this->actingAs($leader);
        $team = Volt::test('proposals.steps.team', ['proposal' => $proposal])
            ->call('selectUser', $notDosen->id)
            ->set('contribution', 'Analisis')
            ->call('addMember')
            ->assertHasErrors('selectedUserId')
            ->call('selectUser', $memberA->id)
            ->call('addMember')
            ->assertHasNoErrors();

        $team->call('selectUser', $memberB->id)
            ->set('contribution', 'Survei')
            ->call('addMember')
            ->assertHasErrors('selectedUserId');

        $this->assertSame(1, $proposal->members()->count());

        $this->actingAs($memberA);
        Volt::test('proposals.show', ['proposal' => $proposal])->call('respond', true);

        $this->assertSame(MemberStatus::Accepted, $proposal->members()->sole()->status);
    }

    public function test_outsider_can_not_respond_or_view_a_proposal(): void
    {
        $proposal = $this->draftFor(User::factory()->withRole(Role::DOSEN)->create());
        $outsider = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($outsider)->get(route('proposals.show', $proposal))->assertForbidden();
        $this->get(route('proposals.edit', $proposal))->assertForbidden();
    }

    public function test_budget_over_the_limit_blocks_submission(): void
    {
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = Proposal::factory()->inOpenCall(budgetLimit: 5_000_000)->complete()->create(['leader_id' => $leader->id]);

        $this->actingAs($leader);
        Volt::test('proposals.steps.budget', ['proposal' => $proposal])
            ->set('category', 'peralatan')
            ->set('description', 'Laptop')
            ->set('volume', '1')
            ->set('unit', 'unit')
            ->set('unit_cost', '9000000')
            ->call('save')
            ->assertHasNoErrors();

        Volt::test('proposals.edit', ['proposal' => $proposal->fresh()])
            ->call('submit')
            ->assertDispatched('toast', type: 'error');

        $this->assertSame(ProposalStatus::Draft, $proposal->fresh()->status);
    }

    public function test_documents_must_be_pdf_and_are_stored_privately(): void
    {
        Storage::fake('local');
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = $this->draftFor($leader);

        $this->actingAs($leader);
        Volt::test('proposals.steps.documents', ['proposal' => $proposal])
            ->set('uploads.proposal', UploadedFile::fake()->create('proposal.docx', 100, 'application/msword'))
            ->assertHasErrors('uploads.proposal')
            ->set('uploads.proposal', UploadedFile::fake()->create('proposal.pdf', 200, 'application/pdf'))
            ->assertHasNoErrors();

        $document = $proposal->documents()->sole();
        $this->assertSame('proposal.pdf', $document->original_name);
        Storage::disk('local')->assertExists($document->path);
    }

    public function test_complete_proposal_is_submitted_and_locked(): void
    {
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = Proposal::factory()->inOpenCall()->complete()->create(['leader_id' => $leader->id]);

        $this->actingAs($leader);
        Volt::test('proposals.edit', ['proposal' => $proposal])
            ->call('submit')
            ->assertRedirect(route('proposals.show', $proposal));

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Submitted, $proposal->status);
        $this->assertNotNull($proposal->submitted_at);
        $this->assertStringStartsWith($proposal->scheme->code.'-', $proposal->code);

        $this->get(route('proposals.edit', $proposal))->assertRedirect(route('proposals.show', $proposal));
        Volt::test('proposals.steps.identity', ['proposal' => $proposal])->call('save')->assertForbidden();
    }

    public function test_pending_member_blocks_submission(): void
    {
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = Proposal::factory()->inOpenCall()->complete()->create(['leader_id' => $leader->id]);
        $proposal->members()->create(['user_id' => User::factory()->create()->id, 'contribution' => 'Survei']);

        $this->actingAs($leader);
        Volt::test('proposals.edit', ['proposal' => $proposal])->call('submit');

        $this->assertSame(ProposalStatus::Draft, $proposal->fresh()->status);
    }

    public function test_submission_is_rejected_after_the_deadline(): void
    {
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = Proposal::factory()->inOpenCall()->complete()->create(['leader_id' => $leader->id]);

        $this->travel(30)->days();

        $this->actingAs($leader);
        Volt::test('proposals.edit', ['proposal' => $proposal])->assertRedirect(route('proposals.show', $proposal));

        $this->assertFalse($leader->can('submit', $proposal->fresh()));
        $this->assertSame(ProposalStatus::Draft, $proposal->fresh()->status);
    }

    public function test_document_download_is_limited_to_people_who_can_view_the_proposal(): void
    {
        Storage::fake('local');
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = $this->draftFor($leader);
        Storage::disk('local')->put('proposals/x/proposal.pdf', '%PDF-1.4');
        $document = $proposal->documents()->create([
            'type' => 'proposal', 'path' => 'proposals/x/proposal.pdf', 'original_name' => 'proposal.pdf', 'size' => 8, 'uploaded_by' => $leader->id,
        ]);
        $url = route('proposals.documents.download', [$proposal, $document]);

        $this->actingAs($leader)->get($url)->assertOk()->assertDownload('proposal.pdf');
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())->get($url)->assertForbidden();
    }

    public function test_admin_sees_submitted_proposals_and_dosen_can_not(): void
    {
        Proposal::factory()->submitted()->create(['title' => 'Proposal yang sudah diajukan', 'code' => 'PDP-2027-0001']);

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())
            ->get(route('admin.proposals'))
            ->assertOk()
            ->assertSee('Proposal yang sudah diajukan');

        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())
            ->get(route('admin.proposals'))
            ->assertForbidden();
    }
}
