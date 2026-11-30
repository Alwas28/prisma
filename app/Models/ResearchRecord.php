<?php

namespace App\Models;

use App\Enums\FundingCategory;
use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Enums\ResearchScope;
use Database\Factories\ResearchRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Satu rekam riset dosen (publikasi, HKI, penelitian, atau pengabdian) beserta asal datanya.
 * Kuartil terisi otomatis dari daftar Scimago bila ISSN jurnal ditemukan.
 */
#[Fillable([
    'type', 'source', 'external_id', 'title', 'year', 'authors', 'venue', 'doi', 'issn', 'isbn', 'url',
    'quartile', 'sinta_rank', 'citations', 'ipr_kind', 'ipr_number', 'role', 'funding_source', 'funding_amount',
    'year_end', 'ipr_status', 'ipr_date', 'funding_category', 'scope', 'parent_id',
])]
class ResearchRecord extends Model
{
    /** @use HasFactory<ResearchRecordFactory> */
    use HasFactory;

    /**
     * @var array<string, string>
     */
    public const IPR_KINDS = [
        'hak_cipta' => 'Hak Cipta',
        'paten' => 'Paten',
        'paten_sederhana' => 'Paten Sederhana',
        'merek' => 'Merek',
        'desain_industri' => 'Desain Industri',
        'lainnya' => 'HKI Lainnya',
    ];

    /**
     * @var array<string, string>
     */
    public const ROLES = ['ketua' => 'Ketua', 'anggota' => 'Anggota'];

    public const QUARTILES = ['Q1', 'Q2', 'Q3', 'Q4'];

    /**
     * @var array<string, string>
     */
    public const IPR_STATUSES = ['permohonan' => 'Permohonan', 'terdaftar' => 'Terdaftar/Granted'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ResearchRecordType::class,
            'source' => ResearchRecordSource::class,
            'year' => 'integer',
            'citations' => 'integer',
            'sinta_rank' => 'integer',
            'funding_amount' => 'decimal:2',
            'verified_at' => 'datetime',
            'rejected_at' => 'datetime',
            'year_end' => 'integer',
            'ipr_date' => 'date',
            'funding_category' => FundingCategory::class,
            'scope' => ResearchScope::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ResearchRecord $record) {
            if ($record->funding_category && ! $record->scope) {
                $record->scope = $record->funding_category->defaultScope();
            }

            $record->doi = self::normalizeDoi($record->doi);

            if ($record->isDirty('issn')) {
                $issns = JournalRanking::issnList($record->issn);
                $record->issn = $issns === [] ? null : implode(', ', array_map(fn (string $issn) => substr($issn, 0, 4).'-'.substr($issn, 4), $issns));
                $record->quartile = JournalRanking::quartileFor($record->issn) ?? $record->quartile;
            }
        });

        // Hapus dokumen satu per satu agar berkasnya ikut terhapus dari penyimpanan.
        static::deleting(fn (ResearchRecord $record) => $record->documents()->get()->each->delete());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Penelitian/pengabdian asal (untuk publikasi atau HKI yang merupakan luarannya).
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Publikasi/HKI yang merupakan luaran penelitian/pengabdian ini.
     */
    public function outputs(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Dokumen pendukung (kontrak, SK, surat tugas, laporan, LoA, sertifikat, dll.).
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ResearchRecordDocument::class)->orderBy('id');
    }

    public function isRejected(): bool
    {
        return $this->verified_at === null && $this->rejected_at !== null;
    }

    /**
     * Tahun atau rentang tahun, mis. "2021–2023".
     */
    public function yearLabel(): ?string
    {
        if (! $this->year) {
            return null;
        }

        return $this->year_end && $this->year_end !== $this->year ? "{$this->year}–{$this->year_end}" : (string) $this->year;
    }

    public function iprStatusLabel(): ?string
    {
        return $this->ipr_status ? (self::IPR_STATUSES[$this->ipr_status] ?? $this->ipr_status) : null;
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function doiUrl(): ?string
    {
        return $this->doi ? 'https://doi.org/'.$this->doi : null;
    }

    public function link(): ?string
    {
        return $this->doiUrl() ?? $this->url;
    }

    public function iprKindLabel(): ?string
    {
        return $this->ipr_kind ? (self::IPR_KINDS[$this->ipr_kind] ?? $this->ipr_kind) : null;
    }

    /**
     * DOI tanpa awalan (https://doi.org/, doi:) dan dalam huruf kecil.
     */
    public static function normalizeDoi(?string $doi): ?string
    {
        $doi = trim((string) $doi);
        $doi = preg_replace('#^(https?://(dx\.)?doi\.org/|doi:\s*)#i', '', $doi);

        return str_starts_with($doi, '10.') ? mb_strtolower($doi) : null;
    }

    /**
     * Judul untuk pencocokan duplikat: huruf kecil, hanya huruf & angka.
     */
    public static function normalizeTitle(?string $title): string
    {
        return Str::limit(preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii(strip_tags((string) $title)))), 150, '');
    }

    /**
     * Kunci pencocokan duplikat untuk sebuah rekam (atau kandidat impor dalam bentuk array).
     *
     * @param  array<string, mixed>|self  $record
     * @return list<string>
     */
    public static function fingerprints(array|self $record): array
    {
        $get = fn (string $key) => $record instanceof self ? $record->getAttribute($key) : ($record[$key] ?? null);

        $doi = self::normalizeDoi($get('doi'));
        $ipr = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $get('ipr_number')));
        $title = self::normalizeTitle($get('title'));
        $source = $get('source') instanceof ResearchRecordSource ? $get('source')->value : $get('source');

        return array_values(array_filter([
            $doi ? "doi:{$doi}" : null,
            $ipr !== '' ? "hki:{$ipr}" : null,
            $get('external_id') ? "id:{$source}:{$get('external_id')}" : null,
            strlen($title) >= 12 ? "judul:{$title}" : null,
        ]));
    }
}
