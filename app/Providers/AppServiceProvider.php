<?php

namespace App\Providers;

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Http\Middleware\EnsureUserHasRole;
use App\Models\GrantCall;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Setting::applyApplicationName();

        Gate::define('manage-grant-program', fn (User $user): bool => $user->is_active && $user->isAdmin());

        Gate::define('view-decisions', fn (User $user): bool => $user->is_active && ($user->isAdmin() || $user->hasRole(Role::PIMPINAN)));

        // Hasil seleksi diumumkan pada tahap pengumuman, setelah seluruh proposal tahap penilaian ditetapkan.
        Gate::define('publish-results', fn (User $user, GrantCall $call): bool => $user->is_active
            && ($user->isAdmin() || $user->hasRole(Role::PIMPINAN))
            && ! $call->hasPublishedResults()
            && $call->isStageOpen(GrantStage::Announcement)
            && ! $call->proposals()->where('status', ProposalStatus::Review)->exists()
            && $call->proposals()->whereIn('status', [ProposalStatus::Approved, ProposalStatus::Rejected])->exists());

        Gate::define('view-reports', fn (User $user): bool => $user->is_active && $user->hasPermission('reports.view'));

        Gate::define('view-audit-log', fn (User $user): bool => $user->is_active && $user->hasPermission('audit.view'));

        Gate::define('manage-announcements', fn (User $user): bool => $user->is_active && $user->hasPermission('announcements.manage'));

        // Profil riset: pemilik, admin, dan peninjau laporan (Auditor fakultas hanya dosen di fakultasnya).
        Gate::define('view-research-profile', fn (User $user, User $owner): bool => $user->is_active && (
            $user->id === $owner->id
            || $user->isAdmin()
            || ($user->can('view-reports') && in_array($user->scopedFacultyId(), [null, $owner->faculty_id], true))
        ));

        Gate::define('manage-help', fn (User $user): bool => $user->is_active && $user->hasPermission('help.manage'));

        Gate::define('manage-settings', fn (User $user): bool => $user->is_active && $user->hasRole(Role::SUPER_ADMIN));

        Event::listen(Login::class, fn (Login $event) => $event->user instanceof User
            ? Audit::log('auth.login', $event->user, "{$event->user->name} masuk ke sistem", user: $event->user)
            : null);
        Event::listen(Logout::class, fn (Logout $event) => $event->user instanceof User
            ? Audit::log('auth.logout', $event->user, "{$event->user->name} keluar dari sistem", user: $event->user)
            : null);
        Event::listen(Failed::class, fn (Failed $event) => Audit::log(
            'auth.failed', null, 'Percobaan masuk gagal', ['login' => $event->credentials['email'] ?? $event->credentials['nidn'] ?? null],
        ));

        // Terapkan ulang middleware role pada setiap request aksi Livewire, bukan hanya saat halaman dibuka.
        Livewire::addPersistentMiddleware([
            EnsureUserHasRole::class,
            Authorize::class,
        ]);
    }
}
