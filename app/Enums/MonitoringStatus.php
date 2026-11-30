<?php

namespace App\Enums;

enum MonitoringStatus: string
{
    case Scheduled = 'dijadwalkan';
    case Completed = 'selesai';
    case Cancelled = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Dijadwalkan',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Scheduled => 'badge-blue',
            self::Completed => 'badge-green',
            self::Cancelled => 'badge-gray',
        };
    }
}
