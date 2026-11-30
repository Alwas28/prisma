<?php

namespace App\Enums;

/**
 * Asal rekam riset. Data dari SISTER sudah divalidasi operator PDDikti sehingga langsung terverifikasi.
 */
enum ResearchRecordSource: string
{
    case Manual = 'manual';
    case Sister = 'sister';
    case OpenAlex = 'openalex';
    case Orcid = 'orcid';
    case Crossref = 'crossref';
    case Scholar = 'scholar';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Input Manual',
            self::Sister => 'SISTER',
            self::OpenAlex => 'OpenAlex',
            self::Orcid => 'ORCID',
            self::Crossref => 'Crossref',
            self::Scholar => 'Google Scholar',
        };
    }

    public function isTrusted(): bool
    {
        return $this === self::Sister;
    }
}
