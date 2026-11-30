<?php

use App\Enums\ProposalStatus;
use App\Models\GrantCall;
use App\Models\Faculty;
use App\Models\GrantPeriod;
use App\Support\GrantReports;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Laporan & ekspor (blueprint bagian 12): rekap per periode/pembukaan, unduhan Excel, dan dokumen cetak penetapan.
 */
new #[Layout('layouts.app', ['header' => 'Laporan & Ekspor', 'subtitle' => 'Rekap Hibah'])] #[Title('Laporan & Ekspor')] class extends Component
{
    #[Url(as: 'periode', except: '')]
    public string $period = '';

    #[Url(as: 'pembukaan', except: '')]
    public string $call = '';

    #[Url(as: 'fakultas', except: '')]
    public string $faculty = '';

    public function mount(): void
    {
        $this->authorize('view-reports');
        $this->normalizeFilters();
    }

    public function updatedFaculty(): void
    {
        $this->normalizeFilters();
    }

    public function updatedPeriod(): void
    {
        $this->call = '';
        $this->normalizeFilters();
    }

    public function updatedCall(): void
    {
        $this->normalizeFilters();
    }

    /**
     * Abaikan nilai filter yang tidak valid (mis. dari URL yang diubah manual).
     */
    protected function normalizeFilters(): void
    {
        $scoped = Auth::user()->scopedFacultyId();
        if ($scoped !== null) {
            $this->faculty = (string) $scoped;
        } elseif ($this->faculty !== '' && ! Faculty::whereKey((int) $this->faculty)->exists()) {
            $this->faculty = '';
        }

        if ($this->period !== '' && ! GrantPeriod::whereKey((int) $this->period)->exists()) {
            $this->period = '';
        }

        if ($this->call !== '') {
            $call = GrantCall::find((int) $this->call);

            if (! $call || ($this->period !== '' && $call->grant_period_id !== (int) $this->period)) {
                $this->call = '';
            }
        }
    }

    public function with(): array
    {
        $periodId = $this->period !== '' ? (int) $this->period : null;
        $callId = $this->call !== '' ? (int) $this->call : null;
        $facultyId = $this->faculty !== '' ? (int) $this->faculty : null;
        $query = array_filter(['periode' => $this->period, 'pembukaan' => $this->call, 'fakultas' => $this->faculty]);

        return [
            'periods' => GrantPeriod::orderByDesc('year')->get(),
            'calls' => GrantCall::with('period')
                ->when($periodId, fn ($builder) => $builder->where('grant_period_id', $periodId))
                ->latest()
                ->get(),
            'summary' => (new GrantReports($periodId, $callId, $facultyId))->summary(),
            'faculties' => Faculty::orderBy('name')->get(),
            'scoped' => Auth::user()->scopedFacultyId() !== null,
            'exportQuery' => $query,
            'decidedCalls' => GrantCall::query()
                ->with('period')
                ->when($callId, fn ($builder) => $builder->whereKey($callId))
                ->when($periodId && ! $callId, fn ($builder) => $builder->where('grant_period_id', $periodId))
                ->whereHas('proposals', fn ($builder) => $builder->whereIn('status', [...GrantReports::FUNDED_STATUSES, ProposalStatus::Rejected]))
                ->withCount(['proposals as funded_count' => fn ($builder) => $builder->whereIn('status', GrantReports::FUNDED_STATUSES)])
                ->latest()
                ->get(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @php
        $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
        $funnelMax = max(1, ...array_values($summary['funnel']));
    @endphp

    <div class="card animate-fadeUp">
        <div class="toolbar">
            <select class="f-input" wire:model.live="period" style="max-width:200px" aria-label="Periode">
                <option value="">Semua periode</option>
                @foreach ($periods as $periodOption)
                    <option value="{{ $periodOption->id }}">{{ $periodOption->name }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="call" style="max-width:320px" aria-label="Pembukaan hibah">
                <option value="">Semua pembukaan</option>
                @foreach ($calls as $callOption)
                    <option value="{{ $callOption->id }}">{{ $callOption->name }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="faculty" style="max-width:260px" aria-label="Fakultas" @disabled($scoped)>
                <option value="">Semua fakultas</option>
                @foreach ($faculties as $facultyOption)
                    <option value="{{ $facultyOption->id }}">{{ $facultyOption->name }}</option>
                @endforeach
            </select>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
            <div style="margin-left:auto;display:flex;gap:6px;flex-wrap:wrap">
                <a href="{{ route('reports.export', ['dataset' => 'lengkap', ...$exportQuery]) }}" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px">
                    <i class="fa-solid fa-file-excel"></i>Unduh Rekap Lengkap
                </a>
            </div>
        </div>
    </div>

    <div class="stat-grid animate-fadeUp d1">
        @foreach ([
            ['Diajukan', $summary['funnel']['Diajukan'], 'fa-paper-plane', 'var(--ac)', 'var(--ac-lt)'],
            ['Didanai', $summary['funnel']['Didanai'], 'fa-award', '#34d399', 'rgba(16,185,129,.14)'],
            ['Dana Disetujui', $rupiah($summary['budget']['approved']), 'fa-sack-dollar', '#f59e0b', 'rgba(245,158,11,.14)'],
            ['Realisasi Dana', $rupiah($summary['budget']['realized']), 'fa-receipt', '#818cf8', 'rgba(99,102,241,.14)'],
        ] as [$label, $value, $icon, $color, $background])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div class="min-w-0">
                    <div class="stat-num" style="{{ is_string($value) ? 'font-size:18px' : '' }}">{{ $value }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="animate-fadeUp d2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px">
        <div class="card">
            <div class="card-header"><div class="card-title">Alur Seleksi</div></div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:12px">
                @foreach ($summary['funnel'] as $label => $count)
                    <div>
                        <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px">
                            <span>{{ $label }}</span><strong>{{ $count }}</strong>
                        </div>
                        <div class="prog-bar"><div class="prog-fill" style="width:{{ round($count / $funnelMax * 100) }}%"></div></div>
                    </div>
                @endforeach
                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px">
                    @foreach ($summary['rejected'] as $label => $count)
                        <span class="badge badge-red">{{ $label }}: {{ $count }}</span>
                    @endforeach
                    <span class="badge badge-gray">RAB diajukan {{ $rupiah($summary['budget']['requested']) }}</span>
                    <span class="badge badge-gray">Dana dicairkan {{ $rupiah($summary['budget']['disbursed']) }}</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><div class="card-title">Pekerjaan Tertunda</div></div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
                @foreach ($summary['pending'] as $label => $count)
                    <div style="display:flex;justify-content:space-between;align-items:center;font-size:13px">
                        <span>{{ $label }}</span>
                        <span class="badge {{ $count > 0 ? 'badge-amber' : 'badge-gray' }}">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    @if (! $scoped && $faculty === '')
        <div class="card animate-fadeUp d2">
            <div class="card-header"><div class="card-title">Rekap per Fakultas</div></div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Fakultas (ketua pengusul)</th>
                            <th style="text-align:right">Diajukan</th>
                            <th style="text-align:right">Didanai</th>
                            <th style="text-align:right">Rasio</th>
                            <th style="text-align:right">Dana Disetujui</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($summary['faculties'] as $facultyName => $row)
                            <tr wire:key="report-faculty-{{ md5($facultyName) }}">
                                <td class="td-main">{{ $facultyName }}</td>
                                <td style="text-align:right">{{ $row['submitted'] }}</td>
                                <td style="text-align:right">{{ $row['funded'] }}</td>
                                <td style="text-align:right">{{ $row['submitted'] ? number_format($row['funded'] / $row['submitted'] * 100, 1, ',', '.') : 0 }}%</td>
                                <td style="text-align:right;white-space:nowrap">{{ $rupiah($row['approved']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:24px">Belum ada proposal yang diajukan pada cakupan ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title">Rekap per Skema</div>
            <a href="{{ route('reports.export', ['dataset' => 'proposal', ...$exportQuery]) }}" class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                <i class="fa-solid fa-file-excel"></i>Rekap Proposal
            </a>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Skema</th>
                        <th style="text-align:right">Diajukan</th>
                        <th style="text-align:right">Didanai</th>
                        <th style="text-align:right">Rasio</th>
                        <th style="text-align:right">Dana Disetujui</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($summary['schemes'] as $code => $row)
                        <tr wire:key="report-scheme-{{ $code }}">
                            <td class="td-main"><code class="a-text" style="font-size:11.5px;margin-right:6px">{{ $code }}</code>{{ $row['name'] }}</td>
                            <td style="text-align:right">{{ $row['submitted'] }}</td>
                            <td style="text-align:right">{{ $row['funded'] }}</td>
                            <td style="text-align:right">{{ $row['submitted'] ? number_format($row['funded'] / $row['submitted'] * 100, 1, ',', '.') : 0 }}%</td>
                            <td style="text-align:right;white-space:nowrap">{{ $rupiah($row['approved']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:24px">Belum ada proposal yang diajukan pada cakupan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="animate-fadeUp d3" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px">
        <div class="card">
            <div class="card-header"><div class="card-title">Sebaran TKT</div></div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Level</th>
                            @foreach (array_keys($summary['tkt']) as $label)
                                <th style="text-align:right">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (range(1, 9) as $level)
                            <tr>
                                <td>TKT {{ $level }}</td>
                                @foreach ($summary['tkt'] as $label => $counts)
                                    <td style="text-align:right;{{ $counts[$level] ? 'font-weight:700' : 'color:var(--muted)' }}">{{ $counts[$level] }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title">Luaran</div>
                <a href="{{ route('reports.export', ['dataset' => 'luaran', ...$exportQuery]) }}" class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                    <i class="fa-solid fa-file-excel"></i>Rekap Luaran
                </a>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
                @forelse ($summary['outputs']['byType'] as $label => $count)
                    <div style="display:flex;justify-content:space-between;font-size:13px"><span>{{ $label }}</span><strong>{{ $count }}</strong></div>
                @empty
                    <div style="font-size:13px;color:var(--muted)">Belum ada luaran yang dicatat.</div>
                @endforelse
                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">
                    @foreach ($summary['outputs']['byValidation'] as $label => $count)
                        <span class="badge badge-gray">{{ $label }}: {{ $count }}</span>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><div class="card-title">Bidang Ilmu Teratas</div></div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
                @forelse ($summary['fields'] as $label => $count)
                    <div style="display:flex;justify-content:space-between;gap:12px;font-size:13px"><span class="min-w-0">{{ $label }}</span><strong>{{ $count }}</strong></div>
                @empty
                    <div style="font-size:13px;color:var(--muted)">Belum ada data.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="card animate-fadeUp d3">
        <div class="card-header">
            <div class="card-title">Dokumen Penetapan</div>
            <a href="{{ route('reports.export', ['dataset' => 'penilaian', ...$exportQuery]) }}" class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                <i class="fa-solid fa-file-excel"></i>Rekap Penilaian
            </a>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Pembukaan</th>
                        <th style="text-align:right">Didanai</th>
                        <th>Pengumuman</th>
                        <th style="text-align:right">Cetak</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($decidedCalls as $decidedCall)
                        <tr wire:key="report-call-{{ $decidedCall->id }}">
                            <td class="td-main">{{ $decidedCall->name }}<div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $decidedCall->period->name }}</div></td>
                            <td style="text-align:right">{{ $decidedCall->funded_count }}</td>
                            <td style="font-size:12.5px">
                                @if ($decidedCall->hasPublishedResults())
                                    <span class="badge badge-green">{{ $decidedCall->results_published_at->translatedFormat('d M Y') }}</span>
                                @else
                                    <span class="badge badge-gray">Belum diumumkan</span>
                                @endif
                            </td>
                            <td style="text-align:right;white-space:nowrap">
                                @if ($scoped)
                                    <span style="font-size:12px;color:var(--muted)">Khusus LPPM/pimpinan</span>
                                @else
                                <a href="{{ route('reports.minutes', $decidedCall) }}" target="_blank" class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                                    <i class="fa-solid fa-file-lines"></i>Berita Acara
                                </a>
                                <a href="{{ route('reports.decree', $decidedCall) }}" target="_blank" class="btn btn-secondary" style="padding:6px 12px;font-size:12px">
                                    <i class="fa-solid fa-list-ol"></i>Lampiran SK
                                </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="text-align:center;color:var(--muted);padding:24px">Belum ada pembukaan dengan proposal yang ditetapkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
