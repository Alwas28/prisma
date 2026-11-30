<?php

namespace App\Enums;

/**
 * Lingkup penelitian/pengabdian menurut asal pendanaannya.
 */
enum ResearchScope: string
{
    case Local = 'lokal';
    case National = 'nasional';
    case International = 'internasional';

    public function label(): string
    {
        return match ($this) {
            self::Local => 'Lokal/Institusi',
            self::National => 'Nasional',
            self::International => 'Internasional',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Local => 'badge-gray',
            self::National => 'badge-blue',
            self::International => 'badge-accent',
        };
    }
}
