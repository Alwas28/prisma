<?php

namespace App\Support;

use App\Enums\TktCalculationMethod;
use App\Models\TktIndicator;
use App\Models\TktInstrument;

/**
 * Menghitung level TKT dari jawaban indikator.
 *
 * Ketercapaian tiap level adalah rata-rata tertimbang persentase ketercapaian indikatornya
 * (bobot bawaan 1 = rata-rata biasa seperti Excel pengukuran TKT). Suatu level "lolos" bila
 * ketercapaiannya >= ambang batas instrumen (default 80%). Level akhir ditentukan oleh
 * metode perhitungan instrumen (lihat TktCalculationMethod).
 *
 * Hasil hitung sistem bersifat awal; penetapan akhir tetap melalui validasi manusia.
 */
class TktCalculator
{
    /**
     * Pilihan persentase ketercapaian indikator (Excel: 0; 0,2; 0,4; 0,6; 0,8; 1).
     */
    public const ACHIEVEMENT_OPTIONS = [0, 20, 40, 60, 80, 100];

    /**
     * @param  array<int, int|null>  $achievements  [indicator_id => persentase 0–100]
     * @return array{level: int, percentages: array<int, float|null>, passed: array<int, bool>}
     */
    public static function calculate(TktInstrument $instrument, array $achievements): array
    {
        $byLevel = $instrument->indicators->groupBy('level');
        $percentages = [];
        $passed = [];

        foreach (TktInstrument::LEVELS as $level) {
            $indicators = $byLevel->get($level);

            if (! $indicators || $indicators->isEmpty()) {
                $percentages[$level] = null;
                $passed[$level] = false;

                continue;
            }

            $totalWeight = $indicators->sum(fn (TktIndicator $indicator) => (float) $indicator->weight);
            $score = $indicators->sum(fn (TktIndicator $indicator) => (float) $indicator->weight * (int) ($achievements[$indicator->id] ?? 0));
            $percentages[$level] = $totalWeight > 0 ? round($score / $totalWeight, 1) : 0.0;
            $passed[$level] = $percentages[$level] >= $instrument->passing_threshold;
        }

        $level = match ($instrument->calculation_method ?? TktCalculationMethod::Sequential) {
            TktCalculationMethod::Sequential => self::sequentialLevel($passed),
            TktCalculationMethod::ExcelSummary => self::excelSummaryLevel($passed),
        };

        return ['level' => $level, 'percentages' => $percentages, 'passed' => $passed];
    }

    /**
     * @param  array<int, bool>  $passed
     */
    private static function sequentialLevel(array $passed): int
    {
        $level = 0;

        foreach (TktInstrument::LEVELS as $current) {
            if (! $passed[$current]) {
                break;
            }

            $level = $current;
        }

        return $level;
    }

    /**
     * Replikasi rumus kolom C46:C54 sheet RINGKASAN Excel pengukuran TKT.
     *
     * @param  array<int, bool>  $passed
     */
    private static function excelSummaryLevel(array $passed): int
    {
        $achieved = [];

        foreach (TktInstrument::LEVELS as $level) {
            $achieved[$level] = match (true) {
                $level === 1, $level === 3 => $passed[$level],
                $level === 2 => $passed[2] && $achieved[1],
                default => $passed[$level] && $passed[$level - 1] && $passed[$level - 2],
            };
        }

        $levels = array_keys(array_filter($achieved));

        return $levels === [] ? 0 : max($levels);
    }
}
