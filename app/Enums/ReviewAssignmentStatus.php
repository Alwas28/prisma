<?php

namespace App\Enums;

enum ReviewAssignmentStatus: string
{
    /**
     * Ditugaskan; reviewer belum menyatakan konflik kepentingan.
     */
    case Assigned = 'ditugaskan';

    /**
     * Reviewer menyatakan tidak ada konflik dan sedang menilai.
     */
    case InProgress = 'menilai';

    /**
     * Reviewer menyatakan ada konflik kepentingan; perlu reviewer pengganti.
     */
    case Conflict = 'konflik';

    /**
     * Penilaian dikirim dan terkunci.
     */
    case Submitted = 'dikirim';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Menunggu Deklarasi',
            self::InProgress => 'Sedang Menilai',
            self::Conflict => 'Konflik Kepentingan',
            self::Submitted => 'Selesai Dinilai',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Assigned => 'badge-gray',
            self::InProgress => 'badge-blue',
            self::Conflict => 'badge-red',
            self::Submitted => 'badge-green',
        };
    }
}
