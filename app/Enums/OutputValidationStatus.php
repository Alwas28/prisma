<?php

namespace App\Enums;

enum OutputValidationStatus: string
{
    case Pending = 'menunggu';
    case Valid = 'valid';
    case Invalid = 'tidak_valid';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Validasi',
            self::Valid => 'Valid',
            self::Invalid => 'Tidak Valid',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'badge-gray',
            self::Valid => 'badge-green',
            self::Invalid => 'badge-red',
        };
    }
}
