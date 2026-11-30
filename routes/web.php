<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImplementationFileController;
use App\Http\Controllers\JournalRankingController;
use App\Http\Controllers\ProposalDocumentController;
use App\Http\Controllers\ProposalDocumentVersionController;
use App\Http\Controllers\ResearchDocumentController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\TktEvidenceController;
use App\Http\Controllers\UserPhotoController;
use App\Http\Middleware\EnsurePublicPortalIsOpen;
use App\Models\Role;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Portal Riset publik (dapat ditutup untuk publik melalui Pengaturan).
Route::get('pengguna/{user}/foto', UserPhotoController::class)->whereNumber('user')->name('users.photo');

Route::middleware(EnsurePublicPortalIsOpen::class)->group(function () {
    Volt::route('/', 'portal.home')->name('home');
    Volt::route('direktori', 'portal.directory')->name('directory');
    Volt::route('direktori/{user}', 'portal.profile')->whereNumber('user')->name('directory.profile');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Volt::route('notifikasi', 'notifications.index')->name('notifications.index');
    Volt::route('panduan', 'help.index')->name('help.index');
    Volt::route('panduan/{article}', 'help.show')->name('help.show');
    Volt::route('kelola-panduan', 'help.manage')->middleware('can:manage-help')->name('help.manage');
    Volt::route('pengumuman', 'announcements.index')->name('announcements.index');
    Volt::route('kelola-pengumuman', 'announcements.manage')->middleware('can:manage-announcements')->name('announcements.manage');
    Volt::route('hibah-dibuka', 'grants.open')->name('grants.open');
    Volt::route('proposal', 'proposals.index')->name('proposals.index');
    Volt::route('proposal/{proposal}', 'proposals.show')->name('proposals.show');
    Volt::route('proposal/{proposal}/ubah', 'proposals.edit')->name('proposals.edit');
    Route::get('proposal/{proposal}/dokumen/{document}', ProposalDocumentController::class)->name('proposals.documents.download');
    Route::get('proposal/{proposal}/dokumen-lama/{version}', ProposalDocumentVersionController::class)->name('proposals.documents.version');
    Volt::route('proposal/{proposal}/tkt', 'proposals.tkt')->name('proposals.tkt');
    Volt::route('tkt-saya', 'tkt.mine')->name('tkt.mine');
    Volt::route('profil-riset', 'research.profile')->name('research.profile');
    Route::get('profil-riset/dokumen/{document}', ResearchDocumentController::class)->name('research.documents.download');
    Volt::route('rekap-riset/dosen/{user}', 'research.show')->whereNumber('user')->name('research.show');
    Route::get('tkt/{assessment}/bukti/{evidence}', TktEvidenceController::class)->name('tkt.evidences.download');

    Volt::route('hibah-berjalan', 'implementation.index')->name('implementation.index');
    Volt::route('monev', 'monitoring.index')->name('monitoring.index');
    Volt::route('monev/{visit}', 'monitoring.show')->name('monitoring.show');
    Volt::route('proposal/{proposal}/pelaksanaan', 'proposals.implementation')->name('proposals.implementation');
    Route::controller(ImplementationFileController::class)->prefix('pelaksanaan/{proposal}')->name('implementation.files.')->group(function () {
        Route::get('kontrak', 'contract')->name('contract');
        Route::get('laporan/{report}/{kind}', 'report')->whereIn('kind', ['laporan', 'keuangan'])->name('report');
        Route::get('luaran/{output}', 'output')->name('output');
    });

    Route::middleware('role:'.implode(',', [Role::PIMPINAN, ...Role::ADMIN_ROLES]))->group(function () {
        Volt::route('penetapan', 'decisions.index')->name('decisions.index');
        Volt::route('penetapan/{call}', 'decisions.show')->name('decisions.show');
    });

    Route::middleware('can:view-reports')->group(function () {
        Volt::route('laporan', 'reports.index')->name('reports.index');
        Volt::route('peta-tkt', 'tkt.map')->name('tkt.map');
        Volt::route('rekap-riset', 'research.index')->name('research.index');
        Route::get('rekap-riset/ekspor', [ExportController::class, 'research'])->name('research.export');
        Route::post('rekap-riset/scimago', [JournalRankingController::class, 'store'])->middleware('can:manage-grant-program')->name('research.journals.import');
        Route::controller(ExportController::class)->prefix('laporan')->name('reports.')->group(function () {
            Route::get('ekspor/{dataset}', 'workbook')->whereIn('dataset', ['proposal', 'penilaian', 'luaran', 'lengkap'])->name('export');
            Route::get('cetak/{call}/berita-acara', 'decisionMinutes')->name('minutes');
            Route::get('cetak/{call}/lampiran-sk', 'decreeAttachment')->name('decree');
        });
    });

    Route::middleware('can:view-audit-log')->group(function () {
        Volt::route('audit-log', 'audit.index')->name('audit.index');
        Route::get('audit-log/ekspor', [ExportController::class, 'auditLog'])->name('audit.export');
    });

    Route::middleware('role:'.Role::REVIEWER)->group(function () {
        Volt::route('penilaian', 'reviews.index')->name('reviews.index');
        Volt::route('penilaian/{assignment}', 'reviews.show')->name('reviews.show');
    });

    Route::middleware('role:'.Role::VALIDATOR_TKT)->group(function () {
        Volt::route('validasi-tkt', 'tkt-validations.index')->name('tkt.validations');
        Volt::route('validasi-tkt/{assessment}', 'tkt-validations.show')->name('tkt.validations.show');
    });

    Route::middleware('role:'.implode(',', Role::ADMIN_ROLES))
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('dashboard', [DashboardController::class, 'admin'])->name('dashboard');

            Volt::route('periode', 'admin.periods.index')->name('periods');
            Volt::route('skema', 'admin.schemes.index')->name('schemes');
            Volt::route('pembukaan-hibah', 'admin.calls.index')->name('calls');
            Volt::route('proposal', 'admin.proposals.index')->name('proposals');
            Volt::route('verifikasi', 'admin.verifications.index')->name('verifications');
            Volt::route('verifikasi/{proposal}', 'admin.verifications.show')->name('verifications.show');
            Volt::route('instrumen-tkt', 'admin.tkt.index')->name('tkt');
            Volt::route('validasi-tkt', 'admin.tkt.validations')->name('tkt.validations');
            Volt::route('instrumen-tkt/{instrument}', 'admin.tkt.show')->name('tkt.show');
            Volt::route('pengguna', 'admin.users.index')->name('users');
            Volt::route('fakultas-prodi', 'admin.units.index')->name('units');
            Volt::route('role-permission', 'admin.roles.index')->middleware('can:manage-settings')->name('roles');
            Volt::route('pengaturan', 'admin.settings.index')->middleware('can:manage-settings')->name('settings');
            Volt::route('skema/{scheme}/rubrik', 'admin.schemes.rubric')->name('schemes.rubric');
            Volt::route('penilaian', 'admin.reviews.index')->name('reviews');
            Volt::route('penilaian/{proposal}', 'admin.reviews.show')->name('reviews.show');
            Volt::route('pelaksanaan', 'admin.implementation.index')->name('implementation');
            Volt::route('verifikasi-riset', 'admin.research-verifications.index')->name('research.verifications');
            Volt::route('pelaksanaan/{proposal}', 'admin.implementation.show')->name('implementation.show');
        });
});

Route::get('logo-institusi', [SettingController::class, 'logo'])->name('settings.logo');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
