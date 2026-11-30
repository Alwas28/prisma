<?php

namespace Tests\Feature;

use App\Enums\GrantStage;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\GrantScheme;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GrantCallManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{start: string, end: string}>
     */
    private function requiredSchedule(): array
    {
        return [
            'pengajuan' => ['start' => '2027-01-04', 'end' => '2027-02-12'],
            'penilaian' => ['start' => '2027-02-22', 'end' => '2027-03-12'],
            'pengumuman' => ['start' => '2027-03-19', 'end' => '2027-03-19'],
            'pelaksanaan' => ['start' => '2027-04-05', 'end' => '2027-10-29'],
        ];
    }

    public function test_admin_can_view_calls_of_a_period(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        $period = GrantPeriod::factory()->create();
        GrantCall::factory()->for($period, 'period')->create(['name' => 'Pembukaan Periode Ini']);
        GrantCall::factory()->create(['name' => 'Pembukaan Periode Lain']);

        $this->actingAs($admin)
            ->get(route('admin.calls', ['periode' => $period->id]))
            ->assertOk()
            ->assertSeeVolt('admin.calls.index')
            ->assertSee('Pembukaan Periode Ini')
            ->assertDontSee('Pembukaan Periode Lain');
    }

    public function test_page_defaults_to_the_current_year_period(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        GrantPeriod::factory()->create(['year' => now()->year + 1]);
        $current = GrantPeriod::factory()->create(['year' => now()->year]);

        Volt::test('admin.calls.index')->assertSet('period', (string) $current->id);
    }

    public function test_dosen_can_not_access_the_call_page(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($dosen)->get(route('admin.calls'))->assertForbidden();

        Volt::test('admin.calls.index')->assertForbidden();
    }

    public function test_admin_can_open_a_grant_with_a_stage_schedule(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $period = GrantPeriod::factory()->create(['year' => 2027]);
        $active = GrantScheme::factory()->create(['is_active' => true]);
        GrantScheme::factory()->create(['is_active' => false]);

        Volt::test('admin.calls.index')
            ->set('period', (string) $period->id)
            ->call('create')
            ->assertSet('form.scheme_ids', [(string) $active->id])
            ->assertSet('form.name', 'Hibah Internal Penelitian & PkM 2027')
            ->set('form.stages', [...$this->requiredSchedule(), 'kontrak' => ['start' => '', 'end' => '']])
            ->set("form.scheme_settings.{$active->id}", ['budget_limit' => '17500000', 'quota' => '8'])
            ->set('form.is_published', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $call = GrantCall::with(['stages', 'schemes'])->sole();
        $this->assertTrue($call->is_published);
        $this->assertEquals([$active->id], $call->schemes->pluck('id')->all());
        $this->assertSame('17500000.00', $call->schemes->first()->pivot->budget_limit);
        $this->assertSame(8, $call->schemes->first()->pivot->quota);
        $this->assertCount(4, $call->stages);
        $this->assertNull($call->stage(GrantStage::Contract));
        $this->assertSame('2027-03-19', $call->stage(GrantStage::Announcement)->end_date->toDateString());
    }

    public function test_required_stages_and_date_order_are_validated(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $period = GrantPeriod::factory()->create();
        GrantScheme::factory()->create();

        Volt::test('admin.calls.index')
            ->set('period', (string) $period->id)
            ->call('create')
            ->set('form.stages.pengajuan', ['start' => '2027-02-12', 'end' => '2027-01-04'])
            ->set('form.stages.kontrak', ['start' => '2027-03-22', 'end' => ''])
            ->call('save')
            ->assertHasErrors([
                'form.stages.pengajuan.end' => 'after_or_equal',
                'form.stages.penilaian.start' => 'required',
                'form.stages.kontrak.end' => 'required_with',
            ]);

        $this->assertDatabaseCount('grant_calls', 0);
    }

    public function test_each_selected_scheme_needs_a_budget_limit(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $period = GrantPeriod::factory()->create();
        $selected = GrantScheme::factory()->create();
        $unselected = GrantScheme::factory()->create();

        Volt::test('admin.calls.index')
            ->set('period', (string) $period->id)
            ->call('create')
            ->set('form.scheme_ids', [(string) $selected->id])
            ->set("form.scheme_settings.{$selected->id}", ['budget_limit' => '', 'quota' => '0'])
            ->set('form.stages', $this->requiredSchedule())
            ->call('save')
            ->assertHasErrors([
                "form.scheme_settings.{$selected->id}.budget_limit" => 'required',
                "form.scheme_settings.{$selected->id}.quota" => 'min',
            ])
            ->assertHasNoErrors("form.scheme_settings.{$unselected->id}.budget_limit");

        $this->assertDatabaseCount('grant_calls', 0);
    }

    public function test_selected_schemes_must_exist(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $period = GrantPeriod::factory()->create();

        Volt::test('admin.calls.index')
            ->set('period', (string) $period->id)
            ->call('create')
            ->set('form.name', 'Pembukaan')
            ->set('form.scheme_ids', ['999'])
            ->set('form.scheme_settings.999', ['budget_limit' => '1000000', 'quota' => ''])
            ->set('form.stages', $this->requiredSchedule())
            ->call('save')
            ->assertHasErrors(['form.scheme_ids.0' => 'exists']);

        $this->assertDatabaseCount('grant_calls', 0);
    }

    public function test_editing_replaces_the_schedule(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $call = GrantCall::factory()
            ->hasAttached(GrantScheme::factory(), ['budget_limit' => 10_000_000, 'quota' => 5], 'schemes')
            ->withSchedule([
                'pengajuan' => ['2027-01-04', '2027-02-12'],
                'kontrak' => ['2027-03-22', '2027-03-31'],
            ])
            ->create();

        Volt::test('admin.calls.index')
            ->call('edit', $call->id)
            ->assertSet('form.stages.kontrak.start', '2027-03-22')
            ->assertSet('form.scheme_settings.'.$call->schemes()->first()->id.'.budget_limit', '10000000')
            ->set('form.scheme_settings.'.$call->schemes()->first()->id.'.quota', '')
            ->set('form.stages', $this->requiredSchedule())
            ->call('save')
            ->assertHasNoErrors();

        $call->load('stages');
        $this->assertNull($call->stage(GrantStage::Contract));
        $this->assertSame('2027-02-12', $call->stage(GrantStage::Submission)->end_date->toDateString());
        $this->assertCount(4, $call->stages);
        $this->assertNull($call->schemes()->first()->pivot->quota);
    }

    public function test_publish_toggle_requires_a_schedule(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $empty = GrantCall::factory()->draft()->create();
        $scheduled = GrantCall::factory()->draft()->withSchedule(['pengajuan' => ['2027-01-04', '2027-02-12']])->create();

        Volt::test('admin.calls.index')
            ->set('period', '')
            ->call('togglePublished', $empty->id)
            ->assertDispatched('toast', type: 'error')
            ->call('togglePublished', $scheduled->id);

        $this->assertFalse($empty->fresh()->is_published);
        $this->assertTrue($scheduled->fresh()->is_published);
    }

    public function test_admin_can_delete_a_call_with_its_schedule(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $call = GrantCall::factory()->withSchedule(['pengajuan' => ['2027-01-04', '2027-02-12']])->create();

        Volt::test('admin.calls.index')
            ->call('confirmDelete', $call->id)
            ->call('delete');

        $this->assertModelMissing($call);
        $this->assertDatabaseCount('grant_call_stages', 0);
    }
}
