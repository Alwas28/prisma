<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Daftar jurnal Scimago (SJR) yang diimpor admin LPPM: penentu kuartil (Q1–Q4) dan status terindeks Scopus per ISSN.
 */
#[Fillable(['issn', 'title', 'quartile', 'sjr', 'year'])]
class JournalRanking extends Model
{
    /**
     * Daftar ISSN ternormalisasi (8 karakter tanpa tanda hubung) dari teks bebas, mis. "1234-5678, 2345678X".
     *
     * @return list<string>
     */
    public static function issnList(?string $value): array
    {
        if (blank($value)) {
            return [];
        }

        preg_match_all('/\b(\d{4})-?(\d{3}[\dXx])\b/', $value, $matches, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn (array $match) => strtoupper($match[1].$match[2]), $matches)));
    }

    /**
     * Kuartil terbaik untuk salah satu ISSN, atau null bila jurnal tidak ada di daftar / tanpa kuartil.
     */
    public static function quartileFor(?string $issn): ?string
    {
        $issns = self::issnList($issn);

        return $issns === [] ? null : self::query()->whereIn('issn', $issns)->whereNotNull('quartile')->min('quartile');
    }

    public static function isListed(?string $issn): bool
    {
        $issns = self::issnList($issn);

        return $issns !== [] && self::query()->whereIn('issn', $issns)->exists();
    }
}
