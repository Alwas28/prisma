<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\TktAssessment;
use App\Models\TktInstrument;
use App\Models\User;
use App\Support\ProposalReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TktMeasurementTest extends TestCase
{
    use RefreshDatabase;

    private TktInstrument $instrument;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instrument = TktInstrument::factory()->active()->withIndicators(1)->create();
        $this->instrument->indicators()->where('level', 2)->update(['requires_evidence' => true]);
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $schedule
     */
    private function tktProposal(array $schedule, array $attributes = []): Proposal
    {
        $scheme = GrantScheme::factory()->create(['requires_tkt' => true]);
        $call = GrantCall::factory()
            ->hasAttached($scheme, ['budget_limit' => 20_000_000], 'schemes')
            ->withSchedule($schedule)
            ->create();

        return Proposal::factory()->complete()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'tkt_initial' => null,
            'tkt_target' => null,
            ...$attributes,
        ]);
    }

    private function submissionOpen(): array
    {
        return ['pengajuan' => [now()->subDay()->toDateString(), now()->addDays(10)->toDateString()]];
    }

    private function reviewOpen(): array
    {
        return [
            'pengajuan' => [now()->subDays(30)->toDateString(), now()->subDays(20)->toDateString()],
            'penilaian' => [now()->subDay()->toDateString(), now()->addDays(10)->toDateString()],
        ];
    }

    /**
     * @return array<int, string> Jawaban 100% sampai $level, sisanya 0%.
     */
    private function answersUpTo(int $level): array
    {
        return $this->instrument->indicators
            ->mapWithKeys(fn ($indicator) => [$indicator->id => $indicator->level <= $level ? '100' : '0'])
            ->all();
    }

    private function submittedAssessment(Proposal $proposal, ?User $validator = null): TktAssessment
    {
        $assessment = $proposal->tktAssessments()->create([
            'stage' => TktAssessmentStage::Initial,
            'tkt_instrument_id' => $this->instrument->id,
            'status' => TktAssessmentStatus::Submitted,
            'validator_id' => $validator?->id,
        ]);
        foreach ($this->answersUpTo(3) as $indicatorId => $value) {
            $assessment->responses()->create(['tkt_indicator_id' => $indicatorId, 'achievement' => (int) $value]);
        }
        $assessment->recalculate();
        $proposal->forceFill(['status' => ProposalStatus::Review, 'tkt_initial' => 3, 'tkt_target' => 5])->save();

        return $assessment;
    }

    public function test_dosen_measures_tkt_and_level_is_calculated(): void
    {
        $proposal = $this->tktProposal($this->submissionOpen());

        $this->actingAs($proposal->leader);
        $component = Volt::test('proposals.steps.tkt', ['proposal' => $proposal])
            ->call('start', $this->instrument->id)
            ->set('answers', $this->answersUpTo(3))
            ->set('target', '2')
            ->call('save')
            ->assertHasErrors('target');

        $component->set('target', '5')->call('save')->assertHasNoErrors();

        $proposal->refresh();
        $this->assertSame(3, $proposal->tkt_initial);
        $this->assertSame(5, $proposal->tkt_target);
        $this->assertSame(3, $proposal->tktAssessments()->sole()->calculated_level);
    }

    public function test_evidence_is_required_for_flagged_indicators_in_achieved_levels(): void
    {
        Storage::fake('local');
        $proposal = $this->tktProposal($this->submissionOpen());

        $this->actingAs($proposal->leader);
        $component = Volt::test('proposals.steps.tkt', ['proposal' => $proposal])
            ->call('start', $this->instrument->id)
            ->set('answers', $this->answersUpTo(3))
            ->set('target', '5')
            ->call('save');

        $issues = ProposalReadiness::issues($proposal->fresh());
        $this->assertSame(['Bukti belum diunggah untuk 1 indikator yang wajib bukti.'], $issues['tkt']);

        $levelTwo = $this->instrument->indicators()->where('level', 2)->value('id');
        $component->set("evidenceUploads.{$levelTwo}", UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'))
            ->assertHasNoErrors();

        $this->assertSame([], ProposalReadiness::issues($proposal->fresh())['tkt']);
        Storage::disk('local')->assertExists(TktAssessment::sole()->evidences()->sole()->path);
    }

    public function test_submitting_the_proposal_submits_the_tkt_assessment(): void
    {
        Storage::fake('local');
        $proposal = $this->tktProposal($this->submissionOpen());

        $this->actingAs($proposal->leader);
        $step = Volt::test('proposals.steps.tkt', ['proposal' => $proposal])
            ->call('start', $this->instrument->id)
            ->set('answers', $this->answersUpTo(1))
            ->set('target', '3')
            ->call('save');

        Volt::test('proposals.edit', ['proposal' => $proposal->fresh()])->call('submit');

        $this->assertSame(ProposalStatus::Submitted, $proposal->fresh()->status);
        $this->assertSame(TktAssessmentStatus::Submitted, TktAssessment::sole()->status);
    }

    public function test_admin_assigns_a_validator_but_not_from_the_proposal_team(): void
    {
        $proposal = $this->tktProposal($this->reviewOpen());
        $assessment = $this->submittedAssessment($proposal);
        $validator = User::factory()->withRole(Role::VALIDATOR_TKT)->create();
        $conflicted = User::factory()->withRole(Role::VALIDATOR_TKT)->create();
        $proposal->members()->create(['user_id' => $conflicted->id, 'contribution' => 'Anggota']);

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('admin.tkt.validations')
            ->call('assign', $assessment->id, (string) $conflicted->id)
            ->assertDispatched('toast', type: 'error')
            ->call('assign', $assessment->id, (string) $validator->id);

        $this->assertSame($validator->id, $assessment->fresh()->validator_id);

        $this->actingAs($proposal->leader)->get(route('admin.tkt.validations'))->assertForbidden();
    }

    public function test_assigned_validator_validates_during_the_review_stage(): void
    {
        $validator = User::factory()->withRole(Role::VALIDATOR_TKT)->create();
        $assessment = $this->submittedAssessment($this->tktProposal($this->reviewOpen()), $validator);

        $this->actingAs($validator)->get(route('tkt.validations'))->assertOk()->assertSee($assessment->proposal->title);

        Volt::test('tkt-validations.show', ['assessment' => $assessment])
            ->set('decision', 'validate')
            ->set('validated_level', '2')
            ->call('submit')
            ->assertHasErrors(['notes' => 'required'])
            ->set('notes', 'Bukti level 3 belum memadai.')
            ->call('submit')
            ->assertRedirect(route('tkt.validations'));

        $assessment->refresh();
        $this->assertSame(TktAssessmentStatus::Validated, $assessment->status);
        $this->assertSame(2, $assessment->validated_level);
        $this->assertSame(3, $assessment->calculated_level);
        $this->assertFalse($assessment->proposal->leader->can('update', $assessment));
    }

    public function test_other_validators_and_closed_stages_can_not_validate(): void
    {
        $validator = User::factory()->withRole(Role::VALIDATOR_TKT)->create();
        $other = User::factory()->withRole(Role::VALIDATOR_TKT)->create();
        $assessment = $this->submittedAssessment($this->tktProposal($this->reviewOpen()), $validator);

        $this->actingAs($other)->get(route('tkt.validations.show', $assessment))->assertForbidden();

        $this->travel(30)->days();
        $this->actingAs($validator);
        Volt::test('tkt-validations.show', ['assessment' => $assessment])
            ->assertSee('Validasi dapat dilakukan pada tahap penilaian')
            ->call('submit')
            ->assertForbidden();
    }

    public function test_revision_request_lets_the_leader_fix_and_resubmit(): void
    {
        $validator = User::factory()->withRole(Role::VALIDATOR_TKT)->create();
        $proposal = $this->tktProposal($this->reviewOpen());
        $assessment = $this->submittedAssessment($proposal, $validator);

        $this->actingAs($validator);
        Volt::test('tkt-validations.show', ['assessment' => $assessment])
            ->set('decision', 'revise')
            ->set('notes', 'Turunkan klaim level 3 atau lengkapi bukti.')
            ->call('submit');

        $this->assertSame(TktAssessmentStatus::NeedsRevision, $assessment->fresh()->status);

        Storage::fake('local');
        $leader = $proposal->leader;
        $this->actingAs($leader);
        $this->assertFalse($leader->can('update', $proposal->fresh()), 'Proposal tetap terkunci.');
        $this->assertTrue($leader->can('update', $assessment->fresh()), 'Hanya TKT yang dapat direvisi.');

        Volt::test('proposals.steps.tkt', ['proposal' => $proposal->fresh()])
            ->set('answers', $this->answersUpTo(1))
            ->set('target', '4')
            ->call('save')
            ->assertHasNoErrors();

        Volt::test('proposals.tkt', ['proposal' => $proposal->fresh()])
            ->assertSee('Turunkan klaim level 3')
            ->call('resubmit');

        $assessment->refresh();
        $this->assertSame(TktAssessmentStatus::Submitted, $assessment->status);
        $this->assertSame(1, $assessment->calculated_level);
    }

    public function test_evidence_download_is_limited_to_the_team_admin_and_assigned_validator(): void
    {
        Storage::fake('local');
        $validator = User::factory()->withRole(Role::VALIDATOR_TKT)->create();
        $proposal = $this->tktProposal($this->reviewOpen());
        $assessment = $this->submittedAssessment($proposal, $validator);
        Storage::disk('local')->put('tkt/x/bukti.pdf', '%PDF-1.4');
        $evidence = $assessment->evidences()->create([
            'path' => 'tkt/x/bukti.pdf', 'original_name' => 'bukti.pdf', 'size' => 8, 'uploaded_by' => $proposal->leader_id,
        ]);
        $url = route('tkt.evidences.download', [$assessment, $evidence]);

        $this->actingAs($proposal->leader)->get($url)->assertOk();
        $this->actingAs($validator)->get($url)->assertOk();
        $this->actingAs(User::factory()->withRole(Role::VALIDATOR_TKT)->create())->get($url)->assertForbidden();
    }
}
