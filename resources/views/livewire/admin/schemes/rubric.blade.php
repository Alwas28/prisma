<?php

use App\Models\GrantScheme;
use App\Models\ReviewAssignment;
use App\Models\ReviewCriterion;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Rubrik Penilaian', 'subtitle' => 'Skema Hibah'])] #[Title('Rubrik Penilaian')] class extends Component
{
    public GrantScheme $scheme;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public string $weight = '';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function create(): void
    {
        $this->reset('editingId', 'name', 'description', 'weight');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $criterionId): void
    {
        $criterion = $this->scheme->criteria()->findOrFail($criterionId);

        $this->editingId = $criterion->id;
        $this->name = $criterion->name;
        $this->description = $criterion->description ?? '';
        $this->weight = (string) $criterion->weight;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-grant-program');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'weight' => ['required', 'integer', 'between:1,100'],
        ], [], ['name' => 'nama kriteria', 'description' => 'deskripsi', 'weight' => 'bobot']);

        $validated['description'] = $validated['description'] ?: null;

        if ($this->editingId) {
            $this->scheme->criteria()->findOrFail($this->editingId)->update($validated);
        } else {
            $this->scheme->criteria()->create([
                ...$validated,
                'position' => (int) $this->scheme->criteria()->max('position') + 1,
            ]);
        }

        Audit::log('program.rubric_updated', $this->scheme, "Menyimpan kriteria rubrik {$this->scheme->code}: {$validated['name']} ({$validated['weight']}%)");
        $this->showForm = false;
        $this->dispatch('toast', type: 'success', message: 'Kriteria tersimpan.');
    }

    public function delete(int $criterionId): void
    {
        $this->authorize('manage-grant-program');

        Audit::log('program.rubric_updated', $this->scheme, "Menghapus kriteria rubrik {$this->scheme->code}", ['kriteria_id' => $criterionId]);
        $this->scheme->criteria()->whereKey($criterionId)->delete();
    }

    public function move(int $criterionId, int $direction): void
    {
        $this->authorize('manage-grant-program');

        $criteria = $this->scheme->criteria()->get()->values();
        $index = $criteria->search(fn ($criterion) => $criterion->id === $criterionId);
        $target = $index + $direction;

        if ($index === false || $target < 0 || $target >= $criteria->count()) {
            return;
        }

        DB::transaction(function () use ($criteria, $index, $target) {
            $ordered = $criteria->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

            foreach ($ordered as $position => $criterion) {
                $criterion->update(['position' => $position + 1]);
            }
        });
    }

    /**
     * Isi rubrik dengan contoh bobot blueprint (menggantikan kriteria yang ada).
     */
    public function useBlueprintDefaults(): void
    {
        $this->authorize('manage-grant-program');

        DB::transaction(function () {
            $this->scheme->criteria()->delete();

            foreach (ReviewCriterion::BLUEPRINT_DEFAULTS as $position => $criterion) {
                $this->scheme->criteria()->create([...$criterion, 'position' => $position + 1]);
            }
        });

        Audit::log('program.rubric_updated', $this->scheme, "Mengisi rubrik {$this->scheme->code} dengan contoh bobot blueprint");
        $this->dispatch('toast', type: 'success', message: 'Rubrik diisi dengan contoh bobot blueprint.');
    }

    public function with(): array
    {
        $criteria = $this->scheme->criteria()->get();

        return [
            'criteria' => $criteria,
            'totalWeight' => $criteria->sum('weight'),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center">
            <div>
                <div style="display:flex;gap:8px;align-items:center">
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $scheme->code }}</code>
                    <span class="badge {{ $scheme->activity_type->badge() }}">{{ $scheme->activity_type->label() }}</span>
                </div>
                <div style="font-size:17px;font-weight:700;margin-top:4px">{{ $scheme->name }}</div>
            </div>
            <a href="{{ route('admin.schemes') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                <i class="fa-solid fa-arrow-left"></i>Daftar Skema
            </a>
        </div>
    </div>

    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-list-ol a-text"></i>Kriteria Penilaian Substansi</div>
            <div style="display:flex;gap:8px">
                <button type="button" class="btn btn-secondary" style="padding:7px 12px;font-size:12px" wire:click="useBlueprintDefaults"
                    wire:confirm="Ganti seluruh kriteria dengan contoh bobot blueprint?">
                    <i class="fa-solid fa-wand-magic-sparkles"></i><span class="hidden sm:inline">Contoh Blueprint</span>
                </button>
                <button type="button" class="btn btn-primary" style="padding:7px 12px;font-size:12px" wire:click="create">
                    <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Kriteria</span>
                </button>
            </div>
        </div>

        <div style="padding:14px 20px;border-bottom:1px solid var(--border)">
            <div style="display:flex;justify-content:space-between;font-size:13px">
                <span>Total bobot</span>
                <strong style="color:{{ $totalWeight === 100 ? '#059669' : '#dc2626' }}">{{ $totalWeight }}%</strong>
            </div>
            <div class="prog-bar" style="height:8px">
                <div class="prog-fill" style="width:{{ min(100, $totalWeight) }}%;{{ $totalWeight === 100 ? '' : 'background:#f59e0b' }}"></div>
            </div>
            @if ($totalWeight !== 100)
                <div class="f-error"><span><i class="fa-solid fa-circle-exclamation" style="font-size:10px;margin-right:4px"></i>Total bobot harus tepat 100% agar reviewer dapat menilai proposal skema ini.</span></div>
            @endif
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th style="width:40px">#</th>
                        <th>Kriteria</th>
                        <th style="text-align:right">Bobot</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($criteria as $criterion)
                        <tr wire:key="criterion-{{ $criterion->id }}">
                            <td>{{ $loop->iteration }}</td>
                            <td class="td-main">
                                {{ $criterion->name }}
                                @if ($criterion->description)
                                    <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $criterion->description }}</div>
                                @endif
                            </td>
                            <td style="text-align:right;font-weight:700;color:var(--text)">{{ $criterion->weight }}%</td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="row-btn" title="Naikkan" wire:click="move({{ $criterion->id }}, -1)" @disabled($loop->first)><i class="fa-solid fa-arrow-up"></i></button>
                                    <button type="button" class="row-btn" title="Turunkan" wire:click="move({{ $criterion->id }}, 1)" @disabled($loop->last)><i class="fa-solid fa-arrow-down"></i></button>
                                    <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $criterion->id }})"><i class="fa-solid fa-pen"></i></button>
                                    <button type="button" class="row-btn danger" title="Hapus" wire:click="delete({{ $criterion->id }})" wire:confirm="Hapus kriteria ini?"><i class="fa-solid fa-trash"></i></button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-list-ol"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada kriteria</div>
                                    <p style="font-size:13px;margin-top:4px">Tambahkan kriteria atau gunakan contoh bobot blueprint.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-body f-hint" style="margin-top:0">
            Skor tiap kriteria: {{ collect(ReviewAssignment::SCORE_SCALE)->map(fn ($label, $score) => "{$score} = {$label}")->implode(', ') }}.
            Nilai akhir = Σ skor × bobot (maks. {{ ReviewAssignment::maxTotal() }}). Perubahan rubrik tidak mengubah penilaian yang sudah tersimpan.
        </div>
    </div>

    <x-form-modal model="showForm" icon="fa-list-ol" max-width="500px" :title="$editingId ? 'Ubah Kriteria' : 'Tambah Kriteria'">
        <form wire:submit="save" style="display:contents">
            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div class="sm:col-span-3">
                        <x-input-label for="criterion-name" value="Nama Kriteria" />
                        <x-text-input wire:model="name" id="criterion-name" />
                        <x-input-error :messages="$errors->get('name')" />
                    </div>
                    <div>
                        <x-input-label for="criterion-weight" value="Bobot (%)" />
                        <x-text-input wire:model="weight" id="criterion-weight" type="number" min="1" max="100" />
                        <x-input-error :messages="$errors->get('weight')" />
                    </div>
                </div>
                <div>
                    <x-input-label for="criterion-description" value="Deskripsi / Panduan Penilaian (opsional)" />
                    <textarea wire:model="description" id="criterion-description" rows="3" class="f-input" style="resize:vertical"></textarea>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showForm', false)">Batal</button>
                <x-primary-button><i class="fa-solid fa-check"></i>Simpan</x-primary-button>
            </div>
        </form>
    </x-form-modal>
</div>
