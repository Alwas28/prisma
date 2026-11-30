<?php

use App\Enums\MemberStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportType;
use App\Models\Proposal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Hibah Berjalan', 'subtitle' => 'Pelaksanaan'])] #[Title('Hibah Berjalan')] class extends Component
{
    public function with(): array
    {
        $userId = Auth::id();

        return [
            'proposals' => Proposal::query()
                ->with(['call', 'scheme', 'contract', 'reports', 'outputs', 'leader'])
                ->whereIn('status', [ProposalStatus::Approved, ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed])
                ->whereHas('call', fn ($query) => $query->whereNotNull('results_published_at'))
                ->where(fn ($query) => $query
                    ->where('leader_id', $userId)
                    ->orWhereHas('members', fn ($query) => $query->where('user_id', $userId)->where('status', MemberStatus::Accepted)))
                ->latest('decided_at')
                ->get(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @forelse ($proposals as $proposal)
        @php
            $progress = $proposal->report(ReportType::Progress);
            $final = $proposal->report(ReportType::Final);
        @endphp
        <div class="card animate-fadeUp" wire:key="running-{{ $proposal->id }}">
            <div class="card-body" style="display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:center">
                <div class="min-w-0" style="flex:1">
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                        <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                        <span class="badge {{ $proposal->status->badge() }}">{{ $proposal->status->label() }}</span>
                        <span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }}</span>
                        @unless ($proposal->isLedBy(auth()->user()))
                            <span class="badge badge-gray">Anggota</span>
                        @endunless
                    </div>
                    <div style="font-size:15px;font-weight:700;margin-top:6px">{{ $proposal->title }}</div>
                    <div style="font-size:12px;color:var(--muted);margin-top:2px">
                        Dana disetujui Rp {{ number_format((float) $proposal->approved_amount, 0, ',', '.') }}
                        · Kontrak {{ $proposal->contract?->contract_number ?? 'belum dicatat' }}
                        · Kemajuan: {{ $progress?->status->label() ?? 'belum' }}
                        · Akhir: {{ $final?->status->label() ?? 'belum' }}
                        · {{ $proposal->outputs->count() }} luaran
                    </div>
                </div>
                <a href="{{ route('proposals.implementation', $proposal) }}" wire:navigate class="btn btn-primary" style="padding:7px 14px;font-size:12.5px">
                    <i class="fa-solid fa-arrow-right"></i>Buka
                </a>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-person-digging"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada hibah yang didanai</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">Hibah tampil di sini setelah hasil seleksi diumumkan dan proposal Anda ditetapkan didanai.</p>
            </div>
        </div>
    @endforelse
</div>
