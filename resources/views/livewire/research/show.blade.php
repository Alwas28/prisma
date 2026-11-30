<?php

use App\Models\Setting;
use App\Models\User;
use App\Support\Research\ResearchSummary;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Profil riset seorang dosen untuk pimpinan/LPPM (hanya baca; admin dapat memverifikasi rekam).
 */
new #[Layout('layouts.app', ['header' => 'Profil Riset Dosen', 'subtitle' => 'Laporan & Informasi'])] #[Title('Profil Riset Dosen')] class extends Component
{
    public User $user;

    public function mount(User $user): void
    {
        $this->authorize('view-research-profile', $user);
        $this->user = $user;
    }

    #[On('research-updated')]
    public function refreshSummary(): void {}

    public function with(): array
    {
        $this->user->load(['researcherProfile', 'faculty', 'studyProgram']);

        return [
            'counts' => ResearchSummary::counts($this->user),
            'trend' => ResearchSummary::publicationTrend($this->user),
            'grants' => ResearchSummary::internalGrants($this->user),
            'required' => Setting::enabled('research_ids_required'),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:18px 20px">
            <div style="display:flex;gap:14px;align-items:center;min-width:0">
                <x-user-avatar :user="$user" class="a-grad" style="width:46px;height:46px;border-radius:14px;display:grid;place-items:center;color:#fff;font-weight:700;flex-shrink:0" />
                <div style="min-width:0">
                    <div class="font-display" style="font-size:18px;font-weight:700">{{ $user->name }}</div>
                    <div style="font-size:12.5px;color:var(--muted)">
                        {{ collect([$user->nidn ? 'NIDN '.$user->nidn : null, $user->unitLabel()])->filter()->implode(' · ') ?: 'Unit belum diisi' }}
                    </div>
                </div>
            </div>
            @can('view-reports')
                <a href="{{ route('research.index') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                    <i class="fa-solid fa-arrow-left"></i>Rekap Riset Dosen
                </a>
            @endcan
        </div>
    </div>

    @include('partials.research.identity-card', ['profile' => $user->researcherProfile, 'editable' => false, 'required' => $required])

    @include('partials.research.summary', ['counts' => $counts, 'grantCount' => $grants->count()])

    @include('partials.research.performance-chart', ['trend' => $trend])

    @include('partials.research.internal-grants', ['grants' => $grants, 'owner' => $user])

    <livewire:research.records :owner="$user" />
</div>
