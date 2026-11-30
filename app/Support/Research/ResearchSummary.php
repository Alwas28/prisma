<?php

namespace App\Support\Research;

use App\Enums\MemberStatus;
use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ResearchRecordType;
use App\Models\Proposal;
use App\Models\ResearchRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ringkasan profil riset satu dosen: jumlah per jenis rekam dan hibah internal SIMHIT yang didanai.
 */
class ResearchSummary
{
    /**
     * @return array{total: int, publications: int, reputable: int, sinta: int, ipr: int, research: int, community: int, citations: int, verified: int}
     */
    public static function counts(User $user): array
    {
        $records = $user->researchRecords()->get(['id', 'type', 'quartile', 'sinta_rank', 'citations', 'verified_at']);

        return [
            'total' => $records->count(),
            'publications' => $records->filter(fn (ResearchRecord $record) => $record->type->isPublication())->count(),
            'reputable' => $records->whereNotNull('quartile')->count(),
            'sinta' => $records->whereNotNull('sinta_rank')->count(),
            'ipr' => $records->where('type', ResearchRecordType::IntellectualProperty)->count(),
            'research' => $records->where('type', ResearchRecordType::Research)->count(),
            'community' => $records->where('type', ResearchRecordType::CommunityService)->count(),
            'citations' => (int) $records->sum('citations'),
            'verified' => $records->whereNotNull('verified_at')->count(),
        ];
    }

    /**
     * Performa publikasi per tahun seorang dosen: dari tahun publikasi pertama (paling lama 10 tahun ke belakang,
     * minimal 5 tahun) sampai tahun berjalan, dipisah jurnal bereputasi, terakreditasi SINTA, dan lainnya.
     *
     * @return array{years: list<int>, series: list<array{label: string, color: string, values: list<int>}>, citations: list<int>}
     */
    public static function publicationTrend(User $user): array
    {
        $publications = $user->researchRecords()
            ->whereIn('type', collect(ResearchRecordType::cases())->filter->isPublication()->map->value->all())
            ->whereNotNull('year')
            ->get(['id', 'year', 'quartile', 'sinta_rank', 'citations']);

        $end = (int) now()->year;
        $start = max($end - 9, min($end - 4, (int) ($publications->min('year') ?? $end)));
        $years = range($start, $end);
        $count = fn (callable $filter) => array_map(fn (int $year) => $publications->where('year', $year)->filter($filter)->count(), $years);

        return [
            'years' => $years,
            'series' => [
                ['label' => 'Jurnal bereputasi (Q1–Q4)', 'color' => 'var(--series-1)', 'values' => $count(fn (ResearchRecord $record) => $record->quartile !== null)],
                ['label' => 'Terakreditasi SINTA', 'color' => 'var(--series-2)', 'values' => $count(fn (ResearchRecord $record) => $record->quartile === null && $record->sinta_rank !== null)],
                ['label' => 'Publikasi lainnya', 'color' => 'var(--series-3)', 'values' => $count(fn (ResearchRecord $record) => $record->quartile === null && $record->sinta_rank === null)],
            ],
            'citations' => array_map(fn (int $year) => (int) $publications->where('year', $year)->sum('citations'), $years),
        ];
    }

    /**
     * Hibah internal yang didanai (sebagai ketua atau anggota yang bersedia), beserta luaran tervalidasi.
     *
     * @return Collection<int, Proposal>
     */
    public static function internalGrants(User $user): Collection
    {
        $funded = collect(ProposalStatus::cases())->filter->isFunded()->values()->all();

        return Proposal::query()
            ->whereIn('status', $funded)
            ->where(fn (Builder $query) => $query
                ->where('leader_id', $user->id)
                ->orWhereHas('members', fn (Builder $query) => $query->where('user_id', $user->id)->where('status', MemberStatus::Accepted)))
            ->with(['scheme', 'call.period', 'outputs' => fn ($query) => $query->where('validation_status', OutputValidationStatus::Valid)])
            ->latest('decided_at')
            ->get();
    }
}
