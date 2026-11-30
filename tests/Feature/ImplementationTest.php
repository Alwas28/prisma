<?php

namespace Tests\Feature;

use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\TktInstrument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ImplementationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * Hibah yang ditetapkan didanai, hasil sudah diumumkan, dan semua tahap pelaksanaan sedang terbuka.
     *
     * @param  array<string, array{0: string, 1: string}>  $overrides
     */
    private function fundedProposal(bool $requiresTkt = false, array $overrides = []): Proposal
    {
        $scheme = GrantScheme::factory()->create(['requires_tkt' => $requiresTkt]);
        $open = [now()->subDays(2)->toDateString(), now()->addDays(20)->toDateString()];

        $call = GrantCall::factory()
            ->hasAttached($scheme, ['budget_limit' => 15_000_000], 'schemes')
            ->withSchedule([
                'pengajuan' => [now()->subDays(90)->toDateString(), now()->subDays(80)->toDateString()],
                'penilaian' => [now()->subDays(70)->toDateString(), now()->subDays(60)->toDateString()],
                'pengumuman' => [now()->subDays(50)->toDateString(), now()->subDays(50)->toDateString()],
                ...array_fill_keys(['kontrak', 'pelaksanaan', 'monev', 'laporan_akhir'], $open),
                ...$overrides,
            ])
            ->create(['results_published_at' => now()->subDays(50)]);

        return Proposal::factory()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'status' => ProposalStatus::Approved,
            'approved_amount' => 10_000_000,
            'code' => 'PDP-2027-0042',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->withRole(Role::ADMIN_LPPM)->create();
    }

    private function startImplementation(Proposal $proposal): Proposal
    {
        $this->actingAs($this->admin());
        Volt::test('admin.implementation.show', ['proposal' => $proposal])
            ->set('contract_number', 'KTR/'.$proposal->id)
            ->call('saveContract')
            ->assertHasNoErrors();

        return $proposal->fresh();
    }

    private function submitProgressReport(Proposal $proposal): void
    {
        $this->actingAs($proposal->leader);
        Volt::test('implementation.report', ['proposal' => $proposal, 'type' => 'kemajuan'])
            ->set('progress_percent', '50')
            ->set('activities', 'Pengambilan data tahap pertama.')
            ->set('budget_used', '4000000')
            ->set('next_plan', 'Analisis data.')
            ->set('reportFile', UploadedFile::fake()->create('kemajuan.pdf', 200, 'application/pdf'))
            ->call('submit')
            ->assertHasNoErrors();
    }

    private function addOutput(Proposal $proposal): void
    {
        $this->actingAs($proposal->leader);
        Volt::test('implementation.outputs', ['proposal' => $proposal])
            ->call('create')
            ->set('title', 'Artikel jurnal nasional')
            ->set('achievement', 'submit')
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_admin_records_the_contract_and_implementation_starts(): void
    {
        $proposal = $this->fundedProposal();

        $this->actingAs($proposal->leader);
        Volt::test('admin.implementation.show', ['proposal' => $proposal])->assertForbidden();

        $this->actingAs($this->admin());
        Volt::test('admin.implementation.show', ['proposal' => $proposal])
            ->assertSet('amount', '10000000')
            ->set('contract_number', '001/KTR/2027')
            ->set('amount', '11000000')
            ->call('saveContract')
            ->assertHasErrors(['amount' => 'max'])
            ->set('amount', '10000000')
            ->set('first_tranche_percent', '70')
            ->set('contractFile', UploadedFile::fake()->create('kontrak.pdf', 100, 'application/pdf'))
            ->call('saveContract')
            ->assertHasNoErrors();

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Ongoing, $proposal->status);
        $this->assertSame('001/KTR/2027', $proposal->contract->contract_number);
        $this->assertSame(7_000_000.0, $proposal->contract->firstTrancheAmount());

        $this->actingAs($proposal->leader)->get(route('implementation.files.contract', $proposal))->assertOk();
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())->get(route('implementation.files.contract', $proposal))->assertForbidden();
    }

    public function test_progress_report_is_validated_locked_and_evaluated(): void
    {
        $proposal = $this->startImplementation($this->fundedProposal());

        $this->actingAs($proposal->leader);
        $component = Volt::test('implementation.report', ['proposal' => $proposal, 'type' => 'kemajuan'])
            ->set('activities', 'Draft awal')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->call('submit')
            ->assertHasErrors(['progress_percent', 'budget_used', 'next_plan', 'reportFile']);

        $component
            ->set('progress_percent', '50')
            ->set('budget_used', '20000000')
            ->set('next_plan', 'Lanjut.')
            ->set('reportFile', UploadedFile::fake()->create('kemajuan.pdf', 200, 'application/pdf'))
            ->call('submit')
            ->assertHasErrors(['budget_used' => 'max'])
            ->set('budget_used', '4000000')
            ->call('submit')
            ->assertHasNoErrors();

        $report = $proposal->reports()->sole();
        $this->assertSame(ReportStatus::Submitted, $report->status);
        $this->assertFalse($proposal->leader->can('submitReport', [$proposal, ReportType::Progress]));

        $this->actingAs($this->admin());
        Volt::test('admin.implementation.show', ['proposal' => $proposal])
            ->call('openEvaluation', $report->id)
            ->set('evaluationDecision', 'revise')
            ->call('evaluate')
            ->assertHasErrors(['findings', 'recommendation'])
            ->set('findings', 'Data belum lengkap.')
            ->set('recommendation', 'Lengkapi dokumentasi kegiatan.')
            ->call('evaluate');

        $this->assertSame(ReportStatus::NeedsRevision, $report->fresh()->status);
        $this->assertTrue($proposal->leader->can('submitReport', [$proposal->fresh(), ReportType::Progress]));
    }

    public function test_progress_report_follows_the_monitoring_window(): void
    {
        $proposal = $this->startImplementation($this->fundedProposal(overrides: [
            'monev' => [now()->addDays(30)->toDateString(), now()->addDays(40)->toDateString()],
        ]));

        $this->actingAs($proposal->leader);
        $this->assertFalse($proposal->leader->can('submitReport', [$proposal, ReportType::Progress]));
        Volt::test('implementation.report', ['proposal' => $proposal, 'type' => 'kemajuan'])
            ->assertSee('Laporan hanya dapat diisi pada jadwalnya')
            ->call('saveDraft')
            ->assertForbidden();
    }

    public function test_outputs_are_validated_and_valid_outputs_are_locked(): void
    {
        $proposal = $this->startImplementation($this->fundedProposal());

        $this->actingAs($proposal->leader);
        Volt::test('implementation.outputs', ['proposal' => $proposal])
            ->call('create')
            ->set('type', 'hki')
            ->set('title', 'Hak cipta modul ajar')
            ->set('achievement', 'diterima')
            ->set('evidence', UploadedFile::fake()->create('hki.pdf', 50, 'application/pdf'))
            ->call('save')
            ->assertHasNoErrors();

        $output = $proposal->outputs()->sole();
        $this->actingAs($proposal->leader)->get(route('implementation.files.output', [$proposal, $output]))->assertOk();

        $this->actingAs($this->admin());
        $admin = Volt::test('admin.implementation.show', ['proposal' => $proposal])
            ->call('validateOutput', $output->id, false)
            ->assertHasErrors("outputNotes.{$output->id}");

        $admin->call('validateOutput', $output->id, true);
        $this->assertSame(OutputValidationStatus::Valid, $output->fresh()->validation_status);

        $this->actingAs($proposal->leader);
        Volt::test('implementation.outputs', ['proposal' => $proposal])->call('edit', $output->id)->assertForbidden();
    }

    public function test_final_report_requires_prerequisites_and_moves_to_final_report_status(): void
    {
        $proposal = $this->startImplementation($this->fundedProposal());

        $this->actingAs($proposal->leader);
        $final = Volt::test('implementation.report', ['proposal' => $proposal, 'type' => 'akhir'])
            ->set('activities', 'Seluruh kegiatan selesai.')
            ->set('budget_used', '9800000')
            ->set('reportFile', UploadedFile::fake()->create('akhir.pdf', 300, 'application/pdf'))
            ->set('financialFile', UploadedFile::fake()->create('keuangan.pdf', 100, 'application/pdf'))
            ->call('submit')
            ->assertHasErrors('submit');

        $this->submitProgressReport($proposal);
        $this->addOutput($proposal);

        $this->actingAs($proposal->leader);
        $final->call('submit')->assertHasNoErrors();

        $proposal->refresh();
        $this->assertSame(ProposalStatus::FinalReport, $proposal->status);
        $this->assertSame(ReportStatus::Submitted, $proposal->reports()->where('type', ReportType::Final)->sole()->status);
        $this->assertFalse($proposal->leader->can('manageOutputs', $proposal));
    }

    public function test_final_tkt_is_measured_with_the_final_report(): void
    {
        $instrument = TktInstrument::factory()->active()->withIndicators(1)->create();
        $proposal = $this->fundedProposal(requiresTkt: true);
        $initial = $proposal->tktAssessments()->create(['stage' => TktAssessmentStage::Initial, 'tkt_instrument_id' => $instrument->id, 'status' => TktAssessmentStatus::Validated]);
        foreach ($instrument->indicators as $indicator) {
            $initial->responses()->create(['tkt_indicator_id' => $indicator->id, 'achievement' => $indicator->level <= 2 ? 100 : 0]);
        }
        $proposal = $this->startImplementation($proposal);
        $this->submitProgressReport($proposal);
        $this->addOutput($proposal);

        $this->actingAs($proposal->leader);
        Volt::test('implementation.report', ['proposal' => $proposal, 'type' => 'akhir'])
            ->set('activities', 'Selesai.')
            ->set('budget_used', '9000000')
            ->set('reportFile', UploadedFile::fake()->create('akhir.pdf', 100, 'application/pdf'))
            ->set('financialFile', UploadedFile::fake()->create('keuangan.pdf', 100, 'application/pdf'))
            ->call('submit')
            ->assertHasErrors('submit');

        $step = Volt::test('proposals.steps.tkt', ['proposal' => $proposal, 'stage' => 'akhir'])
            ->call('start', $instrument->id);
        $finalAssessment = $proposal->tktAssessments()->where('stage', TktAssessmentStage::Final)->sole();
        $this->assertSame(2, $finalAssessment->calculated_level, 'Jawaban TKT awal dipakai sebagai titik awal.');

        $answers = $instrument->indicators->mapWithKeys(fn ($indicator) => [$indicator->id => $indicator->level <= 4 ? '100' : '0'])->all();
        $step->set('answers', $answers)->call('save')->assertHasNoErrors();
        $this->assertSame(4, $finalAssessment->fresh()->calculated_level);
        $this->assertSame(2, $proposal->fresh()->tkt_initial ?? 2, 'TKT akhir tidak mengubah TKT awal proposal.');

        Volt::test('implementation.report', ['proposal' => $proposal->fresh(), 'type' => 'akhir'])
            ->set('activities', 'Selesai.')
            ->set('budget_used', '9000000')
            ->set('reportFile', UploadedFile::fake()->create('akhir.pdf', 100, 'application/pdf'))
            ->set('financialFile', UploadedFile::fake()->create('keuangan.pdf', 100, 'application/pdf'))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(TktAssessmentStatus::Submitted, $finalAssessment->fresh()->status);
        $this->get(route('proposals.tkt', ['proposal' => $proposal, 'tahap' => 'akhir']))->assertOk()->assertSee('TKT Akhir');
    }

    public function test_grant_is_closed_only_when_all_requirements_are_met(): void
    {
        $proposal = $this->startImplementation($this->fundedProposal());
        $this->submitProgressReport($proposal);
        $this->addOutput($proposal);

        $this->actingAs($proposal->leader);
        Volt::test('implementation.report', ['proposal' => $proposal, 'type' => 'akhir'])
            ->set('activities', 'Selesai.')
            ->set('budget_used', '9000000')
            ->set('reportFile', UploadedFile::fake()->create('akhir.pdf', 100, 'application/pdf'))
            ->set('financialFile', UploadedFile::fake()->create('keuangan.pdf', 100, 'application/pdf'))
            ->call('submit');

        $admin = $this->admin();
        $this->actingAs($admin);
        Volt::test('admin.implementation.show', ['proposal' => $proposal->fresh()])
            ->assertSee('Laporan kemajuan belum diterima.')
            ->call('close')
            ->assertForbidden();

        $page = Volt::test('admin.implementation.show', ['proposal' => $proposal->fresh()]);
        foreach ($proposal->reports as $report) {
            $page->call('openEvaluation', $report->id)->set('findings', 'Baik.')->call('evaluate');
        }
        $page->call('validateOutput', $proposal->outputs()->first()->id, true);

        $this->assertSame([], $proposal->fresh()->closureIssues());
        $page->call('close');

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Completed, $proposal->status);
        $this->assertNotNull($proposal->completed_at);
    }

    public function test_dosen_pages_list_running_grants(): void
    {
        $proposal = $this->startImplementation($this->fundedProposal());

        $this->actingAs($proposal->leader)
            ->get(route('implementation.index'))
            ->assertOk()
            ->assertSee($proposal->title);

        $this->get(route('proposals.implementation', $proposal))
            ->assertOk()
            ->assertSee('Laporan Kemajuan')
            ->assertSee('Laporan Akhir');

        $this->actingAs($this->admin())->get(route('admin.implementation'))->assertOk()->assertSee($proposal->code);
    }
}
