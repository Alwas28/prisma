<?php

namespace App\Enums;

enum ActivityType: string
{
    case Research = 'penelitian';
    case CommunityService = 'pkm';

    public function label(): string
    {
        return match ($this) {
            self::Research => 'Penelitian',
            self::CommunityService => 'PkM',
        };
    }

    public function longLabel(): string
    {
        return match ($this) {
            self::Research => 'Penelitian',
            self::CommunityService => 'Pengabdian kepada Masyarakat',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Research => 'badge-blue',
            self::CommunityService => 'badge-green',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Research => 'fa-flask',
            self::CommunityService => 'fa-people-group',
        };
    }
}
