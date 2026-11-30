<?php

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Models\GrantCall;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Penetapan & Pengumuman', 'subtitle' => 'Seleksi'])] #[Title('Penetapan & Pengumuman')] class extends Component
{
    public function mount(): void
    {
        $this->authorize('view-decisions');
    }

    public function with(): array
    {
        return [
            'calls' => GrantCall::query()
                ->with(['period', 'stages'])
                ->withCount([
                    'proposals as review_count' => fn ($query) => $query->where('status', ProposalStatus::Review),
                    'proposals as approved_count' => fn ($query) => $query->where('status', ProposalStatus::Approved),
                    'proposals as rejected_count' => fn ($query) => $query->where('status', ProposalStatus::Rejected),
                    'proposals as funded_count' => fn ($query) => $query->whereIn('status', [ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed]),
                ])
                ->whereHas('proposals', fn ($query) => $query->whereIn('status', [
                    ProposalStatus::Review, ProposalStatus::Approved, ProposalStatus::Rejected,
                    ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed,
                ]))
                ->latest()
                ->get(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @forelse ($calls as $call)
        @php
            $review = $call->stage(GrantStage::Review);
            $announcement = $call->stage(GrantStage::Announcement);
        @endphp
        <div class="card animate-fadeUp" wire:key="decision-call-{{ $call->id }}">
            <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:center">
                <div class="min-w-0">
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <span class="badge badge-gray">{{ $call->period->name }}</span>
                        @if ($call->hasPublishedResults())
                            <span class="badge badge-green"><i class="fa-solid fa-bullhorn" style="font-size:9px"></i>Diumumkan {{ $call->results_published_at->translatedFormat('d M Y') }}</span>
                        @elseif ($call->isDecisionWindowOpen())
                            <span class="badge badge-blue"><i class="fa-solid fa-stamp" style="font-size:9px"></i>Masa penetapan</span>
                        @else
                            <span class="badge badge-gray">Di luar masa penetapan</span>
                        @endif
                    </div>
                    <div style="font-size:16px;font-weight:700;margin-top:6px">{{ $call->name }}</div>
                    <div style="font-size:12px;color:var(--muted);margin-top:2px">
                        @if ($review) Penilaian {{ $review->start_date->translatedFormat('d M') }} – {{ $review->end_date->translatedFormat('d M Y') }} @endif
                        @if ($announcement) · Pengumuman {{ $announcement->start_date->translatedFormat('d M Y') }}{{ $announcement->start_date->equalTo($announcement->end_date) ? '' : ' – '.$announcement->end_date->translatedFormat('d M Y') }} @endif
                    </div>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                    <span class="badge badge-blue">{{ $call->review_count }} belum ditetapkan</span>
                    <span class="badge badge-green">{{ $call->approved_count + $call->funded_count }} didanai</span>
                    <span class="badge badge-red">{{ $call->rejected_count }} ditolak</span>
                    <a href="{{ route('decisions.show', $call) }}" wire:navigate class="btn btn-primary" style="padding:7px 14px;font-size:12.5px;margin-left:6px">
                        <i class="fa-solid fa-stamp"></i>Buka
                    </a>
                </div>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-stamp"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada proposal yang siap ditetapkan</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">Proposal muncul di sini setelah lolos verifikasi administrasi dan masuk tahap penilaian.</p>
            </div>
        </div>
    @endforelse
</div>
