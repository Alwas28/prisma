<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;

/**
 * Sidebar menu per role, following the sitemap in the SIMHIT blueprint (section 4).
 *
 * Sections with an empty role list are shown to every user; an item may narrow its section with its own "roles"
 * or with a gate in "can" (for configurable permissions). Sections left without items are hidden.
 * Items without a route belong to modules that are not built yet and are shown as "Segera".
 */
class Navigation
{
    /**
     * @return list<array{title: string, items: list<array{label: string, icon: string, route: ?string, active: ?string}>}>
     */
    public static function for(User $user): array
    {
        return collect(self::sections())
            ->filter(fn (array $section) => $section['roles'] === [] || $user->hasRole(...$section['roles']))
            ->map(fn (array $section) => [
                'title' => $section['title'],
                'items' => collect($section['items'])
                    ->filter(fn (array $item) => (empty($item['roles']) || $user->hasRole(...$item['roles']))
                        && (empty($item['can']) || $user->can($item['can'])))
                    ->map(fn (array $item) => array_diff_key($item, ['roles' => true, 'can' => true]) + ['route' => null, 'active' => null])
                    ->values()
                    ->all(),
            ])
            ->filter(fn (array $section) => $section['items'] !== [])
            ->values()
            ->all();
    }

    /**
     * @return list<array{title: string, roles: list<string>, items: list<array<string, string>>}>
     */
    protected static function sections(): array
    {
        $admins = Role::ADMIN_ROLES;

        return [
            [
                'title' => 'Utama',
                'roles' => [],
                'items' => [
                    ['label' => 'Dashboard', 'icon' => 'fa-chart-pie', 'route' => 'dashboard', 'active' => 'dashboard,admin.dashboard'],
                    ['label' => 'Pengumuman', 'icon' => 'fa-bullhorn', 'route' => 'announcements.index'],
                    ['label' => 'Direktori Riset', 'icon' => 'fa-compass', 'route' => 'directory', 'active' => 'directory*'],
                ],
            ],

            // ── Admin LPPM ──
            [
                'title' => 'Program Hibah',
                'roles' => $admins,
                'items' => [
                    ['label' => 'Periode Hibah', 'icon' => 'fa-calendar-days', 'route' => 'admin.periods'],
                    ['label' => 'Skema Hibah', 'icon' => 'fa-layer-group', 'route' => 'admin.schemes', 'active' => 'admin.schemes*'],
                    ['label' => 'Pembukaan Hibah', 'icon' => 'fa-door-open', 'route' => 'admin.calls'],
                    ['label' => 'Instrumen TKT', 'icon' => 'fa-gauge-high', 'route' => 'admin.tkt', 'active' => 'admin.tkt,admin.tkt.show'],
                ],
            ],
            [
                'title' => 'Seleksi',
                'roles' => $admins,
                'items' => [
                    ['label' => 'Proposal Masuk', 'icon' => 'fa-inbox', 'route' => 'admin.proposals'],
                    ['label' => 'Verifikasi Proposal', 'icon' => 'fa-clipboard-check', 'route' => 'admin.verifications', 'active' => 'admin.verifications*'],
                    ['label' => 'Validasi TKT', 'icon' => 'fa-gauge-high', 'route' => 'admin.tkt.validations'],
                    ['label' => 'Reviewer & Penilaian', 'icon' => 'fa-user-check', 'route' => 'admin.reviews', 'active' => 'admin.reviews*'],
                    ['label' => 'Hasil & Penetapan', 'icon' => 'fa-award', 'route' => 'decisions.index', 'active' => 'decisions.*'],
                ],
            ],
            [
                'title' => 'Pelaksanaan',
                'roles' => $admins,
                'items' => [
                    ['label' => 'Kontrak, Monev & Luaran', 'icon' => 'fa-file-contract', 'route' => 'admin.implementation', 'active' => 'admin.implementation*'],
                    ['label' => 'Jadwal Monev', 'icon' => 'fa-calendar-check', 'route' => 'monitoring.index', 'active' => 'monitoring.*'],
                    ['label' => 'Verifikasi Rekam Riset', 'icon' => 'fa-clipboard-check', 'route' => 'admin.research.verifications'],
                ],
            ],
            [
                'title' => 'Administrasi Sistem',
                'roles' => $admins,
                'items' => [
                    ['label' => 'Pengguna', 'icon' => 'fa-users', 'route' => 'admin.users'],
                    ['label' => 'Fakultas & Prodi', 'icon' => 'fa-building-columns', 'route' => 'admin.units'],
                    ['label' => 'Role & Permission', 'icon' => 'fa-user-shield', 'route' => 'admin.roles', 'can' => 'manage-settings'],
                    ['label' => 'Pengaturan', 'icon' => 'fa-gear', 'route' => 'admin.settings', 'can' => 'manage-settings'],
                ],
            ],

            // ── Dosen ──
            [
                'title' => 'Hibah Saya',
                'roles' => [Role::DOSEN, Role::ANGGOTA],
                'items' => [
                    ['label' => 'Hibah Dibuka', 'icon' => 'fa-door-open', 'route' => 'grants.open'],
                    ['label' => 'Proposal Saya', 'icon' => 'fa-file-signature', 'route' => 'proposals.index', 'active' => 'proposals.*'],
                    ['label' => 'Pengukuran TKT', 'icon' => 'fa-gauge-high', 'route' => 'tkt.mine'],
                ],
            ],
            [
                'title' => 'Pelaksanaan',
                'roles' => [Role::DOSEN, Role::ANGGOTA],
                'items' => [
                    ['label' => 'Hibah Berjalan', 'icon' => 'fa-person-digging', 'route' => 'implementation.index', 'active' => 'implementation.*,proposals.implementation'],
                ],
            ],

            // ── Reviewer & Validator ──
            [
                'title' => 'Penilaian',
                'roles' => [Role::REVIEWER],
                'items' => [
                    ['label' => 'Daftar Tugas', 'icon' => 'fa-list-ol', 'route' => 'reviews.index', 'active' => 'reviews.*'],
                    ['label' => 'Jadwal Monev', 'icon' => 'fa-calendar-check', 'route' => 'monitoring.index', 'active' => 'monitoring.*'],
                ],
            ],

            [
                'title' => 'Validator TKT',
                'roles' => [Role::VALIDATOR_TKT],
                'items' => [
                    ['label' => 'Validasi TKT', 'icon' => 'fa-stamp', 'route' => 'tkt.validations', 'active' => 'tkt.validations*'],
                ],
            ],

            // ── Pimpinan ──
            [
                'title' => 'Pimpinan',
                'roles' => [Role::PIMPINAN],
                'items' => [
                    ['label' => 'Persetujuan & Penetapan', 'icon' => 'fa-stamp', 'route' => 'decisions.index', 'active' => 'decisions.*'],
                ],
            ],

            // ── Laporan & informasi: mengikuti permission yang diatur di Role & Permission ──
            [
                'title' => 'Laporan & Informasi',
                'roles' => [],
                'items' => [
                    ['label' => 'Laporan & Ekspor', 'icon' => 'fa-chart-column', 'route' => 'reports.index', 'active' => 'reports.*', 'can' => 'view-reports'],
                    ['label' => 'Peta TKT', 'icon' => 'fa-map', 'route' => 'tkt.map', 'can' => 'view-reports'],
                    ['label' => 'Rekap Riset Dosen', 'icon' => 'fa-chart-simple', 'route' => 'research.index', 'active' => 'research.index,research.show', 'can' => 'view-reports'],
                    ['label' => 'Audit Log', 'icon' => 'fa-clock-rotate-left', 'route' => 'audit.index', 'active' => 'audit.*', 'can' => 'view-audit-log'],
                    ['label' => 'Kelola Pengumuman', 'icon' => 'fa-pen-to-square', 'route' => 'announcements.manage', 'can' => 'manage-announcements'],
                    ['label' => 'Kelola Panduan', 'icon' => 'fa-book-bookmark', 'route' => 'help.manage', 'can' => 'manage-help'],
                ],
            ],

            [
                'title' => 'Akun',
                'roles' => [],
                'items' => [
                    ['label' => 'Profil Riset', 'icon' => 'fa-id-badge', 'route' => 'research.profile', 'roles' => [Role::DOSEN, Role::ANGGOTA, Role::REVIEWER, Role::VALIDATOR_TKT, Role::PIMPINAN]],
                    ['label' => 'Notifikasi', 'icon' => 'fa-bell', 'route' => 'notifications.index'],
                    ['label' => 'Panduan Penggunaan', 'icon' => 'fa-circle-question', 'route' => 'help.index', 'active' => 'help.index,help.show'],
                    ['label' => 'Profil Saya', 'icon' => 'fa-user-gear', 'route' => 'profile', 'active' => 'profile'],
                ],
            ],
        ];
    }
}
