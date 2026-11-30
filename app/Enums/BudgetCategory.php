<?php

namespace App\Enums;

/**
 * Kelompok komponen Rencana Anggaran Biaya (RAB).
 */
enum BudgetCategory: string
{
    case Materials = 'bahan';
    case DataCollection = 'pengumpulan_data';
    case DataAnalysis = 'analisis_data';
    case Reporting = 'pelaporan_luaran';
    case Equipment = 'peralatan';
    case Other = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Materials => 'Bahan Habis Pakai',
            self::DataCollection => 'Pengumpulan Data & Perjalanan',
            self::DataAnalysis => 'Analisis Data',
            self::Reporting => 'Pelaporan & Luaran',
            self::Equipment => 'Peralatan Penunjang',
            self::Other => 'Lain-lain',
        };
    }
}
