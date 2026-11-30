<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Akun dummy untuk pengembangan: satu akun per role, ditambah beberapa dosen acak.
     * Semua akun memakai kata sandi "password" — jangan jalankan seeder ini di produksi.
     */
    public function run(): void
    {
        $accounts = [
            ['name' => 'Administrator SIMHIT', 'email' => 'admin@umkendari.ac.id', 'roles' => [Role::SUPER_ADMIN]],
            ['name' => 'Admin LPPM', 'email' => 'lppm@umkendari.ac.id', 'roles' => [Role::ADMIN_LPPM]],
            ['name' => 'Prof. Dr. Pimpinan Universitas, M.Si.', 'email' => 'pimpinan@umkendari.ac.id', 'nidn' => '0901010001', 'roles' => [Role::PIMPINAN]],
            ['name' => 'Dr. Dosen Pengusul, S.T., M.T.', 'email' => 'dosen@umkendari.ac.id', 'nidn' => '0901010002', 'phone' => '081234567890', 'roles' => [Role::DOSEN]],
            ['name' => 'Anggota Peneliti, S.Kom., M.Kom.', 'email' => 'anggota@umkendari.ac.id', 'nidn' => '0901010003', 'roles' => [Role::DOSEN, Role::ANGGOTA]],
            ['name' => 'Dr. Reviewer Internal, M.Pd.', 'email' => 'reviewer@umkendari.ac.id', 'nidn' => '0901010004', 'roles' => [Role::DOSEN, Role::REVIEWER]],
            ['name' => 'Dr. Validator TKT, S.T., M.Eng.', 'email' => 'validator@umkendari.ac.id', 'nidn' => '0901010005', 'roles' => [Role::DOSEN, Role::VALIDATOR_TKT]],
            ['name' => 'Auditor Internal, S.E., M.Ak.', 'email' => 'auditor@umkendari.ac.id', 'nidn' => '0901010006', 'roles' => [Role::AUDITOR]],
        ];

        foreach ($accounts as $account) {
            $user = User::updateOrCreate(['email' => $account['email']], [
                'name' => $account['name'],
                'nidn' => $account['nidn'] ?? null,
                'phone' => $account['phone'] ?? null,
                'password' => 'password',
                'email_verified_at' => now(),
                'is_active' => true,
            ]);

            foreach ($account['roles'] as $role) {
                $user->assignRole($role);
            }
        }

        User::factory()
            ->count(10)
            ->withRole(Role::DOSEN)
            ->sequence(fn ($sequence) => ['email' => 'dosen'.($sequence->index + 1).'@umkendari.ac.id'])
            ->create();

        User::factory()
            ->withRole(Role::DOSEN)
            ->inactive()
            ->create(['email' => 'nonaktif@umkendari.ac.id']);
    }
}
