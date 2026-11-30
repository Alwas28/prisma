<?php

namespace App\Enums;

/**
 * Persetujuan dosen yang diundang menjadi anggota tim pengusul.
 */
enum MemberStatus: string
{
    case Pending = 'menunggu';
    case Accepted = 'diterima';
    case Declined = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Persetujuan',
            self::Accepted => 'Bersedia',
            self::Declined => 'Menolak',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'badge-amber',
            self::Accepted => 'badge-green',
            self::Declined => 'badge-red',
        };
    }
}
