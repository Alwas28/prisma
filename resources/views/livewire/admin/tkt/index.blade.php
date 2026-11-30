<?php

use App\Models\TktInstrument;
use App\Support\Audit;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Instrumen TKT', 'subtitle' => 'Program Hibah'])] #[Title('Instrumen TKT')] class extends Component
{
    public bool $showForm = false;

    public string $code = '';

    public string $name = '';

    public string $field = '';

    public string $passing_threshold = '80';

    public string $description = '';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function create(): void
    {
        $this->reset('code', 'name', 'field', 'description');
        $this->passing_threshold = '80';
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-grant-program');

        $this->code = strtoupper(trim($this->code));
        $validated = $this->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9\-]+$/', Rule::unique(TktInstrument::class)],
            'name' => ['required', 'string', 'max:255'],
            'field' => ['nullable', 'string', 'max:255'],
            'passing_threshold' => ['required', 'integer', 'between:50,100'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'code.unique' => 'Kode sudah dipakai. Gunakan "Buat Versi Baru" untuk instrumen yang sama.',
            'code.regex' => 'Kode hanya boleh berisi huruf kapital, angka, dan tanda hubung.',
        ], [
            'code' => 'kode',
            'name' => 'nama instrumen',
            'field' => 'bidang',
            'passing_threshold' => 'ambang batas',
        ]);

        $instrument = TktInstrument::create([...$validated, 'version' => 1, 'is_active' => false]);

        Audit::log('tkt.instrument_created', $instrument, "Membuat instrumen {$instrument->code} v{$instrument->version}");

        $this->redirectRoute('admin.tkt.show', $instrument, navigate: true);
    }

    public function activate(int $instrumentId): void
    {
        $this->authorize('manage-grant-program');

        $instrument = TktInstrument::withCount('indicators')->findOrFail($instrumentId);

        if ($instrument->indicators_count === 0) {
            $this->dispatch('toast', type: 'error', message: 'Instrumen belum memiliki indikator.');

            return;
        }

        $instrument->activate();
        Audit::log('tkt.instrument_activated', $instrument, "Mengaktifkan instrumen {$instrument->code} v{$instrument->version}");
        $this->dispatch('toast', type: 'success', message: "{$instrument->name} v{$instrument->version} diaktifkan.");
    }

    public function deactivate(int $instrumentId): void
    {
        $this->authorize('manage-grant-program');

        $instrument = TktInstrument::findOrFail($instrumentId);
        $instrument->update(['is_active' => false]);
        Audit::log('tkt.instrument_deactivated', $instrument, "Menonaktifkan instrumen {$instrument->code} v{$instrument->version}");
    }

    public function newVersion(int $instrumentId): void
    {
        $this->authorize('manage-grant-program');

        $copy = TktInstrument::with('indicators')->findOrFail($instrumentId)->createNewVersion();

        Audit::log('tkt.instrument_versioned', $copy, "Membuat versi baru instrumen {$copy->code} v{$copy->version}");

        $this->redirectRoute('admin.tkt.show', $copy, navigate: true);
    }

    public function delete(int $instrumentId): void
    {
        $this->authorize('manage-grant-program');

        $instrument = TktInstrument::findOrFail($instrumentId);

        if ($instrument->isLocked() || $instrument->is_active) {
            $this->dispatch('toast', type: 'error', message: 'Instrumen aktif atau yang sudah dipakai asesmen tidak dapat dihapus.');

            return;
        }

        Audit::log('tkt.instrument_deleted', null, "Menghapus instrumen {$instrument->code} v{$instrument->version}", ['id' => $instrument->id]);
        $instrument->delete();
        $this->dispatch('toast', type: 'success', message: 'Instrumen dihapus.');
    }

    public function with(): array
    {
        return [
            'groups' => TktInstrument::withCount(['indicators', 'assessments'])
                ->orderBy('code')
                ->orderByDesc('version')
                ->get()
                ->groupBy('code'),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="alert alert-info animate-fadeUp">
        <i class="fa-solid fa-circle-info" style="margin-top:2px"></i>
        <span>
            Instrumen menentukan indikator per level TKT dan ambang ketercapaian. Asesmen menyimpan versi instrumen yang dipakai,
            sehingga instrumen yang sudah digunakan terkunci — buat versi baru untuk mengubah indikator.
        </span>
    </div>

    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-gauge-high a-text"></i>Daftar Instrumen</div>
            <button type="button" class="btn btn-primary" wire:click="create">
                <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Instrumen Baru</span>
            </button>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Instrumen</th>
                        <th>Versi</th>
                        <th>Bidang</th>
                        <th>Indikator</th>
                        <th>Ambang</th>
                        <th>Status</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($groups as $code => $versions)
                        @foreach ($versions as $instrument)
                            <tr wire:key="instrument-{{ $instrument->id }}" @if (! $loop->first) style="opacity:.8" @endif>
                                <td class="td-main">
                                    @if ($loop->first)
                                        <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $code }}</code>
                                    @endif
                                    <div>{{ $instrument->name }}</div>
                                </td>
                                <td><span class="badge badge-gray">v{{ $instrument->version }}</span></td>
                                <td style="font-size:12.5px">{{ $instrument->field ?? '—' }}</td>
                                <td>{{ $instrument->indicators_count }}</td>
                                <td style="white-space:nowrap">
                                    {{ $instrument->passing_threshold }}%
                                    <div style="font-size:11px;color:var(--muted)">{{ $instrument->calculation_method->label() }}</div>
                                </td>
                                <td style="white-space:nowrap">
                                    @if ($instrument->is_active)
                                        <span class="badge badge-green"><i class="fa-solid fa-check" style="font-size:9px"></i>Aktif</span>
                                    @else
                                        <span class="badge badge-gray">Nonaktif</span>
                                    @endif
                                    @if ($instrument->assessments_count > 0)
                                        <span class="badge badge-amber" title="Dipakai {{ $instrument->assessments_count }} asesmen"><i class="fa-solid fa-lock" style="font-size:9px"></i>Terkunci</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="row-actions">
                                        <a href="{{ route('admin.tkt.show', $instrument) }}" wire:navigate class="row-btn" title="Kelola indikator"><i class="fa-solid fa-list-check"></i></a>
                                        @if ($instrument->is_active)
                                            <button type="button" class="row-btn" title="Nonaktifkan" wire:click="deactivate({{ $instrument->id }})"><i class="fa-solid fa-toggle-on"></i></button>
                                        @else
                                            <button type="button" class="row-btn" title="Aktifkan versi ini" wire:click="activate({{ $instrument->id }})"><i class="fa-solid fa-toggle-off"></i></button>
                                        @endif
                                        <button type="button" class="row-btn" title="Buat versi baru" wire:click="newVersion({{ $instrument->id }})"
                                            wire:confirm="Salin instrumen ini beserta indikatornya sebagai versi baru?"><i class="fa-solid fa-code-branch"></i></button>
                                        <button type="button" class="row-btn danger" title="Hapus" wire:click="delete({{ $instrument->id }})"
                                            wire:confirm="Hapus instrumen ini?"><i class="fa-solid fa-trash"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-gauge-high"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada instrumen TKT</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-form-modal model="showForm" icon="fa-gauge-high" title="Instrumen TKT Baru" max-width="520px"
        subtitle="Indikator per level ditambahkan setelah instrumen dibuat.">
        <form wire:submit="save" style="display:contents">
            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="tkt-code" value="Kode" />
                        <x-text-input wire:model="code" id="tkt-code" placeholder="TKT-TIK" style="text-transform:uppercase" />
                        <x-input-error :messages="$errors->get('code')" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="tkt-name" value="Nama Instrumen" />
                        <x-text-input wire:model="name" id="tkt-name" placeholder="Instrumen TKT Teknologi Informasi" />
                        <x-input-error :messages="$errors->get('name')" />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <x-input-label for="tkt-field" value="Bidang Teknologi" />
                        <x-text-input wire:model="field" id="tkt-field" placeholder="Mis. TIK, Pertanian, Kesehatan" />
                        <x-input-error :messages="$errors->get('field')" />
                    </div>
                    <div>
                        <x-input-label for="tkt-threshold" value="Ambang (%)" />
                        <x-text-input wire:model="passing_threshold" id="tkt-threshold" type="number" min="50" max="100" />
                        <x-input-error :messages="$errors->get('passing_threshold')" />
                    </div>
                </div>
                <div>
                    <x-input-label for="tkt-description" value="Keterangan (opsional)" />
                    <textarea wire:model="description" id="tkt-description" rows="2" class="f-input" style="resize:vertical"
                        placeholder="Sumber pedoman, cakupan bidang, dsb."></textarea>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showForm', false)">Batal</button>
                <x-primary-button><i class="fa-solid fa-arrow-right"></i>Buat & Isi Indikator</x-primary-button>
            </div>
        </form>
    </x-form-modal>
</div>
