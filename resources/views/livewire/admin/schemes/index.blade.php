<?php

use App\Enums\ActivityType;
use App\Livewire\Forms\GrantSchemeForm;
use App\Models\GrantScheme;
use App\Support\Audit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Skema Hibah', 'subtitle' => 'Program Hibah'])] #[Title('Skema Hibah')] class extends Component
{
    use WithPagination;

    public GrantSchemeForm $form;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'jenis', except: '')]
    public string $type = '';

    public bool $showForm = false;

    public ?int $deletingId = null;

    public bool $showDelete = false;

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->form->reset();
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $schemeId): void
    {
        $this->resetValidation();
        $this->form->setScheme(GrantScheme::findOrFail($schemeId));
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-grant-program');

        $isNew = $this->form->scheme === null;
        $scheme = $this->form->save();

        Audit::log($isNew ? 'program.scheme_created' : 'program.scheme_updated', $scheme, ($isNew ? 'Membuat' : 'Mengubah')." skema {$scheme->code} — {$scheme->name}");
        $this->showForm = false;
        $this->dispatch('toast', type: 'success', message: $isNew
            ? "Skema \"{$scheme->name}\" berhasil ditambahkan."
            : "Skema \"{$scheme->name}\" berhasil diperbarui.");
    }

    public function toggleActive(int $schemeId): void
    {
        $this->authorize('manage-grant-program');

        $scheme = GrantScheme::findOrFail($schemeId);
        $scheme->update(['is_active' => ! $scheme->is_active]);
        Audit::log('program.scheme_status', $scheme, ($scheme->is_active ? 'Mengaktifkan' : 'Menonaktifkan')." skema {$scheme->code}");

        $this->dispatch('toast', type: 'success', message: "Skema \"{$scheme->name}\" ".($scheme->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    public function confirmDelete(int $schemeId): void
    {
        $this->deletingId = $schemeId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        $this->authorize('manage-grant-program');

        $scheme = GrantScheme::withCount('calls')->findOrFail($this->deletingId);
        $this->showDelete = false;

        if ($scheme->calls_count > 0) {
            $this->dispatch('toast', type: 'error', message: "Skema \"{$scheme->name}\" sudah dipakai pada pembukaan hibah. Nonaktifkan saja bila tidak dipakai lagi.");

            return;
        }

        Audit::log('program.scheme_deleted', null, "Menghapus skema {$scheme->code} — {$scheme->name}", ['id' => $scheme->id]);
        $scheme->delete();
        $this->deletingId = null;
        $this->dispatch('toast', type: 'success', message: 'Skema berhasil dihapus.');
    }

    public function with(): array
    {
        $schemes = GrantScheme::query()
            ->withCount('calls')
            ->withSum('criteria', 'weight')
            ->when($this->search, fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('code', 'like', "%{$this->search}%")))
            ->when($this->type, fn ($query) => $query->where('activity_type', $this->type))
            ->orderBy('activity_type')
            ->orderBy('code')
            ->paginate(10);

        return [
            'schemes' => $schemes,
            'types' => ActivityType::cases(),
            'deleting' => $this->deletingId ? GrantScheme::find($this->deletingId) : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-layer-group a-text"></i>Daftar Skema</div>
            <button type="button" class="btn btn-primary" wire:click="create">
                <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Tambah Skema</span>
            </button>
        </div>

        <div class="toolbar">
            <div class="f-input-icon" style="flex:1;min-width:200px;max-width:300px">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="f-input" style="width:100%" placeholder="Cari kode atau nama skema..." wire:model.live.debounce.300ms="search">
            </div>
            <select class="f-input" wire:model.live="type">
                <option value="">Semua jenis</option>
                @foreach ($types as $typeCase)
                    <option value="{{ $typeCase->value }}">{{ $typeCase->longLabel() }}</option>
                @endforeach
            </select>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Skema</th>
                        <th>Jenis</th>
                        <th>Dipakai</th>
                        <th>TKT</th>
                        <th>Status</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($schemes as $scheme)
                        <tr wire:key="scheme-{{ $scheme->id }}">
                            <td class="td-main">
                                <div style="display:flex;align-items:center;gap:10px">
                                    <code class="a-text" style="font-size:11.5px;font-weight:700;font-family:monospace;white-space:nowrap">{{ $scheme->code }}</code>
                                    <div class="min-w-0">
                                        <div style="white-space:nowrap">{{ $scheme->name }}</div>
                                        <div style="font-size:11.5px;color:var(--muted);font-weight:400;white-space:nowrap">
                                            {{ $scheme->duration_months }} bulan · maks. {{ $scheme->max_members }} anggota
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge {{ $scheme->activity_type->badge() }}">
                                    <i class="fa-solid {{ $scheme->activity_type->icon() }}" style="font-size:9px"></i>{{ $scheme->activity_type->label() }}
                                </span>
                            </td>
                            <td style="white-space:nowrap">{{ $scheme->calls_count }} pembukaan</td>
                            <td>
                                @if ($scheme->requires_tkt)
                                    <span class="badge badge-accent">Wajib</span>
                                @else
                                    <span class="badge badge-gray">Tidak</span>
                                @endif
                            </td>
                            <td>
                                <button type="button" wire:click="toggleActive({{ $scheme->id }})" title="Klik untuk mengubah status"
                                    class="badge {{ $scheme->is_active ? 'badge-green' : 'badge-red' }}" style="border:none;cursor:pointer">
                                    <i class="fa-solid {{ $scheme->is_active ? 'fa-check' : 'fa-xmark' }}" style="font-size:9px"></i>
                                    {{ $scheme->is_active ? 'Aktif' : 'Nonaktif' }}
                                </button>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('admin.schemes.rubric', $scheme) }}" wire:navigate class="row-btn" title="Rubrik penilaian ({{ $scheme->criteria_sum_weight ?? 0 }}%)"
                                        style="{{ (int) $scheme->criteria_sum_weight === 100 ? '' : 'color:#d97706;border-color:#f59e0b' }}">
                                        <i class="fa-solid fa-list-ol"></i>
                                    </a>
                                    <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $scheme->id }})">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <button type="button" class="row-btn danger" title="Hapus" wire:click="confirmDelete({{ $scheme->id }})">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-layer-group"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada skema</div>
                                    <p style="font-size:13px;margin-top:4px">
                                        @if ($search || $type)
                                            Tidak ada skema yang cocok dengan filter.
                                        @else
                                            Tambahkan skema hibah penelitian atau PkM.
                                        @endif
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $schemes->links('partials.pagination') }}
    </div>

    <!-- ── Form tambah / ubah ── -->
    <x-form-modal model="showForm" icon="fa-layer-group" max-width="680px"
        :title="$form->scheme ? 'Ubah Skema' : 'Tambah Skema'"
        subtitle="Skema dipakai lintas periode; pagu & kuota diatur saat pembukaan hibah.">
        <form wire:submit="save" style="display:contents">
            <div class="modal-body">
                <div>
                    <x-input-label for="scheme-type" value="Jenis Kegiatan" />
                    <select wire:model="form.activity_type" id="scheme-type" class="f-input">
                        @foreach ($types as $typeCase)
                            <option value="{{ $typeCase->value }}">{{ $typeCase->longLabel() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('form.activity_type')" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="scheme-code" value="Kode" />
                        <x-text-input wire:model="form.code" id="scheme-code" placeholder="PDP" style="text-transform:uppercase" />
                        <x-input-error :messages="$errors->get('form.code')" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="scheme-name" value="Nama Skema" />
                        <x-text-input wire:model="form.name" id="scheme-name" placeholder="Penelitian Dosen Pemula" />
                        <x-input-error :messages="$errors->get('form.name')" />
                    </div>
                </div>

                <div class="alert alert-info">
                    <i class="fa-solid fa-circle-info" style="margin-top:2px"></i>
                    <span>Pagu maksimal dan kuota judul diatur pada <strong>Pembukaan Hibah</strong> karena dapat berbeda setiap pembukaan.</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="scheme-duration" value="Durasi (bulan)" />
                        <x-text-input wire:model="form.duration_months" id="scheme-duration" type="number" min="1" max="60" />
                        <x-input-error :messages="$errors->get('form.duration_months')" />
                    </div>
                    <div>
                        <x-input-label for="scheme-members" value="Anggota Maksimal (selain ketua)" />
                        <x-text-input wire:model="form.max_members" id="scheme-members" type="number" min="0" max="20" />
                        <x-input-error :messages="$errors->get('form.max_members')" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="switch">
                        <span>
                            <span style="display:block;font-size:13px;font-weight:600">Wajib Pengukuran TKT</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted)">Pengusul mengisi TKT awal & target</span>
                        </span>
                        <input type="checkbox" wire:model="form.requires_tkt">
                        <span class="switch-track"></span>
                    </label>
                    <label class="switch">
                        <span>
                            <span style="display:block;font-size:13px;font-weight:600">Skema Aktif</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted)">Dapat dipilih saat pengajuan</span>
                        </span>
                        <input type="checkbox" wire:model="form.is_active">
                        <span class="switch-track"></span>
                    </label>
                </div>

                <div>
                    <x-input-label for="scheme-description" value="Deskripsi (opsional)" />
                    <textarea wire:model="form.description" id="scheme-description" rows="2" class="f-input" style="resize:vertical"
                        placeholder="Tujuan dan sasaran skema..."></textarea>
                    <x-input-error :messages="$errors->get('form.description')" />
                </div>

                <div>
                    <x-input-label for="scheme-requirements" value="Persyaratan (opsional)" />
                    <textarea wire:model="form.requirements" id="scheme-requirements" rows="4" class="f-input" style="resize:vertical"
                        placeholder="Satu persyaratan per baris..."></textarea>
                    <div class="f-hint">Tulis satu persyaratan per baris.</div>
                    <x-input-error :messages="$errors->get('form.requirements')" />
                </div>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showForm', false)">Batal</button>
                <x-primary-button wire:loading.attr="disabled" wire:target="save">
                    <i class="fa-solid fa-check" wire:loading.remove wire:target="save"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="save"></i>
                    Simpan
                </x-primary-button>
            </div>
        </form>
    </x-form-modal>

    <!-- ── Konfirmasi hapus ── -->
    <x-form-modal model="showDelete" icon="fa-trash" title="Hapus Skema" max-width="440px">
        <div class="modal-body">
            <p style="font-size:13.5px;color:var(--sub);line-height:1.6">
                Yakin ingin menghapus skema <strong style="color:var(--text)">{{ $deleting?->code }} — {{ $deleting?->name }}</strong>?
                Tindakan ini tidak dapat dibatalkan.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" wire:click="$set('showDelete', false)">Batal</button>
            <button type="button" class="btn btn-danger" wire:click="delete"><i class="fa-solid fa-trash"></i>Hapus</button>
        </div>
    </x-form-modal>
</div>
