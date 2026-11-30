<?php

use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\Proposal;
use App\Models\TktAssessment;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Halaman TKT proposal di luar editor: melihat rincian pengukuran, dan merevisi
 * TKT awal/akhir atas permintaan Validator TKT.
 */
new #[Layout('layouts.app', ['header' => 'Pengukuran TKT', 'subtitle' => 'Proposal'])] #[Title('Pengukuran TKT')] class extends Component
{
    public Proposal $proposal;

    #[Url(as: 'tahap', except: 'awal')]
    public string $stage = 'awal';

    public function mount(): void
    {
        $this->authorize('view', $this->proposal);
        abort_unless($this->proposal->scheme->requires_tkt, 404);
        abort_unless(TktAssessmentStage::tryFrom($this->stage) && $this->stage !== TktAssessmentStage::Progress->value, 404);
    }

    #[On('tkt-saved')]
    public function refreshAssessment(): void
    {
        $this->proposal->refresh();
    }

    public function resubmit(): void
    {
        $assessment = $this->assessment();
        abort_unless($assessment, 404);
        $this->authorize('update', $assessment);
        abort_unless($assessment->status === TktAssessmentStatus::NeedsRevision, 403);

        $issues = $assessment->completionIssues($this->proposal->tkt_target);

        if ($issues !== []) {
            $this->dispatch('toast', type: 'error', message: $issues[0]);

            return;
        }

        $assessment->forceFill(['status' => TktAssessmentStatus::Submitted, 'submitted_at' => now()])->save();
        Audit::log('tkt.resubmitted', $this->proposal, "Mengajukan ulang revisi {$assessment->stage->label()} {$this->proposal->code}");
        Notifier::tktResubmitted($assessment);
        $this->dispatch('toast', type: 'success', message: 'Revisi TKT diajukan ulang ke validator.');
    }

    protected function assessment(): ?TktAssessment
    {
        return $this->proposal->tktAssessments()->where('stage', $this->stage)->first();
    }

    public function with(): array
    {
        $assessment = $this->assessment();

        return [
            'assessment' => $assessment,
            'stageLabel' => TktAssessmentStage::from($this->stage)->label(),
            'canResubmit' => $assessment
                && $assessment->status === TktAssessmentStatus::NeedsRevision
                && Auth::user()->can('update', $assessment),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center">
            <div class="min-w-0">
                <code class="a-text" style="font-size:12px;font-weight:700">{{ $proposal->code }}</code>
                <span class="badge badge-accent" style="margin-left:6px">{{ $stageLabel }}</span>
                <div style="font-size:16px;font-weight:700;margin-top:4px">{{ $proposal->title }}</div>
            </div>
            <div style="display:flex;gap:8px">
                <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                    <i class="fa-solid fa-arrow-left"></i>Detail Proposal
                </a>
                @if ($canResubmit)
                    <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="resubmit"
                        wire:confirm="Ajukan ulang pengukuran TKT ke validator?">
                        <i class="fa-solid fa-paper-plane"></i>Ajukan Ulang TKT
                    </button>
                @endif
            </div>
        </div>
    </div>

    <div class="animate-fadeUp d1">
        <livewire:proposals.steps.tkt :proposal="$proposal" :stage="$stage" :key="'tkt-page-'.$proposal->id.'-'.$stage" />
    </div>
</div>
