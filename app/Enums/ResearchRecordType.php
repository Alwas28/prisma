<?php

namespace App\Enums;

/**
 * Jenis rekam riset dosen pada Profil Riset: publikasi, HKI, dan kegiatan penelitian/pengabdian.
 */
enum ResearchRecordType: string
{
    case Article = 'artikel';
    case Proceeding = 'prosiding';
    case Book = 'buku';
    case BookChapter = 'bab_buku';
    case IntellectualProperty = 'hki';
    case Research = 'penelitian';
    case CommunityService = 'pengabdian';
    case MassMedia = 'media_massa';
    case Other = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Article => 'Artikel Jurnal',
            self::Proceeding => 'Prosiding',
            self::Book => 'Buku',
            self::BookChapter => 'Bab Buku',
            self::IntellectualProperty => 'HKI',
            self::Research => 'Penelitian',
            self::CommunityService => 'Pengabdian',
            self::MassMedia => 'Media Massa',
            self::Other => 'Lainnya',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Article => 'fa-file-lines',
            self::Proceeding => 'fa-microphone-lines',
            self::Book, self::BookChapter => 'fa-book',
            self::IntellectualProperty => 'fa-certificate',
            self::Research => 'fa-flask',
            self::CommunityService => 'fa-hands-holding-circle',
            self::MassMedia => 'fa-newspaper',
            self::Other => 'fa-circle-dot',
        };
    }

    /**
     * Kelompok tampilan: publikasi, hki, atau kegiatan (penelitian/pengabdian).
     */
    public function group(): string
    {
        return match ($this) {
            self::IntellectualProperty => 'hki',
            self::Research, self::CommunityService => 'kegiatan',
            default => 'publikasi',
        };
    }

    public function isPublication(): bool
    {
        return $this->group() === 'publikasi';
    }

    /**
     * @return array<string, string>
     */
    public static function groups(): array
    {
        return ['publikasi' => 'Publikasi', 'hki' => 'HKI', 'kegiatan' => 'Penelitian & Pengabdian'];
    }
}
