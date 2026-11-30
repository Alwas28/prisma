<?php

namespace Database\Factories;

use App\Models\ResearcherProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'nidn' => fake()->unique()->numerify('09########'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Setiap pengguna contoh memiliki identitas peneliti lengkap agar dapat mengajukan proposal.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            ResearcherProfile::factory()->for($user)->create();
        });
    }

    /**
     * Pengguna yang belum mengisi identitas peneliti (ORCID, SINTA, Scopus, Google Scholar).
     */
    public function withoutResearchIdentifiers(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->researcherProfile()->update(ResearcherProfile::factory()->empty()->raw(['user_id' => $user->id]));
            $user->unsetRelation('researcherProfile');
        });
    }

    /**
     * Attach the given RBAC role to the user.
     */
    public function withRole(string $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            $user->roles()->attach(Role::firstOrCreate(['name' => $role], Role::definitions()[$role]));
        });
    }

    /**
     * Indicate that the account has been deactivated.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
