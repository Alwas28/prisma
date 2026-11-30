<?php

namespace Tests\Feature;

use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GrantPeriodManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_the_period_page(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        GrantPeriod::factory()->create(['year' => 2026]);

        $this->actingAs($admin)
            ->get(route('admin.periods'))
            ->assertOk()
            ->assertSeeVolt('admin.periods.index')
            ->assertSee('2026');
    }

    public function test_dosen_can_not_access_the_period_page(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($dosen)->get(route('admin.periods'))->assertForbidden();

        Volt::test('admin.periods.index')->assertForbidden();
    }

    public function test_admin_can_create_a_period_for_a_year(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        GrantPeriod::factory()->create(['year' => 2026]);

        Volt::test('admin.periods.index')
            ->call('create')
            ->assertSet('form.year', '2027')
            ->set('form.description', 'Tahun anggaran 2027')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $period = GrantPeriod::where('year', 2027)->sole();
        $this->assertSame('Periode 2027', $period->name);
        $this->assertSame('Tahun anggaran 2027', $period->description);
    }

    public function test_period_year_must_be_unique(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        GrantPeriod::factory()->create(['year' => 2026]);

        Volt::test('admin.periods.index')
            ->call('create')
            ->set('form.year', '2026')
            ->call('save')
            ->assertHasErrors(['form.year' => 'unique']);

        $this->assertDatabaseCount('grant_periods', 1);
    }

    public function test_admin_can_update_a_period(): void
    {
        $this->actingAs(User::factory()->withRole(Role::SUPER_ADMIN)->create());
        $period = GrantPeriod::factory()->create(['year' => 2026]);

        Volt::test('admin.periods.index')
            ->call('edit', $period->id)
            ->assertSet('form.year', '2026')
            ->set('form.description', 'Diperbarui')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Diperbarui', $period->fresh()->description);
        $this->assertDatabaseCount('grant_periods', 1);
    }

    public function test_period_without_calls_can_be_deleted(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $period = GrantPeriod::factory()->create();

        Volt::test('admin.periods.index')
            ->call('confirmDelete', $period->id)
            ->call('delete');

        $this->assertModelMissing($period);
    }

    public function test_period_with_calls_can_not_be_deleted(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $period = GrantPeriod::factory()->has(GrantCall::factory(), 'calls')->create();

        Volt::test('admin.periods.index')
            ->call('confirmDelete', $period->id)
            ->call('delete')
            ->assertDispatched('toast', type: 'error');

        $this->assertModelExists($period);
    }
}
