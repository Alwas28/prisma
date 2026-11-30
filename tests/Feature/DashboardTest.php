<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/admin/dashboard')->assertRedirect('/login');
    }

    public function test_dosen_sees_the_dosen_dashboard(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($dosen)
            ->get('/dashboard')
            ->assertOk()
            ->assertViewIs('dosen.dashboard')
            ->assertSee('Hibah Dibuka');
    }

    public function test_dosen_can_not_open_the_admin_dashboard(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($dosen)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_admins_are_redirected_to_the_admin_dashboard(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Verifikasi Proposal')
            ->assertDontSee('Role &amp; Permission', false);
    }

    public function test_super_admin_sees_system_administration_menu(): void
    {
        $superAdmin = User::factory()->withRole(Role::SUPER_ADMIN)->create();

        $this->actingAs($superAdmin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Role &amp; Permission', false);
    }

    public function test_deactivated_admin_can_not_open_the_admin_dashboard(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->inactive()->create();

        $this->actingAs($admin)->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
