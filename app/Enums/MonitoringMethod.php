<?php

namespace App\Enums;

enum MonitoringMethod: string
{
    case SiteVisit = 'kunjungan';
    case Online = 'daring';
    case Presentation = 'presentasi';

    public function label(): string
    {
        return match ($this) {
            self::SiteVisit => 'Kunjungan Lapangan',
            self::Online => 'Daring',
            self::Presentation => 'Presentasi / Desk Evaluation',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::SiteVisit => 'fa-location-dot',
            self::Online => 'fa-video',
            self::Presentation => 'fa-person-chalkboard',
        };
    }
}
