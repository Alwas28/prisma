<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\SimpleXlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_and_failed_logins_are_recorded(): void
    {
        $user = User::factory()->withRole(Role::DOSEN)->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'wrong-password')
            ->call('login');

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login');

        $failed = AuditLog::where('action', 'auth.failed')->sole();
        $this->assertNull($failed->user_id);
        $this->assertSame($user->email, $failed->properties['login']);

        $login = AuditLog::where('action', 'auth.login')->sole();
        $this->assertSame($user->id, $login->user_id);
        $this->assertTrue($login->auditable->is($user));
        $this->assertNotNull($login->ip_address);
    }

    public function test_audit_entries_cannot_be_changed_or_deleted(): void
    {
        $log = Audit::log('program.period_created', null, 'Membuat periode 2027');

        try {
            $log->update(['description' => 'Diubah']);
            $this->fail('Audit log seharusnya tidak dapat diubah.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_only_admins_and_auditors_can_open_the_audit_log(): void
    {
        $this->actingAs(User::factory()->withRole(Role::AUDITOR)->create())->get(route('audit.index'))->assertOk();
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())->get(route('audit.index'))->assertOk();
        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create())->get(route('audit.index'))->assertForbidden();
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())->get(route('audit.export'))->assertForbidden();
    }

    public function test_audit_log_page_filters_by_category_and_search(): void
    {
        $auditor = User::factory()->withRole(Role::AUDITOR)->create();
        Audit::log('decision.approved', null, 'PDP-2027-0001 ditetapkan didanai');
        Audit::log('proposal.submitted', null, 'Mengajukan proposal PKM-2027-0002');

        $this->actingAs($auditor);

        Volt::test('audit.index')
            ->set('category', 'decision')
            ->assertSee('PDP-2027-0001 ditetapkan didanai')
            ->assertDontSee('PKM-2027-0002')
            ->set('category', '')
            ->set('search', 'PKM-2027')
            ->assertSee('Mengajukan proposal PKM-2027-0002')
            ->assertDontSee('PDP-2027-0001 ditetapkan didanai')
            ->set('from', 'bukan-tanggal')
            ->assertSet('from', '');
    }

    public function test_audit_log_export_contains_filtered_rows_and_is_itself_logged(): void
    {
        $auditor = User::factory()->withRole(Role::AUDITOR)->create();
        Audit::log('decision.approved', null, 'PDP-2027-0001 ditetapkan didanai', ['amount' => 9000000]);
        Audit::log('proposal.submitted', null, 'Mengajukan proposal PKM-2027-0002');

        $response = $this->actingAs($auditor)->get(route('audit.export', ['kategori' => 'decision']));

        $response->assertOk()->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();
        $rows = (new SimpleXlsxReader($path))->rows('Audit Log');
        @unlink($path);

        $this->assertCount(2, $rows);
        $this->assertSame('Aksi', $rows[1]['E']['value']);
        $this->assertSame('decision.approved', $rows[2]['E']['value']);
        $this->assertStringContainsString('9000000', $rows[2]['H']['value']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'export.audit_log', 'user_id' => $auditor->id]);
    }
}
