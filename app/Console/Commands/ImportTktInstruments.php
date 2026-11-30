<?php

namespace App\Console\Commands;

use App\Enums\TktCalculationMethod;
use App\Models\TktInstrument;
use App\Support\Audit;
use App\Support\TktWorkbookParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mengimpor instrumen TKT dari Excel pengukuran TKT (satu berkas per bidang).
 * Berkas yang isinya sama dengan versi terakhir dilewati; bila berbeda, dibuat versi baru
 * sehingga asesmen lama tetap memakai versi instrumen saat diisi.
 */
class ImportTktInstruments extends Command
{
    /**
     * @var string
     */
    protected $signature = 'tkt:import
        {path? : Berkas .xlsx atau folder berisi berkas .xlsx (default: public/references/tkt)}
        {--activate : Aktifkan versi hasil impor dan nonaktifkan versi lain dengan kode yang sama}';

    /**
     * @var string
     */
    protected $description = 'Impor instrumen pengukuran TKT dari berkas Excel per bidang';

    /**
     * Pemetaan kata kunci nama berkas/judul ke kode dan bidang teknologi (daftar bidang di sheet IDENTITAS UMUM).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const KNOWN_FIELDS = [
        'FARMASI' => ['TKT-FARMASI', 'Kesehatan & Obat'],
        'ALKES' => ['TKT-ALKES', 'Kesehatan & Obat'],
        'VAKSIN' => ['TKT-VAKSIN', 'Kesehatan & Obat'],
        'PERTANIAN' => ['TKT-PERTANIAN', 'Pangan'],
        'SOFTWARE' => ['TKT-SOFTWARE', 'TIK'],
        'SOSHUM' => ['TKT-SOSHUM', 'Sosial Humaniora'],
        'SOSIAL' => ['TKT-SOSHUM', 'Sosial Humaniora'],
    ];

    public function handle(): int
    {
        $path = $this->argument('path') ?? public_path('references/tkt');
        $files = is_dir($path) ? glob(rtrim($path, '/\\').'/*.xlsx') : [$path];
        $files = array_values(array_filter($files, fn (string $file) => is_file($file) && ! str_starts_with(basename($file), '~$')));

        if ($files === []) {
            $this->error("Tidak ada berkas .xlsx di {$path}.");

            return self::FAILURE;
        }

        $summary = [];
        $failed = false;

        foreach ($files as $file) {
            try {
                $summary[] = $this->importFile($file);
            } catch (Throwable $exception) {
                $failed = true;
                $summary[] = [basename($file), '—', '—', '—', 'GAGAL: '.$exception->getMessage()];
            }
        }

        $this->table(['Berkas', 'Kode', 'Versi', 'Indikator', 'Hasil'], $summary);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: int, 4: string}
     */
    private function importFile(string $file): array
    {
        $parsed = TktWorkbookParser::parse($file);
        [$code, $field, $label] = $this->identify(basename($file), $parsed['title']);
        $indicatorCount = array_sum(array_map('count', $parsed['levels']));

        foreach ($parsed['notes'] as $note) {
            $this->warn("  [{$code}] {$note}");
        }

        $latest = TktInstrument::with('indicators')->where('code', $code)->orderByDesc('version')->first();

        if ($latest && $this->signature($latest) === $this->signatureFromParsed($parsed['levels'])) {
            if ($this->option('activate') && ! $latest->is_active) {
                $latest->activate();
            }

            return [basename($file), $code, 'v'.$latest->version, $indicatorCount, 'Tidak berubah (dilewati)'];
        }

        $instrument = DB::transaction(function () use ($parsed, $code, $field, $label, $latest, $file) {
            $instrument = TktInstrument::create([
                'code' => $code,
                'version' => ($latest?->version ?? 0) + 1,
                'name' => "Instrumen TKT Bidang {$label}",
                'field' => $field,
                'description' => "Diimpor dari Excel pengukuran TKT ({$parsed['sheet']})."
                    .($parsed['notes'] !== [] ? "\nCatatan kejanggalan berkas:\n- ".implode("\n- ", $parsed['notes']) : ''),
                'source_file' => basename($file),
                'passing_threshold' => 80,
                'calculation_method' => TktCalculationMethod::Sequential,
                'is_active' => false,
            ]);

            foreach ($parsed['levels'] as $level => $statements) {
                foreach ($statements as $index => $statement) {
                    $instrument->indicators()->create([
                        'level' => $level,
                        'position' => $index + 1,
                        'statement' => $statement,
                        'weight' => 1,
                        'requires_evidence' => false,
                    ]);
                }
            }

            return $instrument;
        });

        if ($this->option('activate')) {
            $instrument->activate();
        }

        Audit::log('tkt.instrument_imported', $instrument, "Mengimpor instrumen {$code} v{$instrument->version} dari ".basename($file), [
            'indikator' => $indicatorCount,
            'catatan' => $parsed['notes'],
        ]);

        return [basename($file), $code, 'v'.$instrument->version, $indicatorCount, $latest ? 'Versi baru dibuat' : 'Instrumen baru dibuat'];
    }

    /**
     * @return array{0: string, 1: string, 2: string} [kode, bidang teknologi, label bidang]
     */
    private function identify(string $fileName, string $title): array
    {
        $label = Str::of($title)->upper()->after('BIDANG')->trim()->lower()->title()->replace(' Dan ', ' dan ')->toString();
        $haystack = strtoupper($fileName.' '.$title);

        foreach (self::KNOWN_FIELDS as $keyword => [$code, $field]) {
            if (str_contains($haystack, $keyword)) {
                return [$code, $field, $label];
            }
        }

        return ['TKT-'.Str::upper(Str::slug($label)), 'Lainnya', $label];
    }

    private function signature(TktInstrument $instrument): string
    {
        return md5(json_encode($instrument->indicators
            ->groupBy('level')
            ->map(fn ($indicators) => $indicators->sortBy('position')->pluck('statement')->values()->all())
            ->sortKeys()
            ->all()));
    }

    /**
     * @param  array<int, list<string>>  $levels
     */
    private function signatureFromParsed(array $levels): string
    {
        ksort($levels);

        return md5(json_encode($levels));
    }
}
