<?php

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Models\GrantCall;
use App\Models\Proposal;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Verifikasi Proposal', 'subtitle' => 'Seleksi'])] #[Title('Verifikasi Proposal')] class extends Component
{
    use WithPagination;

    #[Url(as: 'pembukaan', except: '')]
    public string $call = '';

    #[Url(as: 'tab', except: 'antrean')]
    public string $tab = 'antrean';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['call', 'tab'], true)) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $verifiedStatuses = [ProposalStatus::Review, ProposalStatus::Returned, ProposalStatus::NotEligible];

        $proposals = Proposal::query()
            ->with(['call.stages', 'scheme', 'leader', 'verifications.verifier'])
            ->when($this->call, fn ($query) => $query->where('grant_call_id', $this->call))
            ->when(
                $this->tab === 'antrean',
                fn ($query) => $query->where('status', ProposalStatus::Submitted)->orderBy('submitted_at'),
                fn ($query) => $query->whereIn('status', $verifiedStatuses)->whereHas('verifications')->latest('updated_at'),
            )
            ->paginate(15);

        $callsWithQueue = GrantCall::query()
            ->with(['period', 'stages'])
            ->withCount(['proposals as queue_count' => fn ($query) => $query->where('status', ProposalStatus::Submitted)])
            ->whereHas('proposals', fn ($query) => $query->whereIn('status', [ProposalStatus::Submitted, ...$verifiedStatuses]))
            ->latest()
            ->get();

        return [
            'proposals' => $proposals,
            'calls' => $callsWithQueue,
            'queueTotal' => Proposal::where('status', ProposalStatus::Submitted)->count(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <!-- ── Jadwal verifikasi per pembukaan ── -->
    @if ($calls->isNotEmpty())
        <div class="grid gap-3 animate-fadeUp" style="grid-template-columns:repeat(auto-fill,minmax(280px,1fr))">
            @foreach ($calls as $callItem)
                @php
                    $stage = $callItem->stage(GrantStage::AdministrativeCheck);
                    $state = $stage?->status();
                @endphp
                <button type="button" wire:click="$set('call', '{{ $call === (string) $callItem->id ? '' : $callItem->id }}')"
                    class="stat-card text-left" style="cursor:pointer;align-items:flex-start;{{ $call === (string) $callItem->id ? 'border-color:var(--ac)' : '' }}">
                    <div class="stat-icon a-bg-lt a-text"><i class="fa-solid fa-clipboard-check"></i></div>
                    <div class="min-w-0">
                        <div style="font-size:13px;font-weight:600">{{ $callItem->name }}</div>
                        <div style="font-size:12px;color:var(--muted);margin-top:2px">
                            @if (! $stage)
                                Tahap verifikasi belum dijadwalkan
                            @else
                                Verifikasi {{ $stage->start_date->translatedFormat('d M') }} – {{ $stage->end_date->translatedFormat('d M Y') }}
                            @endif
                        </div>
                        <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">
                            <span class="badge badge-blue">{{ $callItem->queue_count }} antre</span>
                            @if ($state === 'ongoing')
                                <span class="badge badge-green">Berlangsung</span>
                            @elseif ($state === 'upcoming')
                                <span class="badge badge-gray">Belum dimulai</span>
                            @elseif ($state === 'done')
                                <span class="badge badge-gray">Sudah lewat</span>
                            @endif
                        </div>
                    </div>
                </button>
            @endforeach
        </div>
    @endif

    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="tab-group">
                <button type="button" @class(['tab-btn', 'active' => $tab === 'antrean']) wire:click="$set('tab', 'antrean')">
                    Antrean <span class="badge badge-blue" style="padding:1px 7px">{{ $queueTotal }}</span>
                </button>
                <button type="button" @class(['tab-btn', 'active' => $tab === 'riwayat']) wire:click="$set('tab', 'riwayat')">Sudah Diverifikasi</button>
            </div>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Ketua</th>
                        <th>Skema</th>
                        <th>{{ $tab === 'antrean' ? 'Diajukan' : 'Hasil' }}</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($proposals as $proposal)
                        @php $latest = $proposal->verifications->first(); @endphp
                        <tr wire:key="verify-{{ $proposal->id }}">
                            <td class="td-main" style="min-width:260px">
                                <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                                <div>{{ $proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $proposal->call->name }}</div>
                            </td>
                            <td style="font-size:12.5px">{{ $proposal->leader->name }}</td>
                            <td><span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }}</span></td>
                            <td style="font-size:12px;white-space:nowrap">
                                @if ($tab === 'antrean')
                                    {{ $proposal->submitted_at?->translatedFormat('d M Y H:i') }}
                                    @if ($latest)
                                        <div><span class="badge badge-amber">Pengajuan ulang</span></div>
                                    @endif
                                @elseif ($latest)
                                    <span class="badge {{ $latest->result->badge() }}"><i class="fa-solid {{ $latest->result->icon() }}" style="font-size:9px"></i>{{ $latest->result->label() }}</span>
                                    <div style="color:var(--muted);margin-top:2px">{{ $latest->verifier->name }} · {{ $latest->created_at->translatedFormat('d M Y') }}</div>
                                @endif
                            </td>
                            <td style="text-align:right;white-space:nowrap">
                                <a href="{{ route('admin.verifications.show', $proposal) }}" wire:navigate
                                    class="btn {{ $tab === 'antrean' ? 'btn-primary' : 'btn-secondary' }}" style="padding:6px 12px;font-size:12px">
                                    <i class="fa-solid {{ $tab === 'antrean' ? 'fa-clipboard-check' : 'fa-eye' }}"></i>{{ $tab === 'antrean' ? 'Verifikasi' : 'Lihat' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-clipboard-check"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">
                                        {{ $tab === 'antrean' ? 'Tidak ada proposal yang menunggu verifikasi' : 'Belum ada proposal yang diverifikasi' }}
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $proposals->links('partials.pagination') }}
    </div>
</div>
