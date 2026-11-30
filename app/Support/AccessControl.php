<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Katalog hak akses SIMHIT.
 *
 * - PERMISSIONS: hak akses yang dapat diatur Super Admin per role (disimpan di role_permissions).
 *   Selama belum pernah disimpan, berlaku role bawaan ("defaults").
 * - FIXED: hak akses yang melekat pada alur dan penugasan (diatur oleh policy), ditampilkan baca-saja.
 *
 * Super Admin selalu memiliki seluruh hak akses yang dapat diatur.
 */
class AccessControl
{
    /**
     * @var array<string, array{label: string, description: string, defaults: list<string>}>
     */
    public const PERMISSIONS = [
        'reports.view' => [
            'label' => 'Laporan, Ekspor & Peta TKT',
            'description' => 'Melihat rekap hibah, mengunduh Excel, mencetak berita acara & lampiran SK, dan membuka Peta TKT.',
            'defaults' => [Role::ADMIN_LPPM, Role::PIMPINAN, Role::AUDITOR],
        ],
        'audit.view' => [
            'label' => 'Audit Log',
            'description' => 'Melihat jejak aktivitas, riwayat aktivitas proposal, dan mengekspor audit log.',
            'defaults' => [Role::ADMIN_LPPM, Role::AUDITOR],
        ],
        'announcements.manage' => [
            'label' => 'Kelola Pengumuman',
            'description' => 'Membuat, menerbitkan, menyematkan, dan menghapus pengumuman.',
            'defaults' => [Role::ADMIN_LPPM],
        ],
        'help.manage' => [
            'label' => 'Kelola Panduan Penggunaan',
            'description' => 'Menulis, mengubah, menerbitkan, dan menghapus artikel Panduan Penggunaan sistem.',
            'defaults' => [Role::ADMIN_LPPM],
        ],
    ];

    /**
     * Hak akses tetap per role (baca-saja), sesuai blueprint bagian 3.
     *
     * @var list<array{label: string, roles: list<string>}>
     */
    public const FIXED = [
        ['label' => 'Mengelola periode, skema, pembukaan hibah & instrumen TKT', 'roles' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM]],
        ['label' => 'Mengelola akun pengguna', 'roles' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM]],
        ['label' => 'Memberi/mencabut role Super Admin, Admin LPPM, Pimpinan, Auditor', 'roles' => [Role::SUPER_ADMIN]],
        ['label' => 'Mengatur role & permission dan pengaturan sistem', 'roles' => [Role::SUPER_ADMIN]],
        ['label' => 'Verifikasi administrasi proposal', 'roles' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM]],
        ['label' => 'Menugaskan reviewer & validator TKT', 'roles' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM]],
        ['label' => 'Menetapkan penerima & mengumumkan hasil seleksi', 'roles' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM, Role::PIMPINAN]],
        ['label' => 'Mencatat kontrak, evaluasi laporan, validasi luaran, menutup hibah', 'roles' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM]],
        ['label' => 'Mengajukan proposal, laporan & luaran (sebagai ketua)', 'roles' => [Role::DOSEN]],
        ['label' => 'Bergabung dalam tim proposal (sebagai anggota)', 'roles' => [Role::DOSEN, Role::ANGGOTA]],
        ['label' => 'Menilai proposal yang ditugaskan', 'roles' => [Role::REVIEWER]],
        ['label' => 'Memvalidasi pengukuran TKT yang ditugaskan', 'roles' => [Role::VALIDATOR_TKT]],
        ['label' => 'Melihat detail seluruh proposal yang sudah diajukan', 'roles' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM, Role::PIMPINAN, Role::AUDITOR]],
    ];

    public static function allows(User $user, string $permission): bool
    {
        if (! isset(self::PERMISSIONS[$permission])) {
            return false;
        }

        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        return $user->roles->pluck('name')->intersect(self::rolesWith($permission))->isNotEmpty();
    }

    /**
     * Role yang memiliki hak akses ini (tanpa Super Admin yang selalu memiliki).
     *
     * @return list<string>
     */
    public static function rolesWith(string $permission): array
    {
        $stored = Permission::query()->with('roles:id,name')->where('name', $permission)->first();

        return $stored
            ? $stored->roles->pluck('name')->reject(fn (string $role) => $role === Role::SUPER_ADMIN)->values()->all()
            : self::PERMISSIONS[$permission]['defaults'] ?? [];
    }

    /**
     * Matriks permission → role yang berlaku saat ini.
     *
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        return collect(self::PERMISSIONS)->mapWithKeys(fn (array $definition, string $permission) => [$permission => self::rolesWith($permission)])->all();
    }

    /**
     * Simpan matriks; role yang tidak dikenal dan Super Admin diabaikan.
     *
     * @param  array<string, list<string>>  $matrix
     */
    public static function save(array $matrix): void
    {
        DB::transaction(function () use ($matrix) {
            $roleIds = collect(Role::definitions())
                ->except(Role::SUPER_ADMIN)
                ->mapWithKeys(fn (array $definition, string $name) => [$name => Role::firstOrCreate(['name' => $name], $definition)->id]);

            foreach (self::PERMISSIONS as $permission => $definition) {
                $record = Permission::updateOrCreate(['name' => $permission], ['label' => $definition['label'], 'group' => 'konfigurasi']);
                $record->roles()->sync($roleIds->only($matrix[$permission] ?? [])->values()->all());
            }
        });
    }
}
