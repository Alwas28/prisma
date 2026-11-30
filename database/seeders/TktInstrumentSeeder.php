<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Instrumen TKT resmi diimpor dari Excel pengukuran TKT per bidang di public/references/tkt
 * (Farmasi, Alkes, Vaksin/Hayati, Pertanian/Perikanan/Peternakan, Software, Sosial Humaniora).
 */
class TktInstrumentSeeder extends Seeder
{
    public function run(): void
    {
        if (glob(public_path('references/tkt/*.xlsx')) === []) {
            $this->command?->warn('Berkas Excel TKT tidak ditemukan di public/references/tkt; instrumen TKT tidak diimpor.');

            return;
        }

        Artisan::call('tkt:import', ['--activate' => true]);
        $this->command?->getOutput()->write(Artisan::output());
    }
}
