<?php

use App\Enums\ProposalDocumentType;
use App\Models\Proposal;
use App\Models\ProposalDocument;
use App\Models\ProposalDocumentVersion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public Proposal $proposal;

    /**
     * Berkas yang sedang diunggah, diindeks dengan jenis dokumen.
     *
     * @var array<string, mixed>
     */
    public array $uploads = [];

    public function updatedUploads(mixed $file, string $type): void
    {
        $this->authorize('update', $this->proposal);

        $documentType = ProposalDocumentType::tryFrom($type);
        abort_unless($documentType, 404);

        $this->validate(
            ["uploads.{$type}" => ['required', 'file', 'mimes:pdf', 'max:'.$documentType->maxKilobytes()]],
            [],
            ["uploads.{$type}" => $documentType->label()],
        );

        $existing = $this->proposal->documents()->where('type', $type)->first();
        $path = $file->storeAs("proposals/{$this->proposal->id}", $type.'-'.Str::random(12).'.pdf', 'local');

        $this->proposal->documents()->updateOrCreate(['type' => $type], [
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        if ($existing) {
            $this->discard($existing);
        }

        unset($this->uploads[$type]);
        $this->dispatch('proposal-saved');
        $this->dispatch('toast', type: 'success', message: "{$documentType->label()} berhasil diunggah.");
    }

    public function remove(int $documentId): void
    {
        $this->authorize('update', $this->proposal);

        $document = $this->proposal->documents()->findOrFail($documentId);
        $this->discard($document);
        $document->delete();

        $this->dispatch('proposal-saved');
    }

    /**
     * Setelah proposal pernah diajukan, dokumen lama diarsipkan sebagai riwayat versi;
     * selama masih draft pertama, berkas lama langsung dihapus.
     */
    protected function discard(ProposalDocument $document): void
    {
        if ($this->proposal->submitted_at !== null) {
            ProposalDocumentVersion::archive($document, Auth::user());

            return;
        }

        Storage::disk('local')->delete($document->path);
    }

    public function with(): array
    {
        return [
            'types' => ProposalDocumentType::forScheme($this->proposal->scheme),
            'documents' => $this->proposal->documents()->get()->keyBy(fn ($document) => $document->type->value),
        ];
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-paperclip a-text"></i>Dokumen Proposal</div>
        <span style="font-size:12px;color:var(--muted)">Format PDF</span>
    </div>
    <div style="padding:8px 0">
        @foreach ($types as $type)
            @php($document = $documents->get($type->value))
            <div class="document-row" wire:key="doc-{{ $type->value }}">
                <div class="document-icon {{ $document ? 'is-uploaded' : '' }}">
                    <i class="fa-solid {{ $document ? 'fa-file-circle-check' : 'fa-file-arrow-up' }}"></i>
                </div>
                <div class="min-w-0" style="flex:1">
                    <div style="font-size:13.5px;font-weight:600">
                        {{ $type->label() }}
                        @if ($type->isRequiredFor($proposal->scheme))
                            <span style="color:#ef4444">*</span>
                        @endif
                    </div>
                    @if ($document)
                        <a href="{{ route('proposals.documents.download', [$proposal, $document]) }}" class="link truncate" style="display:block;font-size:12px;font-weight:500">
                            {{ $document->original_name }}
                        </a>
                        <div style="font-size:11.5px;color:var(--muted)">
                            {{ number_format($document->size / 1024, 0, ',', '.') }} KB · {{ $document->updated_at->translatedFormat('d M Y H:i') }}
                        </div>
                    @else
                        <div style="font-size:12px;color:var(--muted)">Belum diunggah · maks. {{ $type->maxKilobytes() / 1024 }} MB</div>
                    @endif
                    <x-input-error :messages="$errors->get('uploads.'.$type->value)" />
                    <div wire:loading wire:target="uploads.{{ $type->value }}" class="a-text" style="font-size:12px;margin-top:4px">
                        <i class="fa-solid fa-spinner fa-spin"></i> Mengunggah...
                    </div>
                </div>
                <div class="row-actions" style="flex-shrink:0">
                    <label class="btn btn-secondary" style="padding:6px 12px;font-size:12px;cursor:pointer">
                        <i class="fa-solid fa-upload"></i>{{ $document ? 'Ganti' : 'Unggah' }}
                        <input type="file" accept="application/pdf" class="sr-only" wire:model="uploads.{{ $type->value }}">
                    </label>
                    @if ($document)
                        <button type="button" class="row-btn danger" title="Hapus" wire:click="remove({{ $document->id }})"
                            wire:confirm="Hapus {{ $type->label() }}?">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
