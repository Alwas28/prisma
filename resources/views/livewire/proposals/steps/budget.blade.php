<?php

use App\Enums\BudgetCategory;
use App\Models\Proposal;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component
{
    public Proposal $proposal;

    public ?int $editingId = null;

    public string $category = 'bahan';

    public string $description = '';

    public string $volume = '1';

    public string $unit = '';

    public string $unit_cost = '';

    public function edit(int $itemId): void
    {
        $item = $this->proposal->budgetItems()->findOrFail($itemId);

        $this->editingId = $item->id;
        $this->category = $item->category->value;
        $this->description = $item->description;
        $this->volume = rtrim(rtrim((string) $item->volume, '0'), '.');
        $this->unit = $item->unit;
        $this->unit_cost = (string) (int) $item->unit_cost;
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'description', 'volume', 'unit', 'unit_cost');
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize('update', $this->proposal);

        $validated = $this->validate([
            'category' => ['required', Rule::enum(BudgetCategory::class)],
            'description' => ['required', 'string', 'max:255'],
            'volume' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'unit' => ['required', 'string', 'max:30'],
            'unit_cost' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
        ], [], [
            'category' => 'kelompok biaya',
            'description' => 'uraian',
            'volume' => 'volume',
            'unit' => 'satuan',
            'unit_cost' => 'harga satuan',
        ]);

        if ($this->editingId) {
            $this->proposal->budgetItems()->findOrFail($this->editingId)->update($validated);
        } else {
            $this->proposal->budgetItems()->create($validated);
        }

        $this->cancelEdit();
        $this->dispatch('proposal-saved');
        $this->dispatch('toast', type: 'success', message: 'Komponen RAB tersimpan.');
    }

    public function delete(int $itemId): void
    {
        $this->authorize('update', $this->proposal);

        $this->proposal->budgetItems()->whereKey($itemId)->delete();

        if ($this->editingId === $itemId) {
            $this->cancelEdit();
        }

        $this->dispatch('proposal-saved');
    }

    public function with(): array
    {
        $this->proposal->load(['budgetItems', 'call.schemes']);
        $total = $this->proposal->budgetTotal();
        $limit = $this->proposal->budgetLimit();

        return [
            'groups' => $this->proposal->budgetItems->sortBy('id')->groupBy(fn ($item) => $item->category->value),
            'categories' => BudgetCategory::cases(),
            'total' => $total,
            'limit' => $limit,
            'percentage' => $limit ? min(100, $total / $limit * 100) : 0,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <!-- ── Total vs pagu ── -->
    <div class="card card-body">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:flex-end">
            <div>
                <div style="font-size:12px;color:var(--muted)">Total RAB</div>
                <div style="font-size:24px;font-weight:700;letter-spacing:-.5px;color:{{ $limit && $total > $limit ? '#dc2626' : 'var(--text)' }}">
                    Rp {{ number_format($total, 0, ',', '.') }}
                </div>
            </div>
            <div style="text-align:right">
                <div style="font-size:12px;color:var(--muted)">Pagu maksimal skema</div>
                <div style="font-size:15px;font-weight:600">{{ $limit ? 'Rp '.number_format($limit, 0, ',', '.') : '—' }}</div>
            </div>
        </div>
        <div class="prog-bar" style="height:8px;margin-top:12px">
            <div class="prog-fill" style="width:{{ $percentage }}%;{{ $limit && $total > $limit ? 'background:#ef4444' : '' }}"></div>
        </div>
        @if ($limit && $total > $limit)
            <div class="f-error"><span><i class="fa-solid fa-circle-exclamation" style="font-size:10px;margin-right:4px"></i>Total melebihi pagu sebesar Rp {{ number_format($total - $limit, 0, ',', '.') }}.</span></div>
        @elseif ($limit)
            <div class="f-hint">Sisa pagu Rp {{ number_format($limit - $total, 0, ',', '.') }}.</div>
        @endif
    </div>

    <!-- ── Daftar komponen ── -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-coins a-text"></i>Rencana Anggaran Biaya</div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Uraian</th>
                        <th style="text-align:right">Volume</th>
                        <th style="text-align:right">Harga Satuan</th>
                        <th style="text-align:right">Jumlah</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($groups as $categoryValue => $items)
                        <tr style="background:var(--surface2)">
                            <td colspan="5" style="font-size:11.5px;font-weight:700;color:var(--text);letter-spacing:.3px">
                                {{ BudgetCategory::from($categoryValue)->label() }}
                                <span style="float:right;font-weight:600">Rp {{ number_format($items->sum(fn ($item) => $item->total()), 0, ',', '.') }}</span>
                            </td>
                        </tr>
                        @foreach ($items as $item)
                            <tr wire:key="budget-{{ $item->id }}" @if ($editingId === $item->id) style="background:var(--ac-lt2)" @endif>
                                <td class="td-main">{{ $item->description }}</td>
                                <td style="text-align:right;white-space:nowrap">{{ rtrim(rtrim(number_format((float) $item->volume, 2, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                                <td style="text-align:right;white-space:nowrap">Rp {{ number_format((float) $item->unit_cost, 0, ',', '.') }}</td>
                                <td style="text-align:right;white-space:nowrap;font-weight:600;color:var(--text)">Rp {{ number_format($item->total(), 0, ',', '.') }}</td>
                                <td>
                                    <div class="row-actions">
                                        <button type="button" class="row-btn" title="Ubah" wire:click="edit({{ $item->id }})"><i class="fa-solid fa-pen"></i></button>
                                        <button type="button" class="row-btn danger" title="Hapus" wire:click="delete({{ $item->id }})"><i class="fa-solid fa-trash"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="5" class="text-center" style="padding:28px">Belum ada komponen biaya.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- ── Form komponen ── -->
        <form wire:submit="save" class="card-body flex flex-col gap-3" style="border-top:1px solid var(--border)">
            <div style="font-size:13px;font-weight:600">{{ $editingId ? 'Ubah Komponen' : 'Tambah Komponen' }}</div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <x-input-label for="budget-category" value="Kelompok Biaya" />
                    <select wire:model="category" id="budget-category" class="f-input">
                        @foreach ($categories as $categoryCase)
                            <option value="{{ $categoryCase->value }}">{{ $categoryCase->label() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('category')" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="budget-description" value="Uraian" />
                    <x-text-input wire:model="description" id="budget-description" placeholder="Mis. Kertas HVS A4" />
                    <x-input-error :messages="$errors->get('description')" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3"
                x-data="{ get subtotal() { return (parseFloat($wire.volume) || 0) * (parseFloat($wire.unit_cost) || 0) } }">
                <div>
                    <x-input-label for="budget-volume" value="Volume" />
                    <x-text-input wire:model.live.debounce.400ms="volume" id="budget-volume" type="number" min="0" step="0.01" />
                    <x-input-error :messages="$errors->get('volume')" />
                </div>
                <div>
                    <x-input-label for="budget-unit" value="Satuan" />
                    <x-text-input wire:model="unit" id="budget-unit" placeholder="rim, OH, paket, ..." />
                    <x-input-error :messages="$errors->get('unit')" />
                </div>
                <div>
                    <x-input-label for="budget-cost" value="Harga Satuan (Rp)" />
                    <x-text-input wire:model.live.debounce.400ms="unit_cost" id="budget-cost" type="number" min="0" step="100" />
                    <x-input-error :messages="$errors->get('unit_cost')" />
                </div>
                <div class="sm:col-span-3" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
                    <span style="font-size:13px;color:var(--sub)">
                        Jumlah: <strong style="color:var(--text)" x-text="'Rp ' + Math.round(subtotal).toLocaleString('id-ID')"></strong>
                    </span>
                    <div style="display:flex;gap:8px">
                        @if ($editingId)
                            <button type="button" class="btn btn-secondary" wire:click="cancelEdit">Batal</button>
                        @endif
                        <x-primary-button wire:loading.attr="disabled" wire:target="save">
                            <i class="fa-solid {{ $editingId ? 'fa-floppy-disk' : 'fa-plus' }}"></i>{{ $editingId ? 'Simpan Perubahan' : 'Tambah' }}
                        </x-primary-button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
