<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\HelpArticle;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\HelpArticleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class HelpArticleTest extends TestCase
{
    use RefreshDatabase;

    public function test_articles_are_shown_according_to_role_and_publication(): void
    {
        $general = HelpArticle::factory()->create(['title' => 'Panduan Umum Semua Pengguna']);
        $forLecturers = HelpArticle::factory()->forRoles([Role::DOSEN])->create(['title' => 'Panduan Khusus Dosen']);
        $forReviewers = HelpArticle::factory()->forRoles([Role::REVIEWER])->create(['title' => 'Panduan Khusus Reviewer']);
        $draft = HelpArticle::factory()->draft()->create(['title' => 'Panduan Masih Draf']);

        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())
            ->get(route('help.index'))
            ->assertOk()
            ->assertSee($general->title)
            ->assertSee($forLecturers->title)
            ->assertDontSee($forReviewers->title)
            ->assertDontSee($draft->title);
        $this->get(route('help.show', $forLecturers))->assertOk()->assertSee($forLecturers->title);
        $this->get(route('help.show', $forReviewers))->assertNotFound();
        $this->get(route('help.show', $draft))->assertNotFound();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create())
            ->get(route('help.index'))
            ->assertSee($forReviewers->title)
            ->assertSee('Untuk: Reviewer');
        $this->get(route('help.show', $draft))->assertOk()->assertSee('Draf');
    }

    public function test_search_matches_body_and_highlights_safely(): void
    {
        HelpArticle::factory()->create([
            'title' => 'Mengunggah laporan kemajuan',
            'body' => "Unggah **laporan keuangan** bersama laporan kemajuan sebelum batas tahap.\n\n<script>alert('x')</script>",
        ]);
        HelpArticle::factory()->create(['title' => 'Mengisi TKT', 'body' => 'Isi indikator TKT dan unggah bukti.']);
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create());

        Volt::test('help.index')
            ->set('q', 'keuangan')
            ->assertSee('1 hasil')
            ->assertSee('Mengunggah laporan kemajuan')
            ->assertDontSee('Mengisi TKT')
            ->assertSeeHtml('<mark>keuangan</mark>')
            ->assertDontSeeHtml('<script>')
            ->set('q', '<b>x</b>')
            ->assertDontSeeHtml('<b>x</b>');
    }

    public function test_application_name_placeholder_follows_settings_and_stays_editable(): void
    {
        Setting::put(['app_name' => 'PRISMA & Riset']);
        Setting::applyApplicationName();
        $article = HelpArticle::factory()->create(['title' => 'Mengenal {aplikasi}', 'body' => 'Selamat datang di **{aplikasi}**.']);
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());

        $this->assertStringContainsString('<strong>PRISMA &amp; Riset</strong>', $article->bodyHtml()->toHtml());
        Volt::test('help.index')->set('q', 'prisma')->assertSee('1 hasil')->assertSee('Mengenal PRISMA & Riset')->assertDontSee('{aplikasi}');
        Volt::test('help.manage')->call('edit', $article->id)->assertSet('form.title', 'Mengenal {aplikasi}')->call('save')->assertHasNoErrors();
        $this->assertSame('Mengenal {aplikasi}', $article->fresh()->getRawOriginal('title'));
    }

    public function test_migration_replaces_old_name_in_stored_content(): void
    {
        Setting::put(['app_name' => 'PRISMA']);
        $article = HelpArticle::factory()->create(['title' => 'Mengenal SIMHIT', 'slug' => 'mengenal-simhit', 'body' => 'SIMHIT adalah sistem hibah.']);
        $announcement = Announcement::factory()->create(['body' => 'Isi proposal di SIMHIT.']);

        (require glob(database_path('migrations/*_replace_hardcoded_app_name_in_content.php'))[0])->up();

        $article->refresh();
        $this->assertSame(['Mengenal {aplikasi}', 'mengenal-aplikasi', '{aplikasi} adalah sistem hibah.'], [$article->getRawOriginal('title'), $article->slug, $article->body]);
        $this->assertSame('Isi proposal di PRISMA.', $announcement->fresh()->body);
    }

    public function test_markdown_is_rendered_without_raw_html_or_unsafe_links(): void
    {
        $article = HelpArticle::factory()->create([
            'body' => "## Langkah\n\n- satu\n\n[klik](javascript:alert(1)) <img src=x onerror=alert(1)>\n\n| A | B |\n|---|---|\n| 1 | 2 |",
        ]);

        $html = $article->bodyHtml()->toHtml();

        $this->assertStringContainsString('<h2>Langkah</h2>', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_help_managers_write_publish_and_delete_articles(): void
    {
        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create())->get(route('help.manage'))->assertForbidden();

        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();
        HelpArticle::factory()->create(['slug' => 'cara-unggah-laporan']);
        $this->actingAs($admin);

        Volt::test('help.manage')
            ->call('create')
            ->set('form.title', 'Cara unggah laporan')
            ->set('form.body', 'x')
            ->call('save')
            ->assertHasErrors('form.body')
            ->set('form.category', 'pelaksanaan')
            ->set('form.body', "## Langkah\n\n1. Buka Hibah Berjalan.")
            ->set('form.audience', [Role::DOSEN])
            ->set('form.is_published', false)
            ->set('preview', true)
            ->assertSeeHtml('<h2>Langkah</h2>')
            ->call('save')
            ->assertHasNoErrors();

        $article = HelpArticle::where('title', 'Cara unggah laporan')->sole();
        $this->assertSame(['cara-unggah-laporan-2', [Role::DOSEN], false, $admin->id], [$article->slug, $article->audience, $article->is_published, $article->updated_by]);

        Volt::test('help.manage')->call('togglePublished', $article->id);
        $this->assertTrue($article->fresh()->is_published);

        Volt::test('help.manage', ['editId' => (string) $article->id])->assertSet('form.title', 'Cara unggah laporan')->assertSet('showForm', true);

        Volt::test('help.manage')->call('confirmDelete', $article->id)->call('delete');
        $this->assertModelMissing($article);
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.help_deleted']);
    }

    public function test_default_guide_renders_for_each_role(): void
    {
        $this->seed(HelpArticleSeeder::class);
        $this->seed(HelpArticleSeeder::class);
        $this->assertSame(23, HelpArticle::count());

        foreach ([Role::DOSEN, Role::REVIEWER, Role::VALIDATOR_TKT, Role::ADMIN_LPPM, Role::PIMPINAN, Role::AUDITOR] as $role) {
            $user = User::factory()->withRole($role)->create();
            $this->actingAs($user)->get(route('help.index'))->assertOk()->assertSee('Mengenal SIMHIT');

            HelpArticle::query()->visibleTo($user)->get()->each(
                fn (HelpArticle $article) => $this->get(route('help.show', $article))->assertOk()
            );
        }
    }
}
