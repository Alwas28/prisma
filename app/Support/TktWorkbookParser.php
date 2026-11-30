<?php

namespace App\Support;

use RuntimeException;

/**
 * Membaca sheet "PENGUKURAN TKT ..." dari Excel pengukuran TKT Kemenristekdikti.
 *
 * Struktur yang dibaca: kolom B "TKT n" membuka blok level, kolom C berisi nomor indikator,
 * kolom D teks indikator, dan baris "Nilai Rata-rata" berisi rumus rata-rata di kolom E.
 * Kejanggalan pada berkas (mis. pembagi rata-rata tidak sesuai jumlah indikator) tidak
 * ikut dipakai — SIMHIT menghitung sendiri — tetapi dilaporkan sebagai catatan.
 */
class TktWorkbookParser
{
    /**
     * @return array{sheet: string, title: string, levels: array<int, list<string>>, notes: list<string>}
     */
    public static function parse(string $path): array
    {
        $reader = new SimpleXlsxReader($path);
        $sheet = collect($reader->sheetNames())->first(fn (string $name) => str_starts_with(strtoupper($name), 'PENGUKURAN TKT'));

        if (! $sheet) {
            throw new RuntimeException('Sheet "PENGUKURAN TKT ..." tidak ditemukan.');
        }

        $rows = $reader->rows($sheet);
        $levels = [];
        $averageFormulas = [];
        $options = [];
        $current = null;
        $title = null;

        foreach ($rows as $cells) {
            $label = trim((string) ($cells['B']['value'] ?? ''));
            $number = $cells['C']['value'] ?? null;
            $statement = trim((string) ($cells['D']['value'] ?? ''));
            $title ??= self::titleFrom($cells['A']['value'] ?? null);

            if (is_numeric($cells['O']['value'] ?? null)) {
                $options[] = round((float) $cells['O']['value'] * 100);
            }

            if (preg_match('/^TKT\s*(\d)$/i', $label, $match)) {
                $current = (int) $match[1];
                $levels[$current] = [];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (is_float($number) && $statement !== '') {
                $levels[$current][] = preg_replace('/\s+/', ' ', $statement);
            } elseif (is_string($number) && str_contains(strtolower($number), 'rata')) {
                $averageFormulas[$current] = $cells['E']['formula'] ?? null;
            }
        }

        if (count($levels) !== 9 || collect($levels)->contains(fn (array $indicators) => $indicators === [])) {
            throw new RuntimeException("Sheet \"{$sheet}\" tidak memuat indikator lengkap untuk TKT 1–9.");
        }

        return [
            'sheet' => $sheet,
            'title' => $title ?? $sheet,
            'levels' => $levels,
            'notes' => self::notes($levels, $averageFormulas, $options),
        ];
    }

    /**
     * @param  array<int, list<string>>  $levels
     * @param  array<int, ?string>  $averageFormulas
     * @param  list<float>  $options
     * @return list<string>
     */
    private static function notes(array $levels, array $averageFormulas, array $options): array
    {
        $notes = [];

        foreach ($levels as $level => $indicators) {
            $formula = str_replace(' ', '', (string) ($averageFormulas[$level] ?? ''));

            if (preg_match('/\/(\d+)$/', $formula, $match) && (int) $match[1] !== count($indicators)) {
                $notes[] = "TKT {$level}: rumus rata-rata di Excel ({$averageFormulas[$level]}) memakai pembagi {$match[1]} untuk "
                    .count($indicators).' indikator. SIMHIT memakai rata-rata dari jumlah indikator sebenarnya.';
            }
        }

        $missing = array_diff(TktCalculator::ACHIEVEMENT_OPTIONS, $options);
        if ($options !== [] && $missing !== []) {
            $notes[] = 'Daftar pilihan nilai di Excel tidak memuat '.implode('; ', array_map(fn ($value) => str_replace('.', ',', (string) ($value / 100)), $missing))
                .'. SIMHIT tetap menyediakan pilihan 0; 0,2; 0,4; 0,6; 0,8; 1.';
        }

        return $notes;
    }

    private static function titleFrom(mixed $value): ?string
    {
        $text = trim((string) $value);

        return str_starts_with(strtoupper($text), 'INDIKATOR TKT') ? $text : null;
    }
}
