<?php

use App\Models\TktAssessment;
use App\Models\TktInstrument;
use Illuminate\Database\Migrations\Migration;

/**
 * Keputusan: level TKT akhir ditentukan berurutan dari TKT 1 (bukan rumus RINGKASAN Excel).
 * Instrumen hasil impor Excel dipindah ke metode berurutan dan asesmen dihitung ulang.
 * Level tervalidasi (keputusan validator) tidak diubah.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->switchTo('berurutan');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->switchTo('ringkasan_excel');
    }

    private function switchTo(string $method): void
    {
        $instrumentIds = TktInstrument::whereNotNull('source_file')->pluck('id');

        if ($instrumentIds->isEmpty()) {
            return;
        }

        TktInstrument::whereKey($instrumentIds)->update(['calculation_method' => $method]);

        TktAssessment::with(['instrument.indicators', 'proposal'])
            ->whereIn('tkt_instrument_id', $instrumentIds)
            ->each(function (TktAssessment $assessment) {
                $level = $assessment->recalculate();

                if ($assessment->stage->value === 'awal') {
                    $assessment->proposal->forceFill(['tkt_initial' => $level])->save();
                }
            });
    }
};
