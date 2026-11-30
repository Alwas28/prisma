<?php

namespace App\Enums;

enum TktAssessmentStatus: string
{
    case Draft = 'draft';
    case Submitted = 'diajukan';
    case NeedsRevision = 'perlu_revisi';
    case Validated = 'divalidasi';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Menunggu Validasi',
            self::NeedsRevision => 'Perlu Revisi',
            self::Validated => 'Tervalidasi',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'badge-gray',
            self::Submitted => 'badge-blue',
            self::NeedsRevision => 'badge-amber',
            self::Validated => 'badge-green',
        };
    }
}
