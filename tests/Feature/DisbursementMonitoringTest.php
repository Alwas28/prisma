<?php

namespace Tests\Feature;

use App\Enums\MonitoringStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\MonitoringVisit;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use App\Notifications\SimhitNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DisbursementMonitoringTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Hibah berjalan dengan kontrak Rp 10.000.000 (Tahap I 70%).
     */
    private function ongoingProposal(): Proposal
    {
        $scheme = GrantScheme::factory()->create();
        $call = GrantCall::factory()->hasAttached($scheme, ['budget_limit' => 15_000_000], 'schemes')->create(['results_published_at' => now()->subMonth()]);

        $proposal = Proposal::factory()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'status' => ProposalStatus::Ongoing,
            'approved_amount' => 10_000_000,
            'code' => 'PDP-2027-0077',
        ]);
        $proposal->contract()->create([
            'contract_number' => 'KTR/077',
            'signed_at' => now()->subMonth(),
            'amount' => 10_000_000,
            'first_tranche_percent' => 70,
            'recorded_by' => User::factory()->withRole(Role::ADMIN_LPPM)->create()->id,
        ]);

        return $proposal->fresh();
    }

    private function admin(): User
    {
        return User::factory()->withRole(Role::ADMIN_LPPM)->create();
    }

    public function test_tranches_follow_the_contract_and_second_waits_for_accepted_progress_report(): void
    {
        Notification::fake();
        $proposal = $this->ongoingProposal();
        $admin = $this->admin();

        $plan = $proposal->disbursementPlan();
        $this->assertSame([7_000_000.0, 3_000_000.0], [$plan[1]['planned'], $plan[2]['planned']]);
        $this->assertFalse($plan[2]['eligible']);
        $this->assertFalse($admin->can('recordDisbursement', [$proposal, 2]));
        $this->assertFalse($proposal->leader->can('recordDisbursement', [$proposal, 1]));

        $this->actingAs($admin);
        Volt::test('implementation.disbursements', ['proposal' => $proposal])
            ->call('open', 1)
            ->assertSet('amount', '7000000')
            ->set('amount', '12000000')
            ->call('save')
            ->assertHasErrors('amount')
            ->set('amount', '7000000')
            ->set('reference', 'SP2D-01')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(7_000_000.0, $proposal->fresh()->disbursedTotal());
        Notification::assertSentTo($proposal->leader, SimhitNotification::class, fn ($notification) => $notification->kind === 'implementation.disbursed');
        $this->assertFalse($admin->can('recordDisbursement', [$proposal->fresh(), 1]));

        $proposal->reports()->create(['type' => ReportType::Progress, 'status' => ReportStatus::Accepted]);
        $this->assertTrue($admin->can('recordDisbursement', [$proposal->fresh(), 2]));

        Volt::test('implementation.disbursements', ['proposal' => $proposal->fresh()])
            ->call('open', 2)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(10_000_000.0, $proposal->fresh()->disbursedTotal());
        $this->assertDatabaseHas('audit_logs', ['action' => 'implementation.disbursed']);

        $this->actingAs($proposal->leader)
            ->get(route('proposals.implementation', $proposal))
            ->assertOk()
            ->assertSee('Pencairan Dana')
            ->assertSee('SP2D-01');
    }

    public function test_monitoring_is_scheduled_recorded_by_evaluator_and_followed_up_by_leader(): void
    {
        Notification::fake();
        $proposal = $this->ongoingProposal();
        $evaluator = User::factory()->withRole(Role::REVIEWER)->create();
        $teamReviewer = User::factory()->withRole(Role::REVIEWER)->create();
        $proposal->members()->create(['user_id' => $teamReviewer->id, 'contribution' => 'Anggota', 'status' => 'diterima']);

        $this->actingAs($this->admin());
        Volt::test('implementation.monitoring', ['proposal' => $proposal])
            ->call('create')
            ->set('evaluator_id', (string) $teamReviewer->id)
            ->set('scheduled_at', now()->subDay()->format('Y-m-d\TH:i'))
            ->call('saveSchedule')
            ->assertHasErrors(['evaluator_id', 'scheduled_at'])
            ->set('evaluator_id', (string) $evaluator->id)
            ->set('scheduled_at', now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'))
            ->set('location', 'Lab Teknik')
            ->call('saveSchedule')
            ->assertHasNoErrors();

        $visit = MonitoringVisit::sole();
        Notification::assertSentTo($evaluator, SimhitNotification::class, fn ($notification) => $notification->kind === 'monitoring.assigned');
        Notification::assertSentTo($proposal->leader, SimhitNotification::class, fn ($notification) => $notification->kind === 'monitoring.scheduled');

        // Evaluator dapat membuka jadwal & proposal, tetapi belum dapat mengisi hasil sebelum tanggalnya.
        $this->actingAs($evaluator)->get(route('monitoring.index'))->assertOk()->assertSee($proposal->code);
        $this->get(route('monitoring.show', $visit))->assertOk()->assertSee('Lab Teknik');
        $this->get(route('proposals.show', $proposal))->assertOk();
        $this->assertFalse($evaluator->can('record', $visit));
        $this->actingAs(User::factory()->withRole(Role::REVIEWER)->create())->get(route('monitoring.show', $visit))->assertForbidden();

        $this->travel(3)->days();
        $this->actingAs($evaluator);
        Volt::test('implementation.monitoring', ['proposal' => $proposal, 'onlyVisitId' => $visit->id])
            ->call('openResult', $visit->id)
            ->set('target_fit', 'sebagian')
            ->set('findings', 'Pengambilan data baru 50%.')
            ->call('saveResult')
            ->assertHasErrors('recommendation')
            ->set('recommendation', 'Percepat pengambilan data.')
            ->call('saveResult')
            ->assertHasNoErrors();

        $visit->refresh();
        $this->assertSame(MonitoringStatus::Completed, $visit->status);
        $this->assertTrue($visit->needsFollowUp());

        $this->actingAs($proposal->leader);
        Volt::test('implementation.monitoring', ['proposal' => $proposal])
            ->set("followUps.{$visit->id}", 'Data akan selesai diambil minggu depan.')
            ->call('submitFollowUp', $visit->id)
            ->assertHasNoErrors();

        $this->assertNotNull($visit->fresh()->followed_up_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'implementation.monitoring_followed_up']);
    }

    public function test_scheduled_monitoring_sends_reminders_to_leader_and_evaluator(): void
    {
        $proposal = $this->ongoingProposal();
        $evaluator = User::factory()->withRole(Role::REVIEWER)->create();
        MonitoringVisit::factory()->create([
            'proposal_id' => $proposal->id,
            'evaluator_id' => $evaluator->id,
            'scheduled_at' => now()->addDays(3)->setTime(9, 0),
        ]);

        $this->artisan('simhit:send-reminders')->assertSuccessful();
        $this->artisan('simhit:send-reminders')->assertSuccessful();

        $this->assertSame(1, $proposal->leader->notifications()->where('type', 'reminder')->count());
        $this->assertSame(1, $evaluator->notifications()->where('type', 'reminder')->count());
    }
}
