<?php

namespace App\Enums;

/**
 * Tahapan pembukaan hibah, berurutan sesuai alur bisnis pada blueprint SIMHIT (bagian 5).
 * Setiap tahapan dijadwalkan dengan tanggal mulai dan selesai; aksi pada tahapan
 * hanya diperbolehkan di dalam rentang tanggal tersebut.
 */
enum GrantStage: string
{
    case Submission = 'pengajuan';
    case AdministrativeCheck = 'verifikasi';
    case Review = 'penilaian';
    case Announcement = 'pengumuman';
    case Contract = 'kontrak';
    case Implementation = 'pelaksanaan';
    case Monitoring = 'monev';
    case FinalReport = 'laporan_akhir';
    case OutputValidation = 'validasi_luaran';

    public function label(): string
    {
        return match ($this) {
            self::Submission => 'Pengajuan Proposal',
            self::AdministrativeCheck => 'Verifikasi Administrasi',
            self::Review => 'Penilaian & Seleksi',
            self::Announcement => 'Pengumuman',
            self::Contract => 'Kontrak',
            self::Implementation => 'Pelaksanaan',
            self::Monitoring => 'Monitoring & Evaluasi',
            self::FinalReport => 'Laporan Akhir',
            self::OutputValidation => 'Validasi Luaran',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Submission => 'Dosen mengisi dan mengajukan proposal',
            self::AdministrativeCheck => 'LPPM memeriksa kelengkapan & eligibilitas',
            self::Review => 'Reviewer menilai substansi, RAB, dan TKT',
            self::Announcement => 'Penetapan dan pengumuman penerima hibah',
            self::Contract => 'Penandatanganan kontrak penerima',
            self::Implementation => 'Kegiatan penelitian / PkM berjalan',
            self::Monitoring => 'Laporan kemajuan dan evaluasi',
            self::FinalReport => 'Penyerahan laporan akhir & bukti luaran',
            self::OutputValidation => 'Validasi luaran, TKT akhir, dan penutupan',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Submission => 'fa-file-signature',
            self::AdministrativeCheck => 'fa-clipboard-check',
            self::Review => 'fa-scale-balanced',
            self::Announcement => 'fa-bullhorn',
            self::Contract => 'fa-file-contract',
            self::Implementation => 'fa-person-digging',
            self::Monitoring => 'fa-magnifying-glass-chart',
            self::FinalReport => 'fa-file-lines',
            self::OutputValidation => 'fa-circle-check',
        };
    }

    /**
     * Tahapan yang wajib dijadwalkan; tahapan lain boleh dikosongkan.
     */
    public function isRequired(): bool
    {
        return in_array($this, [self::Submission, self::Review, self::Announcement, self::Implementation], true);
    }
}
