<?php

namespace App\Enums;

/**
 * Tahap pengukuran TKT pada siklus hibah (blueprint bagian 8.1).
 */
enum TktAssessmentStage: string
{
    case Initial = 'awal';
    case Progress = 'kemajuan';
    case Final = 'akhir';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'TKT Awal',
            self::Progress => 'TKT Kemajuan',
            self::Final => 'TKT Akhir',
        };
    }
}
