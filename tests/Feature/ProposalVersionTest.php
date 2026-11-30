<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProposalVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_submission_keeps_a_budget_version_and_replaced_documents_are_archived(): void
    {
        Storage::fake('local');
        $leader = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = Proposal::factory()->inOpenCall()->complete()->create(['leader_id' => $leader->id]);
        $this->actingAs($leader);

        // Draft pertama: dokumen lama langsung dihapus, tidak diarsipkan.
        Volt::test('proposals.steps.documents', ['proposal' => $proposal])
            ->set('uploads.proposal', UploadedFile::fake()->create('proposal-awal.pdf', 200, 'application/pdf'));
        $this->assertSame(0, $proposal->documentVersions()->count());

        Volt::test('proposals.edit', ['proposal' => $proposal->fresh()])->call('submit')->assertHasNoErrors();
        $proposal->refresh();
        $this->assertSame(ProposalStatus::Submitted, $proposal->status);

        $first = $proposal->budgetVersions()->sole();
        $this->assertSame(1, $first->version);
        $this->assertSame('Pengajuan awal', $first->label);
        $this->assertEquals($proposal->budgetTotal(), (float) $first->total);

        // LPPM mengembalikan proposal; pengusul merevisi RAB dan mengganti dokumen.
        $proposal->forceFill(['status' => ProposalStatus::Returned])->save();
        $oldPath = $proposal->documents()->where('type', 'proposal')->value('path');

        Volt::test('proposals.steps.documents', ['proposal' => $proposal->fresh()])
            ->set('uploads.proposal', UploadedFile::fake()->create('proposal-revisi.pdf', 200, 'application/pdf'))
            ->assertHasNoErrors();

        $archived = $proposal->documentVersions()->sole();
        $this->assertSame($oldPath, $archived->path);
        $this->assertSame('proposal-awal.pdf', $archived->original_name);
        Storage::disk('local')->assertExists($oldPath);

        $proposal->budgetItems()->first()->update(['unit_cost' => 1_000]);
        Volt::test('proposals.edit', ['proposal' => $proposal->fresh()])->call('submit')->assertHasNoErrors();

        $versions = $proposal->budgetVersions()->get();
        $this->assertSame([2, 1], $versions->pluck('version')->all());
        $this->assertSame('Pengajuan ulang setelah perbaikan', $versions[0]->label);
        $this->assertSame(1, $versions[0]->changesFrom($versions[1])['changed']);

        $this->get(route('proposals.show', $proposal))
            ->assertOk()
            ->assertSee('Riwayat Versi')
            ->assertSee('proposal-awal.pdf');
        $this->get(route('proposals.documents.version', [$proposal, $archived]))->assertOk()->assertDownload('proposal-awal.pdf');

        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create())
            ->get(route('proposals.documents.version', [$proposal, $archived]))
            ->assertForbidden();
    }
}
