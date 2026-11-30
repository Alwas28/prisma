<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\AuditLog;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use App\Support\SimpleXlsxReader;
use App\Support\SimpleXlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private GrantScheme $scheme;

    private function callWithResults(string $title, ProposalStatus $status = ProposalStatus::Approved): GrantCall
    {
        $this->scheme ??= GrantScheme::factory()->create(['code' => 'PDP']);

        $call = GrantCall::factory()
            ->hasAttached($this->scheme, ['budget_limit' => 10_000_000, 'quota' => 3], 'schemes')
            ->create();

        Proposal::factory()->complete()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $this->scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'title' => $title,
            'status' => $status,
            'code' => 'PDP-2027-'.fake()->unique()->numerify('####'),
            'submitted_at' => now()->subMonth(),
            'approved_amount' => $status === ProposalStatus::Rejected ? null : 9_500_000,
        ]);

        return $call;
    }

    /**
     * @return array<int, array<string, array{value: string|float|null, formula: ?string}>>
     */
    private function downloadedRows($response, string $sheet): array
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $rows = (new SimpleXlsxReader($path))->rows($sheet);
        @unlink($path);

        return $rows;
    }

    public function test_xlsx_writer_output_can_be_read_back(): void
    {
        $path = (new SimpleXlsxWriter)
            ->addSheet('Data: Uji/1', ['Kode', 'Dana', 'Catatan'], [['PDP-1', 10_500_000, 'A & B <c>'], ['PDP-2', null, '']], [1])
            ->addSheet('Kedua', ['X'], [])
            ->save();

        $reader = new SimpleXlsxReader($path);
        $rows = $reader->rows('Data  Uji 1');
        @unlink($path);

        $this->assertSame(['Data  Uji 1', 'Kedua'], $reader->sheetNames());
        $this->assertSame('Kode', $rows[1]['A']['value']);
        $this->assertSame(10_500_000.0, $rows[2]['B']['value']);
        $this->assertSame('A & B <c>', $rows[2]['C']['value']);
        $this->assertNull($rows[3]['B']['value']);
    }

    public function test_workbook_export_is_scoped_to_the_selected_call(): void
    {
        $call = $this->callWithResults('Judul Pembukaan Pertama');
        $this->callWithResults('Judul Pembukaan Kedua');
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();

        $response = $this->actingAs($admin)->get(route('reports.export', ['dataset' => 'lengkap', 'pembukaan' => $call->id]));

        $response->assertOk()->assertDownload();
        $rows = $this->downloadedRows($response, 'Proposal');

        $this->assertCount(2, $rows);
        $this->assertSame('Judul Pembukaan Pertama', $rows[2]['C']['value']);
        $this->assertSame(9_500_000.0, $rows[2]['P']['value']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'export.workbook', 'user_id' => $admin->id]);
    }

    public function test_reports_are_limited_to_management_roles(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($dosen)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($dosen)->get(route('reports.export', 'proposal'))->assertForbidden();

        $auditor = User::factory()->withRole(Role::AUDITOR)->create();
        $this->actingAs($auditor)->get(route('reports.export', 'tidak-ada'))->assertNotFound();
        $this->actingAs($auditor)->get(route('reports.export', ['dataset' => 'proposal', 'pembukaan' => 999]))->assertNotFound();
    }

    public function test_reports_page_summarises_selected_scope(): void
    {
        $call = $this->callWithResults('Judul Didanai');
        $this->callWithResults('Judul Lain', ProposalStatus::Rejected);

        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create());

        Volt::test('reports.index')
            ->assertSee('Rp 9.500.000')
            ->set('call', (string) $call->id)
            ->assertViewHas('summary', fn (array $summary) => $summary['funnel']['Didanai'] === 1 && $summary['rejected']['Tidak Didanai'] === 0)
            ->set('call', '99999')
            ->assertSet('call', '');
    }

    public function test_decision_documents_list_funded_and_rejected_proposals(): void
    {
        $call = $this->callWithResults('Judul Didanai');
        Proposal::factory()->complete()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $this->scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'title' => 'Judul Ditolak',
            'status' => ProposalStatus::Rejected,
            'code' => 'PDP-2027-9999',
        ]);
        $pimpinan = User::factory()->withRole(Role::PIMPINAN)->create();

        $this->actingAs($pimpinan)->get(route('reports.minutes', $call))
            ->assertOk()
            ->assertSee('Berita Acara Penetapan')
            ->assertSee('Judul Didanai')
            ->assertSee('Judul Ditolak')
            ->assertSee('DRAF');

        $call->forceFill(['results_published_at' => now()])->save();

        $this->actingAs($pimpinan)->get(route('reports.decree', $call))
            ->assertOk()
            ->assertSee('Judul Didanai')
            ->assertDontSee('Judul Ditolak')
            ->assertDontSee('DRAF')
            ->assertSee('Rp 9.500.000');

        $this->assertSame(2, AuditLog::where('action', 'export.print')->count());
    }
}
