<?php

use App\Models\Faculty;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\GrantScheme;
use App\Models\TktInstrument;
use App\Support\TktMap;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Peta TKT untuk pimpinan dan LPPM: sebaran TKT awal/target/akhir per bidang teknologi
 * dan pergeseran level selama pelaksanaan hibah.
 */
new #[Layout('layouts.app', ['header' => 'Peta TKT', 'subtitle' => 'Tingkat Kesiapterapan Teknologi'])] #[Title('Peta TKT')] class extends Component
{
    #[Url(as: 'periode', except: '')]
    public string $period = '';

    #[Url(as: 'pembukaan', except: '')]
    public string $call = '';

    #[Url(as: 'skema', except: '')]
    public string $scheme = '';

    #[Url(as: 'bidang', except: '')]
    public string $field = '';

    #[Url(as: 'fakultas', except: '')]
    public string $faculty = '';

    #[Url(as: 'tahap', except: 'initial')]
    public string $stage = 'initial';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('view-reports');
        $this->normalizeFilters();
    }

    public function updated(string $property): void
    {
        if ($property === 'period') {
            $this->call = '';
        }

        $this->normalizeFilters();
    }

    public function resetFilters(): void
    {
        $this->reset('period', 'call', 'scheme', 'field', 'faculty', 'search');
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

        if (! in_array($this->stage, ['initial', 'target', 'final'], true)) {
            $this->stage = 'initial';
        }
        if ($this->period !== '' && ! GrantPeriod::whereKey((int) $this->period)->exists()) {
            $this->period = '';
        }
        if ($this->scheme !== '' && ! GrantScheme::whereKey((int) $this->scheme)->exists()) {
            $this->scheme = '';
        }
        if ($this->call !== '') {
            $call = GrantCall::find((int) $this->call);
            if (! $call || ($this->period !== '' && $call->grant_period_id !== (int) $this->period)) {
                $this->call = '';
            }
        }
        if ($this->field !== '' && ! in_array($this->field, TktMap::fields(), true)) {
            $this->field = '';
        }
    }

    public function with(): array
    {
        $map = new TktMap(
            $this->period !== '' ? (int) $this->period : null,
            $this->call !== '' ? (int) $this->call : null,
            $this->scheme !== '' ? (int) $this->scheme : null,
            $this->field !== '' ? $this->field : null,
            $this->faculty !== '' ? (int) $this->faculty : null,
        );
        $search = mb_strtolower(trim($this->search));

        return [
            'summary' => $map->summary(),
            'heatmap' => $map->heatmap($this->stage),
            'movement' => $map->movement(),
            'bands' => $map->bands(),
            'rows' => $map->rows()->when($search !== '', fn ($rows) => $rows->filter(fn (array $row) => str_contains(mb_strtolower(
                $row['proposal']->code.' '.$row['proposal']->title.' '.$row['proposal']->leader->name
            ), $search))),
            'periods' => GrantPeriod::orderByDesc('year')->get(),
            'calls' => GrantCall::query()
                ->when($this->period !== '', fn ($query) => $query->where('grant_period_id', (int) $this->period))
                ->latest()
                ->get(),
            'schemes' => GrantScheme::where('requires_tkt', true)->orderBy('code')->get(),
            'fields' => TktMap::fields(),
            'faculties' => Faculty::orderBy('name')->get(),
            'scoped' => Auth::user()->scopedFacultyId() !== null,
            'levels' => TktInstrument::LEVELS,
            'stageLabels' => ['initial' => 'TKT Awal', 'target' => 'Target TKT', 'final' => 'TKT Akhir'],
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    @php
        $format = fn (?float $value) => $value === null ? '—' : number_format($value, 1, ',', '.');
        $percent = fn (int $part, int $whole) => $whole ? number_format($part / $whole * 100, 0).'%' : '—';
    @endphp

    <div class="card animate-fadeUp">
        <div class="toolbar">
            <select class="f-input" wire:model.live="period" style="max-width:170px" aria-label="Periode">
                <option value="">Semua periode</option>
                @foreach ($periods as $periodOption)
                    <option value="{{ $periodOption->id }}">{{ $periodOption->name }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="call" style="max-width:260px" aria-label="Pembukaan">
                <option value="">Semua pembukaan</option>
                @foreach ($calls as $callOption)
                    <option value="{{ $callOption->id }}">{{ $callOption->name }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="scheme" style="max-width:200px" aria-label="Skema">
                <option value="">Semua skema</option>
                @foreach ($schemes as $schemeOption)
                    <option value="{{ $schemeOption->id }}">{{ $schemeOption->code }} — {{ $schemeOption->name }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="field" style="max-width:200px" aria-label="Bidang teknologi">
                <option value="">Semua bidang</option>
                @foreach ($fields as $fieldOption)
                    <option value="{{ $fieldOption }}">{{ $fieldOption }}</option>
                @endforeach
            </select>
            <select class="f-input" wire:model.live="faculty" style="max-width:220px" aria-label="Fakultas" @disabled($scoped)>
                <option value="">Semua fakultas</option>
                @foreach ($faculties as $facultyOption)
                    <option value="{{ $facultyOption->id }}">{{ $facultyOption->name }}</option>
                @endforeach
            </select>
            @if ($period !== '' || $call !== '' || $scheme !== '' || $field !== '' || ($faculty !== '' && ! $scoped) || $search !== '')
                <button type="button" class="btn btn-secondary" style="padding:7px 12px;font-size:12.5px" wire:click="resetFilters">
                    <i class="fa-solid fa-xmark"></i>Reset
                </button>
            @endif
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </div>
    </div>

    <div class="stat-grid animate-fadeUp d1">
        @foreach ([
            ['Proposal Terukur', $summary['count'], $summary['validated'].' tervalidasi', 'fa-gauge-high', 'var(--ac)', 'var(--ac-lt)'],
            ['Rata-rata TKT Awal', $format($summary['avgInitial']), 'Target rata-rata '.$format($summary['avgTarget']), 'fa-flag', '#818cf8', 'rgba(99,102,241,.14)'],
            ['Rata-rata TKT Akhir', $format($summary['avgFinal']), $summary['withFinal'].' proposal terukur akhir', 'fa-flag-checkered', '#34d399', 'rgba(16,185,129,.14)'],
            ['Target Tercapai', $percent($summary['targetMet'], $summary['withFinal']), $summary['raised'].' naik level', 'fa-bullseye', '#f59e0b', 'rgba(245,158,11,.14)'],
        ] as [$label, $value, $hint, $icon, $color, $background])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div class="min-w-0">
                    <div class="stat-num">{{ $value }}</div>
                    <div class="stat-label">{{ $label }}</div>
                    <div style="font-size:11px;color:var(--muted);margin-top:2px">{{ $hint }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-table-cells a-text"></i>Sebaran per Bidang Teknologi</div>
            <div class="tab-group">
                @foreach ($stageLabels as $key => $label)
                    <button type="button" @class(['tab-btn', 'active' => $stage === $key]) wire:click="$set('stage', '{{ $key }}')">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl tkt-heatmap">
                <thead>
                    <tr>
                        <th>Bidang</th>
                        @foreach ($levels as $level)
                            <th style="text-align:center">TKT {{ $level }}</th>
                        @endforeach
                        <th style="text-align:right">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($heatmap['rows'] as $fieldName => $counts)
                        <tr wire:key="heat-{{ md5($fieldName) }}">
                            <td class="td-main" style="white-space:nowrap">{{ $fieldName }}</td>
                            @foreach ($levels as $level)
                                @php $count = $counts[$level]; @endphp
                                <td style="text-align:center;padding:4px">
                                    <span class="heat-cell" title="{{ $fieldName }} · TKT {{ $level }}: {{ $count }} proposal"
                                        style="--heat: {{ $heatmap['max'] ? round(10 + $count / $heatmap['max'] * 45) : 0 }}%;{{ $count ? '' : 'background:transparent;color:var(--muted)' }}">
                                        {{ $count ?: '·' }}
                                    </span>
                                </td>
                            @endforeach
                            <td style="text-align:right;font-weight:700">{{ array_sum($counts) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($levels) + 2 }}" style="text-align:center;color:var(--muted);padding:28px">
                                Belum ada data {{ mb_strtolower($stageLabels[$stage]) }} pada cakupan ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:10px 16px;font-size:11.5px;color:var(--muted);border-top:1px solid var(--border)">
            Warna makin pekat = makin banyak proposal. Level memakai hasil validasi bila sudah divalidasi, selain itu hasil hitung sistem.
        </div>
    </div>

    <div class="animate-fadeUp d2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px">
        <div class="card">
            <div class="card-header"><div class="card-title">Tahap Riset</div></div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Kelompok</th>
                            <th style="text-align:right">Awal</th>
                            <th style="text-align:right">Target</th>
                            <th style="text-align:right">Akhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($bands as $label => $counts)
                            <tr>
                                <td class="td-main">{{ $label }}</td>
                                <td style="text-align:right">{{ $counts['initial'] }}</td>
                                <td style="text-align:right">{{ $counts['target'] }}</td>
                                <td style="text-align:right">{{ $counts['final'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><div class="card-title">Pergeseran TKT Awal → Akhir</div></div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:12px">
                @php $movementMax = max(1, ...array_values($movement)); @endphp
                @foreach ($movement as $label => $count)
                    <div title="{{ $label }}: {{ $count }} proposal">
                        <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px">
                            <span>{{ $label }}</span><strong>{{ $count }}</strong>
                        </div>
                        <div class="prog-bar"><div class="prog-fill" style="width:{{ round($count / $movementMax * 100) }}%"></div></div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card animate-fadeUp d3">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-list a-text"></i>Daftar Proposal</div>
            <div class="f-input-icon" style="min-width:200px;max-width:280px;flex:1">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="f-input" style="width:100%" placeholder="Cari kode, judul, ketua..." wire:model.live.debounce.300ms="search">
            </div>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Proposal</th>
                        <th>Bidang</th>
                        <th style="text-align:center">Awal</th>
                        <th style="text-align:center">Target</th>
                        <th style="text-align:center">Akhir</th>
                        <th>Capaian</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php $proposal = $row['proposal']; @endphp
                        <tr wire:key="tkt-row-{{ $proposal->id }}">
                            <td class="td-main" style="min-width:240px">
                                <code class="a-text" style="font-size:11.5px;font-weight:700">{{ $proposal->code }}</code>
                                <span class="badge badge-gray" style="margin-left:4px">{{ $proposal->scheme->code }}</span>
                                <div>{{ $proposal->title }}</div>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $proposal->leader->name }} · {{ $proposal->call->name }}</div>
                            </td>
                            <td style="font-size:12.5px;white-space:nowrap">{{ $row['field'] }}</td>
                            <td style="text-align:center">
                                <strong>{{ $row['initial'] }}</strong>
                                @unless ($row['initialValidated'])
                                    <div style="font-size:10.5px;color:var(--muted)">belum valid</div>
                                @endunless
                            </td>
                            <td style="text-align:center">{{ $row['target'] ?? '—' }}</td>
                            <td style="text-align:center">
                                @if ($row['final'] !== null)
                                    <strong>{{ $row['final'] }}</strong>
                                    @unless ($row['finalValidated'])
                                        <div style="font-size:10.5px;color:var(--muted)">belum valid</div>
                                    @endunless
                                @else
                                    <span style="color:var(--muted)">—</span>
                                @endif
                            </td>
                            <td>
                                @if ($row['final'] === null)
                                    <span class="badge badge-gray">Berjalan</span>
                                @elseif ($row['target'] !== null && $row['final'] >= $row['target'])
                                    <span class="badge badge-green"><i class="fa-solid fa-check" style="font-size:9px"></i>Target tercapai</span>
                                @elseif ($row['final'] > $row['initial'])
                                    <span class="badge badge-blue"><i class="fa-solid fa-arrow-up" style="font-size:9px"></i>Naik {{ $row['final'] - $row['initial'] }}</span>
                                @else
                                    <span class="badge badge-amber">Belum naik</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                <a href="{{ route('proposals.tkt', $proposal) }}" wire:navigate class="row-btn" title="Rincian TKT" style="display:inline-grid">
                                    <i class="fa-solid fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-map"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Belum ada data TKT</div>
                                    <p style="font-size:13px;margin-top:4px">Proposal muncul setelah diajukan dengan pengukuran TKT awal.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
