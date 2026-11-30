<?php

namespace App\Enums;

/**
 * Sumber pendanaan penelitian/pengabdian. Dikelompokkan sesuai tabel penelitian & PkM DTPS pada LKPS
 * (Perguruan Tinggi/Mandiri, Lembaga Dalam Negeri di luar PT, Lembaga Luar Negeri).
 */
enum FundingCategory: string
{
    case Internal = 'internal';
    case Kemdiktisaintek = 'kemdiktisaintek';
    case Brin = 'brin';
    case Ministry = 'kementerian';
    case LocalGovernment = 'pemda';
    case Industry = 'industri';
    case Foreign = 'luar_negeri';
    case SelfFunded = 'mandiri';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Internal Perguruan Tinggi',
            self::Kemdiktisaintek => 'Kemdiktisaintek (DRTPM/BIMA)',
            self::Brin => 'BRIN',
            self::Ministry => 'Kementerian/Lembaga Lain',
            self::LocalGovernment => 'Pemerintah Daerah',
            self::Industry => 'Industri/Swasta/BUMN',
            self::Foreign => 'Lembaga Luar Negeri',
            self::SelfFunded => 'Mandiri',
        };
    }

    public function defaultScope(): ResearchScope
    {
        return match ($this) {
            self::Internal, self::SelfFunded, self::LocalGovernment => ResearchScope::Local,
            self::Foreign => ResearchScope::International,
            default => ResearchScope::National,
        };
    }

    /**
     * Kelompok sumber pembiayaan pada LKPS.
     */
    public function lkpsGroup(): string
    {
        return match ($this) {
            self::Internal, self::SelfFunded => 'pt_mandiri',
            self::Foreign => 'luar_negeri',
            default => 'dalam_negeri',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function lkpsGroups(): array
    {
        return [
            'pt_mandiri' => 'Perguruan Tinggi/Mandiri',
            'dalam_negeri' => 'Lembaga Dalam Negeri (di luar PT)',
            'luar_negeri' => 'Lembaga Luar Negeri',
        ];
    }

    /**
     * Tebak kategori dari teks sumber dana bebas (data lama, SISTER, impor); null bila tidak dikenali.
     */
    public static function guess(?string $text): ?self
    {
        $text = mb_strtolower(trim((string) $text));

        if ($text === '') {
            return null;
        }

        $rules = [
            [self::Foreign, ['luar negeri', 'internasional', 'international', 'foreign', 'overseas', 'jica', 'usaid', 'erasmus', 'newton fund', 'australia awards']],
            [self::Brin, ['brin', 'riim', 'rumah program']],
            [self::Kemdiktisaintek, ['drtpm', 'drpm', 'bima', 'simlitabmas', 'dikti', 'kemdikbud', 'kemendikbud', 'kemdiktisaintek', 'kemristek', 'ristek', 'matching fund', 'kedaireka', 'dppm', 'kemenristekdikti']],
            [self::LocalGovernment, ['pemda', 'pemkab', 'pemkot', 'pemprov', 'pemerintah daerah', 'pemerintah provinsi', 'pemerintah kabupaten', 'pemerintah kota', 'bappeda', 'balitbangda', 'kabupaten', 'provinsi']],
            [self::Ministry, ['kementerian', 'kemenkes', 'kementan', 'kkp', 'lpdp', 'kemenag', 'bpdpks', 'kemenpora', 'klhk', 'kominfo']],
            [self::Industry, ['industri', 'swasta', 'bumn', 'csr', 'pt.', 'perusahaan', 'bank ', 'pertamina', 'pln']],
            [self::SelfFunded, ['mandiri', 'pribadi', 'swadana', 'sendiri']],
            [self::Internal, ['internal', 'lppm', 'universitas', 'umk', 'kampus', 'perguruan tinggi', 'simhit', 'fakultas']],
        ];

        foreach ($rules as [$category, $keywords]) {
            foreach ($keywords as $keyword) {
                if (str_contains($text, $keyword)) {
                    return $category;
                }
            }
        }

        return null;
    }
}
