<?php

namespace App\Models;

use App\Enums\ResearchRecordSource;
use Database\Factories\ResearcherProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Identitas peneliti dosen (ORCID, SINTA, Scopus, Google Scholar), metrik yang diisi sendiri,
 * dan waktu sinkronisasi terakhir per sumber.
 */
#[Fillable([
    'functional_position', 'field_of_study', 'expertise', 'bio', 'hide_from_portal', 'orcid', 'sinta_id', 'scopus_id', 'has_no_scopus', 'scholar_id',
    'sinta_score', 'sinta_score_3yr', 'h_index_scopus', 'h_index_scholar', 'metrics_updated_on',
])]
class ResearcherProfile extends Model
{
    /** @use HasFactory<ResearcherProfileFactory> */
    use HasFactory;

    /**
     * @var array<string, string>
     */
    public const FUNCTIONAL_POSITIONS = [
        'tenaga_pengajar' => 'Tenaga Pengajar',
        'asisten_ahli' => 'Asisten Ahli',
        'lektor' => 'Lektor',
        'lektor_kepala' => 'Lektor Kepala',
        'guru_besar' => 'Guru Besar',
    ];

    public function functionalPositionLabel(): ?string
    {
        return $this->functional_position ? (self::FUNCTIONAL_POSITIONS[$this->functional_position] ?? null) : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expertise' => 'array',
            'has_no_scopus' => 'boolean',
            'hide_from_portal' => 'boolean',
            'metrics_updated_on' => 'date',
            'synced_at' => 'array',
        ];
    }

    /**
     * Profil dengan identitas wajib lengkap (sama dengan isComplete()).
     */
    public function scopeComplete(Builder $query): void
    {
        $query->whereNotNull('orcid')
            ->whereNotNull('sinta_id')
            ->whereNotNull('scholar_id')
            ->where(fn (Builder $query) => $query->whereNotNull('scopus_id')->orWhere('has_no_scopus', true));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Identitas wajib yang belum diisi.
     *
     * @return list<string>
     */
    public function missingIdentifiers(): array
    {
        return array_values(array_filter([
            blank($this->orcid) ? 'ORCID' : null,
            blank($this->sinta_id) ? 'ID SINTA' : null,
            blank($this->scopus_id) && ! $this->has_no_scopus ? 'Scopus Author ID' : null,
            blank($this->scholar_id) ? 'Google Scholar' : null,
        ]));
    }

    public function isComplete(): bool
    {
        return $this->missingIdentifiers() === [];
    }

    public function orcidUrl(): ?string
    {
        return $this->orcid ? "https://orcid.org/{$this->orcid}" : null;
    }

    public function sintaUrl(): ?string
    {
        return $this->sinta_id ? "https://sinta.kemdiktisaintek.go.id/authors/profile/{$this->sinta_id}" : null;
    }

    public function scopusUrl(): ?string
    {
        return $this->scopus_id ? "https://www.scopus.com/authid/detail.uri?authorId={$this->scopus_id}" : null;
    }

    public function scholarUrl(): ?string
    {
        return $this->scholar_id ? "https://scholar.google.com/citations?user={$this->scholar_id}" : null;
    }

    public function syncedAt(ResearchRecordSource $source): ?Carbon
    {
        $value = $this->synced_at[$source->value] ?? null;

        return $value ? Carbon::parse($value) : null;
    }

    public function markSynced(ResearchRecordSource $source): void
    {
        $this->synced_at = [...($this->synced_at ?? []), $source->value => now()->toIso8601String()];
        $this->save();
    }

    /**
     * ORCID kanonik (0000-0000-0000-000X) dari ID atau URL; null bila format/checksum tidak valid.
     */
    public static function normalizeOrcid(string $value): ?string
    {
        $digits = strtoupper(preg_replace('/[^0-9Xx]/', '', preg_replace('#^.*orcid\.org/#i', '', trim($value))));

        if (! preg_match('/^\d{15}[\dX]$/', $digits)) {
            return null;
        }

        if ($digits[15] !== self::orcidCheckDigit(substr($digits, 0, 15))) {
            return null;
        }

        return implode('-', str_split($digits, 4));
    }

    /**
     * Digit pemeriksa ORCID (ISO 7064 MOD 11-2) untuk 15 digit pertama.
     */
    public static function orcidCheckDigit(string $baseDigits): string
    {
        $total = 0;
        foreach (str_split($baseDigits) as $digit) {
            $total = ($total + (int) $digit) * 2;
        }
        $result = (12 - $total % 11) % 11;

        return $result === 10 ? 'X' : (string) $result;
    }

    /**
     * ID profil Google Scholar dari tautan profil (…/citations?user=XXXX) atau ID langsung.
     */
    public static function parseScholarId(string $value): ?string
    {
        $value = trim($value);

        if (preg_match('/[?&]user=([A-Za-z0-9_-]{12})(?:&|#|$)/', $value, $matches)) {
            return $matches[1];
        }

        return preg_match('/^[A-Za-z0-9_-]{12}$/', $value) ? $value : null;
    }
}
