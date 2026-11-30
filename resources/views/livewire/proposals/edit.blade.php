<?php

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\Proposal;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\ProposalReadiness;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Susun Proposal', 'subtitle' => 'Proposal Saya'])] #[Title('Susun Proposal')] class extends Component
{
    public Proposal $proposal;

    #[Url]
    public string $step = 'identitas';

    public bool $showSubmit = false;

    public bool $showDelete = false;

    public function mount(): void
    {
        if (Gate::denies('update', $this->proposal)) {
            Gate::authorize('view', $this->proposal);
            $this->redirectRoute('proposals.show', $this->proposal, navigate: true);

            return;
        }

        if (! array_key_exists($this->step, ProposalReadiness::steps($this->proposal))) {
            $this->step = 'identitas';
        }
    }

    #[On('proposal-saved')]
    public function refreshProposal(): void
    {
        $this->proposal->refresh();
    }

    public function goTo(string $step): void
    {
        if (array_key_exists($step, ProposalReadiness::steps($this->proposal))) {
            $this->step = $step;
        }
    }

    public function submit(): void
    {
        $this->authorize('submit', $this->proposal);
        $this->showSubmit = false;

        if (! ProposalReadiness::isReady($this->proposal)) {
            $this->dispatch('toast', type: 'error', message: 'Proposal belum lengkap. Periksa daftar kelengkapan.');

            return;
        }

        $isResubmission = $this->proposal->status === ProposalStatus::Returned;
        DB::transaction(function () use ($isResubmission) {
            $this->proposal->markAsSubmitted();
            $this->proposal->snapshotBudget($isResubmission ? 'Pengajuan ulang setelah perbaikan' : 'Pengajuan awal', Auth::user());
            $this->proposal->tktAssessments()
                ->where('stage', TktAssessmentStage::Initial)
                ->where('status', '!=', TktAssessmentStatus::Validated)
                ->update(['status' => TktAssessmentStatus::Submitted, 'submitted_at' => now()]);
        });

        Audit::log($isResubmission ? 'proposal.resubmitted' : 'proposal.submitted', $this->proposal, ($isResubmission ? 'Mengajukan ulang' : 'Mengajukan')." proposal {$this->proposal->code}");
        Notifier::proposalSubmitted($this->proposal, $isResubmission);

        session()->flash('toast', ['type' => 'success', 'message' => $isResubmission
            ? 'Perbaikan proposal berhasil diajukan ulang.'
            : 'Proposal berhasil diajukan.']);
        $this->redirectRoute('proposals.show', $this->proposal, navigate: true);
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->proposal);

        Audit::log('proposal.deleted', null, "Menghapus draft proposal \"{$this->proposal->title}\"", ['id' => $this->proposal->id]);
        $paths = [...$this->proposal->documents()->pluck('path'), ...$this->proposal->documentVersions()->pluck('path')];
        $this->proposal->delete();
        Storage::disk('local')->delete($paths);

        $this->redirectRoute('proposals.index', navigate: true);
    }

    public function with(): array
    {
        $this->proposal->load(['call.period', 'call.stages', 'call.schemes', 'scheme']);

        return [
            'steps' => ProposalReadiness::steps($this->proposal),
            'issues' => ProposalReadiness::issues($this->proposal),
            'submissionStage' => $this->proposal->call->stage(GrantStage::Submission),
            'latestVerification' => $this->proposal->status === ProposalStatus::Returned
                ? $this->proposal->verifications()->first()
                : null,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <!-- ── Ringkasan proposal ── -->
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:14px">
            <div class="min-w-0" style="flex:1">
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <span class="badge {{ $proposal->status->badge() }}"><i class="fa-solid {{ $proposal->status->icon() }}" style="font-size:9px"></i>{{ $proposal->status->label() }}</span>
                    <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }} · {{ $proposal->scheme->name }}</span>
                    <span class="badge badge-gray">{{ $proposal->call->name }}</span>
                </div>
                <div style="font-size:17px;font-weight:700;margin-top:8px;line-height:1.35">{{ $proposal->title }}</div>
            </div>
            @if ($submissionStage)
                <div class="deadline-box {{ now()->startOfDay()->diffInDays($submissionStage->end_date) <= 7 ? 'is-urgent' : '' }}">
                    <div style="font-size:10.5px;font-weight:600;letter-spacing:.5px;text-transform:uppercase">Batas pengajuan</div>
                    <div style="font-size:15px;font-weight:700">{{ $submissionStage->end_date->translatedFormat('d M Y') }}</div>
                    <div style="font-size:11.5px">{{ (int) now()->startOfDay()->diffInDays($submissionStage->end_date) }} hari lagi</div>
                </div>
            @endif
        </div>
    </div>

    @if ($latestVerification)
        <div class="alert animate-fadeUp" style="background:rgba(245,158,11,.08);border-color:rgba(245,158,11,.35);color:var(--sub)">
            <i class="fa-solid fa-rotate-left" style="margin-top:2px;color:#d97706"></i>
            <span>
                <strong style="color:var(--text)">Proposal dikembalikan untuk perbaikan</strong>
                ({{ $latestVerification->created_at->translatedFormat('d M Y H:i') }}).
                <span style="display:block;margin-top:4px;white-space:pre-line">{{ $latestVerification->notes }}</span>
                <span style="display:block;margin-top:4px;font-size:12px">Perbaiki lalu ajukan ulang sebelum tahap verifikasi administrasi berakhir.</span>
            </span>
        </div>
    @endif

    <div class="proposal-editor animate-fadeUp d1">
        <!-- ── Stepper ── -->
        <nav class="card stepper">
            @foreach ($steps as $key => [$label, $icon])
                @php($stepIssues = $issues[$key] ?? [])
                <button type="button" wire:click="goTo('{{ $key }}')" @class(['stepper-item', 'is-active' => $step === $key])>
                    <span class="stepper-icon"><i class="fa-solid {{ $icon }}"></i></span>
                    <span class="min-w-0" style="flex:1;text-align:left">
                        <span style="display:block;font-size:13px;font-weight:600">{{ $loop->iteration }}. {{ $label }}</span>
                        @if ($key !== 'ajukan')
                            <span style="display:block;font-size:11px;color:{{ $stepIssues ? '#d97706' : '#059669' }}">
                                {{ $stepIssues ? count($stepIssues).' perlu dilengkapi' : 'Lengkap' }}
                            </span>
                        @endif
                    </span>
                    @if ($key !== 'ajukan')
                        <i class="fa-solid {{ $stepIssues ? 'fa-circle-exclamation' : 'fa-circle-check' }}" style="color:{{ $stepIssues ? '#f59e0b' : '#10b981' }}"></i>
                    @endif
                </button>
            @endforeach

            @can('delete', $proposal)
                <div style="padding:10px;border-top:1px solid var(--border);margin-top:6px">
                    <button type="button" class="btn btn-danger w-full" style="font-size:12px;padding:7px 12px" wire:click="$set('showDelete', true)">
                        <i class="fa-solid fa-trash"></i>Hapus Draft
                    </button>
                </div>
            @endcan
        </nav>

        <!-- ── Konten langkah ── -->
        <div class="min-w-0">
            @switch($step)
                @case('identitas')
                    <livewire:proposals.steps.identity :proposal="$proposal" :key="'step-identity-'.$proposal->id" />
                    @break
                @case('tim')
                    <livewire:proposals.steps.team :proposal="$proposal" :key="'step-team-'.$proposal->id" />
                    @break
                @case('substansi')
                    <livewire:proposals.steps.substance :proposal="$proposal" :key="'step-substance-'.$proposal->id" />
                    @break
                @case('rab')
                    <livewire:proposals.steps.budget :proposal="$proposal" :key="'step-budget-'.$proposal->id" />
                    @break
                @case('tkt')
                    <livewire:proposals.steps.tkt :proposal="$proposal" :key="'step-tkt-'.$proposal->id" />
                    @break
                @case('dokumen')
                    <livewire:proposals.steps.documents :proposal="$proposal" :key="'step-documents-'.$proposal->id" />
                    @break
                @case('ajukan')
                    <div class="card">
                        <div class="card-header">
                            <div class="card-title"><i class="fa-solid fa-paper-plane a-text"></i>Periksa & Ajukan</div>
                        </div>
                        <div class="card-body flex flex-col gap-3">
                            @foreach ($issues as $key => $stepIssues)
                                <div class="check-row {{ $stepIssues ? 'has-issue' : '' }}">
                                    <i class="fa-solid {{ $stepIssues ? 'fa-circle-exclamation' : 'fa-circle-check' }}"></i>
                                    <div class="min-w-0" style="flex:1">
                                        <div style="font-size:13px;font-weight:600">{{ $steps[$key][0] === 'Ajukan' ? 'Jadwal Pengajuan' : $steps[$key][0] }}</div>
                                        @forelse ($stepIssues as $issue)
                                            <div style="font-size:12px;color:var(--sub)">{{ $issue }}</div>
                                        @empty
                                            <div style="font-size:12px;color:var(--muted)">Lengkap</div>
                                        @endforelse
                                    </div>
                                    @if ($stepIssues && $key !== 'ajukan')
                                        <button type="button" class="link" style="font-size:12px;background:none;border:none;cursor:pointer" wire:click="goTo('{{ $key }}')">Lengkapi</button>
                                    @endif
                                </div>
                            @endforeach

                            <div class="alert alert-info" style="margin-top:6px">
                                <i class="fa-solid fa-lock" style="margin-top:2px"></i>
                                <span>Setelah diajukan, proposal terkunci dan tidak dapat diubah kecuali dikembalikan oleh LPPM untuk perbaikan.</span>
                            </div>

                            @php($ready = collect($issues)->flatten()->isEmpty())
                            <button type="button" class="btn btn-primary" style="align-self:flex-end;padding:11px 22px" @disabled(! $ready)
                                wire:click="$set('showSubmit', true)">
                                <i class="fa-solid fa-paper-plane"></i>Ajukan Proposal
                            </button>
                        </div>
                    </div>
                    @break
            @endswitch
        </div>
    </div>

    <!-- ── Konfirmasi ajukan ── -->
    <x-form-modal model="showSubmit" icon="fa-paper-plane" title="Ajukan Proposal?" max-width="460px">
        <div class="modal-body">
            <p style="font-size:13.5px;color:var(--sub);line-height:1.6">
                Proposal <strong style="color:var(--text)">{{ $proposal->title }}</strong> akan diajukan ke LPPM untuk verifikasi administrasi.
                Pastikan seluruh isian sudah benar karena proposal tidak dapat diubah setelah diajukan.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" wire:click="$set('showSubmit', false)">Periksa Lagi</button>
            <button type="button" class="btn btn-primary" wire:click="submit" wire:loading.attr="disabled" wire:target="submit">
                <i class="fa-solid fa-paper-plane"></i>Ya, Ajukan
            </button>
        </div>
    </x-form-modal>

    <!-- ── Konfirmasi hapus ── -->
    <x-form-modal model="showDelete" icon="fa-trash" title="Hapus Draft Proposal?" max-width="440px">
        <div class="modal-body">
            <p style="font-size:13.5px;color:var(--sub);line-height:1.6">
                Seluruh isian, anggota, RAB, dan dokumen pada draft ini akan dihapus permanen.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" wire:click="$set('showDelete', false)">Batal</button>
            <button type="button" class="btn btn-danger" wire:click="delete"><i class="fa-solid fa-trash"></i>Hapus</button>
        </div>
    </x-form-modal>
</div>
