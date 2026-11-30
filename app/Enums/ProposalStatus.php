<?php

namespace App\Enums;

/**
 * Status proposal sesuai blueprint SIMHIT (bagian 6). Transisi setelah "Diajukan"
 * akan diaktifkan oleh modul verifikasi, penilaian, dan pelaksanaan.
 */
enum ProposalStatus: string
{
    case Draft = 'draft';
    case Submitted = 'diajukan';
    case AdministrativeCheck = 'verifikasi';
    case Returned = 'dikembalikan';
    case NotEligible = 'tidak_lolos_administrasi';
    case Review = 'penilaian';
    case Revision = 'revisi';
    case Recommended = 'direkomendasikan';
    case NotRecommended = 'tidak_direkomendasikan';
    case Approved = 'disetujui';
    case Rejected = 'ditolak';
    case Contract = 'kontrak';
    case Ongoing = 'berjalan';
    case Monitoring = 'monev';
    case FinalReport = 'laporan_akhir';
    case OutputValidation = 'validasi_luaran';
    case Completed = 'selesai';
    case Cancelled = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Diajukan',
            self::AdministrativeCheck => 'Verifikasi Administrasi',
            self::Returned => 'Dikembalikan untuk Perbaikan',
            self::NotEligible => 'Tidak Lolos Administrasi',
            self::Review => 'Penilaian',
            self::Revision => 'Revisi',
            self::Recommended => 'Direkomendasikan',
            self::NotRecommended => 'Tidak Direkomendasikan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Contract => 'Kontrak',
            self::Ongoing => 'Berjalan',
            self::Monitoring => 'Monev',
            self::FinalReport => 'Laporan Akhir',
            self::OutputValidation => 'Validasi Luaran',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'badge-gray',
            self::Submitted, self::AdministrativeCheck, self::Review => 'badge-blue',
            self::Returned, self::Revision => 'badge-amber',
            self::NotRecommended, self::Rejected, self::NotEligible => 'badge-red',
            default => 'badge-green',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Draft => 'fa-pen',
            self::Submitted => 'fa-paper-plane',
            self::Returned, self::Revision => 'fa-rotate-left',
            self::NotRecommended, self::Rejected, self::NotEligible, self::Cancelled => 'fa-xmark',
            self::Completed => 'fa-flag-checkered',
            default => 'fa-circle-check',
        };
    }

    /**
     * Status yang masih dapat diubah oleh pengusul: draft, atau dikembalikan untuk perbaikan.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Returned], true);
    }

    /**
     * Status yang menandakan proposal didanai.
     */
    public function isFunded(): bool
    {
        return in_array($this, [
            self::Approved, self::Contract, self::Ongoing, self::Monitoring,
            self::FinalReport, self::OutputValidation, self::Completed,
        ], true);
    }
}
