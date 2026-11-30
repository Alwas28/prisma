<?php

namespace Tests\Feature;

use App\Enums\ResearchDocumentType;
use App\Enums\ResearchRecordType;
use App\Models\ResearchRecord;
use App\Models\ResearchRecordDocument;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ResearchDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_attaches_replaces_and_removes_supporting_documents(): void
    {
        Storage::fake('local');
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $this->actingAs($dosen);

        $component = Volt::test('research.records', ['owner' => $dosen])
            ->call('create', 'penelitian')
            ->call('addDocument')
            ->assertSet('form.documents.0.type', ResearchDocumentType::Contract->value)
            ->set('form.title', 'Penelitian Lama Tanpa Data')
            ->set('form.year', '2018')
            ->set('form.role', 'ketua')
            ->set('form.funding_category', 'kemdiktisaintek')
            ->set('form.documents.0.file', UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'))
            ->call('save')
            ->assertHasErrors('form.documents.0.file')
            ->set('form.documents.0.file', UploadedFile::fake()->create('kontrak.pdf', 120, 'application/pdf'))
            ->set('form.documents.0.note', 'Kontrak No. 12/2018')
            ->call('addDocument')
            ->set('form.documents.1.type', ResearchDocumentType::Decree->value)
            ->set('form.documents.1.file', UploadedFile::fake()->create('sk.pdf', 80, 'application/pdf'))
            ->call('addDocument')
            ->call('save')
            ->assertHasNoErrors();

        $record = $dosen->researchRecords()->sole();
        $documents = $record->documents()->get();
        $this->assertSame([ResearchDocumentType::Contract, ResearchDocumentType::Decree], $documents->pluck('type')->all());
        $this->assertSame(['Kontrak/Perjanjian – Kontrak No. 12/2018', 'kontrak.pdf'], [$documents[0]->label(), $documents[0]->original_name]);
        $documents->each(fn ($document) => Storage::disk('local')->assertExists($document->path));

        // Ubah: hapus kontrak, tambah surat tugas.
        $component->call('edit', $record->id)
            ->call('toggleDocumentRemoval', $documents[0]->id)
            ->call('addDocument')
            ->set('form.documents.0.type', ResearchDocumentType::AssignmentLetter->value)
            ->set('form.documents.0.file', UploadedFile::fake()->create('surat-tugas.pdf', 40, 'application/pdf'))
            ->call('save')
            ->assertHasNoErrors();

        Storage::disk('local')->assertMissing($documents[0]->path);
        $this->assertSame([ResearchDocumentType::Decree, ResearchDocumentType::AssignmentLetter], $record->documents()->pluck('type')->all());

        $paths = $record->documents()->pluck('path');
        $component->call('confirmDelete', $record->id)->call('delete');
        $paths->each(fn ($path) => Storage::disk('local')->assertMissing($path));
        $this->assertSame(0, ResearchRecordDocument::count());
    }

    public function test_document_limit_and_ipr_default_type(): void
    {
        Storage::fake('local');
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $record = ResearchRecord::factory()->for($dosen)->ofType(ResearchRecordType::IntellectualProperty)->create(['ipr_kind' => 'hak_cipta', 'ipr_number' => 'EC1', 'ipr_status' => 'terdaftar']);
        ResearchRecordDocument::factory()->count(ResearchRecordDocument::MAX_PER_RECORD)->for($record, 'record')->create();
        $this->actingAs($dosen);

        Volt::test('research.records', ['owner' => $dosen])
            ->call('edit', $record->id)
            ->call('addDocument')
            ->assertSet('form.documents.0.type', ResearchDocumentType::Certificate->value)
            ->set('form.documents.0.file', UploadedFile::fake()->create('lagi.pdf', 10, 'application/pdf'))
            ->call('save')
            ->assertHasErrors('form.documents');
    }

    public function test_documents_are_private_to_owner_admin_and_report_viewers(): void
    {
        Storage::fake('local');
        $dosen = User::factory()->withRole(Role::DOSEN)->create();
        $record = ResearchRecord::factory()->for($dosen)->create(['title' => 'Artikel Berdokumen']);
        Storage::disk('local')->put('research-documents/sk.pdf', 'pdf');
        $document = $record->documents()->create(['type' => 'sk', 'path' => 'research-documents/sk.pdf', 'original_name' => 'SK Rektor.pdf', 'size' => 3]);
        ResearchRecord::factory()->for($dosen)->create(['title' => 'Artikel Tanpa Dokumen']);

        $this->get(route('research.documents.download', $document))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())->get(route('research.documents.download', $document))->assertForbidden();
        $this->actingAs($dosen)->get(route('research.documents.download', $document))->assertOk()->assertDownload('SK Rektor.pdf');

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        $this->get(route('research.documents.download', $document))->assertOk();
        Volt::test('admin.research-verifications.index')
            ->set('evidence', 'ada')
            ->assertSee('Artikel Berdokumen')
            ->assertDontSee('Artikel Tanpa Dokumen')
            ->set('evidence', 'tanpa')
            ->assertSee('Artikel Tanpa Dokumen');

        // Dokumen tidak pernah tampil di portal publik.
        auth()->logout();
        $this->get(route('directory.profile', $dosen))->assertOk()->assertSee('Artikel Berdokumen')->assertDontSee('SK Rektor.pdf');
    }
}
