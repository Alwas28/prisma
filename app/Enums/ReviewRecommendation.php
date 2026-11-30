<?php

namespace App\Enums;

/**
 * Rekomendasi reviewer. Keputusan pendanaan tetap di tangan pejabat berwenang (blueprint bagian 6).
 */
enum ReviewRecommendation: string
{
    case Fund = 'didanai';
    case FundWithRevision = 'didanai_dengan_perbaikan';
    case DoNotFund = 'tidak_didanai';

    public function label(): string
    {
        return match ($this) {
            self::Fund => 'Layak Didanai',
            self::FundWithRevision => 'Didanai dengan Perbaikan',
            self::DoNotFund => 'Tidak Layak Didanai',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Fund => 'badge-green',
            self::FundWithRevision => 'badge-amber',
            self::DoNotFund => 'badge-red',
        };
    }
}
