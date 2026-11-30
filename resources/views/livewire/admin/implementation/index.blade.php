<?php

use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Models\GrantCall;
use App\Models\Proposal;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Pelaksanaan Hibah', 'subtitle' => 'Pelaksanaan'])] #[Title('Pelaksanaan Hibah')] class extends Component
{
    #[Url(as: 'pembukaan', except: '')]
    public string $call = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function with(): array
    {
        $statuses = [ProposalStatus::Approved, ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed];

        $proposals = Proposal::query()
            ->with(['leader', 'scheme', 'contract', 'reports', 'outputs', 'tktAssessments'])
            ->whereIn('status', in_array(ProposalStatus::tryFrom($this->status), $statuses, true) ? [ProposalStatus::from($this->status)] : $statuses)
            ->whereHas('call', fn ($query) => $query->whereNotNull('results_published_at'))
            ->when($this->call, fn ($query) => $query->where('grant_call_id', $this->call))
            ->orderBy('code')
            ->get();

        return [
            'proposals' => $proposals,
            'calls' => GrantCall::whereNotNull('results_published_at')->latest()->get(),
            'statuses' => $statuses,
            'attention' => $proposals->filter(fn (Proposal $proposal) => ($proposal->status === ProposalStatus::Approved && ! $proposal->contract)
                || $proposal->reports->contains('status', ReportStatus::Submitted)
                || $proposal->outputs->contains('validation_status', OutputValidationStatus::Pending))->count(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="toolbar">
            <select class="f-input" wire:model.live="call" style="max-width:320px">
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
            <span class="badge {{ $attention ? 'badge-amber' : 'badge-gray' }}">{{ $attention }} perlu tindakan</span>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr><th>Proposal</th><th>Kontrak</th><th>Lap. Kemajuan</th><th>Lap. Akhir</th><th>Luaran</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($proposals as $proposal)
                        @php
                            $progress = $proposal->report(ReportType::Progress);
                            $final = $proposal->report(ReportType::Final);
                            $pendingOutputs = $proposal->outputs->where('validation_status', OutputValidationStatus::Pending)->count();
                        @endphp
                        <tr wire:key="impl-{{ $proposal->id }}">
                            <td class="td-main" style="min-width:240px">
                                <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                                <div>{{ $proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $proposal->leader->name }} · Rp {{ number_format((float) $proposal->approved_amount, 0, ',', '.') }}</div>
                            </td>
                            <td style="font-size:12.5px">{!! $proposal->contract ? e($proposal->contract->contract_number) : '<span class="badge badge-amber">Belum</span>' !!}</td>
                            <td><span class="badge {{ $progress?->status->badge() ?? 'badge-gray' }}">{{ $progress?->status->label() ?? 'Belum' }}</span></td>
                            <td><span class="badge {{ $final?->status->badge() ?? 'badge-gray' }}">{{ $final?->status->label() ?? 'Belum' }}</span></td>
                            <td style="font-size:12.5px;white-space:nowrap">
                                {{ $proposal->outputs->count() }}
                                @if ($pendingOutputs) <span class="badge badge-amber">{{ $pendingOutputs }} menunggu</span> @endif
                            </td>
                            <td><span class="badge {{ $proposal->status->badge() }}">{{ $proposal->status->label() }}</span></td>
                            <td style="text-align:right">
                                <a href="{{ route('admin.implementation.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:6px 12px;font-size:12px"><i class="fa-solid fa-sliders"></i>Kelola</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-person-digging"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada hibah dalam pelaksanaan</div>
                                    <p style="font-size:13px;margin-top:4px">Proposal muncul di sini setelah ditetapkan didanai dan hasil diumumkan.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
