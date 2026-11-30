<?php

namespace Tests\Feature;

use App\Enums\TktAssessmentStage;
use App\Enums\TktCalculationMethod;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\TktInstrument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TktInstrumentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_instrument_and_add_indicators(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());

        Volt::test('admin.tkt.index')
            ->call('create')
            ->set('code', 'tkt-tik')
            ->set('name', 'Instrumen TKT TIK')
            ->set('passing_threshold', '80')
            ->call('save')
            ->assertHasNoErrors();

        $instrument = TktInstrument::sole();
        $this->assertSame('TKT-TIK', $instrument->code);
        $this->assertSame(1, $instrument->version);
        $this->assertFalse($instrument->is_active);

        Volt::test('admin.tkt.show', ['instrument' => $instrument])
            ->call('addIndicator', 3)
            ->set('statement', 'Pembuktian konsep telah dilakukan.')
            ->call('saveIndicator')
            ->assertHasNoErrors()
            ->call('addIndicator', 3)
            ->set('statement', 'Parameter kunci telah diukur.')
            ->call('saveIndicator');

        $this->assertEquals([1, 2], $instrument->indicators()->where('level', 3)->pluck('position')->all());
    }

    public function test_activating_a_version_deactivates_other_versions(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $v1 = TktInstrument::factory()->active()->withIndicators(1)->create(['code' => 'TKT-UMUM']);
        $v2 = $v1->createNewVersion();

        $this->assertSame(2, $v2->version);
        $this->assertFalse($v2->is_active);
        $this->assertSame(9, $v2->indicators()->count());

        Volt::test('admin.tkt.index')->call('activate', $v2->id);

        $this->assertFalse($v1->fresh()->is_active);
        $this->assertTrue($v2->fresh()->is_active);
    }

    public function test_instrument_without_indicators_can_not_be_activated(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $instrument = TktInstrument::factory()->create();

        Volt::test('admin.tkt.index')
            ->call('activate', $instrument->id)
            ->assertDispatched('toast', type: 'error');

        $this->assertFalse($instrument->fresh()->is_active);
    }

    public function test_instrument_used_by_an_assessment_is_locked(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $instrument = TktInstrument::factory()->withIndicators(1)->create();
        Proposal::factory()->create()->tktAssessments()->create([
            'stage' => TktAssessmentStage::Initial,
            'tkt_instrument_id' => $instrument->id,
        ]);

        Volt::test('admin.tkt.show', ['instrument' => $instrument])
            ->assertSee('Terkunci')
            ->call('addIndicator', 1)
            ->set('statement', 'Indikator baru')
            ->call('saveIndicator')
            ->assertForbidden();

        Volt::test('admin.tkt.index')
            ->call('delete', $instrument->id)
            ->assertDispatched('toast', type: 'error');

        $this->assertSame(9, $instrument->indicators()->count());
    }

    public function test_simulation_shows_the_calculated_level(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $instrument = TktInstrument::factory()->withIndicators(1)->create();

        $component = Volt::test('admin.tkt.show', ['instrument' => $instrument])->call('fillSimulation', 100);
        $this->assertSame(9, $component->viewData('result')['level']);

        $levelThree = $instrument->indicators()->where('level', 3)->value('id');
        $component->set("simulation.{$levelThree}", '40');
        $this->assertSame(2, $component->viewData('result')['level']);
    }

    public function test_admin_can_switch_the_calculation_method(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $instrument = TktInstrument::factory()->withIndicators(1)->create();

        Volt::test('admin.tkt.show', ['instrument' => $instrument])
            ->assertSet('calculation_method', 'berurutan')
            ->set('calculation_method', 'ringkasan_excel')
            ->call('saveDetails')
            ->assertHasNoErrors();

        $this->assertSame(TktCalculationMethod::ExcelSummary, $instrument->fresh()->calculation_method);
    }

    public function test_dosen_can_not_manage_instruments(): void
    {
        $instrument = TktInstrument::factory()->create();

        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())
            ->get(route('admin.tkt.show', $instrument))
            ->assertForbidden();
    }
}
