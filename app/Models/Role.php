<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'label', 'description'])]
class Role extends Model
{
    public const SUPER_ADMIN = 'super_admin';

    public const ADMIN_LPPM = 'admin_lppm';

    public const PIMPINAN = 'pimpinan';

    public const DOSEN = 'dosen';

    public const ANGGOTA = 'anggota';

    public const REVIEWER = 'reviewer';

    public const VALIDATOR_TKT = 'validator_tkt';

    public const AUDITOR = 'auditor';

    /**
     * Roles that manage the system and use the admin dashboard.
     */
    public const ADMIN_ROLES = [self::SUPER_ADMIN, self::ADMIN_LPPM];

    /**
     * Role yang hanya dapat diberikan/dicabut oleh Super Admin.
     */
    public const PROTECTED_ROLES = [self::SUPER_ADMIN, self::ADMIN_LPPM, self::PIMPINAN, self::AUDITOR];

    /**
     * Role yang dapat dikelola pengguna tertentu.
     *
     * @return list<string>
     */
    public static function assignableBy(User $user): array
    {
        if ($user->hasRole(self::SUPER_ADMIN)) {
            return array_keys(self::definitions());
        }

        if ($user->hasRole(self::ADMIN_LPPM)) {
            return array_values(array_diff(array_keys(self::definitions()), self::PROTECTED_ROLES));
        }

        return [];
    }

    /**
     * Role definitions from the SIMHIT blueprint (section 3).
     *
     * @return array<string, array{label: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            self::SUPER_ADMIN => [
                'label' => 'Super Admin',
                'description' => 'Mengelola konfigurasi sistem, akun, role, permission, integrasi, dan pengaturan global.',
            ],
            self::ADMIN_LPPM => [
                'label' => 'Admin LPPM',
                'description' => 'Mengelola periode dan skema hibah, verifikasi proposal, penetapan reviewer, kontrak, monev, luaran, dan laporan.',
            ],
            self::PIMPINAN => [
                'label' => 'Pimpinan / Pejabat Penetap',
                'description' => 'Melihat rekap seleksi, memberikan persetujuan, dan menetapkan penerima sesuai kewenangan.',
            ],
            self::DOSEN => [
                'label' => 'Dosen / Ketua Pengusul',
                'description' => 'Membuat tim, mengisi proposal, RAB, TKT, mengunggah dokumen, dan menyerahkan laporan.',
            ],
            self::ANGGOTA => [
                'label' => 'Anggota Peneliti',
                'description' => 'Mengakses proposal tim sesuai izin dan melengkapi bagian yang ditugaskan.',
            ],
            self::REVIEWER => [
                'label' => 'Reviewer',
                'description' => 'Menilai proposal yang ditugaskan, memberi skor, komentar, dan rekomendasi.',
            ],
            self::VALIDATOR_TKT => [
                'label' => 'Reviewer / Validator TKT',
                'description' => 'Memeriksa jawaban indikator, bukti teknis, dan hasil pengukuran TKT sesuai penugasan.',
            ],
            self::AUDITOR => [
                'label' => 'Auditor / Pimpinan Fakultas',
                'description' => 'Melihat data dan laporan yang diizinkan untuk pemeriksaan dan pemantauan.',
            ],
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles')->withTimestamps();
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }
}
