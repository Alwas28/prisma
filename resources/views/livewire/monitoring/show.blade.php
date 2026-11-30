<?php

use App\Enums\ReportType;
use App\Models\MonitoringVisit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Halaman evaluator untuk satu jadwal monev: ringkasan hibah, laporan kemajuan, dan pengisian hasil.
 */
new #[Layout('layouts.app', ['header' => 'Monitoring & Evaluasi', 'subtitle' => 'Jadwal Monev'])] #[Title('Monitoring & Evaluasi')] class extends Component
{
    public MonitoringVisit $visit;

    public function mount(): void
    {
        $this->authorize('view', $this->visit);
    }

    public function with(): array
    {
        $proposal = $this->visit->proposal->load(['leader', 'scheme', 'contract', 'reports', 'outputs']);

        return [
            'proposal' => $proposal,
            'progressReport' => $proposal->report(ReportType::Progress),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:flex-start">
            <div class="min-w-0" style="flex:1">
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <code class="a-text" style="font-size:12px;font-weight:700">{{ $proposal->code }}</code>
                    <span class="badge badge-gray">{{ $proposal->scheme->code }}</span>
                </div>
                <div style="font-size:16px;font-weight:700;margin-top:6px">{{ $proposal->title }}</div>
                <div style="font-size:12.5px;color:var(--muted)">{{ $proposal->leader->name }} · kontrak Rp {{ number_format((float) ($proposal->contract?->amount ?? 0), 0, ',', '.') }}</div>
            </div>
            <div style="display:flex;gap:8px">
                <a href="{{ route('monitoring.index') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-arrow-left"></i>Jadwal Monev</a>
                <a href="{{ route('proposals.show', $proposal) }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-file-lines"></i>Proposal</a>
            </div>
        </div>
    </div>

    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-chart-line a-text"></i>Laporan Kemajuan</div>
            <span class="badge {{ $progressReport?->status->badge() ?? 'badge-gray' }}">{{ $progressReport?->status->label() ?? 'Belum diisi' }}</span>
        </div>
        <div class="card-body" style="font-size:13px;display:flex;flex-direction:column;gap:8px">
            @if ($progressReport && $progressReport->submitted_at)
                <dl class="detail-grid">
                    <div><dt>Kemajuan</dt><dd>{{ $progressReport->progress_percent }}%</dd></div>
                    <div><dt>Realisasi Dana</dt><dd>Rp {{ number_format((float) $progressReport->budget_used, 0, ',', '.') }}</dd></div>
                    <div><dt>Luaran Tercatat</dt><dd>{{ $proposal->outputs->count() }}</dd></div>
                    <div><dt>Berkas</dt><dd>
                        @if ($progressReport->file_path)<a href="{{ route('implementation.files.report', [$proposal, $progressReport, 'laporan']) }}" class="link">Unduh laporan</a>@else — @endif
                    </dd></div>
                </dl>
                <div><strong>Kegiatan:</strong> <span style="white-space:pre-line;color:var(--sub)">{{ $progressReport->activities }}</span></div>
                @if ($progressReport->obstacles)<div><strong>Kendala:</strong> <span style="color:var(--sub)">{{ $progressReport->obstacles }}</span></div>@endif
            @else
                <span style="color:var(--muted)">Pengusul belum mengajukan laporan kemajuan.</span>
            @endif
        </div>
    </div>

    <div class="animate-fadeUp d2">
        <livewire:implementation.monitoring :proposal="$proposal" :only-visit-id="$visit->id" :key="'monev-visit-'.$visit->id" />
    </div>
</div>
