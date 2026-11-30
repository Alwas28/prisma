<?php

use App\Enums\GrantStage;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\TktAssessmentStage;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\Research\Expertise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Kelola Penilaian', 'subtitle' => 'Penilaian Reviewer'])] #[Title('Kelola Penilaian')] class extends Component
{
    public Proposal $proposal;

    public string $reviewerId = '';

    public ?int $reopeningId = null;

    public string $reopenReason = '';

    public bool $showReopen = false;

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    /**
     * Reviewer aktif yang dapat ditugaskan: bukan tim pengusul dan belum ditugaskan pada proposal ini.
     */
    protected function candidateQuery(): Builder
    {
        $teamIds = $this->proposal->members()->pluck('user_id')->push($this->proposal->leader_id);

        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', Role::REVIEWER))
            ->whereNotIn('id', $teamIds)
            ->whereNotIn('id', $this->proposal->reviewAssignments()->select('reviewer_id'));
    }

    public function assign(): void
    {
        $this->authorize('assignReviewer', $this->proposal);

        $this->validate(['reviewerId' => ['required', 'integer']], ['reviewerId.required' => 'Pilih reviewer.']);

        $reviewer = $this->candidateQuery()->find((int) $this->reviewerId);

        if (! $reviewer) {
            $this->addError('reviewerId', 'Reviewer tidak valid, sudah ditugaskan, atau termasuk tim pengusul.');

            return;
        }

        $assignment = $this->proposal->reviewAssignments()->create([
            'reviewer_id' => $reviewer->id,
            'assigned_by' => Auth::id(),
        ]);
        Notifier::reviewerAssigned($assignment);

        Audit::log('review.assigned', $this->proposal, "Menugaskan {$reviewer->name} sebagai reviewer {$this->proposal->code}");

        $this->reviewerId = '';
        $this->dispatch('toast', type: 'success', message: "{$reviewer->name} ditugaskan sebagai reviewer.");
    }

    public function unassign(int $assignmentId): void
    {
        $assignment = $this->proposal->reviewAssignments()->findOrFail($assignmentId);
        $this->authorize('delete', $assignment);

        Audit::log('review.unassigned', $this->proposal, "Mencabut penugasan reviewer {$assignment->reviewer->name} dari {$this->proposal->code}");
        $assignment->delete();
        Notifier::reviewerUnassigned($this->proposal, $assignment->reviewer);
        $this->dispatch('toast', type: 'success', message: 'Penugasan reviewer dicabut.');
    }

    public function confirmReopen(int $assignmentId): void
    {
        $this->reopeningId = $assignmentId;
        $this->reopenReason = '';
        $this->resetValidation();
        $this->showReopen = true;
    }

    public function reopen(): void
    {
        $assignment = $this->proposal->reviewAssignments()->findOrFail($this->reopeningId);
        $this->authorize('reopen', $assignment);

        $this->validate(['reopenReason' => ['required', 'string', 'min:10', 'max:1000']], [], ['reopenReason' => 'alasan']);

        $assignment->forceFill([
            'status' => ReviewAssignmentStatus::InProgress,
            'submitted_at' => null,
            'reopen_reason' => $this->reopenReason,
            'reopened_by' => Auth::id(),
            'reopened_at' => now(),
        ])->save();

        Audit::log('review.reopened', $this->proposal, "Membuka kembali penilaian {$assignment->reviewer->name} untuk {$this->proposal->code}", ['alasan' => $this->reopenReason]);
        Notifier::reviewReopened($assignment, $this->reopenReason);

        $this->showReopen = false;
        $this->dispatch('toast', type: 'success', message: 'Penilaian dibuka kembali untuk reviewer.');
    }

    public function with(): array
    {
        $this->proposal->load([
            'leader', 'members.user', 'scheme.criteria', 'call.stages', 'call.schemes',
            'reviewAssignments.reviewer', 'reviewAssignments.scores', 'reviewAssignments.assigner',
            'tktAssessments' => fn ($query) => $query->where('stage', TktAssessmentStage::Initial),
        ]);

        $submitted = $this->proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted);

        $candidates = $this->candidateQuery()->with('researcherProfile')->orderBy('name')->get();

        return [
            'candidates' => $candidates,
            'suggestions' => Expertise::rankReviewers($this->proposal, $candidates),
            'assignments' => $this->proposal->reviewAssignments->sortBy('id'),
            'averageScore' => $submitted->isEmpty() ? null : $submitted->avg(fn ($assignment) => (float) $assignment->total_score),
            'maxTotal' => ReviewAssignment::maxTotal(),
            'canAssign' => Auth::user()->can('assignReviewer', $this->proposal),
            'reviewStage' => $this->proposal->call->stage(GrantStage::Review),
            'tkt' => $this->proposal->tktAssessments->first(),
            'budgetLimit' => $this->proposal->budgetLimit(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:flex-start">
            <div class="min-w-0" style="flex:1">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $proposal->code }}</code>
                    <span class="badge {{ $proposal->status->badge() }}">{{ $proposal->status->label() }}</span>
                    <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }} · {{ $proposal->scheme->name }}</span>
                    @if ($tkt)
                        <span class="badge badge-accent">TKT {{ $tkt->validated_level ?? $tkt->calculated_level ?? '—' }}{{ $tkt->validated_level !== null ? ' (valid)' : '' }}</span>
                    @endif
                </div>
                <div style="font-size:16px;font-weight:700;margin-top:6px">{{ $proposal->title }}</div>
                <div style="font-size:12.5px;color:var(--muted)">
                    Ketua: {{ $proposal->leader->name }}
                    @if ($proposal->members->isNotEmpty())
                        · Anggota: {{ $proposal->members->map(fn ($member) => $member->user->name)->implode(', ') }}
                    @endif
                </div>
            </div>
            <div style="display:flex;gap:16px;align-items:center">
                <div style="text-align:center">
                    <div style="font-size:11px;color:var(--muted)">Rata-rata nilai</div>
                    <div style="font-size:28px;font-weight:700" class="a-text">{{ $averageScore !== null ? number_format($averageScore, 1, ',', '.') : '—' }}</div>
                    <div style="font-size:11px;color:var(--muted)">maks. {{ $maxTotal }}</div>
                </div>
                <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                    <i class="fa-solid fa-file-lines"></i>Detail
                </a>
            </div>
        </div>
    </div>

    @unless ($proposal->scheme->hasValidRubric())
        <div class="alert alert-info animate-fadeUp" style="border-color:#f59e0b">
            <i class="fa-solid fa-triangle-exclamation" style="margin-top:2px;color:#d97706"></i>
            <span>Rubrik skema {{ $proposal->scheme->code }} belum siap (total bobot harus 100%). Reviewer belum dapat menilai.
                <a href="{{ route('admin.schemes.rubric', $proposal->scheme) }}" wire:navigate class="link">Atur rubrik</a></span>
        </div>
    @endunless

    <!-- ── Tugaskan reviewer ── -->
    @if ($canAssign)
        <form wire:submit="assign" class="card card-body animate-fadeUp" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
            <div style="flex:1;min-width:240px">
                <x-input-label for="reviewer-select" value="Tugaskan Reviewer" />
                <select wire:model="reviewerId" id="reviewer-select" class="f-input">
                    <option value="">— Pilih reviewer —</option>
                    @foreach ($candidates as $candidate)
                        <option value="{{ $candidate->id }}">{{ $candidate->name }}{{ $candidate->nidn ? ' · '.$candidate->nidn : '' }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('reviewerId')" />
                @if ($candidates->isEmpty())
                    <div class="f-hint">Tidak ada reviewer tersedia. Tambahkan role Reviewer melalui menu <a href="{{ route('admin.users') }}" wire:navigate class="link">Pengguna</a>.</div>
                @else
                    <div class="f-hint">Tim pengusul tidak ditampilkan. Disarankan minimal 2 reviewer per proposal.</div>
                @endif
            </div>
            <x-primary-button wire:loading.attr="disabled" wire:target="assign"><i class="fa-solid fa-user-plus"></i>Tugaskan</x-primary-button>

            <div style="flex-basis:100%;border-top:1px solid var(--border);padding-top:12px;margin-top:2px">
                <div style="font-size:12.5px;font-weight:600;margin-bottom:8px">
                    <i class="fa-solid fa-wand-magic-sparkles a-text"></i> Rekomendasi berdasarkan kepakaran
                    <span style="font-weight:400;color:var(--muted)">· dicocokkan dengan judul, kata kunci, dan bidang ilmu proposal</span>
                </div>
                @forelse ($suggestions as $suggestion)
                    <div wire:key="suggestion-{{ $suggestion['user']->id }}" style="display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:8px 0;border-bottom:1px dashed var(--border)">
                        <div class="min-w-0">
                            <div style="font-size:13px;font-weight:600">{{ $suggestion['user']->name }}
                                @if ($suggestion['user']->researcherProfile?->field_of_study)
                                    <span style="font-weight:400;color:var(--muted);font-size:12px">· {{ $suggestion['user']->researcherProfile->field_of_study }}</span>
                                @endif
                            </div>
                            <div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:3px">
                                @foreach ($suggestion['matches'] as $keyword)
                                    <span class="badge badge-accent" style="font-size:10.5px">{{ $keyword }}</span>
                                @endforeach
                            </div>
                        </div>
                        <button type="button" class="btn btn-secondary" style="padding:5px 12px;font-size:12px" wire:click="$set('reviewerId', '{{ $suggestion['user']->id }}')">
                            <i class="fa-solid fa-check"></i>Pilih
                        </button>
                    </div>
                @empty
                    <div style="font-size:12px;color:var(--muted)">Belum ada reviewer yang kepakarannya cocok. Minta reviewer mengisi kepakaran di Profil Riset.</div>
                @endforelse
            </div>
        </form>
    @endif

    <!-- ── Penugasan & hasil ── -->
    @forelse ($assignments as $assignment)
        <div class="card animate-fadeUp" wire:key="assignment-{{ $assignment->id }}">
            <div class="card-header" style="align-items:flex-start">
                <div>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                        <span style="font-size:14px;font-weight:700">{{ $assignment->reviewer->name }}</span>
                        <span class="badge {{ $assignment->status->badge() }}">{{ $assignment->status->label() }}</span>
                        @if ($assignment->recommendation)
                            <span class="badge {{ $assignment->recommendation->badge() }}">{{ $assignment->recommendation->label() }}</span>
                        @endif
                    </div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">
                        Ditugaskan {{ $assignment->created_at->translatedFormat('d M Y') }} oleh {{ $assignment->assigner->name }}
                        @if ($assignment->submitted_at) · dikirim {{ $assignment->submitted_at->translatedFormat('d M Y H:i') }} @endif
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center">
                    @if ($assignment->total_score !== null && $assignment->status === ReviewAssignmentStatus::Submitted)
                        <span style="font-size:20px;font-weight:700" class="a-text">{{ number_format((float) $assignment->total_score, 0, ',', '.') }}</span>
                    @endif
                    @can('reopen', $assignment)
                        <button type="button" class="btn btn-secondary" style="padding:5px 10px;font-size:12px" wire:click="confirmReopen({{ $assignment->id }})">
                            <i class="fa-solid fa-lock-open"></i>Buka Kembali
                        </button>
                    @endcan
                    @can('delete', $assignment)
                        <button type="button" class="row-btn danger" title="Cabut penugasan" wire:click="unassign({{ $assignment->id }})"
                            wire:confirm="Cabut penugasan {{ $assignment->reviewer->name }}?"><i class="fa-solid fa-user-minus"></i></button>
                    @endcan
                </div>
            </div>

            @if ($assignment->status === ReviewAssignmentStatus::Conflict)
                <div class="card-body">
                    <div class="alert alert-info" style="border-color:rgba(239,68,68,.35)">
                        <i class="fa-solid fa-triangle-exclamation" style="margin-top:2px;color:#dc2626"></i>
                        <span><strong style="color:var(--text)">Konflik kepentingan:</strong> {{ $assignment->conflict_note }}<br>Cabut penugasan ini dan tugaskan reviewer lain.</span>
                    </div>
                </div>
            @elseif ($assignment->status === ReviewAssignmentStatus::Submitted)
                <div style="overflow-x:auto">
                    <table class="tbl">
                        <thead>
                            <tr><th>Kriteria</th><th style="text-align:right">Bobot</th><th style="text-align:right">Skor</th><th style="text-align:right">Nilai</th><th>Komentar</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($assignment->scores as $score)
                                <tr>
                                    <td class="td-main">{{ $score->criterion_name }}</td>
                                    <td style="text-align:right">{{ $score->weight }}%</td>
                                    <td style="text-align:right">{{ $score->score }}</td>
                                    <td style="text-align:right;font-weight:600;color:var(--text)">{{ $score->score * $score->weight }}</td>
                                    <td style="font-size:12.5px;min-width:220px">{{ $score->comment }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body" style="display:grid;gap:8px;font-size:13px">
                    @if ($assignment->recommended_amount !== null)
                        <div><span style="color:var(--muted)">Usulan dana:</span> <strong>Rp {{ number_format((float) $assignment->recommended_amount, 0, ',', '.') }}</strong>
                            @if ($budgetLimit) <span style="color:var(--muted)">(pagu Rp {{ number_format($budgetLimit, 0, ',', '.') }})</span> @endif</div>
                    @endif
                    @if ($assignment->general_comment)
                        <div><span style="color:var(--muted)">Komentar umum:</span> <span style="white-space:pre-line">{{ $assignment->general_comment }}</span></div>
                    @endif
                </div>
            @else
                <div class="card-body" style="font-size:13px;color:var(--sub)">
                    {{ $assignment->status === ReviewAssignmentStatus::Assigned ? 'Menunggu reviewer menyatakan konflik kepentingan.' : 'Reviewer sedang mengisi penilaian.' }}
                    @if ($assignment->reopen_reason)
                        <div class="f-hint">Dibuka kembali {{ $assignment->reopened_at?->translatedFormat('d M Y H:i') }}: {{ $assignment->reopen_reason }}</div>
                    @endif
                </div>
            @endif
        </div>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-user-check"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada reviewer</div>
            </div>
        </div>
    @endforelse

    <x-form-modal model="showReopen" icon="fa-lock-open" title="Buka Kembali Penilaian" max-width="480px"
        subtitle="Penilaian yang sudah dikirim terkunci. Alasan pembukaan akan dicatat.">
        <form wire:submit="reopen" style="display:contents">
            <div class="modal-body">
                <div>
                    <x-input-label for="reopen-reason" value="Alasan" />
                    <textarea wire:model="reopenReason" id="reopen-reason" rows="3" class="f-input" style="resize:vertical"
                        placeholder="Mis. reviewer salah memasukkan skor kriteria metodologi"></textarea>
                    <x-input-error :messages="$errors->get('reopenReason')" />
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" wire:click="$set('showReopen', false)">Batal</button>
                <x-primary-button><i class="fa-solid fa-lock-open"></i>Buka Kembali</x-primary-button>
            </div>
        </form>
    </x-form-modal>
</div>
