<?php

namespace App\Support\Research;

use App\Enums\ActivityType;
use App\Enums\FundingCategory;
use App\Enums\ProposalStatus;
use App\Enums\ResearchRecordType;
use App\Models\Faculty;
use App\Models\Proposal;
use App\Models\ResearchRecord;
use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rekap profil riset seluruh dosen untuk pimpinan/LPPM: kelengkapan identitas, jumlah publikasi,
 * jurnal bereputasi, HKI, dan kegiatan penelitian/pengabdian. Dapat dibatasi per fakultas dan tahun.
 */
class ResearchRecap
{
    public function __construct(
        private ?int $facultyId = null,
        private ?int $sinceYear = null,
        private ?string $search = null,
        private ?bool $complete = null,
    ) {}

    /**
     * Dosen yang masuk cakupan filter (tanpa agregat).
     */
    public function lecturerScope(): Builder
    {
        return User::query()
            ->whereHas('roles', fn (Builder $query) => $query->where('name', Role::DOSEN))
            ->when($this->facultyId, fn (Builder $query) => $query->where('faculty_id', $this->facultyId))
            ->when(filled($this->search), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('nidn', 'like', '%'.$this->search.'%')))
            ->when($this->complete === true, fn (Builder $query) => $query->whereHas('researcherProfile', fn (Builder $query) => $query->complete()))
            ->when($this->complete === false, fn (Builder $query) => $query->whereDoesntHave('researcherProfile', fn (Builder $query) => $query->complete()));
    }

    /**
     * Dosen beserta jumlah rekam per kelompok.
     */
    public function lecturers(): Builder
    {
        $publicationTypes = self::publicationTypes();
        $records = fn (Builder $query) => $query->when($this->sinceYear, fn (Builder $query) => $query->where('year', '>=', $this->sinceYear));

        return $this->lecturerScope()
            ->with(['researcherProfile', 'faculty', 'studyProgram'])
            ->withCount([
                'researchRecords as publications_count' => fn (Builder $query) => $records($query)->whereIn('type', $publicationTypes),
                'researchRecords as reputable_count' => fn (Builder $query) => $records($query)->whereIn('quartile', ResearchRecord::QUARTILES),
                'researchRecords as ipr_count' => fn (Builder $query) => $records($query)->where('type', ResearchRecordType::IntellectualProperty),
                'researchRecords as activities_count' => fn (Builder $query) => $records($query)->whereIn('type', [ResearchRecordType::Research, ResearchRecordType::CommunityService]),
            ])
            ->withSum(['researchRecords as citations_sum' => fn (Builder $query) => $records($query)], 'citations')
            ->orderBy('name');
    }

    /**
     * @return array{lecturers: int, complete: int, publications: int, reputable: int, ipr: int, activities: int, citations: int}
     */
    public function summary(): array
    {
        $lecturers = $this->lecturers()->get();

        return [
            'lecturers' => $lecturers->count(),
            'complete' => $lecturers->filter(fn (User $user) => $user->hasCompleteResearchIdentifiers())->count(),
            'publications' => (int) $lecturers->sum('publications_count'),
            'reputable' => (int) $lecturers->sum('reputable_count'),
            'ipr' => (int) $lecturers->sum('ipr_count'),
            'activities' => (int) $lecturers->sum('activities_count'),
            'citations' => (int) $lecturers->sum('citations_sum'),
        ];
    }

    /**
     * Tahun pada grafik tren: dari filter "sejak" (bawaan 5 tahun ke belakang) sampai tahun berjalan, maksimal 10 tahun.
     *
     * @return list<int>
     */
    public function trendYears(): array
    {
        $end = (int) now()->year;

        return range(max($this->sinceYear ?? $end - 5, $end - 9), $end);
    }

    /**
     * Publikasi per tahun: jurnal bereputasi (Q1–Q4), terakreditasi SINTA, dan lainnya.
     *
     * @return array<string, list<int>>
     */
    public function publicationTrend(): array
    {
        return $this->yearlyCounts(
            $this->recordsInScope()->whereIn('research_records.type', self::publicationTypes()),
            [
                'reputable' => 'quartile is not null',
                'sinta' => 'quartile is null and sinta_rank is not null',
                'other' => 'quartile is null and sinta_rank is null',
            ],
        );
    }

    /**
     * HKI, penelitian, dan pengabdian per tahun (dari Profil Riset: SISTER/impor/manual).
     *
     * @return array<string, list<int>>
     */
    public function activityTrend(): array
    {
        $types = [ResearchRecordType::IntellectualProperty, ResearchRecordType::Research, ResearchRecordType::CommunityService];

        return $this->yearlyCounts(
            $this->recordsInScope()->whereIn('research_records.type', $types),
            [
                'ipr' => "type = '".ResearchRecordType::IntellectualProperty->value."'",
                'research' => "type = '".ResearchRecordType::Research->value."'",
                'community' => "type = '".ResearchRecordType::CommunityService->value."'",
            ],
        );
    }

    /**
     * Publikasi per fakultas (atau per program studi bila rekap dibatasi satu fakultas), beserta jumlah dosen.
     *
     * @return list<array{label: string, publications: int, lecturers: int}>
     */
    public function publicationsByUnit(): array
    {
        $column = $this->facultyId ? 'study_program_id' : 'faculty_id';

        $lecturers = $this->lecturerScope()->selectRaw("{$column} as unit_id, count(*) as total")->groupBy($column)->pluck('total', 'unit_id');
        $publications = $this->recordsInScope()
            ->whereIn('research_records.type', self::publicationTypes())
            ->join('users', 'users.id', '=', 'research_records.user_id')
            ->selectRaw("users.{$column} as unit_id, count(*) as total")
            ->groupBy("users.{$column}")
            ->pluck('total', 'unit_id');

        $ids = $lecturers->keys()->merge($publications->keys())->filter()->unique();
        $labels = $this->facultyId
            ? StudyProgram::whereIn('id', $ids)->get()->mapWithKeys(fn (StudyProgram $program) => [$program->id => $program->fullName()])
            : Faculty::whereIn('id', $ids)->pluck('name', 'id');

        return $lecturers->keys()->merge($publications->keys())->unique()
            ->map(fn ($id) => [
                'label' => $id ? ($labels[$id] ?? 'Unit #'.$id) : ($this->facultyId ? 'Prodi belum diatur' : 'Fakultas belum diatur'),
                'publications' => (int) ($publications[$id] ?? 0),
                'lecturers' => (int) ($lecturers[$id] ?? 0),
            ])
            ->sortByDesc('publications')
            ->values()
            ->all();
    }

    /**
     * Tabel penelitian & PkM DTPS format LKPS: jumlah judul per kelompok sumber pembiayaan untuk TS-2, TS-1, TS
     * (TS = tahun berjalan). Termasuk hibah internal SIMHIT yang didanai (kelompok Perguruan Tinggi/Mandiri).
     *
     * @return array{years: list<int>, rows: array<string, array{label: string, research: list<int>, community: list<int>}>, uncategorized: int}
     */
    public function lkpsTable(): array
    {
        $end = (int) now()->year;
        $years = [$end - 2, $end - 1, $end];
        $empty = fn () => array_fill(0, 3, 0);
        $rows = collect(FundingCategory::lkpsGroups())
            ->map(fn (string $label) => ['label' => $label, 'research' => $empty(), 'community' => $empty()])
            ->all();

        $records = ResearchRecord::query()
            ->whereIn('user_id', $this->lecturerScope()->select('users.id'))
            ->whereIn('type', [ResearchRecordType::Research, ResearchRecordType::CommunityService])
            ->whereBetween('year', [$years[0], $end])
            ->get(['id', 'type', 'year', 'funding_category']);

        foreach ($records->whereNotNull('funding_category') as $record) {
            $column = $record->type === ResearchRecordType::Research ? 'research' : 'community';
            $rows[$record->funding_category->lkpsGroup()][$column][$record->year - $years[0]]++;
        }

        Proposal::query()
            ->whereIn('status', collect(ProposalStatus::cases())->filter->isFunded()->values()->all())
            ->whereIn('leader_id', $this->lecturerScope()->select('users.id'))
            ->with(['call.period', 'scheme'])
            ->get()
            ->each(function (Proposal $proposal) use (&$rows, $years) {
                $year = (int) $proposal->call?->period?->year;
                if ($year >= $years[0] && $year <= $years[2]) {
                    $column = $proposal->scheme->activity_type === ActivityType::Research ? 'research' : 'community';
                    $rows[FundingCategory::Internal->lkpsGroup()][$column][$year - $years[0]]++;
                }
            });

        return ['years' => $years, 'rows' => $rows, 'uncategorized' => $records->whereNull('funding_category')->count()];
    }

    /**
     * Jumlah penelitian & PkM per sumber pendanaan (rekam Profil Riset + hibah internal SIMHIT), mengikuti filter tahun.
     *
     * @return list<array{label: string, value: int}>
     */
    public function fundingBreakdown(): array
    {
        $counts = $this->recordsInScope()
            ->whereIn('research_records.type', [ResearchRecordType::Research, ResearchRecordType::CommunityService])
            ->selectRaw('funding_category, count(*) as total')
            ->groupBy('funding_category')
            ->toBase()
            ->pluck('total', 'funding_category');

        $internalGrants = Proposal::query()
            ->whereIn('status', collect(ProposalStatus::cases())->filter->isFunded()->values()->all())
            ->whereIn('leader_id', $this->lecturerScope()->select('users.id'))
            ->when($this->sinceYear, fn (Builder $query) => $query->whereHas('call.period', fn (Builder $query) => $query->where('year', '>=', $this->sinceYear)))
            ->count();

        $rows = collect(FundingCategory::cases())
            ->map(fn (FundingCategory $category) => [
                'label' => $category->label(),
                'value' => (int) ($counts[$category->value] ?? 0) + ($category === FundingCategory::Internal ? $internalGrants : 0),
            ]);

        if (($counts[''] ?? 0) > 0) {
            $rows->push(['label' => 'Belum dikategorikan', 'value' => (int) $counts['']]);
        }

        return $rows->filter(fn (array $row) => $row['value'] > 0)->sortByDesc('value')->values()->all();
    }

    /**
     * Lembar LKPS untuk ekspor Excel.
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    public function lkpsSheet(): array
    {
        $table = $this->lkpsTable();
        [$ts2, $ts1, $ts] = $table['years'];
        $rows = [];

        foreach (['research' => 'Penelitian', 'community' => 'PkM'] as $column => $label) {
            foreach ($table['rows'] as $row) {
                $rows[] = [$label, $row['label'], ...$row[$column], array_sum($row[$column])];
            }
        }

        return [['Kegiatan', 'Sumber Pembiayaan', "TS-2 ({$ts2})", "TS-1 ({$ts1})", "TS ({$ts})", 'Jumlah'], $rows];
    }

    /**
     * Rekam riset milik dosen dalam cakupan, dengan filter tahun.
     */
    private function recordsInScope(): Builder
    {
        return ResearchRecord::query()
            ->whereIn('research_records.user_id', $this->lecturerScope()->select('users.id'))
            ->when($this->sinceYear, fn (Builder $query) => $query->where('research_records.year', '>=', $this->sinceYear));
    }

    /**
     * Hitung rekam per tahun untuk setiap kondisi; hasil berurutan mengikuti trendYears().
     *
     * @param  array<string, string>  $conditions  kunci => kondisi SQL tetap (bukan masukan pengguna)
     * @return array<string, list<int>>
     */
    private function yearlyCounts(Builder $query, array $conditions): array
    {
        $years = $this->trendYears();
        $sums = collect($conditions)->map(fn (string $condition, string $key) => "sum(case when {$condition} then 1 else 0 end) as {$key}")->implode(', ');

        $rows = $query
            ->whereBetween('research_records.year', [min($years), max($years)])
            ->selectRaw("research_records.year as year, {$sums}")
            ->groupBy('research_records.year')
            ->toBase()
            ->get()
            ->keyBy('year');

        return collect($conditions)
            ->map(fn (string $condition, string $key) => array_map(fn (int $year) => (int) ($rows[$year]->{$key} ?? 0), $years))
            ->all();
    }

    /**
     * @return list<string>
     */
    private static function publicationTypes(): array
    {
        return collect(ResearchRecordType::cases())->filter->isPublication()->map->value->values()->all();
    }

    /**
     * Lembar rekap per dosen untuk ekspor Excel.
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    public function lecturerSheet(): array
    {
        return [
            ['Nama', 'NIDN', 'Fakultas', 'Program Studi', 'ORCID', 'ID SINTA', 'Scopus ID', 'Google Scholar', 'Identitas Lengkap',
                'Skor SINTA', 'Skor SINTA 3 Th', 'h-index Scopus', 'h-index Scholar', 'Publikasi', 'Jurnal Bereputasi (Q1–Q4)', 'HKI',
                'Penelitian & Pengabdian', 'Total Sitasi'],
            $this->lecturers()->get()->map(fn (User $user) => [
                $user->name,
                $user->nidn,
                $user->faculty?->name,
                $user->studyProgram?->fullName(),
                $user->researcherProfile?->orcid,
                $user->researcherProfile?->sinta_id,
                $user->researcherProfile?->has_no_scopus ? 'Belum memiliki' : $user->researcherProfile?->scopus_id,
                $user->researcherProfile?->scholarUrl(),
                $user->hasCompleteResearchIdentifiers() ? 'Ya' : 'Belum',
                $user->researcherProfile?->sinta_score,
                $user->researcherProfile?->sinta_score_3yr,
                $user->researcherProfile?->h_index_scopus,
                $user->researcherProfile?->h_index_scholar,
                $user->publications_count,
                $user->reputable_count,
                $user->ipr_count,
                $user->activities_count,
                (int) $user->citations_sum,
            ])->all(),
        ];
    }

    /**
     * Lembar seluruh rekam riset dosen yang masuk cakupan rekap.
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    public function recordSheet(): array
    {
        /** @var Collection<int, ResearchRecord> $records */
        $records = ResearchRecord::query()
            ->whereIn('user_id', $this->lecturers()->select('users.id'))
            ->when($this->sinceYear, fn (Builder $query) => $query->where('year', '>=', $this->sinceYear))
            ->with(['user', 'parent'])
            ->orderBy('user_id')
            ->orderByDesc('year')
            ->get();

        return [
            ['Dosen', 'NIDN', 'Jenis', 'Judul', 'Tahun', 'Tahun Selesai', 'Jurnal/Penerbit/Skema', 'Penulis', 'DOI', 'ISSN', 'Kuartil',
                'Peringkat SINTA', 'Sitasi', 'Jenis HKI', 'Nomor HKI', 'Status HKI', 'Tanggal HKI', 'Peran', 'Sumber Pendanaan', 'Lingkup',
                'Kelompok LKPS', 'Nama Pemberi Dana', 'Jumlah Dana', 'Luaran dari', 'Sumber Data', 'Status Verifikasi'],
            $records->map(fn (ResearchRecord $record) => [
                $record->user->name,
                $record->user->nidn,
                $record->type->label(),
                $record->title,
                $record->year,
                $record->year_end,
                $record->venue,
                $record->authors,
                $record->doi,
                $record->issn,
                $record->quartile,
                $record->sinta_rank ? 'S'.$record->sinta_rank : null,
                $record->citations,
                $record->iprKindLabel(),
                $record->ipr_number,
                $record->iprStatusLabel(),
                $record->ipr_date?->format('Y-m-d'),
                $record->role ? ResearchRecord::ROLES[$record->role] : null,
                $record->funding_category?->label(),
                $record->scope?->label(),
                $record->funding_category ? FundingCategory::lkpsGroups()[$record->funding_category->lkpsGroup()] : null,
                $record->funding_source,
                $record->funding_amount !== null ? (float) $record->funding_amount : null,
                $record->parent?->title,
                $record->source->label(),
                match (true) {
                    $record->isVerified() => 'Terverifikasi',
                    $record->isRejected() => 'Ditolak',
                    default => 'Menunggu',
                },
            ])->all(),
        ];
    }
}
