<?php

namespace App\Enums;

/**
 * Jenis dokumen pendukung rekam riset (penelitian, PkM, publikasi, HKI).
 */
enum ResearchDocumentType: string
{
    case Contract = 'kontrak';
    case Decree = 'sk';
    case AssignmentLetter = 'surat_tugas';
    case Report = 'laporan';
    case Acceptance = 'loa';
    case PublicationProof = 'bukti_publikasi';
    case Certificate = 'sertifikat';
    case Documentation = 'dokumentasi';
    case PartnerLetter = 'surat_mitra';
    case Other = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Contract => 'Kontrak/Perjanjian',
            self::Decree => 'Surat Keputusan (SK)',
            self::AssignmentLetter => 'Surat Tugas',
            self::Report => 'Laporan Kemajuan/Akhir',
            self::Acceptance => 'LoA/Bukti Penerimaan',
            self::PublicationProof => 'Naskah/Bukti Terbit',
            self::Certificate => 'Sertifikat',
            self::Documentation => 'Dokumentasi Kegiatan',
            self::PartnerLetter => 'Surat Mitra/Kerja Sama',
            self::Other => 'Dokumen Lainnya',
        };
    }

    /**
     * Jenis dokumen yang paling lazim untuk jenis rekam riset tertentu (dipakai sebagai pilihan awal).
     */
    public static function suggestedFor(ResearchRecordType $type): self
    {
        return match (true) {
            $type === ResearchRecordType::IntellectualProperty => self::Certificate,
            $type->group() === 'kegiatan' => self::Contract,
            $type->isPublication() => self::PublicationProof,
            default => self::Other,
        };
    }
}
