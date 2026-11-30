<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response
            ->assertOk()
            ->assertSeeVolt('pages.auth.register');
    }

    public function test_new_users_can_register_as_dosen(): void
    {
        $component = Volt::test('pages.auth.register')
            ->set('name', 'Test User')
            ->set('nidn', '0912345678')
            ->set('email', 'test@example.com')
            ->set('phone', '081234567890')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->set('agreement', true);

        $component->call('register');

        $component->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertSame('0912345678', $user->nidn);
        $this->assertTrue($user->hasRole(Role::DOSEN));
        $this->assertFalse($user->isAdmin());
    }

    public function test_registration_requires_valid_unique_nidn_and_agreement(): void
    {
        User::factory()->create(['nidn' => '0912345678']);

        Volt::test('pages.auth.register')
            ->set('name', 'Test User')
            ->set('nidn', '0912345678')
            ->set('email', 'test@example.com')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasErrors(['nidn' => 'unique', 'agreement' => 'accepted']);

        Volt::test('pages.auth.register')
            ->set('nidn', '12ab')
            ->call('register')
            ->assertHasErrors(['nidn' => 'regex']);

        $this->assertGuest();
    }
}
