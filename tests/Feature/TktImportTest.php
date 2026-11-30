<?php

namespace Tests\Feature;

use App\Enums\TktCalculationMethod;
use App\Models\TktInstrument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mengimpor berkas Excel pengukuran TKT asli di public/references/tkt.
 */
class TktImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_six_excel_instruments_are_imported_and_activated(): void
    {
        $this->artisan('tkt:import', ['--activate' => true])->assertSuccessful();

        $instruments = TktInstrument::withCount('indicators')->get()->keyBy('code');

        $this->assertEquals([
            'TKT-FARMASI' => 34,
            'TKT-ALKES' => 24,
            'TKT-VAKSIN' => 39,
            'TKT-PERTANIAN' => 38,
            'TKT-SOFTWARE' => 33,
            'TKT-SOSHUM' => 20,
        ], $instruments->map->indicators_count->all());

        foreach ($instruments as $instrument) {
            $this->assertTrue($instrument->is_active);
            $this->assertSame(1, $instrument->version);
            $this->assertSame(TktCalculationMethod::Sequential, $instrument->calculation_method);
            $this->assertSame(80, $instrument->passing_threshold);
        }

        $software = $instruments['TKT-SOFTWARE'];
        $this->assertSame('TIK', $software->field);
        $this->assertSame('5. PENGUKURAN TKT SOFTWARE.xlsx', $software->source_file);
        $this->assertSame(
            'Merupakan tingkat terendah dari kesiapan teknologi perangkat lunak',
            $software->indicators()->where('level', 1)->where('position', 1)->value('statement'),
        );
    }

    public function test_excel_anomalies_are_not_copied_but_recorded(): void
    {
        $this->artisan('tkt:import')
            ->expectsOutputToContain('pembagi 8 untuk 2 indikator')
            ->expectsOutputToContain('tidak memuat 0,4')
            ->assertSuccessful();

        $alkes = TktInstrument::where('code', 'TKT-ALKES')->sole();
        $this->assertSame(2, $alkes->indicators()->where('level', 4)->count());
        $this->assertStringContainsString('pembagi 8', $alkes->description);
        $this->assertFalse($alkes->is_active, 'Tanpa --activate instrumen tetap nonaktif.');
    }

    public function test_reimport_skips_unchanged_files_and_versions_changed_ones(): void
    {
        $this->artisan('tkt:import', ['--activate' => true])->assertSuccessful();
        $this->artisan('tkt:import', ['--activate' => true])->expectsOutputToContain('Tidak berubah')->assertSuccessful();
        $this->assertSame(6, TktInstrument::count());

        $soshum = TktInstrument::where('code', 'TKT-SOSHUM')->sole();
        $soshum->indicators()->where('level', 1)->where('position', 1)->update(['statement' => 'Indikator lama']);

        $this->artisan('tkt:import', ['path' => public_path('references/tkt/6. PENGUKURAN TKT SOSHUM.xlsx'), '--activate' => true])
            ->expectsOutputToContain('Versi baru dibuat')
            ->assertSuccessful();

        $versions = TktInstrument::where('code', 'TKT-SOSHUM')->orderBy('version')->get();
        $this->assertSame([1, 2], $versions->pluck('version')->all());
        $this->assertSame([false, true], $versions->pluck('is_active')->all());
    }

    public function test_invalid_file_fails_gracefully(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tkt').'.xlsx';
        file_put_contents($path, 'bukan excel');

        $this->artisan('tkt:import', ['path' => $path])->assertFailed();
        $this->assertSame(0, TktInstrument::count());

        @unlink($path);
    }
}
