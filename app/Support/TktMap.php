<?php

namespace App\Support;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\TktInstrument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Data Peta TKT: posisi TKT awal, target, dan akhir setiap proposal yang memakai TKT,
 * dikelompokkan per bidang teknologi (bidang instrumen TKT).
 */
class TktMap
{
    /**
     * Kelompok tahap riset menurut rentang TKT.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const BANDS = [
        'Riset Dasar (TKT 1–3)' => [1, 3],
        'Riset Terapan (TKT 4–6)' => [4, 6],
        'Pengembangan (TKT 7–9)' => [7, 9],
    ];

    /**
     * @var Collection<int, array{proposal: Proposal, field: string, initial: ?int, target: ?int, final: ?int, initialValidated: bool, finalValidated: bool}>|null
     */
    private ?Collection $rows = null;

    public function __construct(
        private ?int $periodId = null,
        private ?int $callId = null,
        private ?int $schemeId = null,
        private ?string $field = null,
        private ?int $facultyId = null,
    ) {}

    /**
     * Satu baris per proposal yang sudah diajukan dan memiliki pengukuran TKT awal.
     *
     * @return Collection<int, array{proposal: Proposal, field: string, initial: ?int, target: ?int, final: ?int, initialValidated: bool, finalValidated: bool}>
     */
    public function rows(): Collection
    {
        return $this->rows ??= Proposal::query()
            ->with(['call.period', 'scheme', 'leader', 'tktAssessments.instrument'])
            ->whereNotIn('status', [ProposalStatus::Draft])
            ->whereHas('scheme', fn (Builder $query) => $query->where('requires_tkt', true))
            ->when($this->callId, fn (Builder $query) => $query->where('grant_call_id', $this->callId))
            ->when($this->periodId && ! $this->callId, fn (Builder $query) => $query->whereHas('call', fn (Builder $query) => $query->where('grant_period_id', $this->periodId)))
            ->when($this->schemeId, fn (Builder $query) => $query->where('grant_scheme_id', $this->schemeId))
            ->when($this->facultyId, fn (Builder $query) => $query->whereHas('leader', fn (Builder $query) => $query->where('faculty_id', $this->facultyId)))
            ->orderBy('code')
            ->get()
            ->map(function (Proposal $proposal) {
                $initial = $proposal->initialTktAssessment();
                $final = $proposal->finalTktAssessment();

                return [
                    'proposal' => $proposal,
                    'field' => self::fieldOf($initial?->instrument),
                    'initial' => GrantReports::tktLevel($initial),
                    'target' => $proposal->tkt_target,
                    'final' => GrantReports::tktLevel($final),
                    'initialValidated' => $initial?->validated_level !== null,
                    'finalValidated' => $final?->validated_level !== null,
                ];
            })
            ->filter(fn (array $row) => $row['initial'] !== null)
            ->when($this->field, fn (Collection $rows) => $rows->where('field', $this->field))
            ->values();
    }

    public static function fieldOf(?TktInstrument $instrument): string
    {
        return $instrument?->field ?: ($instrument?->name ?? 'Tanpa bidang');
    }

    /**
     * @return array{count: int, avgInitial: ?float, avgTarget: ?float, avgFinal: ?float, withFinal: int, raised: int, targetMet: int, validated: int}
     */
    public function summary(): array
    {
        $rows = $this->rows();
        $withFinal = $rows->whereNotNull('final');

        return [
            'count' => $rows->count(),
            'avgInitial' => $this->average($rows->pluck('initial')),
            'avgTarget' => $this->average($rows->pluck('target')),
            'avgFinal' => $this->average($withFinal->pluck('final')),
            'withFinal' => $withFinal->count(),
            'raised' => $withFinal->filter(fn (array $row) => $row['final'] > $row['initial'])->count(),
            'targetMet' => $withFinal->filter(fn (array $row) => $row['target'] !== null && $row['final'] >= $row['target'])->count(),
            'validated' => $rows->where('initialValidated', true)->count(),
        ];
    }

    /**
     * Matriks bidang × level TKT untuk tahap "initial", "target", atau "final".
     *
     * @return array{rows: array<string, array<int, int>>, max: int}
     */
    public function heatmap(string $stage): array
    {
        $matrix = [];

        foreach ($this->rows() as $row) {
            $level = $row[$stage] ?? null;

            if ($level === null) {
                continue;
            }

            $matrix[$row['field']] ??= array_fill_keys(TktInstrument::LEVELS, 0);
            $matrix[$row['field']][$level]++;
        }

        ksort($matrix);

        return ['rows' => $matrix, 'max' => max([0, ...array_map('max', $matrix ?: [[0]])])];
    }

    /**
     * Pergeseran TKT awal → akhir.
     *
     * @return array<string, int>
     */
    public function movement(): array
    {
        $rows = $this->rows();

        return [
            'Naik ≥ 2 level' => $rows->filter(fn (array $row) => $row['final'] !== null && $row['final'] - $row['initial'] >= 2)->count(),
            'Naik 1 level' => $rows->filter(fn (array $row) => $row['final'] !== null && $row['final'] - $row['initial'] === 1)->count(),
            'Tetap' => $rows->filter(fn (array $row) => $row['final'] !== null && $row['final'] === $row['initial'])->count(),
            'Turun' => $rows->filter(fn (array $row) => $row['final'] !== null && $row['final'] < $row['initial'])->count(),
            'Belum diukur akhir' => $rows->whereNull('final')->count(),
        ];
    }

    /**
     * Jumlah proposal per tahap riset untuk TKT awal dan target.
     *
     * @return array<string, array{initial: int, target: int, final: int}>
     */
    public function bands(): array
    {
        $rows = $this->rows();
        $inBand = fn (?int $level, array $range) => $level !== null && $level >= $range[0] && $level <= $range[1];

        return collect(self::BANDS)->map(fn (array $range) => [
            'initial' => $rows->filter(fn (array $row) => $inBand($row['initial'], $range))->count(),
            'target' => $rows->filter(fn (array $row) => $inBand($row['target'], $range))->count(),
            'final' => $rows->filter(fn (array $row) => $inBand($row['final'], $range))->count(),
        ])->all();
    }

    /**
     * Daftar bidang yang tersedia (untuk filter).
     *
     * @return list<string>
     */
    public static function fields(): array
    {
        return TktInstrument::query()
            ->get(['field', 'name'])
            ->map(fn (TktInstrument $instrument) => self::fieldOf($instrument))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, mixed>  $values
     */
    private function average(Collection $values): ?float
    {
        $values = $values->filter(fn ($value) => $value !== null);

        return $values->isEmpty() ? null : round($values->avg(), 1);
    }
}
