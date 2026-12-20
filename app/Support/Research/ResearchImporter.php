<?php

namespace App\Support\Research;

use App\Enums\FundingCategory;
use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\ResearchRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Menggabungkan kandidat dari berbagai sumber, menandai duplikat terhadap rekam yang sudah ada
 * (berdasarkan DOI, nomor HKI, ID sumber, atau judul), lalu menyimpan kandidat yang dipilih dosen.
 */
class ResearchImporter
{
    /**
     * Gabungkan beberapa daftar kandidat; kandidat yang sama diambil sekali dan kolom kosongnya
     * dilengkapi dari sumber berikutnya.
     *
     * @param  list<array<string, mixed>>  ...$lists
     * @return list<array<string, mixed>>
     */
    public static function merge(array ...$lists): array
    {
        $merged = [];
        $index = [];

        foreach (array_merge(...$lists) as $candidate) {
            $existing = collect(ResearchRecord::fingerprints($candidate))->map(fn (string $key) => $index[$key] ?? null)->filter(fn ($value) => $value !== null)->first();

            if ($existing !== null) {
                foreach ($candidate as $key => $value) {
                    if (blank($merged[$existing][$key] ?? null) && filled($value)) {
                        $merged[$existing][$key] = $value;
                    }
                }
            } else {
                $existing = count($merged);
                $merged[] = $candidate;
            }

            foreach (ResearchRecord::fingerprints($merged[$existing]) as $key) {
                $index[$key] = $existing;
            }
        }

        return $merged;
    }

    /**
     * Tandai kandidat yang sudah ada di profil dosen (kunci "duplicate").
     *
     * @param  list<array<string, mixed>>  $candidates
     * @return list<array<string, mixed>>
     */
    public static function annotate(User $user, array $candidates): array
    {
        $known = self::knownFingerprints($user);

        return array_map(fn (array $candidate) => [
            ...$candidate,
            'duplicate' => array_intersect(ResearchRecord::fingerprints($candidate), $known) !== [],
        ], $candidates);
    }

    /**
     * Perbarui jumlah sitasi rekam yang sudah ada dari kandidat ber-DOI yang sama.
     *
     * @param  list<array<string, mixed>>  $candidates
     */
    public static function refreshCitations(User $user, array $candidates): int
    {
        $citations = collect($candidates)
            ->filter(fn (array $candidate) => isset($candidate['citations']) && ResearchRecord::normalizeDoi($candidate['doi'] ?? null))
            ->mapWithKeys(fn (array $candidate) => [ResearchRecord::normalizeDoi($candidate['doi']) => (int) $candidate['citations']]);

        if ($citations->isEmpty()) {
            return 0;
        }

        $updated = 0;
        $user->researchRecords()->whereIn('doi', $citations->keys())->get()->each(function (ResearchRecord $record) use ($citations, &$updated) {
            if ($record->citations !== $citations[$record->doi]) {
                $record->update(['citations' => $citations[$record->doi]]);
                $updated++;
            }
        });

        return $updated;
    }

    /**
     * Perbarui sitasi rekam yang sudah ada dari berkas Google Scholar, dicocokkan lewat DOI atau judul.
     * Berkas diunggah dosen sendiri, jadi rekam yang sudah terverifikasi tidak diubah.
     *
     * @param  list<array<string, mixed>>  $candidates
     * @return array{updated: int, locked: int}
     */
    public static function refreshUnverifiedCitations(User $user, array $candidates): array
    {
        $citations = [];
        foreach ($candidates as $candidate) {
            if (isset($candidate['citations'])) {
                foreach (ResearchRecord::fingerprints($candidate) as $key) {
                    $citations[$key] ??= (int) $candidate['citations'];
                }
            }
        }

        $result = ['updated' => 0, 'locked' => 0];

        if ($citations === []) {
            return $result;
        }

        foreach ($user->researchRecords()->get() as $record) {
            $key = collect(ResearchRecord::fingerprints($record))->first(fn (string $key) => isset($citations[$key]));

            if ($key === null || $record->citations === $citations[$key]) {
                continue;
            }

            if ($record->isVerified()) {
                $result['locked']++;
            } else {
                $record->update(['citations' => $citations[$key]]);
                $result['updated']++;
            }
        }

        return $result;
    }

