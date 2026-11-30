<?php

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\ReviewRecommendation;
use App\Enums\TktAssessmentStage;
use App\Models\GrantCall;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\Role;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Lembar Penetapan', 'subtitle' => 'Penetapan & Pengumuman'])] #[Title('Lembar Penetapan')] class extends Component
{
    public GrantCall $call;

    public ?int $decidingId = null;

    public string $decision = 'approve';

    public string $amount = '';

    public string $note = '';

    public bool $showDecision = false;

    public bool $showPublish = false;

    public function mount(): void
    {
        $this->authorize('view-decisions');
    }

    protected function proposal(int $proposalId): Proposal
    {
        return $this->call->proposals()->with(['call.schemes', 'call.stages', 'reviewAssignments'])->findOrFail($proposalId);
    }

    public function openDecision(int $proposalId, string $decision): void
    {
        $proposal = $this->proposal($proposalId);
        $this->authorize('decide', $proposal);

        $this->decidingId = $proposal->id;
        $this->decision = $decision === 'reject' ? 'reject' : 'approve';
        $submitted = $proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted)->whereNotNull('recommended_amount');
        $suggested = $submitted->isNotEmpty()
            ? $submitted->avg(fn ($assignment) => (float) $assignment->recommended_amount)
            : min($proposal->budgetTotal(), (float) $proposal->budgetLimit());
        $this->amount = (string) (int) round($proposal->approved_amount !== null ? (float) $proposal->approved_amount : $suggested, -3);
        $this->note = $proposal->decision_note ?? '';
        $this->resetValidation();
        $this->showDecision = true;
    }

    public function decide(): void
    {
        $proposal = $this->proposal($this->decidingId);
        $this->authorize('decide', $proposal);

        if (! $proposal->reviewAssignments->contains('status', ReviewAssignmentStatus::Submitted)) {
            $this->addError('decision', 'Proposal belum memiliki penilaian reviewer yang selesai.');

            return;
        }

        $approve = $this->decision === 'approve';
        $budgetLimit = $proposal->budgetLimit();

        $this->validate([
            'decision' => ['required', 'in:approve,reject'],
            'amount' => $approve ? ['required', 'numeric', 'gt:0', ...($budgetLimit ? ['max:'.$budgetLimit] : [])] : ['nullable'],
            'note' => [$approve ? 'nullable' : 'required', 'string', 'max:2000'],
        ], [
            'amount.max' => 'Dana yang disetujui tidak boleh melebihi pagu skema.',
            'note.required' => 'Alasan penolakan wajib diisi.',
        ], ['amount' => 'dana disetujui', 'note' => 'catatan']);

        if ($approve && $proposal->status !== ProposalStatus::Approved) {
            $quota = $proposal->call->schemes->firstWhere('id', $proposal->grant_scheme_id)?->pivot->quota;
            $approvedInScheme = $this->call->proposals()
                ->where('grant_scheme_id', $proposal->grant_scheme_id)
                ->where('status', ProposalStatus::Approved)
                ->count();

            if ($quota !== null && $approvedInScheme >= $quota) {
                $this->addError('decision', "Kuota skema ini ({$quota} judul) sudah terpenuhi.");

                return;
            }
        }

        $proposal->forceFill([
            'status' => $approve ? ProposalStatus::Approved : ProposalStatus::Rejected,
            'approved_amount' => $approve ? $this->amount : null,
            'decision_note' => trim($this->note) ?: null,
            'decided_by' => Auth::id(),
            'decided_at' => now(),
        ])->save();

        Audit::log($approve ? 'decision.approved' : 'decision.rejected', $proposal, "{$proposal->code} ditetapkan ".($approve ? 'didanai' : 'tidak didanai'), array_filter([
            'dana_disetujui' => $approve ? (float) $this->amount : null,
            'catatan' => trim($this->note) ?: null,
        ]));

        $this->showDecision = false;
        $this->dispatch('toast', type: 'success', message: "{$proposal->code}: ".($approve ? 'ditetapkan didanai.' : 'ditetapkan tidak didanai.'));
    }

    public function undo(int $proposalId): void
    {
        $proposal = $this->proposal($proposalId);
        $this->authorize('decide', $proposal);
        abort_if($proposal->status === ProposalStatus::Review, 422);

        $proposal->forceFill([
            'status' => ProposalStatus::Review,
            'approved_amount' => null,
            'decision_note' => null,
            'decided_by' => null,
            'decided_at' => null,
        ])->save();

        Audit::log('decision.revoked', $proposal, "Keputusan {$proposal->code} dibatalkan");
        $this->dispatch('toast', type: 'success', message: "Keputusan {$proposal->code} dibatalkan.");
    }

    public function publish(): void
    {
        $this->authorize('publish-results', $this->call);

        $this->call->forceFill([
            'results_published_at' => now(),
            'results_published_by' => Auth::id(),
        ])->save();

        Audit::log('decision.published', $this->call, "Mengumumkan hasil seleksi \"{$this->call->name}\"", [
            'didanai' => $this->call->proposals()->where('status', ProposalStatus::Approved)->count(),
            'tidak_didanai' => $this->call->proposals()->where('status', ProposalStatus::Rejected)->count(),
        ]);
        Notifier::resultsPublished($this->call);

        $this->showPublish = false;
        $this->dispatch('toast', type: 'success', message: 'Hasil seleksi diumumkan kepada pengusul.');
    }

    public function with(): array
    {
        $this->call->load(['period', 'stages', 'schemes']);

        $proposals = $this->call->proposals()
            ->with([
                'leader', 'scheme', 'budgetItems', 'decider', 'call.schemes', 'call.stages',
                'reviewAssignments',
                'tktAssessments' => fn ($query) => $query->where('stage', TktAssessmentStage::Initial),
            ])
            ->whereIn('status', [
                ProposalStatus::Review, ProposalStatus::Approved, ProposalStatus::Rejected,
                ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed,
            ])
            ->get()
            ->sortByDesc(fn (Proposal $proposal) => $proposal->averageReviewScore() ?? -1)
            ->groupBy('grant_scheme_id');

        $funded = [ProposalStatus::Approved, ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed];

        return [
            'groups' => $proposals,
            'funded' => $funded,
            'maxTotal' => ReviewAssignment::maxTotal(),
            'canDecide' => Auth::user()->hasRole(Role::PIMPINAN) && $this->call->isDecisionWindowOpen(),
            'canPublish' => Auth::user()->can('publish-results', $this->call),
            'pendingCount' => $proposals->collapse()->where('status', ProposalStatus::Review)->count(),
            'totalApproved' => $proposals->collapse()->whereIn('status', $funded)->sum(fn ($proposal) => (float) $proposal->approved_amount),
            'announcement' => $this->call->stage(GrantStage::Announcement),
            'deciding' => $this->decidingId ? $this->proposal($this->decidingId) : null,
            'recommendations' => ReviewRecommendation::cases(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:center">
            <div class="min-w-0">
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <span class="badge badge-gray">{{ $call->period->name }}</span>
                    @if ($call->hasPublishedResults())
                        <span class="badge badge-green"><i class="fa-solid fa-bullhorn" style="font-size:9px"></i>Diumumkan {{ $call->results_published_at->translatedFormat('d M Y H:i') }}</span>
                    @endif
                </div>
                <div style="font-size:17px;font-weight:700;margin-top:6px">{{ $call->name }}</div>
                <div style="font-size:12.5px;color:var(--muted)">Total dana disetujui: <strong style="color:var(--text)">Rp {{ number_format($totalApproved, 0, ',', '.') }}</strong></div>
            </div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <a href="{{ route('decisions.index') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-arrow-left"></i>Kembali</a>
                @unless ($call->hasPublishedResults())
                    <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="$set('showPublish', true)" @disabled(! $canPublish)
                        title="{{ $canPublish ? '' : 'Pengumuman dapat dilakukan pada tahap pengumuman setelah semua proposal ditetapkan' }}">
                        <i class="fa-solid fa-bullhorn"></i>Umumkan Hasil
                    </button>
                @endunless
            </div>
        </div>
        @if (! $call->hasPublishedResults())
            <div class="alert alert-info" style="margin:0 20px 16px">
                <i class="fa-solid fa-circle-info" style="margin-top:2px"></i>
                <span>
                    @if (! auth()->user()->hasRole(Role::PIMPINAN))
                        Penetapan dilakukan oleh Pimpinan (Pejabat Penetap). Anda dapat memantau dan mengumumkan hasil.
                    @elseif (! $call->isDecisionWindowOpen())
                        Di luar masa penetapan (mulai tahap penilaian hingga tahap pengumuman berakhir).
                    @else
                        Keputusan pendanaan ditetapkan oleh pejabat berwenang dan tidak otomatis mengikuti skor.
                    @endif
                    {{ $pendingCount }} proposal belum ditetapkan.
                    @if ($announcement) Pengumuman: {{ $announcement->start_date->translatedFormat('d M Y') }}. @endif
                    Hasil tidak terlihat oleh pengusul sebelum diumumkan.
                </span>
            </div>
        @endif
    </div>

    @forelse ($groups as $schemeId => $items)
        @php
            $scheme = $items->first()->scheme;
            $pivot = $call->schemes->firstWhere('id', $schemeId)?->pivot;
            $approvedCount = $items->whereIn('status', $funded)->count();
        @endphp
        <div class="card animate-fadeUp d1" wire:key="decision-scheme-{{ $schemeId }}">
            <div class="card-header">
                <div class="card-title">
                    <code class="a-text" style="font-size:12px;margin-right:6px">{{ $scheme->code }}</code>{{ $scheme->name }}
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <span class="badge {{ $pivot?->quota !== null && $approvedCount >= $pivot->quota ? 'badge-amber' : 'badge-gray' }}">
                        Kuota {{ $approvedCount }} / {{ $pivot?->quota ?? '∞' }}
                    </span>
                    @if ($pivot)
                        <span class="badge badge-gray">Pagu Rp {{ number_format((float) $pivot->budget_limit, 0, ',', '.') }}</span>
                    @endif
                </div>
            </div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Proposal</th>
                            <th style="text-align:right">Nilai</th>
                            <th>Rekomendasi</th>
                            <th style="text-align:right">RAB / Usulan Reviewer</th>
                            <th>Keputusan</th>
                            <th style="text-align:right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $proposal)
                            @php
                                $submitted = $proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted);
                                $recommendationCounts = $submitted->countBy(fn ($assignment) => $assignment->recommendation?->value);
                                $suggested = $submitted->whereNotNull('recommended_amount');
                                $tkt = $proposal->tktAssessments->first();
                            @endphp
                            <tr wire:key="decision-proposal-{{ $proposal->id }}">
                                <td>{{ $loop->iteration }}</td>
                                <td class="td-main" style="min-width:240px">
                                    <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="link" style="font-size:11.5px">{{ $proposal->code }}</a>
                                    <div>{{ $proposal->title }}</div>
                                    <div style="font-size:11.5px;color:var(--muted);font-weight:400">
                                        {{ $proposal->leader->name }}
                                        @if ($tkt) · TKT {{ $tkt->validated_level ?? $tkt->calculated_level ?? '—' }}{{ $tkt->validated_level !== null ? ' ✓' : '' }} @endif
                                    </div>
                                </td>
                                <td style="text-align:right;white-space:nowrap">
                                    @if ($proposal->averageReviewScore() !== null)
                                        <strong style="font-size:14px;color:var(--text)">{{ number_format($proposal->averageReviewScore(), 1, ',', '.') }}</strong>
                                        <div style="font-size:11px;color:var(--muted)">{{ $submitted->count() }} reviewer</div>
                                    @else
                                        <span style="font-size:12px;color:var(--muted)">Belum dinilai</span>
                                    @endif
                                </td>
                                <td>
                                    @foreach ($recommendations as $recommendation)
                                        @if ($count = $recommendationCounts->get($recommendation->value))
                                            <span class="badge {{ $recommendation->badge() }}" style="margin:1px">{{ $count }}× {{ $recommendation->label() }}</span>
                                        @endif
                                    @endforeach
                                </td>
                                <td style="text-align:right;white-space:nowrap;font-size:12.5px">
                                    Rp {{ number_format($proposal->budgetTotal(), 0, ',', '.') }}
                                    @if ($suggested->isNotEmpty())
                                        <div style="color:var(--muted)">usulan Rp {{ number_format($suggested->avg(fn ($assignment) => (float) $assignment->recommended_amount), 0, ',', '.') }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $proposal->status->badge() }}">{{ $proposal->status === ProposalStatus::Review ? 'Belum ditetapkan' : $proposal->status->label() }}</span>
                                    @if ($proposal->approved_amount !== null)
                                        <div style="font-size:12px;font-weight:600;color:var(--text);margin-top:2px">Rp {{ number_format((float) $proposal->approved_amount, 0, ',', '.') }}</div>
                                    @endif
                                    @if ($proposal->decision_note)
                                        <div style="font-size:11.5px;color:var(--muted);max-width:220px">{{ $proposal->decision_note }}</div>
                                    @endif
                                </td>
                                <td style="text-align:right;white-space:nowrap">
                                    @can('decide', $proposal)
                                        @if ($proposal->status === ProposalStatus::Review)
                                            <button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:12px" wire:click="openDecision({{ $proposal->id }}, 'approve')"><i class="fa-solid fa-check"></i>Danai</button>
                                            <button type="button" class="btn btn-danger" style="padding:5px 10px;font-size:12px" wire:click="openDecision({{ $proposal->id }}, 'reject')"><i class="fa-solid fa-xmark"></i>Tolak</button>
                                        @else
                                            <button type="button" class="row-btn" title="Ubah keputusan" wire:click="openDecision({{ $proposal->id }}, '{{ $proposal->status === ProposalStatus::Approved ? 'approve' : 'reject' }}')"><i class="fa-solid fa-pen"></i></button>
                                            <button type="button" class="row-btn danger" title="Batalkan keputusan" wire:click="undo({{ $proposal->id }})" wire:confirm="Batalkan keputusan untuk {{ $proposal->code }}?"><i class="fa-solid fa-rotate-left"></i></button>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-stamp"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada proposal pada tahap penetapan</div>
            </div>
        </div>
    @endforelse

    <!-- ── Keputusan ── -->
    <x-form-modal model="showDecision" icon="fa-stamp" max-width="500px"
        :title="$decision === 'approve' ? 'Tetapkan Didanai' : 'Tetapkan Tidak Didanai'"
        :subtitle="$deciding ? $deciding->code.' · '.$deciding->title : null">
        <form wire:submit="decide" style="display:contents">
            <div class="modal-body">
                <div class="grid grid-cols-2 gap-2">
                    <label class="scheme-option"><input type="radio" class="f-check" style="border-radius:50%" value="approve" wire:model.live="decision"><span style="font-size:13px;font-weight:600">Didanai</span></label>
                    <label class="scheme-option"><input type="radio" class="f-check" style="border-radius:50%" value="reject" wire:model.live="decision"><span style="font-size:13px;font-weight:600">Tidak Didanai</span></label>
                </div>
                <x-input-error :messages="$errors->get('decision')" />
                @if ($decision === 'approve')
                    <div>
                        <x-input-label for="approved-amount" value="Dana Disetujui (Rp)" />
                        <x-text-input wire:model="amount" id="approved-amount" type="number" min="0" step="100000" />
                        @if ($deciding)
                            <div class="f-hint">Pagu skema Rp {{ number_format((float) $deciding->budgetLimit(), 0, ',', '.') }} · RAB diajukan Rp {{ number_format($deciding->budgetTotal(), 0, ',', '.') }}</div>
                        @endif
                        <x-input-error :messages="$errors->get('amount')" />
                    </div>
                @endif
                <div>
                    <x-input-label for="decision-note" :value="$decision === 'approve' ? 'Catatan (opsional)' : 'Alasan Penolakan'" />
                    <textarea wire:model="note" id="decision-note" rows="3" class="f-input" style="resize:vertical"></textarea>
                    <x-input-error :messages="$errors->get('note')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showDecision', false)">Batal</button>
                <x-primary-button wire:loading.attr="disabled" wire:target="decide"><i class="fa-solid fa-stamp"></i>Tetapkan</x-primary-button>
            </div>
        </form>
    </x-form-modal>

    <!-- ── Pengumuman ── -->
    <x-form-modal model="showPublish" icon="fa-bullhorn" title="Umumkan Hasil Seleksi?" max-width="460px">
        <div class="modal-body">
            <p style="font-size:13.5px;color:var(--sub);line-height:1.6">
                Setelah diumumkan, pengusul dapat melihat keputusan, dana yang disetujui, dan komentar reviewer.
                Keputusan tidak dapat diubah lagi.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" wire:click="$set('showPublish', false)">Batal</button>
            <button type="button" class="btn btn-primary" wire:click="publish"><i class="fa-solid fa-bullhorn"></i>Umumkan</button>
        </div>
    </x-form-modal>
</div>
