<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_creates_an_account_with_a_generated_password(): void
    {
        $this->actingAs(User::factory()->withRole(Role::SUPER_ADMIN)->create());

        $component = Volt::test('admin.users.index')
            ->call('create')
            ->set('form.name', 'Dr. Reviewer Baru')
            ->set('form.email', 'Reviewer.Baru@UMKendari.ac.id')
            ->set('form.roles', [Role::DOSEN, Role::REVIEWER, Role::PIMPINAN])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showPassword', true);

        $user = User::where('email', 'reviewer.baru@umkendari.ac.id')->sole();
        $this->assertTrue($user->hasRole(Role::DOSEN, Role::REVIEWER));
        $this->assertTrue($user->hasRole(Role::PIMPINAN));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check($component->get('issuedPassword'), $user->password));
    }

    public function test_admin_lppm_can_only_assign_operational_roles(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        Volt::test('admin.users.index')
            ->call('edit', $dosen->id)
            ->set('form.roles', [Role::DOSEN, Role::SUPER_ADMIN])
            ->call('save')
            ->assertHasErrors('form.roles.1')
            ->set('form.roles', [Role::DOSEN, Role::REVIEWER, Role::VALIDATOR_TKT])
            ->call('save')
            ->assertHasNoErrors();

        $dosen->refresh()->load('roles');
        $this->assertTrue($dosen->hasRole(Role::REVIEWER));
        $this->assertTrue($dosen->hasRole(Role::VALIDATOR_TKT));
        $this->assertFalse($dosen->hasRole(Role::SUPER_ADMIN));
    }

    public function test_admin_lppm_can_not_manage_protected_accounts(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $pimpinan = User::factory()->withRole(Role::PIMPINAN)->create();

        Volt::test('admin.users.index')->call('edit', $pimpinan->id)->assertForbidden();
        Volt::test('admin.users.index')->call('resetPassword', $pimpinan->id)->assertForbidden();
        Volt::test('admin.users.index')->call('toggleActive', $pimpinan->id)->assertDispatched('toast', type: 'error');

        $this->assertTrue($pimpinan->fresh()->is_active);
    }

    public function test_super_admin_can_not_remove_own_super_admin_role_or_deactivate_self(): void
    {
        $superAdmin = User::factory()->withRole(Role::SUPER_ADMIN)->create();
        $this->actingAs($superAdmin);

        Volt::test('admin.users.index')
            ->call('edit', $superAdmin->id)
            ->set('form.roles', [Role::ADMIN_LPPM])
            ->call('save')
            ->assertHasErrors('form.roles');

        Volt::test('admin.users.index')
            ->call('toggleActive', $superAdmin->id)
            ->assertDispatched('toast', type: 'error');

        $superAdmin->refresh();
        $this->assertTrue($superAdmin->hasRole(Role::SUPER_ADMIN));
        $this->assertTrue($superAdmin->is_active);
    }

    public function test_deactivated_user_is_logged_out_on_the_next_request(): void
    {
        $this->actingAs(User::factory()->withRole(Role::SUPER_ADMIN)->create());
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        Volt::test('admin.users.index')->call('toggleActive', $dosen->id);
        $this->assertFalse($dosen->fresh()->is_active);

        $this->actingAs($dosen->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_password_reset_issues_a_new_password(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        $component = Volt::test('admin.users.index')->call('resetPassword', $dosen->id);

        $newPassword = $component->get('issuedPassword');
        $this->assertNotEmpty($newPassword);
        $this->assertTrue(Hash::check($newPassword, $dosen->fresh()->password));
        $this->assertFalse(Hash::check('password', $dosen->fresh()->password));
    }

    public function test_users_can_be_filtered_by_role_and_status(): void
    {
        $this->actingAs(User::factory()->withRole(Role::SUPER_ADMIN)->create());
        User::factory()->withRole(Role::REVIEWER)->create(['name' => 'Reviewer Aktif']);
        User::factory()->withRole(Role::REVIEWER)->inactive()->create(['name' => 'Reviewer Nonaktif']);
        User::factory()->withRole(Role::DOSEN)->create(['name' => 'Dosen Biasa']);

        Volt::test('admin.users.index')
            ->set('role', Role::REVIEWER)
            ->set('status', 'aktif')
            ->assertSee('Reviewer Aktif')
            ->assertDontSee('Reviewer Nonaktif')
            ->assertDontSee('Dosen Biasa');
    }

    public function test_page_and_menu_access(): void
    {
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())
            ->get(route('admin.users'))
            ->assertForbidden();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('Daftar Pengguna')
            ->assertDontSee('Role &amp; Permission', false);
    }
}
