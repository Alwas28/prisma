<?php

namespace App\Enums;

use App\Models\GrantScheme;

/**
 * Jenis dokumen proposal (blueprint bagian 7.5). Semua dokumen berformat PDF.
 */
enum ProposalDocumentType: string
{
    case FullProposal = 'proposal';
    case OriginalityStatement = 'pernyataan_orisinalitas';
    case PartnerAgreement = 'kesediaan_mitra';
    case EthicsPermit = 'izin_etik';
    case TktEvidence = 'bukti_tkt';
    case Other = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::FullProposal => 'Proposal Lengkap',
            self::OriginalityStatement => 'Surat Pernyataan Orisinalitas',
            self::PartnerAgreement => 'Surat Kesediaan Mitra',
            self::EthicsPermit => 'Izin / Kelayakan Etik',
            self::TktEvidence => 'Bukti Pendukung TKT',
            self::Other => 'Dokumen Pendukung Lainnya',
        };
    }

    /**
     * Ukuran maksimal berkas dalam kilobita.
     */
    public function maxKilobytes(): int
    {
        return $this === self::FullProposal ? 10240 : 5120;
    }

    public function isRequiredFor(GrantScheme $scheme): bool
    {
        return match ($this) {
            self::FullProposal, self::OriginalityStatement => true,
            self::PartnerAgreement => $scheme->activity_type === ActivityType::CommunityService,
            default => false,
        };
    }

    /**
     * Dokumen yang relevan untuk skema (bukti TKT hanya untuk skema yang mensyaratkan TKT).
     *
     * @return list<self>
     */
    public static function forScheme(GrantScheme $scheme): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $type) => $type !== self::TktEvidence || $scheme->requires_tkt,
        ));
    }
}
