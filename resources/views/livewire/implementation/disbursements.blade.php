<?php

use App\Models\GrantDisbursement;
use App\Models\Proposal;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

/**
 * Pencairan dana per termin. Admin mencatat pencairan; tim pengusul melihat statusnya.
 */
new class extends Component
{
    public Proposal $proposal;

    public bool $showForm = false;

    public int $tranche = 1;

    public string $disbursed_on = '';

    public string $amount = '';

    public string $reference = '';

    public string $note = '';

    public function mount(): void
    {
        $this->authorize('view', $this->proposal);
    }

    public function open(int $tranche): void
    {
        $this->authorize('recordDisbursement', [$this->proposal, $tranche]);

        $item = $this->proposal->disbursementPlan()[$tranche];
        $this->tranche = $tranche;
        $this->disbursed_on = now()->toDateString();
        $this->amount = (string) (int) $item['planned'];
        $this->reference = '';
        $this->note = '';
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('recordDisbursement', [$this->proposal, $this->tranche]);

        $remaining = (float) $this->proposal->contract->amount - $this->proposal->disbursedTotal();
        $validated = $this->validate([
            'disbursed_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:1', 'max:'.$remaining],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'amount.max' => 'Jumlah melebihi sisa nilai kontrak (Rp '.number_format($remaining, 0, ',', '.').').',
            'disbursed_on.before_or_equal' => 'Tanggal pencairan tidak boleh di masa depan.',
        ], ['disbursed_on' => 'tanggal pencairan', 'amount' => 'jumlah', 'reference' => 'nomor bukti', 'note' => 'catatan']);

        $disbursement = $this->proposal->disbursements()->create([
            'tranche' => $this->tranche,
            'amount' => $validated['amount'],
            'disbursed_on' => $validated['disbursed_on'],
            'reference' => $validated['reference'] ?: null,
            'note' => $validated['note'] ?: null,
            'recorded_by' => Auth::id(),
        ]);

        Audit::log('implementation.disbursed', $this->proposal, "Mencatat pencairan Tahap {$this->tranche} {$this->proposal->code}", [
            'jumlah' => (float) $disbursement->amount,
            'tanggal' => $disbursement->disbursed_on->toDateString(),
            'bukti' => $disbursement->reference,
        ]);
        Notifier::disbursementRecorded($disbursement);

        $this->showForm = false;
        $this->proposal->unsetRelation('disbursements');
        $this->dispatch('toast', type: 'success', message: "Pencairan Tahap {$this->tranche} tercatat.");
    }

    public function cancel(int $disbursementId): void
    {
        abort_unless(Auth::user()->is_active && Auth::user()->isAdmin(), 403);

        $disbursement = $this->proposal->disbursements()->findOrFail($disbursementId);
        abort_if($disbursement->tranche === 1 && $this->proposal->disbursements()->where('tranche', 2)->exists(), 422);

        $disbursement->delete();
        Audit::log('implementation.disbursement_cancelled', $this->proposal, "Membatalkan catatan pencairan Tahap {$disbursement->tranche} {$this->proposal->code}", [
            'jumlah' => (float) $disbursement->amount,
        ]);

        $this->proposal->unsetRelation('disbursements');
        $this->dispatch('toast', type: 'success', message: 'Catatan pencairan dibatalkan.');
    }

    public function with(): array
    {
        $this->proposal->load(['contract', 'disbursements.recorder', 'reports', 'leader']);
        $plan = $this->proposal->disbursementPlan();

        return [
            'plan' => $plan,
            'isAdmin' => Auth::user()->isAdmin(),
            'contractAmount' => (float) ($this->proposal->contract?->amount ?? 0),
            'disbursedTotal' => $this->proposal->disbursedTotal(),
        ];
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-money-bill-transfer a-text"></i>Pencairan Dana</div>
        @if ($plan !== [])
            <span class="badge {{ $disbursedTotal >= $contractAmount && $contractAmount > 0 ? 'badge-green' : 'badge-gray' }}">
                Rp {{ number_format($disbursedTotal, 0, ',', '.') }} / Rp {{ number_format($contractAmount, 0, ',', '.') }}
            </span>
        @endif
    </div>

    @if ($plan === [])
        <div class="card-body" style="font-size:13px;color:var(--muted)">Rencana pencairan tersedia setelah kontrak dicatat.</div>
    @else
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Termin</th>
                        <th style="text-align:right">Rencana</th>
                        <th>Status</th>
                        @if ($isAdmin)
                            <th style="text-align:right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plan as $item)
                        <tr wire:key="tranche-{{ $item['tranche'] }}">
                            <td class="td-main">
                                {{ $item['label'] }} <span style="color:var(--muted);font-weight:400">({{ $item['percent'] }}%)</span>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">Syarat: {{ $item['requirement'] }}</div>
                            </td>
                            <td style="text-align:right;white-space:nowrap">Rp {{ number_format($item['planned'], 0, ',', '.') }}</td>
                            <td style="font-size:12.5px;min-width:200px">
                                @if ($item['record'])
                                    <span class="badge badge-green"><i class="fa-solid fa-check" style="font-size:9px"></i>Dicairkan {{ $item['record']->disbursed_on->translatedFormat('d M Y') }}</span>
                                    <div style="margin-top:3px">Rp {{ number_format((float) $item['record']->amount, 0, ',', '.') }}{{ $item['record']->reference ? ' · '.$item['record']->reference : '' }}</div>
                                    @if ($item['record']->note)
                                        <div style="font-size:11.5px;color:var(--muted)">{{ $item['record']->note }}</div>
                                    @endif
                                @elseif ($item['eligible'])
                                    <span class="badge badge-blue">Siap dicairkan</span>
                                @else
                                    <span class="badge badge-gray">Menunggu syarat</span>
                                    <div style="font-size:11.5px;color:var(--muted)">{{ $item['issue'] }}</div>
                                @endif
                            </td>
                            @if ($isAdmin)
                                <td style="text-align:right;white-space:nowrap">
                                    @can('recordDisbursement', [$proposal, $item['tranche']])
                                        <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px" wire:click="open({{ $item['tranche'] }})">
                                            <i class="fa-solid fa-money-bill-transfer"></i>Catat Pencairan
                                        </button>
                                    @endcan
                                    @if ($item['record'] && ! ($item['tranche'] === 1 && ($plan[2]['record'] ?? null)))
                                        <button type="button" class="row-btn" title="Batalkan catatan" wire:click="cancel({{ $item['record']->id }})"
                                            wire:confirm="Batalkan catatan pencairan {{ $item['label'] }}? Gunakan hanya untuk koreksi salah input.">
                                            <i class="fa-solid fa-rotate-left"></i>
                                        </button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <x-form-modal model="showForm" title="Catat Pencairan Dana" :subtitle="'Tahap '.$tranche.' · '.$proposal->code" icon="fa-money-bill-transfer" maxWidth="520px">
        <form wire:submit="save">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="disbursed-on" value="Tanggal Pencairan" />
                        <x-text-input wire:model="disbursed_on" id="disbursed-on" type="date" />
                        <x-input-error :messages="$errors->get('disbursed_on')" />
                    </div>
                    <div>
                        <x-input-label for="disbursed-amount" value="Jumlah (Rp)" />
                        <x-text-input wire:model="amount" id="disbursed-amount" type="number" min="1" step="1000" />
                        <x-input-error :messages="$errors->get('amount')" />
                    </div>
                </div>
                <div>
                    <x-input-label for="disbursed-reference" value="Nomor Bukti / SP2D (opsional)" />
                    <x-text-input wire:model="reference" id="disbursed-reference" />
                    <x-input-error :messages="$errors->get('reference')" />
                </div>
                <div>
                    <x-input-label for="disbursed-note" value="Catatan (opsional)" />
                    <textarea wire:model="note" id="disbursed-note" rows="2" class="f-input" style="resize:vertical;width:100%"></textarea>
                    <x-input-error :messages="$errors->get('note')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Simpan</button>
            </div>
        </form>
    </x-form-modal>
</div>
