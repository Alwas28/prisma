<?php

namespace App\Support\Research;

use App\Enums\ProposalStatus;
use App\Enums\ResearchRecordType;
use App\Models\Faculty;
use App\Models\Proposal;
use App\Models\ResearcherProfile;
use App\Models\ResearchRecord;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Data untuk Portal Riset publik (beranda, Direktori Riset, profil publik dosen).
 * Hanya dosen aktif yang ditampilkan; NIDN, email, nomor HP, nominal dana, dan berkas bukti tidak pernah dibuka ke publik.
 */
class PublicPortal
{
    public static function isOpenTo(?User $viewer): bool
    {
        return $viewer !== null || Setting::enabled('public_portal_enabled');
    }

    /**
     * Dosen aktif yang tidak memilih menyembunyikan profilnya dari portal.
     */
    public static function lecturers(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query) => $query->where('name', Role::DOSEN))
            ->whereDoesntHave('researcherProfile', fn (Builder $query) => $query->where('hide_from_portal', true));
    }

    public static function isListed(User $user): bool
    {
        return self::lecturers()->whereKey($user->id)->exists();
    }

    /**
     * Rekam riset milik dosen yang tampil di portal.
     */
    public static function records(): Builder
    {
        return ResearchRecord::query()->whereIn('research_records.user_id', self::lecturers()->select('users.id'));
    }

    /**
     * @return list<string>
     */
    public static function publicationTypes(): array
    {
        return collect(ResearchRecordType::cases())->filter->isPublication()->map->value->values()->all();
    }

    /**
     * @return array{lecturers: int, publications: int, reputable: int, sinta: int, ipr: int, activities: int, citations: int, expertise: int}
     */
    public static function stats(): array
    {
        $records = self::records()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when type in ('".implode("','", self::publicationTypes())."') then 1 else 0 end) as publications")
            ->selectRaw('sum(case when quartile is not null then 1 else 0 end) as reputable')
            ->selectRaw('sum(case when quartile is null and sinta_rank is not null then 1 else 0 end) as sinta')
            ->selectRaw("sum(case when type = '".ResearchRecordType::IntellectualProperty->value."' then 1 else 0 end) as ipr")
            ->selectRaw("sum(case when type in ('".ResearchRecordType::Research->value."','".ResearchRecordType::CommunityService->value."') then 1 else 0 end) as activities")
            ->selectRaw('coalesce(sum(citations), 0) as citations')
            ->toBase()
            ->first();

        $fundedGrants = Proposal::query()
            ->whereIn('status', collect(ProposalStatus::cases())->filter->isFunded()->values()->all())
            ->count();

        return [
            'lecturers' => self::lecturers()->count(),
            'publications' => (int) $records->publications,
            'reputable' => (int) $records->reputable,
            'sinta' => (int) $records->sinta,
            'ipr' => (int) $records->ipr,
            'activities' => (int) $records->activities + $fundedGrants,
            'citations' => (int) $records->citations,
            'expertise' => count(self::popularExpertise(1000)),
        ];
    }

    /**
     * Fakultas beserta jumlah dosen aktif dan publikasinya.
     *
     * @return Collection<int, array{faculty: Faculty, lecturers: int, publications: int}>
     */
    public static function faculties(): Collection
    {
        $lecturers = self::lecturers()->selectRaw('faculty_id, count(*) as total')->groupBy('faculty_id')->pluck('total', 'faculty_id');
        $publications = self::records()
            ->whereIn('research_records.type', self::publicationTypes())
            ->join('users', 'users.id', '=', 'research_records.user_id')
            ->selectRaw('users.faculty_id as faculty_id, count(*) as total')
            ->groupBy('users.faculty_id')
            ->pluck('total', 'faculty_id');

        return Faculty::query()->orderBy('name')->get()->map(fn (Faculty $faculty) => [
            'faculty' => $faculty,
            'lecturers' => (int) ($lecturers[$faculty->id] ?? 0),
            'publications' => (int) ($publications[$faculty->id] ?? 0),
        ]);
    }

    /**
     * Kata kunci kepakaran paling banyak dimiliki dosen aktif.
     *
     * @return list<array{keyword: string, count: int}>
     */
    public static function popularExpertise(int $limit = 20): array
    {
        return ResearcherProfile::query()
            ->whereIn('user_id', self::lecturers()->select('users.id'))
            ->whereNotNull('expertise')
            ->pluck('expertise')
            ->flatten()
            ->filter(fn ($keyword) => is_string($keyword) && $keyword !== '')
            ->groupBy(fn (string $keyword) => mb_strtolower($keyword))
            ->map(fn (Collection $group) => ['keyword' => $group->first(), 'count' => $group->count()])
            ->sortBy([['count', 'desc'], ['keyword', 'asc']])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, ResearchRecord>
     */
    public static function latestPublications(int $limit = 6): Collection
    {
        return self::records()
            ->whereIn('type', self::publicationTypes())
            ->with('user')
            ->orderByDesc('year')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Dosen lain dengan kepakaran atau bidang ilmu serupa.
     *
     * @return Collection<int, array{user: User, score: int, matches: list<string>}>
     */
    public static function similarProfiles(User $user, int $limit = 4): Collection
    {
        $profile = $user->researcherProfile;
        $text = implode(' ', [...($profile?->expertise ?? []), $profile?->field_of_study]);

        if (trim($text) === '') {
            return collect();
        }

        return self::lecturers()
            ->whereKeyNot($user->id)
            ->whereHas('researcherProfile', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNotNull('expertise')->orWhereNotNull('field_of_study')))
            ->with(['researcherProfile', 'faculty', 'studyProgram'])
            ->get()
            ->map(fn (User $other) => ['user' => $other] + Expertise::match(
                $other->researcherProfile?->expertise ?? [],
                $other->researcherProfile?->field_of_study,
                $text,
                $profile?->field_of_study,
            ))
            ->filter(fn (array $item) => $item['score'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }
}
