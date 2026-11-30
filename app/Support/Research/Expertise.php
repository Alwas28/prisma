<?php

namespace App\Support\Research;

use App\Models\Proposal;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kepakaran dosen (kata kunci & bidang ilmu): normalisasi isian dan pencocokan dengan teks lain,
 * mis. kata kunci/judul proposal untuk rekomendasi reviewer, atau kepakaran dosen lain untuk profil serupa.
 */
class Expertise
{
    public const MAX_KEYWORDS = 10;

    public const MAX_LENGTH = 50;

    /**
     * Kata umum yang diabaikan saat mencocokkan sebagian kata.
     */
    private const STOPWORDS = [
        'dan', 'yang', 'untuk', 'pada', 'dengan', 'dari', 'atau', 'dalam', 'terhadap', 'sebagai', 'berbasis', 'melalui',
        'serta', 'oleh', 'kepada', 'tentang', 'antara', 'secara', 'the', 'and', 'for', 'with', 'from', 'into', 'based',
        'using', 'study', 'studi', 'analisis', 'analysis', 'sistem', 'system', 'model', 'pengembangan', 'development',
    ];

    /**
     * Daftar kata kunci bersih dari teks dipisah koma/titik koma atau dari array.
     *
     * @param  string|list<string>|null  $value
     * @return list<string>
     */
    public static function normalize(string|array|null $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[,;\n]+/', (string) $value);

        return collect($items)
            ->map(fn ($item) => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $item))), self::MAX_LENGTH, ''))
            ->filter(fn (string $item) => mb_strlen($item) >= 2)
            ->unique(fn (string $item) => mb_strtolower($item))
            ->take(self::MAX_KEYWORDS)
            ->values()
            ->all();
    }

    /**
     * Kata bermakna (≥ 4 huruf, bukan kata umum) dalam huruf kecil.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        preg_match_all('/[\pL\pN]+/u', mb_strtolower($text), $matches);

        return array_values(array_unique(array_filter($matches[0], fn (string $word) => mb_strlen($word) >= 4 && ! in_array($word, self::STOPWORDS, true))));
    }

    /**
     * Seberapa cocok kepakaran dengan sebuah teks: kata kunci utuh bernilai 3, sebagian kata 1,
     * bidang ilmu yang sama 2.
     *
     * @param  list<string>  $expertise
     * @return array{score: int, matches: list<string>}
     */
    public static function match(array $expertise, ?string $field, string $text, ?string $otherField = null): array
    {
        $haystack = ' '.mb_strtolower(preg_replace('/[^\pL\pN]+/u', ' ', $text)).' ';
        $words = self::words($text);
        $score = 0;
        $matches = [];

        foreach ($expertise as $keyword) {
            $needle = trim(mb_strtolower(preg_replace('/[^\pL\pN]+/u', ' ', $keyword)));

            if ($needle !== '' && str_contains($haystack, " {$needle} ")) {
                $score += 3;
                $matches[] = $keyword;
            } elseif (array_intersect(self::words($keyword), $words) !== []) {
                $score += 1;
                $matches[] = $keyword;
            }
        }

        if (filled($field) && filled($otherField) && mb_strtolower(trim($field)) === mb_strtolower(trim($otherField))) {
            $score += 2;
        }

        return ['score' => $score, 'matches' => $matches];
    }

    /**
     * Calon reviewer diurutkan menurut kecocokan kepakarannya dengan proposal (hanya yang cocok).
     *
     * @param  Collection<int, User>  $candidates  sudah memuat researcherProfile
     * @return Collection<int, array{user: User, score: int, matches: list<string>}>
     */
    public static function rankReviewers(Proposal $proposal, Collection $candidates, int $limit = 5): Collection
    {
        $text = implode(' ', [$proposal->title, $proposal->keywords, $proposal->field_of_study]);

        return $candidates
            ->map(fn (User $user) => ['user' => $user] + self::match(
                $user->researcherProfile?->expertise ?? [],
                $user->researcherProfile?->field_of_study,
                $text,
                $proposal->field_of_study,
            ))
            ->filter(fn (array $item) => $item['score'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }
}
