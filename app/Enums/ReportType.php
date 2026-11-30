<?php

namespace App\Enums;

enum ReportType: string
{
    case Progress = 'kemajuan';
    case Final = 'akhir';

    public function label(): string
    {
        return match ($this) {
            self::Progress => 'Laporan Kemajuan',
            self::Final => 'Laporan Akhir',
        };
    }

    /**
     * Tahap jadwal yang membuka pengajuan laporan, dan tahap cadangan bila tahap utama tidak dijadwalkan.
     *
     * @return array{0: GrantStage, 1: GrantStage}
     */
    public function stages(): array
    {
        return match ($this) {
            self::Progress => [GrantStage::Monitoring, GrantStage::Implementation],
            self::Final => [GrantStage::FinalReport, GrantStage::Implementation],
        };
    }
}
