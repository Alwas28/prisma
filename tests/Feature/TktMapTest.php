<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\ProposalStatus;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\TktInstrument;
use App\Models\User;
use App\Support\TktMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TktMapTest extends TestCase
{
    use RefreshDatabase;

    private GrantScheme $scheme;

    private GrantCall $call;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scheme = GrantScheme::factory()->create(['code' => 'PDP', 'requires_tkt' => true]);
        $this->call = GrantCall::factory()->hasAttached($this->scheme, ['budget_limit' => 20_000_000], 'schemes')->create();
    }

    /**
     * @param  array{0: int, 1: ?int}|null  $final  [level hitung, level valid]
     */
    private function measuredProposal(TktInstrument $instrument, int $initial, ?int $validatedInitial, int $target, ?array $final = null, ProposalStatus $status = ProposalStatus::Ongoing, ?User $leader = null): Proposal
    {
        $proposal = Proposal::factory()->complete()->create([
            'grant_call_id' => $this->call->id,
            'grant_scheme_id' => $this->scheme->id,
            'leader_id' => ($leader ?? User::factory()->withRole(Role::DOSEN)->create())->id,
            'status' => $status,
            'code' => 'PDP-2027-'.fake()->unique()->numerify('####'),
            'tkt_target' => $target,
        ]);

        $proposal->tktAssessments()->create(['stage' => TktAssessmentStage::Initial, 'tkt_instrument_id' => $instrument->id])
            ->forceFill([
                'calculated_level' => $initial,
                'validated_level' => $validatedInitial,
                'status' => $validatedInitial ? TktAssessmentStatus::Validated : TktAssessmentStatus::Submitted,
            ])->save();

        if ($final) {
            $proposal->tktAssessments()->create(['stage' => TktAssessmentStage::Final, 'tkt_instrument_id' => $instrument->id])
                ->forceFill([
                    'calculated_level' => $final[0],
                    'validated_level' => $final[1],
                    'status' => $final[1] ? TktAssessmentStatus::Validated : TktAssessmentStatus::NeedsRevision,
                    'validator_notes' => $final[1] ? null : 'Lampirkan bukti uji lapangan.',
                ])->save();
        }

        return $proposal;
    }

    public function test_map_uses_validated_levels_and_summarises_movement(): void
    {
        $software = TktInstrument::factory()->create(['field' => 'TIK']);
        $food = TktInstrument::factory()->create(['field' => 'Pangan']);

        $this->measuredProposal($software, initial: 3, validatedInitial: 2, target: 4, final: [5, 4]);
        $this->measuredProposal($software, initial: 4, validatedInitial: 4, target: 6, final: [5, 5]);
        $this->measuredProposal($food, initial: 3, validatedInitial: null, target: 5);
        $this->measuredProposal($food, initial: 6, validatedInitial: null, target: 7, status: ProposalStatus::Draft);

        $map = new TktMap;
        $summary = $map->summary();

        $this->assertSame(3, $summary['count']);
        $this->assertSame(3.0, $summary['avgInitial']);
        $this->assertSame(2, $summary['withFinal']);
        $this->assertSame(2, $summary['raised']);
        $this->assertSame(1, $summary['targetMet']);
        $this->assertSame(['Naik ≥ 2 level' => 1, 'Naik 1 level' => 1, 'Tetap' => 0, 'Turun' => 0, 'Belum diukur akhir' => 1], $map->movement());

        $heatmap = $map->heatmap('initial');
        $this->assertSame(['Pangan', 'TIK'], array_keys($heatmap['rows']));
        $this->assertSame(1, $heatmap['rows']['TIK'][2]);
        $this->assertSame(1, $heatmap['rows']['TIK'][4]);
        $this->assertSame(0, $heatmap['rows']['TIK'][3]);

        $this->assertSame(1, (new TktMap(field: 'Pangan'))->summary()['count']);
    }

    public function test_map_page_is_for_management_roles_only(): void
    {
        $instrument = TktInstrument::factory()->create(['field' => 'TIK']);
        $proposal = $this->measuredProposal($instrument, initial: 3, validatedInitial: 3, target: 5);

        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create())
            ->get(route('tkt.map'))
            ->assertOk()
            ->assertSee($proposal->title);

        Volt::test('tkt.map')
            ->set('stage', 'final')
            ->assertSee('Belum ada data tkt akhir')
            ->set('stage', 'tidak-valid')
            ->assertSet('stage', 'initial')
            ->set('search', 'judul yang tidak ada')
            ->assertDontSee($proposal->title);

        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())->get(route('tkt.map'))->assertForbidden();
    }

    public function test_lecturer_sees_own_and_accepted_member_assessments_with_validator_notes(): void
    {
        $instrument = TktInstrument::factory()->create(['field' => 'TIK']);
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $own = $this->measuredProposal($instrument, initial: 3, validatedInitial: 3, target: 5, final: [4, null], leader: $dosen);
        $joined = $this->measuredProposal($instrument, initial: 2, validatedInitial: null, target: 4);
        $joined->members()->create(['user_id' => $dosen->id, 'contribution' => 'Analisis', 'status' => MemberStatus::Accepted]);
        $invited = $this->measuredProposal($instrument, initial: 2, validatedInitial: null, target: 4);
        $invited->members()->create(['user_id' => $dosen->id, 'contribution' => 'Analisis', 'status' => MemberStatus::Pending]);
        $other = $this->measuredProposal($instrument, initial: 2, validatedInitial: null, target: 4);

        $this->actingAs($dosen)
            ->get(route('tkt.mine'))
            ->assertOk()
            ->assertSee($own->title)
            ->assertSee($joined->title)
            ->assertDontSee($invited->title)
            ->assertDontSee($other->title)
            ->assertSee('Lampirkan bukti uji lapangan.')
            ->assertSee('Revisi TKT');
    }
}
