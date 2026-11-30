<?php

namespace App\Enums;

/**
 * Hasil pemeriksaan administrasi proposal (blueprint bagian 9.1).
 */
enum VerificationResult: string
{
    case Eligible = 'memenuhi';
    case NeedsRevision = 'perbaikan';
    case Ineligible = 'tidak_memenuhi';

    public function label(): string
    {
        return match ($this) {
            self::Eligible => 'Memenuhi Syarat',
            self::NeedsRevision => 'Perlu Perbaikan',
            self::Ineligible => 'Tidak Memenuhi Syarat',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Eligible => 'Proposal lolos administrasi dan lanjut ke tahap penilaian reviewer.',
            self::NeedsRevision => 'Proposal dikembalikan ke pengusul untuk diperbaiki dan diajukan ulang.',
            self::Ineligible => 'Proposal tidak lolos administrasi dan tidak diproses lebih lanjut.',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Eligible => 'badge-green',
            self::NeedsRevision => 'badge-amber',
            self::Ineligible => 'badge-red',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Eligible => 'fa-circle-check',
            self::NeedsRevision => 'fa-rotate-left',
            self::Ineligible => 'fa-circle-xmark',
        };
    }

    /**
     * Status proposal setelah hasil verifikasi ini ditetapkan.
     */
    public function resultingStatus(): ProposalStatus
    {
        return match ($this) {
            self::Eligible => ProposalStatus::Review,
            self::NeedsRevision => ProposalStatus::Returned,
            self::Ineligible => ProposalStatus::NotEligible,
        };
    }
}
