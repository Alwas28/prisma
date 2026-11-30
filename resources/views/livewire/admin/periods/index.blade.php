<?php

use App\Livewire\Forms\GrantPeriodForm;
use App\Models\GrantPeriod;
use App\Support\Audit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Periode Hibah', 'subtitle' => 'Program Hibah'])] #[Title('Periode Hibah')] class extends Component
{
    use WithPagination;

    public GrantPeriodForm $form;

    public bool $showForm = false;

    public ?int $deletingId = null;

    public bool $showDelete = false;

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function create(): void
    {
        $this->form->reset();
        $nextYear = (GrantPeriod::max('year') ?? now()->year - 1) + 1;
        $this->form->year = (string) $nextYear;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $periodId): void
    {
        $this->resetValidation();
        $this->form->setPeriod(GrantPeriod::findOrFail($periodId));
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-grant-program');

        $isNew = $this->form->period === null;
        $period = $this->form->save();

        Audit::log($isNew ? 'program.period_created' : 'program.period_updated', $period, ($isNew ? 'Membuat ' : 'Mengubah ').$period->name);
        $this->showForm = false;
        $this->dispatch('toast', type: 'success', message: $isNew
            ? "{$period->name} berhasil ditambahkan."
            : "{$period->name} berhasil diperbarui.");
    }

    public function confirmDelete(int $periodId): void
    {
        $this->deletingId = $periodId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        $this->authorize('manage-grant-program');

        $period = GrantPeriod::withCount('calls')->findOrFail($this->deletingId);
        $this->showDelete = false;

        if ($period->calls_count > 0) {
            $this->dispatch('toast', type: 'error', message: "{$period->name} masih memiliki pembukaan hibah sehingga tidak dapat dihapus.");

            return;
        }

        Audit::log('program.period_deleted', null, "Menghapus {$period->name}", ['id' => $period->id]);
        $period->delete();
        $this->deletingId = null;
        $this->dispatch('toast', type: 'success', message: 'Periode berhasil dihapus.');
    }

    public function with(): array
    {
        return [
            'periods' => GrantPeriod::query()
                ->withCount('calls')
                ->orderByDesc('year')
                ->paginate(12),
            'currentYear' => now()->year,
            'deleting' => $this->deletingId ? GrantPeriod::find($this->deletingId) : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-header">
            <div>
                <div class="card-title"><i class="fa-solid fa-calendar-days a-text"></i>Daftar Periode</div>
                <div style="font-size:12px;color:var(--muted);margin-top:2px">
                    Periode adalah tahun anggaran hibah. Jadwal tahapan diatur di
                    <a href="{{ route('admin.calls') }}" wire:navigate class="link">Pembukaan Hibah</a>.
                </div>
            </div>
            <button type="button" class="btn btn-primary" wire:click="create">
                <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Tambah Periode</span>
            </button>
        </div>

        @if ($periods->isEmpty())
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-calendar-plus"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada periode</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">Tambahkan periode, misalnya Periode {{ $currentYear }}.</p>
            </div>
        @else
            <div class="card-body grid gap-4" style="grid-template-columns:repeat(auto-fill,minmax(250px,1fr))">
                @foreach ($periods as $period)
                    <div wire:key="period-{{ $period->id }}" class="period-card {{ $period->year === $currentYear ? 'is-current' : '' }}">
                        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px">
                            <div>
                                <div style="font-size:11px;color:var(--muted);font-weight:600;letter-spacing:.6px;text-transform:uppercase">Periode</div>
                                <div style="font-size:30px;font-weight:700;letter-spacing:-.8px;line-height:1.1">{{ $period->year }}</div>
                            </div>
                            @if ($period->year === $currentYear)
                                <span class="badge badge-accent"><i class="fa-solid fa-star" style="font-size:9px"></i>Tahun berjalan</span>
                            @elseif ($period->year < $currentYear)
                                <span class="badge badge-gray">Lampau</span>
                            @else
                                <span class="badge badge-blue">Mendatang</span>
                            @endif
                        </div>

                        <p style="font-size:12.5px;color:var(--sub);margin-top:8px;min-height:38px" class="line-clamp-2">
                            {{ $period->description ?? 'Tidak ada keterangan.' }}
                        </p>

                        <div style="display:flex;gap:8px;margin-top:12px">
                            <a href="{{ route('admin.calls', ['periode' => $period->id]) }}" wire:navigate class="period-stat">
                                <i class="fa-solid fa-door-open"></i>{{ $period->calls_count }} pembukaan
                            </a>
                        </div>

                        <div class="row-actions" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border)">
                            <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $period->id }})">
                                <i class="fa-solid fa-pen"></i>
                            </button>
                            <button type="button" class="row-btn danger" title="Hapus" wire:click="confirmDelete({{ $period->id }})">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{ $periods->links('partials.pagination') }}
    </div>

    <!-- ── Form tambah / ubah ── -->
    <x-form-modal model="showForm" icon="fa-calendar-days" max-width="440px"
        :title="$form->period ? 'Ubah Periode' : 'Tambah Periode'"
        subtitle="Satu periode untuk setiap tahun anggaran.">
        <form wire:submit="save" style="display:contents">
            <div class="modal-body">
                <div>
                    <x-input-label for="period-year" value="Tahun" />
                    <div class="f-input-icon">
                        <i class="fa-solid fa-calendar"></i>
                        <x-text-input wire:model="form.year" id="period-year" type="number" min="2000" max="2100" />
                    </div>
                    <div class="f-hint">Nama periode otomatis: “Periode <span x-text="$wire.form.year || 'YYYY'"></span>”.</div>
                    <x-input-error :messages="$errors->get('form.year')" />
                </div>

                <div>
                    <x-input-label for="period-description" value="Keterangan (opsional)" />
                    <textarea wire:model="form.description" id="period-description" rows="3" class="f-input" style="resize:vertical"
                        placeholder="Mis. Tahun anggaran hibah internal LPPM {{ $form->year }}"></textarea>
                    <x-input-error :messages="$errors->get('form.description')" />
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
    <x-form-modal model="showDelete" icon="fa-trash" title="Hapus Periode" max-width="440px">
        <div class="modal-body">
            <p style="font-size:13.5px;color:var(--sub);line-height:1.6">
                Yakin ingin menghapus <strong style="color:var(--text)">{{ $deleting?->name }}</strong>?
                Periode yang masih memiliki pembukaan hibah tidak dapat dihapus.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" wire:click="$set('showDelete', false)">Batal</button>
            <button type="button" class="btn btn-danger" wire:click="delete"><i class="fa-solid fa-trash"></i>Hapus</button>
        </div>
    </x-form-modal>
</div>