    /**
     * Simpan kandidat terpilih sebagai rekam riset; duplikat dilewati.
     *
     * @param  list<array<string, mixed>>  $candidates
     */
    public static function claim(User $user, array $candidates): int
    {
        return DB::transaction(function () use ($user, $candidates) {
            $known = self::knownFingerprints($user);
            $created = 0;

            foreach ($candidates as $candidate) {
                $attributes = self::sanitize($candidate);

                if ($attributes === null || array_intersect(ResearchRecord::fingerprints($attributes), $known) !== []) {
                    continue;
                }

                $record = $user->researchRecords()->make($attributes);
                if ($record->source->isTrusted()) {
                    $record->verified_at = now();
                }
                $record->save();

                $known = [...$known, ...ResearchRecord::fingerprints($record)];
                $created++;
            }

            return $created;
        });
    }

    /**
     * @return list<string>
     */
    private static function knownFingerprints(User $user): array
    {
        return $user->researchRecords()
            ->get(['id', 'source', 'external_id', 'title', 'doi', 'ipr_number'])
            ->flatMap(fn (ResearchRecord $record) => ResearchRecord::fingerprints($record))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Bersihkan kandidat dari sumber luar menjadi atribut yang aman disimpan.
     *
     * @param  array<string, mixed>  $candidate
     * @return array<string, mixed>|null
     */
    private static function sanitize(array $candidate): ?array
    {
        $title = trim(strip_tags((string) ($candidate['title'] ?? '')));
        $source = ResearchRecordSource::tryFrom((string) ($candidate['source'] ?? ''));

        if (mb_strlen($title) < 5 || ! $source) {
            return null;
        }

        $text = fn (string $key, int $limit) => filled($candidate[$key] ?? null) ? Str::limit(trim(strip_tags((string) $candidate[$key])), $limit - 3) : null;
        $year = is_numeric($candidate['year'] ?? null) ? (int) $candidate['year'] : null;
        $url = $text('url', 500);
        $role = $candidate['role'] ?? null;
        $type = ResearchRecordType::tryFrom((string) ($candidate['type'] ?? '')) ?? ResearchRecordType::Other;
        $fundingCategory = $type->group() === 'kegiatan'
            ? (FundingCategory::tryFrom((string) ($candidate['funding_category'] ?? '')) ?? FundingCategory::guess($candidate['funding_source'] ?? null))
            : null;

        return [
            'type' => $type,
            'funding_category' => $fundingCategory,
            'source' => $source,
            'external_id' => $text('external_id', 100),
            'title' => Str::limit($title, 497),
            'year' => $year !== null && $year >= 1950 && $year <= now()->year + 1 ? $year : null,
            'authors' => $text('authors', 2000),
            'venue' => $text('venue', 300),
            'doi' => ResearchRecord::normalizeDoi($candidate['doi'] ?? null),
            'issn' => $text('issn', 60),
            'isbn' => $text('isbn', 40),
            'url' => $url && preg_match('#^https?://#i', $url) ? $url : null,
            'citations' => is_numeric($candidate['citations'] ?? null) ? max(0, (int) $candidate['citations']) : null,
            'ipr_number' => $text('ipr_number', 100),
            'role' => is_string($role) && array_key_exists($role, ResearchRecord::ROLES) ? $role : null,
            'funding_source' => $text('funding_source', 150),
            'funding_amount' => is_numeric($candidate['funding_amount'] ?? null) ? (float) $candidate['funding_amount'] : null,
        ];
    }
}
