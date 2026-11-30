<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Enums\VerificationResult;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\ProposalVerification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProposalVerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Proposal yang sudah diajukan pada pembukaan dengan tahap verifikasi sedang berlangsung.
     */
    private function submittedProposal(bool $verificationOpen = true): Proposal
    {
        $scheme = GrantScheme::factory()->create();
        $verification = $verificationOpen
            ? [now()->subDay()->toDateString(), now()->addDays(5)->toDateString()]
            : [now()->addDays(5)->toDateString(), now()->addDays(10)->toDateString()];

        $call = GrantCall::factory()
            ->hasAttached($scheme, ['budget_limit' => 20_000_000], 'schemes')
            ->withSchedule([
                'pengajuan' => [now()->subDays(20)->toDateString(), now()->subDays(2)->toDateString()],
                'verifikasi' => $verification,
            ])
            ->create();

        return Proposal::factory()->complete()->submitted()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'code' => 'PDP-2027-0001',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->withRole(Role::ADMIN_LPPM)->create();
    }

    public function test_admin_sees_the_verification_queue(): void
    {
        $proposal = $this->submittedProposal();

        $this->actingAs($this->admin())
            ->get(route('admin.verifications'))
            ->assertOk()
            ->assertSee($proposal->title);

        $this->get(route('admin.verifications.show', $proposal))->assertOk()->assertSee('Hasil Verifikasi');
    }

    public function test_dosen_can_not_access_verification(): void
    {
        $proposal = $this->submittedProposal();

        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())
            ->get(route('admin.verifications.show', $proposal))
            ->assertForbidden();
    }

    public function test_eligible_proposal_moves_to_review(): void
    {
        $proposal = $this->submittedProposal();
        $admin = $this->admin();

        $this->actingAs($admin);
        Volt::test('admin.verifications.show', ['proposal' => $proposal])
            ->set('checklist', array_fill_keys(array_keys(ProposalVerification::CHECKLIST), true))
            ->set('result', 'memenuhi')
            ->call('verify')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.verifications'));

        $this->assertSame(ProposalStatus::Review, $proposal->fresh()->status);
        $verification = $proposal->verifications()->sole();
        $this->assertSame(VerificationResult::Eligible, $verification->result);
        $this->assertTrue($verification->verifier->is($admin));
    }

    public function test_eligible_requires_every_checklist_item(): void
    {
        $proposal = $this->submittedProposal();

        $this->actingAs($this->admin());
        Volt::test('admin.verifications.show', ['proposal' => $proposal])
            ->set('result', 'memenuhi')
            ->call('verify')
            ->assertHasErrors('result');

        $this->assertSame(ProposalStatus::Submitted, $proposal->fresh()->status);
    }

    public function test_returned_proposal_needs_notes_and_can_be_fixed_and_resubmitted(): void
    {
        $proposal = $this->submittedProposal();

        $this->actingAs($this->admin());
        Volt::test('admin.verifications.show', ['proposal' => $proposal])
            ->set('result', 'perbaikan')
            ->call('verify')
            ->assertHasErrors(['notes' => 'required'])
            ->set('notes', 'Lengkapi surat pernyataan orisinalitas yang ditandatangani.')
            ->call('verify')
            ->assertHasNoErrors();

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Returned, $proposal->status);

        $leader = $proposal->leader;
        $this->assertTrue($leader->can('update', $proposal), 'Pengusul dapat memperbaiki selama tahap verifikasi berlangsung.');
        $this->assertFalse($leader->can('delete', $proposal));

        $this->actingAs($leader);
        Volt::test('proposals.edit', ['proposal' => $proposal])
            ->assertSee('Lengkapi surat pernyataan orisinalitas')
            ->call('submit')
            ->assertRedirect(route('proposals.show', $proposal));

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Submitted, $proposal->status);
        $this->assertSame('PDP-2027-0001', $proposal->code);
    }

    public function test_ineligible_proposal_is_closed(): void
    {
        $proposal = $this->submittedProposal();

        $this->actingAs($this->admin());
        Volt::test('admin.verifications.show', ['proposal' => $proposal])
            ->set('result', 'tidak_memenuhi')
            ->set('notes', 'Ketua bukan dosen tetap.')
            ->call('verify');

        $this->assertSame(ProposalStatus::NotEligible, $proposal->fresh()->status);
        $this->assertFalse($proposal->leader->can('update', $proposal->fresh()));
    }

    public function test_verification_is_only_allowed_during_the_verification_stage(): void
    {
        $proposal = $this->submittedProposal(verificationOpen: false);

        $this->actingAs($this->admin());
        Volt::test('admin.verifications.show', ['proposal' => $proposal])
            ->assertSee('Verifikasi hanya dapat dilakukan pada')
            ->set('result', 'tidak_memenuhi')
            ->set('notes', 'x')
            ->call('verify')
            ->assertForbidden();

        $this->assertSame(ProposalStatus::Submitted, $proposal->fresh()->status);
    }
}
