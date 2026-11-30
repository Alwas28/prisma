<?php

use App\Enums\MonitoringStatus;
use App\Models\MonitoringVisit;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Jadwal monev: admin melihat seluruh jadwal, evaluator melihat jadwal yang ditugaskan kepadanya.
 */
new #[Layout('layouts.app', ['header' => 'Jadwal Monev', 'subtitle' => 'Monitoring & Evaluasi'])] #[Title('Jadwal Monev')] class extends Component
{
    use WithPagination;

    #[Url(as: 'status', except: 'dijadwalkan')]
    public string $status = 'dijadwalkan';

    public function updatedStatus(): void
    {
        if ($this->status !== '' && ! MonitoringStatus::tryFrom($this->status)) {
            $this->status = MonitoringStatus::Scheduled->value;
        }

        $this->resetPage();
    }

    public function with(): array
    {
        $user = Auth::user();
        $base = MonitoringVisit::query()->when(! $user->isAdmin(), fn ($query) => $query->where('evaluator_id', $user->id));

        return [
            'visits' => (clone $base)
                ->with(['proposal.leader', 'proposal.scheme', 'evaluator'])
                ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
                ->orderBy('scheduled_at', $this->status === MonitoringStatus::Scheduled->value ? 'asc' : 'desc')
                ->paginate(15),
            'counts' => (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'isAdmin' => $user->isAdmin(),
            'statuses' => MonitoringStatus::cases(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="toolbar">
            <div class="tab-group">
                @foreach ($statuses as $statusCase)
                    <button type="button" @class(['tab-btn', 'active' => $status === $statusCase->value]) wire:click="$set('status', '{{ $statusCase->value }}')">
                        {{ $statusCase->label() }} <span class="badge badge-gray" style="margin-left:4px">{{ $counts[$statusCase->value] ?? 0 }}</span>
                    </button>
                @endforeach
                <button type="button" @class(['tab-btn', 'active' => $status === '']) wire:click="$set('status', '')">Semua</button>
            </div>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Jadwal</th>
                        <th>Proposal</th>
                        @if ($isAdmin)
                            <th>Evaluator</th>
                        @endif
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($visits as $visit)
                        <tr wire:key="monev-{{ $visit->id }}">
                            <td style="white-space:nowrap;font-size:12.5px">
                                <strong>{{ $visit->scheduled_at->translatedFormat('d M Y') }}</strong> · {{ $visit->scheduled_at->format('H:i') }}
                                <div style="font-size:11.5px;color:var(--muted)">{{ $visit->method->label() }}</div>
                            </td>
                            <td class="td-main" style="min-width:240px">
                                <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $visit->proposal->code }}</code>
                                <div>{{ $visit->proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $visit->proposal->leader->name }}{{ $visit->location ? ' · '.$visit->location : '' }}</div>
                            </td>
                            @if ($isAdmin)
                                <td style="font-size:12.5px">{{ $visit->evaluator?->name ?? '—' }}</td>
                            @endif
                            <td>
                                <span class="badge {{ $visit->status->badge() }}">{{ $visit->status->label() }}</span>
                                @if ($visit->needsFollowUp())
                                    <div style="font-size:11px;color:#d97706;margin-top:2px">Menunggu tindak lanjut</div>
                                @endif
                            </td>
                            <td style="text-align:right">
                                <a href="{{ $isAdmin ? route('admin.implementation.show', $visit->proposal) : route('monitoring.show', $visit) }}" wire:navigate class="row-btn" title="Buka" style="display:inline-grid">
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isAdmin ? 5 : 4 }}">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-calendar-check"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Tidak ada jadwal monev</div>
                                    <p style="font-size:13px;margin-top:4px">{{ $isAdmin ? 'Jadwalkan monev dari halaman Kelola Pelaksanaan setiap hibah.' : 'Jadwal monev yang ditugaskan kepada Anda akan muncul di sini.' }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $visits->links('partials.pagination') }}
    </div>
</div>
