<?php

use App\Support\Research\ResearchSummary;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Profil Riset milik dosen: identitas peneliti, sinkronisasi mandiri, ringkasan, hibah internal, dan rekam riset.
 */
new #[Layout('layouts.app', ['header' => 'Profil Riset', 'subtitle' => 'Publikasi, HKI, penelitian & pengabdian'])] #[Title('Profil Riset')] class extends Component
{
    #[On('research-updated')]
    public function refreshSummary(): void {}

    public function with(): array
    {
        $user = Auth::user();
        $grants = ResearchSummary::internalGrants($user);

        return [
            'user' => $user,
            'counts' => ResearchSummary::counts($user),
            'trend' => ResearchSummary::publicationTrend($user),
            'grants' => $grants,
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card card-body animate-fadeUp" style="padding:18px 20px">
        <livewire:profile.photo />
    </div>

    <livewire:research.identity />

    @include('partials.research.summary', ['counts' => $counts, 'grantCount' => $grants->count()])

    @include('partials.research.performance-chart', ['trend' => $trend])

    <livewire:research.sync />

    @include('partials.research.internal-grants', ['grants' => $grants, 'owner' => $user])

    <livewire:research.records :owner="$user" />
</div>
