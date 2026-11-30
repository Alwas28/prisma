<?php

namespace App\Enums;

/**
 * Bagian substansi proposal (blueprint bagian 7.3).
 */
enum ProposalSection: string
{
    case Background = 'latar_belakang';
    case ProblemStatement = 'rumusan_masalah';
    case Objectives = 'tujuan';
    case LiteratureReview = 'tinjauan_pustaka';
    case Method = 'metode';
    case Outputs = 'luaran';
    case Schedule = 'jadwal';
    case Impact = 'dampak';

    /**
     * Panjang minimal isi bagian wajib.
     */
    public const MIN_LENGTH = 100;

    public function label(): string
    {
        return match ($this) {
            self::Background => 'Latar Belakang',
            self::ProblemStatement => 'Rumusan Masalah',
            self::Objectives => 'Tujuan',
            self::LiteratureReview => 'Tinjauan Pustaka & Kebaruan',
            self::Method => 'Metode',
            self::Outputs => 'Target Luaran & Indikator Keberhasilan',
            self::Schedule => 'Jadwal Kegiatan',
            self::Impact => 'Dampak & Keberlanjutan',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Background => 'Urgensi, kondisi saat ini, dan alasan kegiatan perlu dilakukan.',
            self::ProblemStatement => 'Masalah utama yang akan dijawab.',
            self::Objectives => 'Tujuan yang ingin dicapai secara spesifik dan terukur.',
            self::LiteratureReview => 'Kajian pustaka terkait dan kebaruan (state of the art) yang ditawarkan.',
            self::Method => 'Tahapan, metode, lokasi, dan teknik analisis.',
            self::Outputs => 'Luaran wajib/tambahan (publikasi, HKI, produk, dll.) dan indikator keberhasilannya.',
            self::Schedule => 'Rencana kegiatan per bulan selama durasi kegiatan.',
            self::Impact => 'Dampak bagi masyarakat/keilmuan dan rencana keberlanjutan (opsional).',
        };
    }

    public function isRequired(): bool
    {
        return $this !== self::Impact;
    }
}
