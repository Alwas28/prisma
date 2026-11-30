<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Enums\ResearchRecordType;
use App\Models\Faculty;
use App\Models\Proposal;
use App\Models\ResearchRecord;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Research\ResearchSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ResearchPortalTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $expertise
     * @param  array<string, mixed>  $attributes
     */
    private function lecturer(array $expertise, ?string $field = null, array $attributes = [], ?string $extraRole = null): User
    {
        $factory = User::factory()->withRole(Role::DOSEN);
        $user = ($extraRole ? $factory->withRole($extraRole) : $factory)->create($attributes);
        $user->researcherProfile->update(['expertise' => $expertise, 'field_of_study' => $field, 'functional_position' => 'lektor']);

        return $user;
    }

    public function test_identity_form_saves_normalized_expertise_and_profile_details(): void
    {
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $this->actingAs($dosen);

        Volt::test('research.identity')
            ->call('edit')
            ->set('functional_position', 'profesor')
            ->call('save')
            ->assertHasErrors('functional_position')
            ->set('functional_position', 'lektor_kepala')
            ->set('field_of_study', ' Perikanan ')
            ->set('expertise', 'Kualitas Air,  kualitas air ; Budidaya Udang, , IoT, A')
            ->set('bio', 'Fokus pada akuakultur cerdas.')
            ->call('save')
            ->assertHasNoErrors();

        $profile = $dosen->researcherProfile()->first();
        $this->assertSame(['Kualitas Air', 'Budidaya Udang', 'IoT'], $profile->expertise);
        $this->assertSame(['lektor_kepala', 'Perikanan', 'Lektor Kepala'], [$profile->functional_position, $profile->field_of_study, $profile->functionalPositionLabel()]);
    }

    public function test_reviewer_suggestions_rank_matching_expertise_and_exclude_the_team(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        $proposal = Proposal::factory()->create([
            'status' => ProposalStatus::Review,
            'title' => 'Sistem Pemantauan Kualitas Air Tambak Udang',
            'keywords' => 'kualitas air, tambak, sensor',
            'field_of_study' => 'Perikanan',
        ]);
        $this->lecturer(['Kualitas Air', 'Akuakultur'], 'Perikanan', ['name' => 'Reviewer Pakar Air'], Role::REVIEWER);
        $this->lecturer(['Sensor Nirkabel'], 'Teknik Elektro', ['name' => 'Reviewer Sensor'], Role::REVIEWER);
        $this->lecturer(['Akuntansi Syariah'], 'Ekonomi', ['name' => 'Reviewer Akuntansi'], Role::REVIEWER);
        $teamMember = $this->lecturer(['Kualitas Air'], 'Perikanan', ['name' => 'Anggota Tim Pakar'], Role::REVIEWER);
        $proposal->members()->create(['user_id' => $teamMember->id, 'contribution' => 'Anggota', 'status' => 'diterima']);

        $this->actingAs($admin);
        $suggestions = Volt::test('admin.reviews.show', ['proposal' => $proposal])
            ->assertSee('Rekomendasi berdasarkan kepakaran')
            ->viewData('suggestions');

        $this->assertSame(['Reviewer Pakar Air', 'Reviewer Sensor'], $suggestions->map(fn ($item) => $item['user']->name)->all());
        $this->assertSame(['Kualitas Air'], $suggestions->first()['matches']);
    }

    public function test_home_page_shows_public_stats_expertise_and_latest_publications(): void
    {
        $faculty = Faculty::factory()->create(['name' => 'Fakultas Perikanan']);
        $lecturer = $this->lecturer(['Kualitas Air'], 'Perikanan', ['faculty_id' => $faculty->id]);
        ResearchRecord::factory()->for($lecturer)->create(['title' => 'Model Prediksi Kualitas Air Tambak', 'quartile' => 'Q2']);
        $inactive = $this->lecturer(['Rahasia Tersembunyi'], null, ['is_active' => false]);
        ResearchRecord::factory()->for($inactive)->create(['title' => 'Karya Dosen Nonaktif']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Fakultas Perikanan')
            ->assertSee('Kualitas Air')
            ->assertSee('Model Prediksi Kualitas Air Tambak')
            ->assertDontSee('Karya Dosen Nonaktif')
            ->assertDontSee('Rahasia Tersembunyi');
    }

    public function test_directory_searches_lecturers_and_publications_with_filters(): void
    {
        [$facultyA, $facultyB] = Faculty::factory()->count(2)->create();
        $water = $this->lecturer(['Kualitas Air'], 'Perikanan', ['name' => 'Dosen Air', 'faculty_id' => $facultyA->id]);
        $this->lecturer(['Pemasaran Digital'], 'Manajemen', ['name' => 'Dosen Pemasaran', 'faculty_id' => $facultyB->id]);
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create(['name' => 'Admin Bukan Dosen']);
        ResearchRecord::factory()->for($water)->create(['title' => 'Sensor Salinitas Murah', 'quartile' => 'Q1', 'year' => 2025]);
        ResearchRecord::factory()->for($water)->create(['title' => 'Catatan Lokal Tambak', 'quartile' => null, 'sinta_rank' => null, 'year' => 2025]);

        Volt::test('portal.directory')
            ->assertSee('Dosen Air')
            ->assertSee('Dosen Pemasaran')
            ->assertDontSee($admin->name)
            ->set('expertise', 'kualitas air')
            ->assertSee('Dosen Air')
            ->assertDontSee('Dosen Pemasaran')
            ->set('expertise', '')
            ->set('q', 'salinitas')
            ->assertSee('Dosen Air')
            ->assertDontSee('Dosen Pemasaran')
            ->set('q', '')
            ->set('faculty', (string) $facultyB->id)
            ->assertSee('Dosen Pemasaran')
            ->assertDontSee('Dosen Air');

        Volt::test('portal.directory', ['tab' => 'publikasi'])
            ->set('tab', 'publikasi')
            ->assertSee('Sensor Salinitas Murah')
            ->assertSee('Catatan Lokal Tambak')
            ->set('index', 'scopus')
            ->assertSee('Sensor Salinitas Murah')
            ->assertDontSee('Catatan Lokal Tambak');

        $this->get(route('directory', ['tab' => 'publikasi', 'q' => 'Sensor']))->assertOk()->assertSee('Sensor Salinitas Murah');
    }

    public function test_public_profile_hides_private_data_and_only_lists_active_lecturers(): void
    {
        $lecturer = $this->lecturer(['Kualitas Air', 'Budidaya Udang'], 'Perikanan', ['name' => 'Dr. Profil Publik', 'nidn' => '0911223344', 'email' => 'pribadi@example.test']);
        ResearchRecord::factory()->for($lecturer)->ofType(ResearchRecordType::Research)->create([
            'title' => 'Penelitian Eksternal Tambak', 'funding_source' => 'DRTPM', 'funding_amount' => 87_654_321, 'role' => 'ketua',
        ]);
        ResearchRecord::factory()->for($lecturer)->create(['title' => 'Artikel Udang Vaname']);
        $similar = $this->lecturer(['Budidaya Udang'], null, ['name' => 'Dosen Serupa']);

        $this->get(route('directory.profile', $lecturer))
            ->assertOk()
            ->assertSee('Dr. Profil Publik')
            ->assertSee('Artikel Udang Vaname')
            ->assertSee('Penelitian Eksternal Tambak')
            ->assertSee('Performa Publikasi')
            ->assertSee('Dosen Serupa')
            ->assertDontSee('0911223344')
            ->assertDontSee('pribadi@example.test')
            ->assertDontSee('87.654.321');

        $this->get(route('directory.profile', User::factory()->withRole(Role::ADMIN_LPPM)->create()))->assertNotFound();
        $this->get(route('directory.profile', User::factory()->withRole(Role::DOSEN)->inactive()->create()))->assertNotFound();

        Setting::put(['public_portal_enabled' => '0']);
        $this->get(route('directory.profile', $lecturer))->assertRedirect(route('login'));
        $this->get(route('directory'))->assertRedirect(route('login'));
        $this->actingAs($similar)->get(route('directory.profile', $lecturer))->assertOk();
    }

    public function test_lecturer_can_hide_their_profile_from_the_portal(): void
    {
        $lecturer = $this->lecturer(['Kualitas Air'], 'Perikanan', ['name' => 'Dosen Tersembunyi']);
        ResearchRecord::factory()->for($lecturer)->create(['title' => 'Karya Dosen Tersembunyi']);
        $this->actingAs($lecturer);

        Volt::test('research.identity')->call('edit')->set('show_in_portal', false)->call('save')->assertHasNoErrors();
        $this->assertTrue($lecturer->researcherProfile()->first()->hide_from_portal);

        $this->get(route('directory.profile', $lecturer))->assertOk()->assertSee('disembunyikan');

        auth()->logout();
        $this->get(route('home'))->assertOk()->assertDontSee('Karya Dosen Tersembunyi');
        $this->get(route('directory', ['q' => 'Tersembunyi']))->assertOk()->assertDontSee('Dosen Tersembunyi');
        $this->get(route('directory.profile', $lecturer))->assertNotFound();
        $this->actingAs($this->lecturer([]))->get(route('directory.profile', $lecturer))->assertNotFound();

        // Data tetap dipakai di SIMHIT (rekap LPPM).
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())->get(route('research.show', $lecturer))->assertOk()->assertSee('Karya Dosen Tersembunyi');
    }

    public function test_profile_photo_is_cropped_served_and_respects_portal_visibility(): void
    {
        Storage::fake('local');
        $lecturer = $this->lecturer(['Kualitas Air']);
        $this->actingAs($lecturer);

        Volt::test('profile.photo')
            ->set('photo', UploadedFile::fake()->image('kecil.jpg', 80, 80))
            ->assertHasErrors('photo')
            ->set('photo', UploadedFile::fake()->image('foto.png', 900, 600))
            ->assertHasNoErrors()
            ->assertDispatched('profile-photo-updated');

        $path = $lecturer->fresh()->photo_path;
        Storage::disk('local')->assertExists($path);
        $this->assertSame([400, 400, IMAGETYPE_JPEG], array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 3));

        Volt::test('profile.photo')->set('photo', UploadedFile::fake()->image('baru.jpg', 300, 300));
        Storage::disk('local')->assertMissing($path);
        $photoUrl = $lecturer->fresh()->photoUrl();

        auth()->logout();
        $this->get($photoUrl)->assertOk();
        $this->get(route('directory.profile', $lecturer))->assertSee($photoUrl, false);

        $lecturer->researcherProfile->update(['hide_from_portal' => true]);
        $this->get($photoUrl)->assertNotFound();
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())->get($photoUrl)->assertOk();

        $this->actingAs($lecturer);
        Volt::test('profile.photo')->call('removePhoto');
        $this->assertNull($lecturer->fresh()->photo_path);
        $this->assertSame([], Storage::disk('local')->allFiles('profile-photos'));
    }

    public function test_publication_performance_counts_each_year_by_category(): void
    {
        $this->travelTo('2026-03-01');
        $lecturer = User::factory()->withRole(Role::DOSEN)->create();
        $create = fn (int $year, array $attributes = []) => ResearchRecord::factory()->for($lecturer)->create(['year' => $year, 'quartile' => null, 'sinta_rank' => null, 'citations' => 2, ...$attributes]);
        $create(2023, ['quartile' => 'Q3']);
        $create(2025, ['sinta_rank' => 3]);
        $create(2026);
        $create(2026, ['type' => ResearchRecordType::IntellectualProperty, 'doi' => null]);

        $trend = ResearchSummary::publicationTrend($lecturer);

        $this->assertSame(range(2022, 2026), $trend['years']);
        $this->assertSame([[0, 1, 0, 0, 0], [0, 0, 0, 1, 0], [0, 0, 0, 0, 1]], array_column($trend['series'], 'values'));
        $this->assertSame([0, 2, 0, 2, 2], $trend['citations']);
    }
}
