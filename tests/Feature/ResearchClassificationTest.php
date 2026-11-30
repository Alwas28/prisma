<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\FundingCategory;
use App\Enums\ProposalStatus;
use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Enums\ResearchScope;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\ResearchRecord;
use App\Models\Role;
use App\Models\User;
use App\Notifications\SimhitNotification;
use App\Support\Research\ResearchImporter;
use App\Support\Research\ResearchRecap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ResearchClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_funding_text_is_mapped_to_category_scope_and_lkps_group(): void
    {
        $cases = [
            'Hibah DRTPM/BIMA 2023' => [FundingCategory::Kemdiktisaintek, ResearchScope::National, 'dalam_negeri'],
            'RIIM BRIN' => [FundingCategory::Brin, ResearchScope::National, 'dalam_negeri'],
            'Bappeda Kota Kendari' => [FundingCategory::LocalGovernment, ResearchScope::Local, 'dalam_negeri'],
            'Hibah Internal LPPM UMK' => [FundingCategory::Internal, ResearchScope::Local, 'pt_mandiri'],
            'Dana mandiri' => [FundingCategory::SelfFunded, ResearchScope::Local, 'pt_mandiri'],
            'International grant JICA' => [FundingCategory::Foreign, ResearchScope::International, 'luar_negeri'],
        ];

        foreach ($cases as $text => [$category, $scope, $group]) {
            $guess = FundingCategory::guess($text);
            $this->assertSame($category, $guess, $text);
            $this->assertSame([$scope, $group], [$guess->defaultScope(), $guess->lkpsGroup()], $text);
        }

        $this->assertNull(FundingCategory::guess('Program Kreativitas'));

        // Impor (mis. dari SISTER) menebak kategori; lingkup mengikuti kategori.
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        ResearchImporter::claim($dosen, [[
            'type' => 'penelitian', 'source' => 'sister', 'title' => 'Penelitian Rumah Program Pangan', 'year' => 2024, 'funding_source' => 'BRIN',
        ]]);
        $record = $dosen->researchRecords()->sole();
        $this->assertSame([FundingCategory::Brin, ResearchScope::National], [$record->funding_category, $record->scope]);
    }

    public function test_old_research_and_manual_ipr_capture_period_funding_status_and_outputs(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $foreignResearch = ResearchRecord::factory()->ofType(ResearchRecordType::Research)->create();
        $this->actingAs($dosen);

        $component = Volt::test('research.records', ['owner' => $dosen])
            ->call('create', 'penelitian')
            ->set('form.title', 'Kajian Mutu Air Teluk Kendari')
            ->set('form.year', '2019')
            ->set('form.year_end', '2018')
            ->set('form.role', 'ketua')
            ->call('save')
            ->assertHasErrors(['form.funding_category', 'form.scope', 'form.year_end'])
            ->set('form.year_end', '2020')
            ->set('form.funding_category', 'pemda')
            ->assertSet('form.scope', 'lokal')
            ->set('form.scope', 'nasional')
            ->set('form.funding_source', 'Bappeda Provinsi')
            ->call('save')
            ->assertHasNoErrors();

        $research = $dosen->researchRecords()->sole();
        $this->assertSame(['2019–2020', FundingCategory::LocalGovernment, ResearchScope::National], [$research->yearLabel(), $research->funding_category, $research->scope]);

        $component->call('create', 'hki')
            ->set('form.title', 'Alat Ukur Salinitas Portabel')
            ->set('form.year', '2021')
            ->set('form.ipr_kind', 'paten_sederhana')
            ->set('form.ipr_number', 'S00202100123')
            ->call('save')
            ->assertHasErrors('form.ipr_status')
            ->set('form.ipr_status', 'terdaftar')
            ->set('form.ipr_date', '2021-08-10')
            ->set('form.parent_id', (string) $foreignResearch->id)
            ->call('save')
            ->assertHasErrors('form.parent_id')
            ->set('form.parent_id', (string) $research->id)
            ->call('save')
            ->assertHasNoErrors();

        $ipr = $dosen->researchRecords()->where('type', ResearchRecordType::IntellectualProperty)->sole();
        $this->assertSame(['Terdaftar/Granted', '2021-08-10', $research->id], [$ipr->iprStatusLabel(), $ipr->ipr_date->toDateString(), $ipr->parent_id]);
        $this->assertSame([$ipr->id], $research->outputs()->pluck('id')->all());
        $this->assertNull($ipr->funding_category);
    }

    public function test_lppm_verifies_in_bulk_and_rejects_with_reason_from_the_queue(): void
    {
        Notification::fake();
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        [$first, $second, $third] = ResearchRecord::factory()->count(3)->for($dosen)->create();
        ResearchRecord::factory()->for($dosen)->create(['title' => 'Data Resmi SISTER', 'source' => ResearchRecordSource::Sister, 'verified_at' => now()]);

        $this->actingAs($dosen)->get(route('admin.research.verifications'))->assertForbidden();

        $this->actingAs($admin);
        Volt::test('admin.research-verifications.index')
            ->assertSee($first->title)
            ->assertDontSee('Data Resmi SISTER')
            ->set('selected', [(string) $first->id, (string) $second->id])
            ->call('verifySelected')
            ->call('openReject', $third->id)
            ->call('reject')
            ->assertHasErrors('rejectNote')
            ->set('rejectNote', 'Bukti tidak terlampir.')
            ->call('reject')
            ->assertHasNoErrors();

        $this->assertTrue($first->fresh()->isVerified() && $second->fresh()->isVerified());
        $this->assertTrue($third->fresh()->isRejected());
        Notification::assertSentToTimes($dosen, SimhitNotification::class, 2);
        Notification::assertSentTo($dosen, SimhitNotification::class, fn ($notification) => $notification->kind === 'research.records_verified' && str_contains($notification->message, '2 rekam'));
        Notification::assertSentTo($dosen, SimhitNotification::class, fn ($notification) => $notification->kind === 'research.record_rejected' && str_contains($notification->message, 'Bukti tidak terlampir.'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'research.record_rejected']);

        // Dosen memperbaiki rekam yang ditolak sehingga kembali ke antrean.
        $this->actingAs($dosen);
        Volt::test('research.records', ['owner' => $dosen])->assertSee('Ditolak LPPM')->call('edit', $third->id)->call('save')->assertHasNoErrors();
        $this->assertFalse($third->fresh()->isRejected());

        $this->actingAs($admin);
        Volt::test('admin.research-verifications.index')->set('status', 'terverifikasi')->assertSee($first->title)->call('unverify', $first->id);
        $this->assertFalse($first->fresh()->isVerified());
    }

    public function test_lkps_table_counts_research_and_community_service_per_funding_group(): void
    {
        $this->travelTo('2026-06-01');
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $record = fn (ResearchRecordType $type, int $year, ?FundingCategory $category) => ResearchRecord::factory()->for($dosen)->ofType($type)
            ->create(['year' => $year, 'funding_category' => $category]);

        $record(ResearchRecordType::Research, 2024, FundingCategory::Kemdiktisaintek);
        $record(ResearchRecordType::Research, 2026, FundingCategory::Foreign);
        $record(ResearchRecordType::CommunityService, 2025, FundingCategory::SelfFunded);
        $record(ResearchRecordType::CommunityService, 2025, null);
        $record(ResearchRecordType::Research, 2020, FundingCategory::Brin);

        $scheme = GrantScheme::factory()->create(['activity_type' => ActivityType::CommunityService]);
        $call = GrantCall::factory()->create(['grant_period_id' => GrantPeriod::factory()->create(['year' => 2026])->id]);
        Proposal::factory()->for($dosen, 'leader')->create(['grant_call_id' => $call->id, 'grant_scheme_id' => $scheme->id, 'status' => ProposalStatus::Ongoing]);

        $table = (new ResearchRecap)->lkpsTable();

        $this->assertSame([2024, 2025, 2026], $table['years']);
        $this->assertSame([0, 0, 0], $table['rows']['pt_mandiri']['research']);
        $this->assertSame([0, 1, 1], $table['rows']['pt_mandiri']['community']);
        $this->assertSame([1, 0, 0], $table['rows']['dalam_negeri']['research']);
        $this->assertSame([0, 0, 1], $table['rows']['luar_negeri']['research']);
        $this->assertSame(1, $table['uncategorized']);

        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create())
            ->get(route('research.index'))
            ->assertOk()
            ->assertSee('per Sumber Pembiayaan (LKPS)')
            ->assertSee('belum memiliki sumber pendanaan');
        $this->get(route('research.export'))->assertOk()->assertDownload();
    }
}
