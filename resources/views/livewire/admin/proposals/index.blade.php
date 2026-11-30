<?php

use App\Enums\ProposalStatus;
use App\Models\GrantCall;
use App\Models\Proposal;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Proposal Masuk', 'subtitle' => 'Seleksi'])] #[Title('Proposal Masuk')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'pembukaan', except: '')]
    public string $call = '';

    #[Url(except: 'diajukan')]
    public string $status = 'diajukan';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'call', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $proposals = Proposal::query()
            ->with(['call.period', 'scheme', 'leader', 'budgetItems'])
            ->withCount('members')
            ->when($this->search, fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', "%{$this->search}%")
                ->orWhere('code', 'like', "%{$this->search}%")
                ->orWhereHas('leader', fn ($query) => $query->where('name', 'like', "%{$this->search}%"))))
            ->when($this->call, fn ($query) => $query->where('grant_call_id', $this->call))
            ->when($this->status, fn ($query) => $query->where('status', $this->status))
            ->orderByRaw('submitted_at is null')
            ->orderByDesc('submitted_at')
            ->latest()
            ->paginate(15);

        return [
            'proposals' => $proposals,
            'calls' => GrantCall::with('period')->latest()->get(),
            'statuses' => ProposalStatus::cases(),
            'summary' => Proposal::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="stat-grid animate-fadeUp">
        @foreach ([
            [ProposalStatus::Draft, 'Masih Draft', 'fa-pen', 'var(--sub)', 'var(--surface2)'],
            [ProposalStatus::Submitted, 'Diajukan', 'fa-paper-plane', 'var(--ac)', 'var(--ac-lt)'],
            [ProposalStatus::AdministrativeCheck, 'Verifikasi', 'fa-clipboard-check', '#818cf8', 'rgba(99,102,241,.14)'],
            [ProposalStatus::Review, 'Penilaian', 'fa-scale-balanced', '#34d399', 'rgba(16,185,129,.14)'],
        ] as [$statusCase, $label, $icon, $color, $background])
            <button type="button" wire:click="$set('status', '{{ $statusCase->value }}')" class="stat-card text-left"
                style="cursor:pointer;{{ $status === $statusCase->value ? 'border-color:var(--ac)' : '' }}">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div>
                    <div class="stat-num">{{ $summary[$statusCase->value] ?? 0 }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </button>
        @endforeach
    </div>

    <div class="card animate-fadeUp d1">
        <div class="toolbar">
            <div class="f-input-icon" style="flex:1;min-width:200px;max-width:320px">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="f-input" style="width:100%" placeholder="Cari judul, nomor, atau ketua..." wire:model.live.debounce.300ms="search">
            </div>
            <select class="f-input" wire:model.live="call" style="max-width:280px">
                <option value="">Semua pembukaan</option>
                @foreach ($calls as $callOption)
                    <option value="{{ $callOption->id }}">{{ $callOption->name }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="status">
                <option value="">Semua status</option>
                @foreach ($statuses as $statusCase)
                    <option value="{{ $statusCase->value }}">{{ $statusCase->label() }}</option>
                @endforeach
            </select>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>

        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Ketua</th>
                        <th>Skema</th>
                        <th style="text-align:right">Total RAB</th>
                        <th>Status</th>
                        <th>Diajukan</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($proposals as $proposal)
                        <tr wire:key="admin-proposal-{{ $proposal->id }}">
                            <td class="td-main" style="min-width:260px">
                                @if ($proposal->code)
                                    <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                                @endif
                                <div>{{ $proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $proposal->call->name }}</div>
                            </td>
                            <td style="font-size:12.5px">
                                {{ $proposal->leader->name }}
                                <div style="font-size:11.5px;color:var(--muted)">+{{ $proposal->members_count }} anggota</div>
                            </td>
                            <td><span class="badge {{ $proposal->scheme->activity_type->badge() }}">{{ $proposal->scheme->code }}</span></td>
                            <td style="text-align:right;white-space:nowrap">Rp {{ number_format($proposal->budgetTotal(), 0, ',', '.') }}</td>
                            <td><span class="badge {{ $proposal->status->badge() }}">{{ $proposal->status->label() }}</span></td>
                            <td style="font-size:12px;white-space:nowrap">{{ $proposal->submitted_at?->translatedFormat('d M Y H:i') ?? '—' }}</td>
                            <td style="text-align:right">
                                <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="row-btn" title="Lihat detail" style="display:inline-grid">
                                    <i class="fa-solid fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-inbox"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Tidak ada proposal</div>
                                    <p style="font-size:13px;margin-top:4px">Belum ada proposal yang cocok dengan filter.</p>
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
