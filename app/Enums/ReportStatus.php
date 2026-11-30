<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Draft = 'draft';
    case Submitted = 'diajukan';
    case NeedsRevision = 'perlu_perbaikan';
    case Accepted = 'diterima';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Menunggu Evaluasi',
            self::NeedsRevision => 'Perlu Perbaikan',
            self::Accepted => 'Diterima',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'badge-gray',
            self::Submitted => 'badge-blue',
            self::NeedsRevision => 'badge-amber',
            self::Accepted => 'badge-green',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::NeedsRevision], true);
    }
}
