<?php

use App\Enums\MonitoringMethod;
use App\Enums\MonitoringStatus;
use App\Models\MonitoringVisit;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

/**
 * Jadwal monitoring & evaluasi satu hibah. Admin menjadwalkan, evaluator mengisi hasil,
 * ketua pengusul menindaklanjuti rekomendasi. $onlyVisitId membatasi tampilan ke satu jadwal (halaman evaluator).
 */
new class extends Component
{
    public Proposal $proposal;

    public ?int $onlyVisitId = null;

    public bool $showSchedule = false;

    public ?int $editingId = null;

    public string $scheduled_at = '';

    public string $method = 'kunjungan';

    public string $location = '';

    public string $evaluator_id = '';

    public bool $showResult = false;

    public ?int $recordingId = null;

    public string $target_fit = 'sesuai';

    public string $findings = '';

    public string $recommendation = '';

    public bool $showCancel = false;

    public ?int $cancellingId = null;

    public string $cancel_reason = '';

    /**
     * @var array<int|string, string> [visit_id => tindak lanjut]
     */
    public array $followUps = [];

    public function mount(): void
    {
        $visit = $this->onlyVisitId ? MonitoringVisit::findOrFail($this->onlyVisitId) : null;
        abort_if($visit && $visit->proposal_id !== $this->proposal->id, 404);
        $visit ? $this->authorize('view', $visit) : $this->authorize('view', $this->proposal);
    }

    // ── Penjadwalan (admin) ─────────────────────────────────────

    public function create(): void
    {
        $this->authorize('scheduleMonitoring', $this->proposal);
        $this->reset('editingId', 'location', 'evaluator_id');
        $this->scheduled_at = now()->addWeek()->setTime(9, 0)->format('Y-m-d\TH:i');
        $this->method = MonitoringMethod::SiteVisit->value;
        $this->resetValidation();
        $this->showSchedule = true;
    }

    public function edit(int $visitId): void
    {
        $visit = $this->visit($visitId);
        $this->authorize('update', $visit);

        $this->editingId = $visit->id;
        $this->scheduled_at = $visit->scheduled_at->format('Y-m-d\TH:i');
        $this->method = $visit->method->value;
        $this->location = $visit->location ?? '';
        $this->evaluator_id = (string) ($visit->evaluator_id ?? '');
        $this->resetValidation();
        $this->showSchedule = true;
    }

    public function saveSchedule(): void
    {
        $visit = $this->editingId ? $this->visit($this->editingId) : null;
        $visit ? $this->authorize('update', $visit) : $this->authorize('scheduleMonitoring', $this->proposal);

        $validated = $this->validate([
            'scheduled_at' => $visit ? ['required', 'date'] : ['required', 'date', 'after_or_equal:today'],
            'method' => ['required', Rule::enum(MonitoringMethod::class)],
            'location' => ['nullable', 'string', 'max:255'],
            'evaluator_id' => ['required', 'integer', Rule::in($this->evaluatorQuery()->pluck('id')->all())],
        ], [
            'evaluator_id.in' => 'Evaluator harus Admin LPPM atau Reviewer aktif yang bukan anggota tim pengusul.',
            'scheduled_at.after_or_equal' => 'Jadwal tidak boleh sebelum hari ini.',
        ], ['scheduled_at' => 'jadwal', 'method' => 'metode', 'location' => 'lokasi/tautan', 'evaluator_id' => 'evaluator']);

        $attributes = [
            'scheduled_at' => Carbon::parse($validated['scheduled_at']),
            'method' => $validated['method'],
            'location' => $validated['location'] ?: null,
            'evaluator_id' => (int) $validated['evaluator_id'],
        ];

        if ($visit) {
            $visit->update($attributes);
        } else {
            $visit = $this->proposal->monitoringVisits()->create([...$attributes, 'created_by' => Auth::id()]);
        }

        Audit::log($this->editingId ? 'implementation.monitoring_rescheduled' : 'implementation.monitoring_scheduled', $this->proposal,
            ($this->editingId ? 'Mengubah' : 'Menjadwalkan')." monev {$this->proposal->code} pada {$visit->scheduled_at->format('Y-m-d H:i')}", [
                'evaluator' => $visit->evaluator?->name,
                'metode' => $visit->method->label(),
            ]);
        Notifier::monitoringScheduled($visit->load('evaluator', 'proposal'), rescheduled: (bool) $this->editingId);

        $this->showSchedule = false;
        $this->dispatch('toast', type: 'success', message: 'Jadwal monev tersimpan dan diberitahukan kepada tim serta evaluator.');
    }

    public function confirmCancel(int $visitId): void
    {
        $this->authorize('update', $this->visit($visitId));
        $this->cancellingId = $visitId;
        $this->cancel_reason = '';
        $this->resetValidation();
        $this->showCancel = true;
    }

    public function cancel(): void
    {
        $visit = $this->visit($this->cancellingId);
        $this->authorize('update', $visit);
        $this->validate(['cancel_reason' => ['required', 'string', 'max:500']], [], ['cancel_reason' => 'alasan']);

        $visit->update(['status' => MonitoringStatus::Cancelled, 'cancel_reason' => $this->cancel_reason]);
        Audit::log('implementation.monitoring_cancelled', $this->proposal, "Membatalkan jadwal monev {$this->proposal->code}", ['alasan' => $this->cancel_reason]);
        Notifier::monitoringCancelled($visit->load('evaluator', 'proposal'));

        $this->showCancel = false;
        $this->dispatch('toast', type: 'success', message: 'Jadwal monev dibatalkan.');
    }

    // ── Hasil (evaluator/admin) ─────────────────────────────────

    public function openResult(int $visitId): void
    {
        $this->authorize('record', $this->visit($visitId));
        $this->recordingId = $visitId;
        $this->target_fit = 'sesuai';
        $this->findings = '';
        $this->recommendation = '';
        $this->resetValidation();
        $this->showResult = true;
    }

    public function saveResult(): void
    {
        $visit = $this->visit($this->recordingId);
        $this->authorize('record', $visit);

        $validated = $this->validate([
            'target_fit' => ['required', Rule::in(array_keys(MonitoringVisit::TARGET_FIT))],
            'findings' => ['required', 'string', 'max:5000'],
            'recommendation' => [$this->target_fit === 'sesuai' ? 'nullable' : 'required', 'string', 'max:5000'],
        ], [
            'recommendation.required' => 'Rekomendasi tindak lanjut wajib diisi bila capaian belum sesuai target.',
        ], ['target_fit' => 'kesesuaian target', 'findings' => 'catatan evaluator', 'recommendation' => 'rekomendasi']);

        $visit->update([
            'status' => MonitoringStatus::Completed,
            'target_fit' => $validated['target_fit'],
            'findings' => $validated['findings'],
            'recommendation' => trim($validated['recommendation'] ?? '') ?: null,
            'completed_at' => now(),
        ]);

        Audit::log('implementation.monitoring_completed', $this->proposal, "Mengisi hasil monev {$this->proposal->code}: {$visit->targetFitLabel()}", [
            'catatan' => $visit->findings,
            'rekomendasi' => $visit->recommendation,
        ]);
        Notifier::monitoringCompleted($visit->load('proposal'));

        $this->showResult = false;
        $this->dispatch('toast', type: 'success', message: 'Hasil monev tersimpan.');
    }

    // ── Tindak lanjut (ketua) ───────────────────────────────────

    public function submitFollowUp(int $visitId): void
    {
        $visit = $this->visit($visitId);
        $this->authorize('followUp', $visit);

        $this->validate(["followUps.{$visitId}" => ['required', 'string', 'min:10', 'max:5000']], [], ["followUps.{$visitId}" => 'tindak lanjut']);

        $visit->update(['follow_up' => trim($this->followUps[$visitId]), 'followed_up_at' => now()]);
        Audit::log('implementation.monitoring_followed_up', $this->proposal, "Menanggapi rekomendasi monev {$this->proposal->code}");
        Notifier::monitoringFollowedUp($visit->load('evaluator', 'proposal.leader'));

        unset($this->followUps[$visitId]);
        $this->dispatch('toast', type: 'success', message: 'Tindak lanjut terkirim ke LPPM.');
    }

    protected function visit(?int $visitId): MonitoringVisit
    {
        abort_if($this->onlyVisitId && $visitId !== $this->onlyVisitId, 404);

        return $this->proposal->monitoringVisits()->findOrFail($visitId);
    }

    /**
     * Evaluator: Admin LPPM atau Reviewer aktif yang bukan anggota tim pengusul.
     */
    protected function evaluatorQuery()
    {
        $team = [$this->proposal->leader_id, ...$this->proposal->members()->pluck('user_id')];

        return User::query()
            ->where('is_active', true)
            ->whereNotIn('id', $team)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', [Role::ADMIN_LPPM, Role::REVIEWER]))
            ->orderBy('name');
    }

    public function with(): array
    {
        $user = Auth::user();

        return [
            'visits' => $this->proposal->monitoringVisits()
                ->with('evaluator')
                ->when($this->onlyVisitId, fn ($query) => $query->whereKey($this->onlyVisitId))
                ->get(),
            'canSchedule' => ! $this->onlyVisitId && $user->can('scheduleMonitoring', $this->proposal),
            'evaluators' => $this->showSchedule ? $this->evaluatorQuery()->with('roles')->get() : collect(),
            'methods' => MonitoringMethod::cases(),
            'targetFits' => MonitoringVisit::TARGET_FIT,
        ];
    }
}; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-calendar-check a-text"></i>Monitoring & Evaluasi</div>
        @if ($canSchedule)
            <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px" wire:click="create">
                <i class="fa-solid fa-plus"></i>Jadwalkan Monev
            </button>
        @endif
    </div>

    <div class="card-body" style="display:flex;flex-direction:column;gap:12px">
        @forelse ($visits as $visit)
            <div wire:key="visit-{{ $visit->id }}" style="border:1px solid var(--border);border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:8px">
                <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start">
                    <div class="min-w-0">
                        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                            <span class="badge {{ $visit->status->badge() }}">{{ $visit->status->label() }}</span>
                            @if ($visit->target_fit)
                                <span class="badge {{ $visit->target_fit === 'sesuai' ? 'badge-green' : ($visit->target_fit === 'sebagian' ? 'badge-amber' : 'badge-red') }}">{{ $visit->targetFitLabel() }}</span>
                            @endif
                        </div>
                        <div style="font-size:14px;font-weight:700;margin-top:6px">
                            <i class="fa-solid {{ $visit->method->icon() }} a-text" style="font-size:12px"></i>
                            {{ $visit->scheduled_at->translatedFormat('l, d F Y · H:i') }}
                        </div>
                        <div style="font-size:12px;color:var(--muted)">
                            {{ $visit->method->label() }}{{ $visit->location ? ' · '.$visit->location : '' }} · Evaluator: {{ $visit->evaluator?->name ?? '—' }}
                        </div>
                    </div>
                    <div class="row-actions">
                        @can('record', $visit)
                            <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px" wire:click="openResult({{ $visit->id }})">
                                <i class="fa-solid fa-clipboard-check"></i>Isi Hasil
                            </button>
                        @endcan
                        @if (! $onlyVisitId)
                            @can('update', $visit)
                                <button type="button" class="row-btn" title="Ubah jadwal" wire:click="edit({{ $visit->id }})"><i class="fa-solid fa-pen"></i></button>
                                <button type="button" class="row-btn" title="Batalkan" wire:click="confirmCancel({{ $visit->id }})"><i class="fa-solid fa-ban"></i></button>
                            @endcan
                        @endif
                    </div>
                </div>

                @if ($visit->status === MonitoringStatus::Cancelled && $visit->cancel_reason)
                    <div style="font-size:12.5px;color:var(--muted)">Dibatalkan: {{ $visit->cancel_reason }}</div>
                @endif

                @if ($visit->status === MonitoringStatus::Completed)
                    <div style="font-size:13px"><strong>Catatan evaluator:</strong> <span style="white-space:pre-line;color:var(--sub)">{{ $visit->findings }}</span></div>
                    @if ($visit->recommendation)
                        <div style="font-size:13px"><strong>Rekomendasi:</strong> <span style="white-space:pre-line;color:var(--sub)">{{ $visit->recommendation }}</span></div>
                    @endif
                    <div style="font-size:11.5px;color:var(--muted)">Dinilai {{ $visit->completed_at?->translatedFormat('d M Y H:i') }}</div>

                    @if ($visit->follow_up)
                        <div class="alert alert-info"><i class="fa-solid fa-reply" style="margin-top:2px"></i>
                            <span><strong>Tindak lanjut pengusul</strong> ({{ $visit->followed_up_at?->translatedFormat('d M Y') }}): <span style="white-space:pre-line">{{ $visit->follow_up }}</span></span>
                        </div>
                    @elseif ($visit->needsFollowUp())
                        @can('followUp', $visit)
                            <form wire:submit="submitFollowUp({{ $visit->id }})" style="display:flex;flex-direction:column;gap:6px">
                                <x-input-label for="follow-up-{{ $visit->id }}" value="Tindak Lanjut Rekomendasi" />
                                <textarea id="follow-up-{{ $visit->id }}" rows="3" class="f-input" style="resize:vertical;width:100%" wire:model="followUps.{{ $visit->id }}"
                                    placeholder="Jelaskan langkah yang sudah/akan dilakukan untuk menindaklanjuti rekomendasi."></textarea>
                                <x-input-error :messages="$errors->get('followUps.'.$visit->id)" />
                                <button type="submit" class="btn btn-primary" style="align-self:flex-end;padding:6px 12px;font-size:12px"><i class="fa-solid fa-paper-plane"></i>Kirim Tindak Lanjut</button>
                            </form>
                        @else
                            <div style="font-size:12px;color:#d97706"><i class="fa-solid fa-hourglass-half"></i> Menunggu tindak lanjut dari ketua pengusul.</div>
                        @endcan
                    @endif
                @endif
            </div>
        @empty
            <div style="font-size:13px;color:var(--muted)">Belum ada jadwal monev.</div>
        @endforelse
    </div>

    <x-form-modal model="showSchedule" :title="$editingId ? 'Ubah Jadwal Monev' : 'Jadwalkan Monev'" :subtitle="$proposal->code" icon="fa-calendar-check" maxWidth="540px">
        <form wire:submit="saveSchedule">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="monev-date" value="Tanggal & Jam" />
                        <input id="monev-date" type="datetime-local" class="f-input" style="width:100%" wire:model="scheduled_at">
                        <x-input-error :messages="$errors->get('scheduled_at')" />
                    </div>
                    <div>
                        <x-input-label for="monev-method" value="Metode" />
                        <select id="monev-method" class="f-input" style="width:100%" wire:model="method">
                            @foreach ($methods as $methodOption)
                                <option value="{{ $methodOption->value }}">{{ $methodOption->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <x-input-label for="monev-location" value="Lokasi / Tautan Rapat" />
                    <x-text-input wire:model="location" id="monev-location" placeholder="Mis. Lab Teknik Lt. 2 atau tautan Zoom" />
                    <x-input-error :messages="$errors->get('location')" />
                </div>
                <div>
                    <x-input-label for="monev-evaluator" value="Evaluator" />
                    <select id="monev-evaluator" class="f-input" style="width:100%" wire:model="evaluator_id">
                        <option value="">— Pilih evaluator —</option>
                        @foreach ($evaluators as $evaluator)
                            <option value="{{ $evaluator->id }}">{{ $evaluator->name }} ({{ $evaluator->roleLabel() }})</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('evaluator_id')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Simpan & Beritahukan</button>
            </div>
        </form>
    </x-form-modal>

    <x-form-modal model="showResult" title="Hasil Monev" :subtitle="$proposal->code" icon="fa-clipboard-check" maxWidth="560px">
        <form wire:submit="saveResult">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div>
                    <x-input-label value="Kesesuaian dengan Target" />
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        @foreach ($targetFits as $value => $label)
                            <label class="scheme-option"><input type="radio" class="f-check" style="border-radius:50%" value="{{ $value }}" wire:model.live="target_fit"><span style="font-size:12.5px;font-weight:600">{{ $label }}</span></label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('target_fit')" />
                </div>
                <div>
                    <x-input-label for="monev-findings" value="Catatan Evaluator" />
                    <textarea id="monev-findings" rows="4" class="f-input" style="resize:vertical;width:100%" wire:model="findings"></textarea>
                    <x-input-error :messages="$errors->get('findings')" />
                </div>
                <div>
                    <x-input-label for="monev-recommendation" :value="$target_fit === 'sesuai' ? 'Rekomendasi (opsional)' : 'Rekomendasi Tindak Lanjut'" />
                    <textarea id="monev-recommendation" rows="3" class="f-input" style="resize:vertical;width:100%" wire:model="recommendation"></textarea>
                    <x-input-error :messages="$errors->get('recommendation')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i>Simpan Hasil</button>
            </div>
        </form>
    </x-form-modal>

    <x-form-modal model="showCancel" title="Batalkan Jadwal Monev" icon="fa-ban" maxWidth="460px">
        <form wire:submit="cancel">
            <div class="modal-body">
                <x-input-label for="monev-cancel" value="Alasan Pembatalan" />
                <textarea id="monev-cancel" rows="3" class="f-input" style="resize:vertical;width:100%" wire:model="cancel_reason"></textarea>
                <x-input-error :messages="$errors->get('cancel_reason')" />
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Kembali</button>
                <button type="submit" class="btn btn-danger"><i class="fa-solid fa-ban"></i>Batalkan Jadwal</button>
            </div>
        </form>
    </x-form-modal>
</div>
