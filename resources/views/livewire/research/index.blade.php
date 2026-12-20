<?php

use App\Models\Faculty;
use App\Models\JournalRanking;
use App\Support\Research\ResearchRecap;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Rekap profil riset seluruh dosen untuk pimpinan/LPPM: kelengkapan identitas peneliti, publikasi,
 * jurnal bereputasi, HKI, dan kegiatan; ekspor Excel dan impor daftar jurnal Scimago.
 */
new #[Layout('layouts.app', ['header' => 'Rekap Riset Dosen', 'subtitle' => 'Laporan & Informasi'])] #[Title('Rekap Riset Dosen')] class extends Component
{
    use WithPagination;

    #[Url(as: 'fakultas', except: '')]
    public string $faculty = '';

    #[Url(as: 'sejak', except: '')]
    public string $sinceYear = '';

    #[Url(as: 'kelengkapan', except: '')]
    public string $completeness = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('view-reports');
        $this->normalizeFilters();
    }

    public function updated(string $property): void
    {
        $this->normalizeFilters();
        $this->resetPage();
    }

    protected function normalizeFilters(): void
    {
        $scoped = Auth::user()->scopedFacultyId();
        if ($scoped !== null) {
            $this->faculty = (string) $scoped;
        } elseif ($this->faculty !== '' && ! Faculty::whereKey((int) $this->faculty)->exists()) {
            $this->faculty = '';
        }

        if ($this->sinceYear !== '' && ((int) $this->sinceYear < 1950 || (int) $this->sinceYear > now()->year)) {
            $this->sinceYear = '';
        }

        if (! in_array($this->completeness, ['', 'lengkap', 'belum'], true)) {
            $this->completeness = '';
        }

        $this->search = mb_substr($this->search, 0, 100);
    }

    public function with(): array
    {
        $recap = new ResearchRecap(
            $this->faculty !== '' ? (int) $this->faculty : null,
            $this->sinceYear !== '' ? (int) $this->sinceYear : null,
            trim($this->search) ?: null,
            match ($this->completeness) {
                'lengkap' => true,
                'belum' => false,
                default => null,
            },
        );

        $years = $recap->trendYears();
        $publications = $recap->publicationTrend();
        $activities = $recap->activityTrend();

        return [
            'lkps' => $recap->lkpsTable(),
            'funding' => $recap->fundingBreakdown(),
            'summary' => $recap->summary(),
            'years' => $years,
            'publicationSeries' => [
                ['label' => 'Jurnal bereputasi (Q1–Q4)', 'color' => 'var(--series-1)', 'values' => $publications['reputable']],
                ['label' => 'Terakreditasi SINTA', 'color' => 'var(--series-2)', 'values' => $publications['sinta']],
                ['label' => 'Publikasi lainnya', 'color' => 'var(--series-3)', 'values' => $publications['other']],
            ],
            'activitySeries' => [
                ['label' => 'HKI', 'color' => 'var(--series-4)', 'values' => $activities['ipr']],
                ['label' => 'Penelitian', 'color' => 'var(--series-5)', 'values' => $activities['research']],
                ['label' => 'Pengabdian', 'color' => 'var(--series-6)', 'values' => $activities['community']],
            ],
            'units' => collect($recap->publicationsByUnit())->map(fn (array $unit) => [
                'label' => $unit['label'],
                'value' => $unit['publications'],
                'note' => $unit['lecturers'].' dosen · '.($unit['lecturers'] > 0 ? number_format($unit['publications'] / $unit['lecturers'], 1, ',', '.') : '0').' per dosen',
            ])->all(),
            'lecturers' => $recap->lecturers()->paginate(20),
            'faculties' => Faculty::orderBy('name')->get(),
            'isScoped' => Auth::user()->scopedFacultyId() !== null,
            'exportQuery' => array_filter(['fakultas' => $this->faculty, 'sejak' => $this->sinceYear, 'kelengkapan' => $this->completeness, 'q' => trim($this->search)]),
            'scimago' => ['count' => JournalRanking::count(), 'year' => JournalRanking::max('year')],
            'canImport' => Auth::user()->can('manage-grant-program'),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
            <div style="min-width:200px;flex:1">
                <label class="f-label" for="filter-faculty">Fakultas</label>
                <select id="filter-faculty" class="f-input" wire:model.live="faculty" style="width:100%" @disabled($isScoped)>
                    <option value="">Semua fakultas</option>
                    @foreach ($faculties as $facultyOption)
                        <option value="{{ $facultyOption->id }}">{{ $facultyOption->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="width:150px">
                <label class="f-label" for="filter-since">Karya sejak tahun</label>
                <select id="filter-since" class="f-input" wire:model.live="sinceYear" style="width:100%">
                    <option value="">Semua tahun</option>
                    @foreach (range(now()->year, now()->year - 9) as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </select>
            </div>
            <div style="width:180px">
                <label class="f-label" for="filter-complete">Identitas Peneliti</label>
                <select id="filter-complete" class="f-input" wire:model.live="completeness" style="width:100%">
                    <option value="">Semua</option>
                    <option value="lengkap">Sudah lengkap</option>
                    <option value="belum">Belum lengkap</option>
                </select>
            </div>
            <div style="min-width:180px;flex:1">
                <label class="f-label" for="filter-search">Cari dosen</label>
                <input id="filter-search" type="search" class="f-input" wire:model.live.debounce.400ms="search" placeholder="Nama atau NIDN" style="width:100%">
            </div>
            <a href="{{ route('research.export', $exportQuery) }}" class="btn btn-primary" style="padding:8px 14px;font-size:12.5px">
                <i class="fa-solid fa-file-excel"></i>Ekspor Excel
            </a>
        </div>
    </div>

    <div class="stat-grid animate-fadeUp d1">
        @foreach ([
            ['fa-users', 'Dosen', $summary['lecturers'], 'var(--ac)', 'var(--ac-lt)', $summary['complete'].' identitas lengkap ('.($summary['lecturers'] ? round($summary['complete'] / $summary['lecturers'] * 100) : 0).'%)'],
            ['fa-file-lines', 'Publikasi', $summary['publications'], '#818cf8', 'rgba(99,102,241,.14)', $summary['reputable'].' di jurnal bereputasi (Q1–Q4)'],
            ['fa-certificate', 'HKI', $summary['ipr'], '#f59e0b', 'rgba(245,158,11,.14)', 'hak cipta, paten, merek, dll.'],
            ['fa-flask', 'Penelitian & PkM', $summary['activities'], '#34d399', 'rgba(16,185,129,.14)', number_format($summary['citations'], 0, ',', '.').' total sitasi'],
        ] as [$icon, $label, $value, $color, $bg, $hint])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $bg }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
                <div>
                    <div class="stat-num">{{ number_format($value, 0, ',', '.') }}</div>
                    <div class="stat-label">{{ $label }}</div>
                    <div style="font-size:11px;color:var(--muted);margin-top:2px">{{ $hint }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-5 animate-fadeUp d2" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr))" wire:loading.class="opacity-60">
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-chart-column a-text"></i>Tren Publikasi</div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Jumlah publikasi dosen per tahun terbit, {{ min($years) }}–{{ max($years) }}</div>
                </div>
            </div>
            <div class="card-body">
                <x-charts.stacked-columns :categories="$years" :series="$publicationSeries" unit="publikasi" label="Tren publikasi per tahun" />
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-chart-column a-text"></i>Tren HKI, Penelitian & Pengabdian</div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Dari Profil Riset (SISTER, impor, input manual), {{ min($years) }}–{{ max($years) }}</div>
                </div>
            </div>
            <div class="card-body">
                <x-charts.stacked-columns :categories="$years" :series="$activitySeries" unit="kegiatan" label="Tren HKI, penelitian, dan pengabdian per tahun" />
            </div>
        </div>
    </div>

    <div class="card animate-fadeUp d2" wire:loading.class="opacity-60">
        <div class="card-header">
            <div>
                <div class="card-title"><i class="fa-solid fa-building-columns a-text"></i>Publikasi per {{ $faculty !== '' ? 'Program Studi' : 'Fakultas' }}</div>
                <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Jumlah publikasi{{ $sinceYear !== '' ? ' sejak '.$sinceYear : '' }} dan rata-rata per dosen</div>
            </div>
        </div>
        <div class="card-body">
            <x-charts.bar-list :rows="$units" />
        </div>
    </div>

    <div class="grid gap-5 animate-fadeUp d2" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr))" wire:loading.class="opacity-60">
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-table a-text"></i>Penelitian & PkM per Sumber Pembiayaan (LKPS)</div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Jumlah judul TS-2 s.d. TS menurut tahun mulai; termasuk hibah internal {{ config('app.name') }}. Tidak terpengaruh filter tahun.</div>
                </div>
            </div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Sumber Pembiayaan</th>
                            @foreach ($lkps['years'] as $index => $year)
                                <th style="text-align:right;white-space:nowrap">TS{{ $index < 2 ? '-'.(2 - $index) : '' }}<div style="font-weight:400;font-size:11px">{{ $year }}</div></th>
                            @endforeach
                            <th style="text-align:right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (['research' => 'Penelitian', 'community' => 'Pengabdian kepada Masyarakat'] as $column => $label)
                            <tr><td colspan="5" style="font-size:12px;font-weight:700;background:var(--surface2)">{{ $label }}</td></tr>
                            @foreach ($lkps['rows'] as $row)
                                <tr>
                                    <td style="font-size:12.5px">{{ $row['label'] }}</td>
                                    @foreach ($row[$column] as $value)
                                        <td style="text-align:right;font-variant-numeric:tabular-nums">{{ $value }}</td>
                                    @endforeach
                                    <td style="text-align:right;font-weight:600;font-variant-numeric:tabular-nums">{{ array_sum($row[$column]) }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($lkps['uncategorized'] > 0)
                <div class="alert alert-warning" style="margin:12px 16px">
                    <i class="fa-solid fa-circle-exclamation" style="margin-top:2px"></i>
                    <span>{{ $lkps['uncategorized'] }} penelitian/pengabdian pada rentang ini belum memiliki sumber pendanaan sehingga belum terhitung. Minta dosen melengkapinya di Profil Riset.</span>
                </div>
            @endif
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-hand-holding-dollar a-text"></i>Penelitian & PkM per Sumber Pendanaan</div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Jumlah judul{{ $sinceYear !== '' ? ' sejak '.$sinceYear : '' }}, termasuk hibah internal {{ config('app.name') }}</div>
                </div>
            </div>
            <div class="card-body">
                <x-charts.bar-list :rows="$funding" color="var(--series-5)" />
            </div>
        </div>
    </div>

    <div class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-chart-simple a-text"></i>Rekap per Dosen</div>
            <span style="font-size:12px;color:var(--muted)">Penelitian & PkM di sini adalah data SISTER/manual; hibah internal tampil di profil masing-masing.</span>
        </div>
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Dosen</th>
                        <th>Identitas</th>
                        <th style="text-align:right">Skor SINTA</th>
                        <th style="text-align:right">Publikasi</th>
                        <th style="text-align:right">Q1–Q4</th>
                        <th style="text-align:right">HKI</th>
                        <th style="text-align:right">Penelitian & PkM</th>
                        <th style="text-align:right">Sitasi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lecturers as $lecturer)
                        @php($profile = $lecturer->researcherProfile)
                        <tr wire:key="lecturer-{{ $lecturer->id }}">
                            <td class="td-main" style="min-width:220px">
                                <a href="{{ route('research.show', $lecturer) }}" wire:navigate class="link" style="font-weight:600">{{ $lecturer->name }}</a>
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ collect([$lecturer->nidn, $lecturer->studyProgram?->fullName() ?? $lecturer->faculty?->name])->filter()->implode(' · ') }}</div>
                            </td>
                            <td style="white-space:nowrap">
                                @foreach ([['ORCID', $profile?->orcid], ['SINTA', $profile?->sinta_id], ['Scopus', $profile?->scopus_id ?: ($profile?->has_no_scopus ? 'belum memiliki' : null)], ['Scholar', $profile?->scholar_id]] as [$label, $value])
                                    <span class="badge {{ $value ? 'badge-green' : 'badge-gray' }}" title="{{ $label }}: {{ $value ?: 'belum diisi' }}" style="font-size:10.5px">{{ $label }}</span>
                                @endforeach
                            </td>
                            <td style="text-align:right">{{ $profile?->sinta_score !== null ? number_format($profile->sinta_score, 0, ',', '.') : '—' }}</td>
                            <td style="text-align:right">{{ $lecturer->publications_count }}</td>
                            <td style="text-align:right">{{ $lecturer->reputable_count }}</td>
                            <td style="text-align:right">{{ $lecturer->ipr_count }}</td>
                            <td style="text-align:right">{{ $lecturer->activities_count }}</td>
                            <td style="text-align:right">{{ number_format((int) $lecturer->citations_sum, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="fa-solid fa-users"></i></div>
                                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Tidak ada dosen yang cocok dengan filter</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $lecturers->links('partials.pagination') }}
    </div>

    <div class="card animate-fadeUp d3">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-ranking-star a-text"></i>Daftar Jurnal Scimago (SJR)</div>
            @if ($scimago['count'] > 0)
                <span class="badge badge-green">{{ number_format($scimago['count'], 0, ',', '.') }} ISSN · data {{ $scimago['year'] }}</span>
            @else
                <span class="badge badge-amber">Belum diimpor</span>
            @endif
        </div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:12px">
            <p style="font-size:12.5px;color:var(--sub)">
                Acuan kuartil (Q1–Q4) dan status terindeks Scopus tanpa langganan Scopus. Rekam riset ber-ISSN otomatis mendapat kuartil dari daftar ini.
                Unduh berkas CSV gratis di <a href="https://www.scimagojr.com/journalrank.php" target="_blank" rel="noopener" class="link">scimagojr.com</a> (tombol <em>Download data</em>), lalu impor setiap tahun.
            </p>
            @if ($canImport)
                <form method="POST" action="{{ route('research.journals.import') }}" enctype="multipart/form-data" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
                    @csrf
                    <div style="min-width:240px;flex:1">
                        <label class="f-label" for="scimago-file">Berkas CSV Scimago</label>
                        <input id="scimago-file" type="file" name="file" accept=".csv,.txt" class="f-input @error('file') is-invalid @enderror" required style="width:100%">
                        <div class="f-hint">Batas unggah server saat ini: {{ ini_get('upload_max_filesize') }}.</div>
                        @error('file') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div style="width:130px">
                        <label class="f-label" for="scimago-year">Tahun data</label>
                        <input id="scimago-year" type="number" name="year" min="2000" max="{{ now()->year + 1 }}" value="{{ old('year', now()->year - 1) }}" class="f-input @error('year') is-invalid @enderror" required style="width:100%">
                        @error('year') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <button type="submit" class="btn btn-secondary" style="padding:8px 14px;font-size:12.5px">
                        <i class="fa-solid fa-upload"></i>Impor & Terapkan
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
