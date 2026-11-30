<?php

namespace App\Enums;

/**
 * Cara menentukan level TKT akhir dari ketercapaian per level.
 */
enum TktCalculationMethod: string
{
    /**
     * Level harus tercapai berurutan mulai TKT 1 (petunjuk "pengukuran berhenti di sini").
     */
    case Sequential = 'berurutan';

    /**
     * Mengikuti sheet RINGKASAN pada Excel pengukuran TKT Kemenristekdikti:
     * TKT 1 dan TKT 3 cukup lolos sendiri, TKT 2 butuh TKT 1 tercapai,
     * TKT 4–9 butuh level itu dan dua level di bawahnya lolos. Hasil = level tertinggi yang tercapai.
     */
    case ExcelSummary = 'ringkasan_excel';

    public function label(): string
    {
        return match ($this) {
            self::Sequential => 'Berurutan dari TKT 1',
            self::ExcelSummary => 'Sesuai RINGKASAN Excel',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Sequential => 'Level tercapai bila level itu dan seluruh level di bawahnya lolos ambang.',
            self::ExcelSummary => 'TKT 1 & 3 cukup lolos sendiri, TKT 2 butuh TKT 1, TKT 4–9 butuh level itu dan dua level di bawahnya lolos ambang.',
        };
    }
}
