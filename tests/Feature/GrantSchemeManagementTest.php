<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GrantSchemeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_the_scheme_page(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        GrantScheme::factory()->create(['name' => 'Penelitian Dosen Pemula']);

        $this->actingAs($admin)
            ->get(route('admin.schemes'))
            ->assertOk()
            ->assertSeeVolt('admin.schemes.index')
            ->assertSee('Penelitian Dosen Pemula');
    }

    public function test_dosen_can_not_access_the_scheme_page(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($dosen)->get(route('admin.schemes'))->assertForbidden();

        Volt::test('admin.schemes.index')->assertForbidden();
    }

    public function test_admin_can_create_a_scheme(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());

        Volt::test('admin.schemes.index')
            ->call('create')
            ->set('form.code', 'pkm-db')
            ->set('form.name', 'PkM Desa Binaan')
            ->set('form.activity_type', 'pkm')
            ->set('form.requires_tkt', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $scheme = GrantScheme::sole();
        $this->assertSame('PKM-DB', $scheme->code);
        $this->assertSame(ActivityType::CommunityService, $scheme->activity_type);
        $this->assertTrue($scheme->requires_tkt);
    }

    public function test_scheme_code_must_be_unique(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        GrantScheme::factory()->create(['code' => 'PDP']);

        Volt::test('admin.schemes.index')
            ->call('create')
            ->set('form.code', 'pdp')
            ->set('form.name', 'Duplikat')
            ->call('save')
            ->assertHasErrors(['form.code' => 'unique']);

        $this->assertDatabaseCount('grant_schemes', 1);
    }

    public function test_scheme_requires_a_valid_duration(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());

        Volt::test('admin.schemes.index')
            ->set('form.code', 'X')
            ->set('form.name', 'Skema')
            ->set('form.duration_months', '0')
            ->call('save')
            ->assertHasErrors(['form.duration_months' => 'between']);

        $this->assertDatabaseCount('grant_schemes', 0);
    }

    public function test_admin_can_update_toggle_and_delete_a_scheme(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $scheme = GrantScheme::factory()->create(['name' => 'Lama', 'is_active' => true]);

        $component = Volt::test('admin.schemes.index')
            ->call('edit', $scheme->id)
            ->set('form.name', 'Baru')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Baru', $scheme->fresh()->name);

        $component->call('toggleActive', $scheme->id);
        $this->assertFalse($scheme->fresh()->is_active);

        $component->call('confirmDelete', $scheme->id)->call('delete');
        $this->assertModelMissing($scheme);
    }

    public function test_scheme_used_by_a_call_can_not_be_deleted(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $scheme = GrantScheme::factory()->create();
        GrantCall::factory()->hasAttached($scheme, ['budget_limit' => 10_000_000], 'schemes')->create();

        Volt::test('admin.schemes.index')
            ->call('confirmDelete', $scheme->id)
            ->call('delete')
            ->assertDispatched('toast', type: 'error');

        $this->assertModelExists($scheme);
    }

    public function test_schemes_can_be_filtered_by_type(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        GrantScheme::factory()->create(['name' => 'Skema Penelitian A', 'activity_type' => 'penelitian']);
        GrantScheme::factory()->create(['name' => 'Skema PkM B', 'activity_type' => 'pkm']);

        Volt::test('admin.schemes.index')
            ->set('type', 'pkm')
            ->assertSee('Skema PkM B')
            ->assertDontSee('Skema Penelitian A');
    }
}
