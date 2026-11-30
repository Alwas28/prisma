<?php

use App\Enums\OutputAchievement;
use App\Enums\OutputType;
use App\Enums\OutputValidationStatus;
use App\Models\Proposal;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public Proposal $proposal;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $type = 'artikel_jurnal';

    public string $title = '';

    public string $achievement = 'draf';

    public string $reference = '';

    public mixed $evidence = null;

    public function create(): void
    {
        $this->authorize('manageOutputs', $this->proposal);

        $this->reset('editingId', 'title', 'reference', 'evidence');
        $this->type = OutputType::JournalArticle->value;
        $this->achievement = OutputAchievement::Draft->value;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $outputId): void
    {
        $this->authorize('manageOutputs', $this->proposal);
        $output = $this->proposal->outputs()->findOrFail($outputId);
        abort_if($output->validation_status === OutputValidationStatus::Valid, 403);

        $this->editingId = $output->id;
        $this->type = $output->type->value;
        $this->title = $output->title;
        $this->achievement = $output->achievement->value;
        $this->reference = $output->reference ?? '';
        $this->evidence = null;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manageOutputs', $this->proposal);

        $validated = $this->validate([
            'type' => ['required', Rule::enum(OutputType::class)],
            'title' => ['required', 'string', 'max:500'],
            'achievement' => ['required', Rule::enum(OutputAchievement::class)],
            'reference' => ['nullable', 'string', 'max:255'],
            'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [], [
            'type' => 'jenis luaran',
            'title' => 'judul/nama luaran',
            'achievement' => 'status capaian',
            'reference' => 'tautan/nomor identitas',
            'evidence' => 'bukti',
        ]);

        $output = $this->editingId
            ? $this->proposal->outputs()->findOrFail($this->editingId)
            : $this->proposal->outputs()->make();

        abort_if($output->exists && $output->validation_status === OutputValidationStatus::Valid, 403);

        $output->fill([
            'type' => $validated['type'],
            'title' => $validated['title'],
            'achievement' => $validated['achievement'],
            'reference' => $validated['reference'] ?: null,
        ]);

        if ($this->evidence) {
            $old = $output->evidence_path;
            $extension = strtolower($this->evidence->getClientOriginalExtension() ?: 'pdf');
            $output->evidence_path = $this->evidence->storeAs("outputs/{$this->proposal->id}", Str::random(16).".{$extension}", 'local');
            $output->evidence_name = $this->evidence->getClientOriginalName();
            if ($old) {
                Storage::disk('local')->delete($old);
            }
        }

        // Perubahan luaran memerlukan validasi ulang.
        $output->forceFill(['validation_status' => OutputValidationStatus::Pending, 'validation_note' => null, 'validated_by' => null, 'validated_at' => null]);
        $output->save();

        Audit::log('implementation.output_saved', $this->proposal, "Menyimpan luaran \"{$output->title}\"");

        $this->showForm = false;
        $this->reset('evidence');
        $this->dispatch('implementation-updated');
        $this->dispatch('toast', type: 'success', message: 'Luaran tersimpan.');
    }

    public function delete(int $outputId): void
    {
        $this->authorize('manageOutputs', $this->proposal);
        $output = $this->proposal->outputs()->findOrFail($outputId);
        abort_if($output->validation_status === OutputValidationStatus::Valid, 403);

        if ($output->evidence_path) {
            Storage::disk('local')->delete($output->evidence_path);
        }
        Audit::log('implementation.output_deleted', $this->proposal, "Menghapus luaran \"{$output->title}\"");
        $output->delete();
        $this->dispatch('implementation-updated');
    }

    public function with(): array
    {
        return [
            'outputs' => $this->proposal->outputs()->get(),
            'canManage' => Auth::user()->can('manageOutputs', $this->proposal),
            'types' => OutputType::cases(),
            'achievements' => OutputAchievement::cases(),
        ];
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-box-archive a-text"></i>Luaran</div>
        @if ($canManage)
            <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px" wire:click="create"><i class="fa-solid fa-plus"></i>Tambah Luaran</button>
        @endif
    </div>
    <div style="overflow-x:auto">
        <table class="tbl">
            <thead>
                <tr><th>Luaran</th><th>Capaian</th><th>Bukti</th><th>Validasi LPPM</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($outputs as $output)
                    <tr wire:key="output-{{ $output->id }}">
                        <td class="td-main" style="min-width:220px">
                            <span class="badge badge-blue" style="margin-bottom:2px">{{ $output->type->label() }}</span>
                            <div>{{ $output->title }}</div>
                            @if ($output->reference)
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400;word-break:break-all">{{ $output->reference }}</div>
                            @endif
                        </td>
                        <td style="font-size:12.5px">{{ $output->achievement->label() }}</td>
                        <td>
                            @if ($output->evidence_path)
                                <a href="{{ route('implementation.files.output', [$proposal, $output]) }}" class="link" style="font-size:12.5px"><i class="fa-solid fa-paperclip"></i> Unduh</a>
                            @else
                                <span style="font-size:12px;color:var(--muted)">—</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $output->validation_status->badge() }}">{{ $output->validation_status->label() }}</span>
                            @if ($output->validation_note)
                                <div style="font-size:11.5px;color:var(--muted);max-width:220px">{{ $output->validation_note }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($canManage && $output->validation_status !== OutputValidationStatus::Valid)
                                <div class="row-actions">
                                    <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $output->id }})"><i class="fa-solid fa-pen"></i></button>
                                    <button type="button" class="row-btn danger" title="Hapus" wire:click="delete({{ $output->id }})" wire:confirm="Hapus luaran ini?"><i class="fa-solid fa-trash"></i></button>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center" style="padding:24px">Belum ada luaran yang dicatat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-form-modal model="showForm" icon="fa-box-archive" max-width="540px" :title="$editingId ? 'Ubah Luaran' : 'Tambah Luaran'"
        subtitle="Perubahan luaran memerlukan validasi ulang oleh LPPM.">
        <form wire:submit="save" style="display:contents">
            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="output-type" value="Jenis Luaran" />
                        <select wire:model="type" id="output-type" class="f-input">
                            @foreach ($types as $typeCase)
                                <option value="{{ $typeCase->value }}">{{ $typeCase->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('type')" />
                    </div>
                    <div>
                        <x-input-label for="output-achievement" value="Status Capaian" />
                        <select wire:model="achievement" id="output-achievement" class="f-input">
                            @foreach ($achievements as $achievementCase)
                                <option value="{{ $achievementCase->value }}">{{ $achievementCase->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('achievement')" />
                    </div>
                </div>
                <div>
                    <x-input-label for="output-title" value="Judul / Nama Luaran" />
                    <textarea wire:model="title" id="output-title" rows="2" class="f-input" style="resize:vertical"></textarea>
                    <x-input-error :messages="$errors->get('title')" />
                </div>
                <div>
                    <x-input-label for="output-reference" value="Tautan / DOI / Nomor HKI (opsional)" />
                    <x-text-input wire:model="reference" id="output-reference" />
                    <x-input-error :messages="$errors->get('reference')" />
                </div>
                <div>
                    <x-input-label for="output-evidence" value="Bukti (PDF/JPG/PNG, maks. 5 MB, opsional)" />
                    <input type="file" id="output-evidence" accept=".pdf,.jpg,.jpeg,.png" wire:model="evidence" class="f-input" style="padding:6px">
                    <x-input-error :messages="$errors->get('evidence')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showForm', false)">Batal</button>
                <x-primary-button wire:loading.attr="disabled" wire:target="save,evidence"><i class="fa-solid fa-check"></i>Simpan</x-primary-button>
            </div>
        </form>
    </x-form-modal>
</div>
