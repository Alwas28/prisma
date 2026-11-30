<?php

namespace App\Enums;

/**
 * Status capaian luaran.
 */
enum OutputAchievement: string
{
    case Draft = 'draf';
    case Submitted = 'submit';
    case Accepted = 'diterima';
    case Published = 'terbit';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf / Dalam Proses',
            self::Submitted => 'Submit / Terdaftar',
            self::Accepted => 'Diterima / Granted',
            self::Published => 'Terbit / Digunakan',
        };
    }
}
