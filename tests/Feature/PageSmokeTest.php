<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\HelpArticle;
use App\Models\MonitoringVisit;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\TktAssessment;
use App\Models\TktInstrument;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Membuka seluruh halaman utama dengan data contoh lengkap untuk setiap role,
 * memastikan tidak ada error server (500) di halaman mana pun.
 */
class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /**
     * @param  list<string>  $urls
     */
    private function assertPagesWork(User $user, array $urls): void
    {
        foreach ($urls as $url) {
            $response = $this->actingAs($user)->get($url);

            $this->assertLessThan(500, $response->status(), "{$user->email} → {$url} menghasilkan {$response->status()}");
            $this->assertNotSame(404, $response->status(), "{$user->email} → {$url} tidak ditemukan");
        }
    }

    public function test_public_portal_pages_render_for_guests(): void
    {
        $dosen = $this->user('dosen@umkendari.ac.id');

        foreach ([route('home'), route('directory'), route('directory', ['tab' => 'publikasi', 'indeks' => 'scopus']), route('directory.profile', $dosen)] as $url) {
            $response = $this->get($url);
            $this->assertSame(200, $response->status(), "tamu → {$url} menghasilkan {$response->status()}");
        }
    }

    public function test_admin_pages_render(): void
    {
        $proposals = Proposal::all();

        $this->assertPagesWork($this->user('lppm@umkendari.ac.id'), [
            route('dashboard'),
            route('admin.dashboard'),
            route('admin.periods'),
            route('admin.schemes'),
            route('admin.calls'),
            route('admin.proposals'),
            route('admin.verifications'),
            route('admin.verifications', ['tab' => 'riwayat']),
            route('admin.tkt'),
            route('admin.tkt.validations'),
            route('admin.users'),
            route('admin.reviews'),
            route('admin.implementation'),
            route('decisions.index'),
            route('reports.index'),
            route('audit.index'),
            route('notifications.index'),
            route('admin.units'),
            route('monitoring.index'),
            route('monitoring.index', ['status' => 'selesai']),
            route('tkt.map'),
            route('tkt.map', ['tahap' => 'final']),
            route('research.index'),
            route('research.index', ['kelengkapan' => 'belum', 'sejak' => now()->year - 2]),
            route('admin.research.verifications'),
            route('help.index'),
            route('help.index', ['q' => 'proposal']),
            route('help.manage'),
            ...HelpArticle::pluck('slug')->map(fn ($slug) => route('help.show', $slug)),
            route('admin.research.verifications', ['status' => 'terverifikasi', 'jenis' => 'kegiatan']),
            route('research.show', $this->user('dosen@umkendari.ac.id')),
            route('research.show', $this->user('anggota@umkendari.ac.id')),
            route('announcements.index'),
            route('announcements.manage'),
            route('notifications.index', ['tampil' => 'belum-dibaca']),
            route('profile'),
            ...GrantCall::pluck('id')->flatMap(fn ($id) => [route('reports.index', ['pembukaan' => $id]), route('reports.minutes', $id), route('reports.decree', $id)]),
            ...TktInstrument::pluck('id')->map(fn ($id) => route('admin.tkt.show', $id)),
            ...GrantScheme::pluck('id')->map(fn ($id) => route('admin.schemes.rubric', $id)),
            ...GrantCall::pluck('id')->map(fn ($id) => route('decisions.show', $id)),
            ...$proposals->map(fn ($proposal) => route('proposals.show', $proposal)),
            ...$proposals->map(fn ($proposal) => route('admin.verifications.show', $proposal)),
            ...$proposals->where('status', ProposalStatus::Review)->map(fn ($proposal) => route('admin.reviews.show', $proposal)),
            ...$proposals->whereIn('status', [ProposalStatus::Ongoing, ProposalStatus::Completed])->flatMap(fn ($proposal) => [
                route('admin.implementation.show', $proposal),
                route('proposals.implementation', $proposal),
            ]),
        ]);
    }

    public function test_super_admin_and_pimpinan_pages_render(): void
    {
        $this->assertPagesWork($this->user('admin@umkendari.ac.id'), [
            route('admin.users'), route('admin.dashboard'), route('admin.roles'), route('admin.settings'),
            route('announcements.index'), route('announcements.manage'),
        ]);

        $this->assertPagesWork($this->user('pimpinan@umkendari.ac.id'), [
            route('dashboard'),
            route('decisions.index'),
            ...GrantCall::pluck('id')->map(fn ($id) => route('decisions.show', $id)),
            route('reports.index'),
            ...Proposal::where('status', '!=', ProposalStatus::Draft)->get()->map(fn ($proposal) => route('proposals.show', $proposal)),
        ]);
    }

    public function test_auditor_pages_render(): void
    {
        $this->assertPagesWork($this->user('auditor@umkendari.ac.id'), [
            route('dashboard'),
            route('reports.index'),
            route('audit.index'),
            route('audit.index', ['kategori' => 'decision']),
            route('tkt.map'),
            route('research.index'),
            ...Proposal::where('status', '!=', ProposalStatus::Draft)->get()->map(fn ($proposal) => route('proposals.show', $proposal)),
        ]);
    }

    public function test_dosen_pages_render(): void
    {
        $dosen = $this->user('dosen@umkendari.ac.id');
        $draft = $dosen->ledProposals()->firstOrFail();

        $this->assertPagesWork($dosen, [
            route('dashboard'),
            route('grants.open'),
            route('announcements.index'),
            route('proposals.index'),
            route('implementation.index'),
            route('tkt.mine'),
            route('research.profile'),
            route('help.index'),
            route('proposals.show', $draft),
            route('proposals.tkt', $draft),
            route('profile'),
            ...collect(['identitas', 'tim', 'substansi', 'rab', 'tkt', 'dokumen', 'ajukan'])
                ->map(fn ($step) => route('proposals.edit', ['proposal' => $draft, 'step' => $step])),
        ]);

        $running = $this->user('dosen4@umkendari.ac.id');
        $this->assertPagesWork($running, [
            route('dashboard'),
            route('tkt.mine'),
            route('implementation.index'),
            ...$running->ledProposals->flatMap(fn ($proposal) => [route('proposals.show', $proposal), route('proposals.implementation', $proposal)]),
        ]);

        $anggota = $this->user('anggota@umkendari.ac.id');
        $this->assertPagesWork($anggota, [route('dashboard'), route('research.profile'), route('proposals.index'), route('proposals.show', $draft)]);
    }

    public function test_reviewer_and_validator_pages_render(): void
    {
        $reviewer = $this->user('reviewer@umkendari.ac.id');
        $this->assertPagesWork($reviewer, [
            route('reviews.index'),
            route('monitoring.index'),
            ...MonitoringVisit::where('evaluator_id', $reviewer->id)->get()->flatMap(fn ($visit) => [route('monitoring.show', $visit), route('proposals.show', $visit->proposal_id)]),
            ...ReviewAssignment::where('reviewer_id', $reviewer->id)->pluck('id')->map(fn ($id) => route('reviews.show', $id)),
        ]);

        $validator = $this->user('validator@umkendari.ac.id');
        $this->assertPagesWork($validator, [
            route('tkt.validations'),
            ...TktAssessment::where('validator_id', $validator->id)->pluck('id')->map(fn ($id) => route('tkt.validations.show', $id)),
        ]);
    }
}
