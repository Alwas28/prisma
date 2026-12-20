<?php

namespace Tests\Feature;

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\Faculty;
use App\Models\JournalRanking;
use App\Models\Proposal;
use App\Models\ResearchRecord;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\ProposalReadiness;
use App\Support\Research\ResearchHttp;
use App\Support\Research\ResearchRecap;
use App\Support\Research\SisterClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ResearchProfileTest extends TestCase
{
    use RefreshDatabase;

    private function dosen(): User
    {
        return User::factory()->withRole(Role::DOSEN)->withoutResearchIdentifiers()->create();
    }

    public function test_identity_is_normalized_validated_and_unique(): void
    {
        $other = User::factory()->withRole(Role::DOSEN)->create();
        $dosen = $this->dosen();
        $this->actingAs($dosen);

        Volt::test('research.identity')
            ->call('edit')
            ->set('orcid', '0000-0002-1825-0098')
            ->set('sinta_id', $other->researcherProfile->sinta_id)
            ->set('scholar', 'https://example.com/profil')
            ->call('save')
            ->assertHasErrors(['orcid', 'sinta_id', 'scholar'])
            ->set('orcid', 'https://orcid.org/0000-0002-1825-0097')
            ->set('sinta_id', '6012345')
            ->set('has_no_scopus', true)
            ->set('scholar', 'https://scholar.google.com/citations?user=AbCdEfGhIj-K&hl=id')
            ->set('sinta_score', '420')
            ->call('save')
            ->assertHasNoErrors();

        $profile = $dosen->researcherProfile()->first();
        $this->assertSame('0000-0002-1825-0097', $profile->orcid);
        $this->assertSame('AbCdEfGhIj-K', $profile->scholar_id);
        $this->assertTrue($profile->isComplete());
        $this->assertTrue($profile->metrics_updated_on->isToday());
        $this->assertDatabaseHas('audit_logs', ['action' => 'research.identity_updated', 'user_id' => $dosen->id]);
    }

    public function test_incomplete_identifiers_block_proposal_submission_unless_requirement_is_disabled(): void
    {
        $proposal = Proposal::factory()->for($this->dosen(), 'leader')->create();
        $hasIssue = fn () => collect(ProposalReadiness::issues($proposal->fresh())['identitas'])
            ->contains(fn (string $issue) => str_contains($issue, 'Profil Riset') && str_contains($issue, 'ORCID'));

        $this->assertTrue($hasIssue());

        Setting::put(['research_ids_required' => '0']);
        $this->assertFalse($hasIssue());

        Setting::put(['research_ids_required' => '1']);
        $proposal->leader->researcherProfile->update(['orcid' => '0000-0002-1825-0097', 'sinta_id' => '1', 'has_no_scopus' => true, 'scholar_id' => 'AbCdEfGhIj-K']);
        $this->assertFalse($hasIssue());
    }

    public function test_orcid_sync_previews_works_marks_duplicates_and_saves_selected_items(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.openalex.org/works*' => Http::sequence()
                ->push(['meta' => ['next_cursor' => 'next'], 'results' => [
                    [
                        'id' => 'https://openalex.org/W100', 'doi' => 'https://doi.org/10.1000/ABC.1', 'display_name' => 'Smart Aquaculture Monitoring With IoT',
                        'publication_year' => 2025, 'type' => 'article', 'cited_by_count' => 9,
                        'primary_location' => ['source' => ['display_name' => 'Aquaculture Journal', 'issn' => ['1234-5678'], 'type' => 'journal']],
                        'authorships' => [['author' => ['display_name' => 'A. Peneliti']]],
                    ],
                    [
                        'id' => 'https://openalex.org/W200', 'doi' => 'https://doi.org/10.1000/old.2', 'display_name' => 'An Older Paper Already In Profile',
                        'publication_year' => 2020, 'type' => 'article', 'cited_by_count' => 30, 'primary_location' => null, 'authorships' => [],
                    ],
                ]])
                ->push(['meta' => ['next_cursor' => null], 'results' => []]),
            'pub.orcid.org/v3.0/*/works' => Http::response(['group' => [
                ['work-summary' => [['put-code' => 55, 'type' => 'journal-article', 'title' => ['title' => ['value' => 'Smart Aquaculture Monitoring with IoT']],
                    'external-ids' => ['external-id' => [['external-id-type' => 'doi', 'external-id-value' => '10.1000/abc.1']]]]]],
                ['work-summary' => [['put-code' => 56, 'type' => 'book', 'title' => ['title' => ['value' => 'Buku Ajar Sistem Tertanam']],
                    'publication-date' => ['year' => ['value' => '2023']]]]],
            ]]),
        ]);

        JournalRanking::create(['issn' => '12345678', 'title' => 'Aquaculture Journal', 'quartile' => 'Q2', 'year' => 2025]);
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $existing = ResearchRecord::factory()->for($dosen)->create(['doi' => '10.1000/old.2', 'citations' => 3, 'title' => 'An Older Paper Already In Profile']);
        $this->actingAs($dosen);

        $component = Volt::test('research.sync')
            ->call('syncOrcid')
            ->assertSet('showPreview', true)
            ->assertSet('previewSource', 'ORCID & OpenAlex')
            ->assertCount('candidates', 3)
            ->assertSet('selected', ['0', '2']);

        $this->assertTrue($component->get('candidates')[1]['duplicate']);
        $this->assertSame(30, $existing->fresh()->citations);
    }

    public function test_orcid_sync_saves_selected_items_with_quartile_and_sends_no_personal_data(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.openalex.org/works*' => Http::response(['meta' => ['next_cursor' => null], 'results' => [[
                'id' => 'https://openalex.org/W100', 'doi' => 'https://doi.org/10.1000/abc.1', 'display_name' => 'Smart Aquaculture Monitoring With IoT',
                'publication_year' => 2025, 'type' => 'article', 'cited_by_count' => 9,
                'primary_location' => ['source' => ['display_name' => 'Aquaculture Journal', 'issn' => ['1234-5678'], 'type' => 'journal']],
                'authorships' => [],
            ]]]),
            'pub.orcid.org/v3.0/*/works' => Http::response([], 404),
        ]);

        JournalRanking::create(['issn' => '12345678', 'title' => 'Aquaculture Journal', 'quartile' => 'Q2', 'year' => 2025]);
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $this->actingAs($dosen);

        Volt::test('research.sync')
            ->call('syncOrcid')
            ->call('claim')
            ->assertSet('showPreview', false)
            ->assertDispatched('research-updated');

        $record = $dosen->researchRecords()->sole();
        $this->assertSame(ResearchRecordSource::OpenAlex, $record->source);
        $this->assertSame(['10.1000/abc.1', 'Q2', '1234-5678', 9], [$record->doi, $record->quartile, $record->issn, $record->citations]);
        $this->assertFalse($record->isVerified());
        $this->assertDatabaseHas('audit_logs', ['action' => 'research.imported', 'user_id' => $dosen->id]);

        Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', ResearchHttp::USER_AGENT)
            && ! str_contains($request->url().$request->body(), $dosen->email)
            && ! str_contains(urldecode($request->url()), $dosen->name));
    }

    public function test_candidates_cannot_be_forged_from_the_browser(): void
    {
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create());

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Volt::test('research.sync')->set('candidates', [['title' => 'Palsu dari SISTER', 'source' => 'sister', 'type' => 'artikel', 'duplicate' => false]]);
    }

    public function test_google_scholar_bibtex_and_csv_exports_are_imported(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $this->actingAs($dosen);

        $bibtex = <<<'BIB'
        @article{rahman2024,
          title={Analisis {K}ualitas Air \& Produktivitas Tambak},
          author={Rahman, Abdul and Sari, Dewi},
          journal={Jurnal Perikanan},
          volume={5},
          year={2024},
          publisher={UMK}
        }
        @inproceedings{sari2023,
          title="Prototype Sensor Salinitas",
          author="Sari, Dewi",
          booktitle={Seminar Nasional Teknologi},
          year=2023
        }
        BIB;

        Volt::test('research.sync')
            ->set('scholarFile', UploadedFile::fake()->createWithContent('scholar.bib', $bibtex))
            ->assertSet('previewSource', 'Google Scholar')
            ->assertCount('candidates', 2)
            ->call('claim');

        $article = $dosen->researchRecords()->where('type', ResearchRecordType::Article)->sole();
        $this->assertSame(['Analisis Kualitas Air & Produktivitas Tambak', 'Abdul Rahman, Dewi Sari', 'Jurnal Perikanan', 2024], [$article->title, $article->authors, $article->venue, $article->year]);
        $this->assertSame(ResearchRecordType::Proceeding, $dosen->researchRecords()->where('title', 'Prototype Sensor Salinitas')->sole()->type);

        $csv = "Authors,Title,Publication,Volume,Number,Pages,Year,Publisher\n\"A Rahman; D Sari\",Analisis Kualitas Air & Produktivitas Tambak.,Jurnal Perikanan,5,1,1-9,2024,UMK\n\"A Rahman\",Model Prediksi Panen Udang,Jurnal Informatika,2,1,10-20,2022,\n";

        Volt::test('research.sync')
            ->set('scholarFile', UploadedFile::fake()->createWithContent('scholar.csv', $csv))
            ->assertCount('candidates', 2)
            ->assertSet('selected', ['1'])
            ->call('claim');

        $this->assertSame(3, $dosen->researchRecords()->count());

        Volt::test('research.sync')
            ->set('scholarFile', UploadedFile::fake()->create('foto.png', 10, 'image/png'))
            ->assertHasErrors('scholarFile');
    }

    public function test_google_scholar_profile_page_imports_citations_and_updates_only_unverified_records(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $draft = ResearchRecord::factory()->for($dosen)->create(['title' => 'Model Prediksi Panen Udang', 'doi' => null, 'citations' => null, 'verified_at' => null]);
        $verified = ResearchRecord::factory()->for($dosen)->create(['title' => 'Sensor Salinitas Tambak', 'doi' => null, 'citations' => 2, 'verified_at' => now()]);
        $this->actingAs($dosen);

        $row = fn (string $title, string $cited, string $year) => '<tr class="gsc_a_tr"><td class="gsc_a_t"><a href="https://scholar.google.com/citations?view_op=view_citation" class="gsc_a_at">'.$title.'</a><div class="gs_gray">A Rahman, D Sari, ...</div><div class="gs_gray">Jurnal Perikanan 5 (1), 1-9<span class="gs_oph">, '.$year.'</span></div></td><td class="gsc_a_c"><a class="gsc_a_ac gs_ibl">'.$cited.'</a></td><td class="gsc_a_y"><span class="gsc_a_h gsc_a_hc gs_ibl">'.$year.'</span></td></tr>';
        $page = '<!DOCTYPE html><html><head><style>@media(print){a{}}</style></head><body><table><tbody>'
            .$row('Analisis Kualitas Air &amp; Produktivitas Tambak – Studi Kasus', '17', '2024')
            .$row('Model Prediksi Panen Udang', '4', '2022')
            .$row('Sensor Salinitas Tambak', '99', '2021')
            .$row('Karya Yang Belum Pernah Disitasi', '', '2025')
            .'</tbody></table></body></html>';

        Volt::test('research.sync')
            ->set('scholarFile', UploadedFile::fake()->createWithContent('profil.html', $page))
            ->assertHasNoErrors()
            ->assertCount('candidates', 4)
            ->assertSet('selected', ['0', '3'])
            ->assertSee('17 sitasi')
            ->call('claim');

        $article = $dosen->researchRecords()->where('year', 2024)->where('citations', 17)->sole();
        $this->assertSame(
            ['Analisis Kualitas Air & Produktivitas Tambak – Studi Kasus', 'A Rahman, D Sari', 'Jurnal Perikanan'],
            [$article->title, $article->authors, $article->venue],
        );
        $this->assertSame(0, $dosen->researchRecords()->where('title', 'Karya Yang Belum Pernah Disitasi')->sole()->citations);
        $this->assertSame(4, $draft->fresh()->citations);
        $this->assertSame(2, $verified->fresh()->citations);
    }

    public function test_scholar_csv_reads_citation_columns_and_explains_when_they_are_missing(): void
    {
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create());

        $publishOrPerish = "Cites,Authors,Title,Year,Source,Publisher,ArticleURL\n12,\"A Rahman, D Sari\",Model Prediksi Panen Udang,2022,Jurnal Informatika,UMK,https://example.org/1\n";
        $component = Volt::test('research.sync')->set('scholarFile', UploadedFile::fake()->createWithContent('pop.csv', $publishOrPerish));
        $candidate = $component->get('candidates')[0];
        $this->assertSame([12, 'A Rahman, D Sari', 'Jurnal Informatika'], [$candidate['citations'], $candidate['authors'], $candidate['venue']]);

        $resavedByExcel = "Authors;Title;Publication;Volume;Number;Pages;Year;Publisher\n\"A Rahman; D Sari\";Model Prediksi Panen Udang;Jurnal Informatika;2;1;10-20;2022;\n";
        $component = Volt::test('research.sync')
            ->set('scholarFile', UploadedFile::fake()->createWithContent('citations.csv', $resavedByExcel))
            ->assertSee('tidak memuat jumlah sitasi');
        $this->assertNull($component->get('candidates')[0]['citations']);
        $this->assertSame('A Rahman, D Sari', $component->get('candidates')[0]['authors']);
    }

    public function test_manual_records_use_doi_lookup_and_respect_ownership_and_verification(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.crossref.org/works/10.5555/jp.2024.7' => Http::response(['message' => [
                'title' => ['Efektivitas Pakan Alami'], 'container-title' => ['Jurnal Perikanan'], 'type' => 'journal-article',
                'issued' => ['date-parts' => [[2024, 3]]], 'ISSN' => ['2345-6789'], 'author' => [['given' => 'Abdul', 'family' => 'Rahman']],
                'is-referenced-by-count' => 4,
            ]]),
            'api.crossref.org/works/10.5555/missing' => Http::response([], 404),
        ]);

        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $this->actingAs($dosen);

        Volt::test('research.records', ['owner' => $dosen])
            ->call('create')
            ->set('form.doi', '10.5555/missing')
            ->call('lookupDoi')
            ->assertHasErrors('form.doi')
            ->set('form.doi', 'https://doi.org/10.5555/jp.2024.7')
            ->call('lookupDoi')
            ->assertSet('form.title', 'Efektivitas Pakan Alami')
            ->assertSet('form.venue', 'Jurnal Perikanan')
            ->set('form.sinta_rank', '2')
            ->call('save')
            ->assertHasNoErrors()
            ->call('create', 'hki')
            ->set('form.title', 'Program Komputer Pemantau Tambak')
            ->set('form.year', '2025')
            ->call('save')
            ->assertHasErrors(['form.ipr_kind', 'form.ipr_number']);

        $record = $dosen->researchRecords()->sole();
        $this->assertSame(['10.5555/jp.2024.7', 2, 2024, ResearchRecordSource::Manual], [$record->doi, $record->sinta_rank, $record->year, $record->source]);

        // Dosen lain tidak dapat mengubah rekam ini; admin dapat memverifikasi, lalu pemilik tidak dapat mengubahnya lagi.
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create());
        $this->assertFalse(auth()->user()->can('update', $record));
        $this->get(route('research.show', $dosen))->assertForbidden();

        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        $this->actingAs($admin);
        Volt::test('research.records', ['owner' => $dosen])->call('toggleVerified', $record->id);
        $this->assertTrue($record->fresh()->isVerified());
        $this->assertDatabaseHas('audit_logs', ['action' => 'research.record_verified', 'user_id' => $admin->id]);

        $this->actingAs($dosen);
        $this->assertFalse($dosen->can('delete', $record->fresh()));
        Volt::test('research.records', ['owner' => $dosen])->call('edit', $record->id)->assertForbidden();
        Volt::test('research.records', ['owner' => $dosen])->call('toggleVerified', $record->id)->assertForbidden();
    }

    public function test_sister_sync_imports_verified_records_once_configured(): void
    {
        Http::preventStrayRequests();
        $dosen = User::factory()->withRole(Role::DOSEN)->create(['nidn' => '0912345678']);
        $this->actingAs($dosen);

        Volt::test('research.sync')->call('syncSister')->assertSet('showPreview', false);

        Setting::put([
            'sister_base_url' => 'https://sister.test/ws.php/1.0',
            'sister_username' => 'kampus',
            'sister_password' => SisterClient::encryptPassword('rahasia'),
            'sister_id_pengguna' => 'abc-123',
        ]);
        Http::fake([
            'sister.test/ws.php/1.0/authorize' => Http::response(['token' => 'tok-1']),
            'sister.test/ws.php/1.0/referensi/sdm*' => Http::response([['id_sdm' => 'sdm-9', 'nidn' => '0912345678']]),
            'sister.test/ws.php/1.0/penelitian*' => Http::response([['id' => 'p1', 'judul' => 'Penelitian Dasar Kualitas Air', 'tahun_pelaksanaan' => '2023', 'peran' => 'Ketua']]),
            'sister.test/ws.php/1.0/pengabdian*' => Http::response([['id' => 'm1', 'judul' => 'Pelatihan Budidaya Udang', 'tahun_pelaksanaan' => 2024]]),
            'sister.test/ws.php/1.0/publikasi*' => Http::response([['id' => 'h1', 'judul' => 'Aplikasi Pemantau Tambak', 'kategori_kegiatan' => 'Hak Cipta Nasional', 'tanggal' => '2025-02-01']]),
        ]);

        Volt::test('research.sync')->call('syncSister')->assertCount('candidates', 3)->call('claim');

        $records = $dosen->researchRecords()->get();
        $this->assertCount(3, $records);
        $this->assertTrue($records->every->isVerified());
        $this->assertSame('ketua', $records->firstWhere('type', ResearchRecordType::Research)->role);
        $this->assertSame(2025, $records->firstWhere('type', ResearchRecordType::IntellectualProperty)->year);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://sister.test/ws.php/1.0/authorize' && $request['password'] === 'rahasia');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'penelitian') && $request->hasHeader('Authorization', 'Bearer tok-1'));
    }

    public function test_scimago_import_applies_quartiles_and_is_limited_to_admins(): void
    {
        $record = ResearchRecord::factory()->create(['issn' => '2345-6789', 'quartile' => null]);
        $csv = "Rank;Sourceid;Title;Type;Issn;SJR;SJR Best Quartile;H index\n1;100;\"Jurnal Perikanan\";journal;\"23456789, 1111111X\";\"0,812\";Q1;20\n2;101;\"Jurnal Lain\";journal;\"99998888\";\"0,1\";-;3\n";
        $file = fn () => UploadedFile::fake()->createWithContent('scimagojr 2025.csv', $csv);

        $this->actingAs($record->user)->post(route('research.journals.import'), ['file' => $file(), 'year' => 2025])->assertForbidden();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())
            ->post(route('research.journals.import'), ['file' => $file(), 'year' => 2025])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(3, JournalRanking::count());
        $this->assertSame('Q1', $record->fresh()->quartile);
        $this->assertNull(JournalRanking::quartileFor('9999-8888'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'research.scimago_imported']);
    }

    public function test_trend_charts_count_lecturer_records_per_year_category_and_unit(): void
    {
        $this->travelTo('2026-06-01');
        [$facultyA, $facultyB] = Faculty::factory()->count(2)->create();
        $lecturerA = User::factory()->withRole(Role::DOSEN)->create(['faculty_id' => $facultyA->id]);
        $lecturerB = User::factory()->withRole(Role::DOSEN)->create(['faculty_id' => $facultyB->id]);
        $record = fn (User $owner, int $year, array $attributes = []) => ResearchRecord::factory()->for($owner)->create(['year' => $year, 'quartile' => null, 'sinta_rank' => null, ...$attributes]);

        $record($lecturerA, 2026, ['quartile' => 'Q1']);
        $record($lecturerA, 2026, ['sinta_rank' => 2]);
        $record($lecturerA, 2024, ['type' => ResearchRecordType::Proceeding]);
        $record($lecturerA, 2019);
        $record($lecturerA, 2025, ['type' => ResearchRecordType::IntellectualProperty, 'doi' => null, 'ipr_number' => 'EC001']);
        $record($lecturerA, 2025, ['type' => ResearchRecordType::Research, 'doi' => null]);
        $record($lecturerB, 2026);
        $record(User::factory()->withRole(Role::ADMIN_LPPM)->create(), 2026);

        $recap = new ResearchRecap;
        $this->assertSame(range(2021, 2026), $recap->trendYears());
        $this->assertSame([
            'reputable' => [0, 0, 0, 0, 0, 1],
            'sinta' => [0, 0, 0, 0, 0, 1],
            'other' => [0, 0, 0, 1, 0, 1],
        ], $recap->publicationTrend());
        $this->assertSame([
            'ipr' => [0, 0, 0, 0, 1, 0],
            'research' => [0, 0, 0, 0, 1, 0],
            'community' => [0, 0, 0, 0, 0, 0],
        ], $recap->activityTrend());
        $this->assertSame([
            ['label' => $facultyA->name, 'publications' => 4, 'lecturers' => 1],
            ['label' => $facultyB->name, 'publications' => 1, 'lecturers' => 1],
        ], $recap->publicationsByUnit());

        $scoped = new ResearchRecap($facultyA->id, 2025);
        $this->assertSame([2025, 2026], $scoped->trendYears());
        $this->assertSame([['label' => 'Prodi belum diatur', 'publications' => 2, 'lecturers' => 1]], $scoped->publicationsByUnit());

        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create())
            ->get(route('research.index'))
            ->assertOk()
            ->assertSee('Tren Publikasi')
            ->assertSee('Publikasi per Fakultas');
        $this->get(route('dashboard'))->assertOk()->assertSee('Tren Publikasi Dosen');
        $this->actingAs($lecturerA)->get(route('dashboard'))->assertOk()->assertDontSee('Tren Publikasi Dosen');
    }

    public function test_research_recap_is_limited_to_report_viewers_and_faculty_scope(): void
    {
        [$facultyA, $facultyB] = Faculty::factory()->count(2)->create();
        $lecturerA = User::factory()->withRole(Role::DOSEN)->create(['faculty_id' => $facultyA->id, 'name' => 'Dosen Fakultas A']);
        $lecturerB = User::factory()->withRole(Role::DOSEN)->create(['faculty_id' => $facultyB->id, 'name' => 'Dosen Fakultas B']);
        ResearchRecord::factory()->for($lecturerA)->create(['quartile' => 'Q1']);

        $this->actingAs($lecturerA)->get(route('research.index'))->assertForbidden();
        $this->get(route('research.profile'))->assertOk()->assertSee('Identitas Peneliti');

        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create())
            ->get(route('research.index'))
            ->assertOk()
            ->assertSee('Dosen Fakultas A')
            ->assertSee('Dosen Fakultas B');
        $this->get(route('research.export', ['kelengkapan' => 'lengkap']))->assertOk()->assertDownload();
        $this->assertDatabaseHas('audit_logs', ['action' => 'export.research']);

        $auditor = User::factory()->withRole(Role::AUDITOR)->create(['faculty_id' => $facultyA->id]);
        $this->actingAs($auditor)
            ->get(route('research.index'))
            ->assertOk()
            ->assertSee('Dosen Fakultas A')
            ->assertDontSee('Dosen Fakultas B');
        $this->get(route('research.show', $lecturerA))->assertOk();
        $this->get(route('research.show', $lecturerB))->assertForbidden();
    }
}
