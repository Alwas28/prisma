<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\GrantCall;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\SimhitNotification;
use App\Support\AccessControl;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SystemAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->withRole(Role::SUPER_ADMIN)->create();
    }

    // ── Pengumuman ───────────────────────────────────────────────

    public function test_announcements_are_shown_only_to_their_audience_while_active(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        Announcement::factory()->create(['title' => 'Untuk Semua']);
        Announcement::factory()->forRoles([Role::DOSEN])->create(['title' => 'Untuk Dosen']);
        Announcement::factory()->forRoles([Role::REVIEWER])->create(['title' => 'Untuk Reviewer']);
        Announcement::factory()->draft()->create(['title' => 'Masih Draft']);
        Announcement::factory()->create(['title' => 'Terjadwal', 'published_at' => now()->addDay()]);
        Announcement::factory()->create(['title' => 'Sudah Berakhir', 'expires_at' => now()->subDay()]);
        Announcement::factory()->create(['title' => 'Berbahaya', 'body' => '<script>alert(1)</script> lihat https://umkendari.ac.id']);

        $this->actingAs($dosen)
            ->get(route('announcements.index'))
            ->assertOk()
            ->assertSee(['Untuk Semua', 'Untuk Dosen', 'Berbahaya'])
            ->assertDontSee(['Untuk Reviewer', 'Masih Draft', 'Terjadwal', 'Sudah Berakhir', '<script>alert(1)</script>'], false)
            ->assertSee('href="https://umkendari.ac.id"', false);

        $this->get(route('dashboard'))->assertOk()->assertSee('Untuk Dosen');
    }

    public function test_admin_publishes_announcement_and_notifies_its_audience_once(): void
    {
        Notification::fake();
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $reviewer = User::factory()->withRole(Role::REVIEWER)->create();

        $this->actingAs($admin);
        Volt::test('announcements.manage')
            ->call('create')
            ->set('form.title', 'Batas pengajuan diperpanjang')
            ->set('form.body', 'Batas pengajuan proposal diperpanjang satu minggu.')
            ->set('form.audience', [Role::DOSEN])
            ->set('form.notify_by_email', true)
            ->call('save')
            ->assertHasNoErrors();

        $announcement = Announcement::sole();
        $this->assertTrue($announcement->isPublished());
        $this->assertNotNull($announcement->notified_at);
        Notification::assertSentTo($dosen, SimhitNotification::class,
            fn (SimhitNotification $notification, array $channels) => $notification->kind === 'announcement.published' && in_array('mail', $channels, true));
        Notification::assertNotSentTo([$reviewer, $admin], SimhitNotification::class);

        Volt::test('announcements.manage')
            ->call('edit', $announcement->id)
            ->set('form.title', 'Batas pengajuan diperpanjang (revisi)')
            ->call('save');

        Notification::assertSentToTimes($dosen, SimhitNotification::class, 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'program.announcement_created']);
    }

    public function test_scheduled_announcement_requires_a_time_and_is_not_notified(): void
    {
        Notification::fake();
        User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('announcements.manage')
            ->call('create')
            ->set('form.title', 'Monev')
            ->set('form.body', 'Jadwal monev.')
            ->set('form.publish_mode', 'jadwal')
            ->call('save')
            ->assertHasErrors('form.published_at')
            ->set('form.published_at', now()->addDays(2)->format('Y-m-d\TH:i'))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse(Announcement::sole()->isPublished());
        Notification::assertNothingSent();
    }

    // ── Role & Permission ────────────────────────────────────────

    public function test_permissions_follow_defaults_until_super_admin_changes_them(): void
    {
        $pimpinan = User::factory()->withRole(Role::PIMPINAN)->create();
        $reviewer = User::factory()->withRole(Role::REVIEWER)->create();
        $superAdmin = $this->superAdmin();

        $this->actingAs($pimpinan)->get(route('reports.index'))->assertOk();
        $this->actingAs($reviewer)->get(route('reports.index'))->assertForbidden();

        $this->actingAs($superAdmin);
        Volt::test('admin.roles.index')
            ->assertSet('matrix.reports_view', AccessControl::PERMISSIONS['reports.view']['defaults'])
            ->set('matrix.reports_view', [Role::ADMIN_LPPM, Role::REVIEWER, Role::SUPER_ADMIN])
            ->call('save');

        $this->assertSame([Role::ADMIN_LPPM, Role::REVIEWER], AccessControl::rolesWith('reports.view'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.permissions_updated']);

        $this->actingAs($pimpinan->fresh())->get(route('reports.index'))->assertForbidden();
        $this->actingAs($reviewer->fresh())->get(route('reports.index'))->assertOk();
        $labels = collect(Navigation::for($reviewer->fresh()))->flatMap(fn ($section) => array_column($section['items'], 'label'));
        $this->assertContains('Laporan & Ekspor', $labels);
        $this->assertNotContains('Audit Log', $labels);

        $this->assertTrue($superAdmin->hasPermission('reports.view'));
    }

    public function test_only_super_admin_manages_roles_and_settings(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();

        $this->actingAs($admin)->get(route('admin.roles'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.settings'))->assertForbidden();

        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin)->get(route('admin.roles'))->assertOk()->assertSee('Hak Akses Tetap');
        $this->actingAs($superAdmin)->get(route('admin.settings'))->assertOk()->assertSee('Identitas Institusi');
    }

    // ── Pengaturan ───────────────────────────────────────────────

    public function test_application_name_and_description_drive_titles_and_share_meta_tags(): void
    {
        $original = config('app.name');
        $this->get(route('home'))->assertOk()->assertSee('<title>Portal Riset — '.e($original).'</title>', false);

        $this->actingAs($this->superAdmin());
        Volt::test('admin.settings.index')
            ->assertSet('appName', $original)
            ->set('appName', 'ab')
            ->set('appDescription', 'pendek')
            ->call('saveApplication')
            ->assertHasErrors(['appName', 'appDescription'])
            ->set('appName', '  Portal   Hibah LPPM  ')
            ->set('appDescription', 'Sistem hibah internal penelitian & pengabdian kepada masyarakat UM Kendari.')
            ->call('saveApplication')
            ->assertHasNoErrors()
            ->assertSee('Portal Hibah LPPM');

        $this->assertSame('Portal Hibah LPPM', Setting::get('app_name'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.settings_updated', 'description' => 'Mengubah identitas aplikasi']);

        // Diterapkan saat aplikasi boot pada permintaan berikutnya.
        Setting::applyApplicationName();
        $this->assertSame(['Portal Hibah LPPM', 'Portal Hibah LPPM'], [config('app.name'), config('mail.from.name')]);

        auth()->logout();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<title>Portal Riset — Portal Hibah LPPM</title>', false)
            ->assertSee('<meta property="og:site_name" content="Portal Hibah LPPM">', false)
            ->assertSee('<meta name="description" content="Sistem hibah internal penelitian &amp; pengabdian kepada masyarakat UM Kendari.">', false)
            ->assertSee('<meta property="og:description" content="Sistem hibah internal penelitian &amp; pengabdian kepada masyarakat UM Kendari.">', false);

        // Logo teks sidebar & halaman login mengikuti nama aplikasi (kata pertama biasa, sisanya warna aksen).
        $this->get(route('login'))->assertSee('Portal <span class="a-text">Hibah LPPM</span>', false);
        $this->actingAs($this->superAdmin())->get(route('admin.dashboard'))->assertSee('Portal <span class="a-text">Hibah LPPM</span>', false);

        // Mengosongkan kembali nama memakai APP_NAME bawaan.
        Setting::put(['app_name' => '']);
        Setting::applyApplicationName();
        $this->assertSame($original, config('app.name'));
    }

    public function test_settings_are_saved_and_used_on_printed_documents(): void
    {
        Storage::fake('local');
        $call = GrantCall::factory()->create();

        $this->actingAs($this->superAdmin());
        Volt::test('admin.settings.index')
            ->set('values.institution_name', 'Universitas Uji Coba')
            ->set('values.city', 'Baubau')
            ->set('values.chairman_name', 'Dr. Ketua LPPM')
            ->set('values.chairman_nidn', '0900112233')
            ->set('values.reminder_days', '7, 3,1')
            ->set('mailEnabled', false)
            ->call('save')
            ->assertHasNoErrors()
            ->set('values.reminder_days', 'tiga')
            ->call('save')
            ->assertHasErrors('values.reminder_days')
            ->set('logo', UploadedFile::fake()->image('logo.png', 120, 120))
            ->assertHasNoErrors();

        $this->assertSame('Universitas Uji Coba', Setting::get('institution_name'));
        $this->assertSame([7, 3, 1], Setting::reminderDays());
        $this->assertFalse(Setting::enabled('mail_enabled'));
        Storage::disk('local')->assertExists(Setting::get('logo_path'));
        $this->get(route('settings.logo'))->assertOk();

        $this->get(route('reports.minutes', $call))
            ->assertOk()
            ->assertSee('UNIVERSITAS UJI COBA')
            ->assertSee('Baubau,')
            ->assertSee('Dr. Ketua LPPM')
            ->assertSee(route('settings.logo', ['v' => md5(Setting::get('logo_path'))]), false);
    }

    public function test_global_mail_switch_keeps_in_app_notifications(): void
    {
        $user = User::factory()->withRole(Role::DOSEN)->create();
        $notification = new SimhitNotification('test', 'Judul', 'Pesan');

        $this->assertSame(['database', 'mail'], $notification->via($user));

        Setting::put(['app_name' => 'PRISMA']);
        $this->assertSame('[PRISMA] Judul', $notification->toMail($user)->subject);

        Setting::put(['mail_enabled' => '0']);
        $this->assertSame(['database'], $notification->via($user));
    }
}
