<?php

namespace Tests\Feature;

use App\Enums\TktAssessmentStage;
use App\Enums\TktCalculationMethod;
use App\Models\Proposal;
use App\Models\TktInstrument;
use App\Support\TktCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TktCalculatorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, int>  $percentByLevel  [level => persen untuk semua indikator level itu]
     * @return array<int, int>
     */
    private function answers(TktInstrument $instrument, array $percentByLevel): array
    {
        return $instrument->indicators
            ->mapWithKeys(fn ($indicator) => [$indicator->id => $percentByLevel[$indicator->level] ?? 0])
            ->all();
    }

    public function test_level_is_the_highest_consecutive_level_reaching_the_threshold(): void
    {
        $instrument = TktInstrument::factory()->withIndicators()->create()->load('indicators');

        $result = TktCalculator::calculate($instrument, $this->answers($instrument, [1 => 100, 2 => 100, 3 => 80, 4 => 60, 5 => 100]));

        $this->assertSame(3, $result['level']);
        $this->assertSame(60.0, $result['percentages'][4]);
        $this->assertSame(100.0, $result['percentages'][5]);
    }

    public function test_a_gap_stops_the_level_even_if_higher_levels_are_achieved(): void
    {
        $instrument = TktInstrument::factory()->withIndicators()->create()->load('indicators');

        $this->assertSame(1, TktCalculator::calculate($instrument, $this->answers($instrument, [1 => 100, 2 => 40, 3 => 100]))['level']);
        $this->assertSame(0, TktCalculator::calculate($instrument, $this->answers($instrument, [1 => 60]))['level']);
        $this->assertSame(9, TktCalculator::calculate($instrument, $this->answers($instrument, array_fill(1, 9, 100)))['level']);
    }

    public function test_indicator_weights_and_instrument_threshold_are_applied(): void
    {
        $instrument = TktInstrument::factory()->create(['passing_threshold' => 80]);
        $heavy = $instrument->indicators()->create(['level' => 1, 'statement' => 'A', 'weight' => 3]);
        $light = $instrument->indicators()->create(['level' => 1, 'statement' => 'B', 'weight' => 1]);
        $instrument->load('indicators');

        $this->assertSame(0, TktCalculator::calculate($instrument, [$heavy->id => 100, $light->id => 0])['level'], '75% < 80%');
        $this->assertSame(1, TktCalculator::calculate($instrument, [$heavy->id => 100, $light->id => 40])['level'], '85% >= 80%');

        $instrument->update(['passing_threshold' => 70]);
        $this->assertSame(1, TktCalculator::calculate($instrument, [$heavy->id => 100, $light->id => 0])['level'], '75% >= 70%');
    }

    public function test_level_without_indicators_breaks_the_chain(): void
    {
        $instrument = TktInstrument::factory()->withIndicators(upToLevel: 2)->create()->load('indicators');

        $result = TktCalculator::calculate($instrument, $this->answers($instrument, array_fill(1, 9, 100)));

        $this->assertSame(2, $result['level']);
        $this->assertNull($result['percentages'][3]);
    }

    public function test_assessment_stores_the_calculated_level_and_locks_the_instrument(): void
    {
        $instrument = TktInstrument::factory()->active()->withIndicators()->create();
        $assessment = Proposal::factory()->create()->tktAssessments()->create([
            'stage' => TktAssessmentStage::Initial,
            'tkt_instrument_id' => $instrument->id,
        ]);

        foreach ($instrument->indicators as $indicator) {
            $assessment->responses()->create([
                'tkt_indicator_id' => $indicator->id,
                'achievement' => $indicator->level <= 4 ? 100 : 20,
            ]);
        }

        $this->assertSame(4, $assessment->recalculate());
        $this->assertSame(4, $assessment->fresh()->calculated_level);
        $this->assertTrue($instrument->isLocked());
    }

    /**
     * Kasus dari rumus sheet RINGKASAN Excel pengukuran TKT.
     *
     * @return array<string, array{0: array<int, int>, 1: int}>
     */
    public static function excelSummaryCases(): array
    {
        return [
            'semua lolos' => [array_fill(1, 9, 100), 9],
            'TKT 1-2 gagal, 3-5 lolos' => [[3 => 100, 4 => 100, 5 => 100], 5],
            'hanya TKT 3 lolos' => [[3 => 80], 3],
            'TKT 2 lolos tanpa TKT 1' => [[2 => 100], 0],
            'TKT 1-2 lolos' => [[1 => 100, 2 => 100], 2],
            'TKT 4 butuh TKT 2 dan 3' => [[1 => 100, 3 => 100, 4 => 100], 3],
            'celah di TKT 6 menghentikan TKT 7' => [[1 => 100, 2 => 100, 3 => 100, 4 => 100, 5 => 100, 7 => 100, 8 => 100], 5],
            'TKT 9 hanya butuh 7 dan 8' => [[7 => 100, 8 => 100, 9 => 100], 9],
            'di bawah ambang 80%' => [[1 => 60], 0],
        ];
    }

    /**
     * @param  array<int, int>  $percentByLevel
     */
    #[DataProvider('excelSummaryCases')]
    public function test_excel_summary_method_matches_the_excel_formula(array $percentByLevel, int $expected): void
    {
        $instrument = TktInstrument::factory()->withIndicators()
            ->create(['calculation_method' => TktCalculationMethod::ExcelSummary])
            ->load('indicators');

        $this->assertSame($expected, TktCalculator::calculate($instrument, $this->answers($instrument, $percentByLevel))['level']);
    }

    public function test_sequential_method_differs_from_excel_summary_on_gaps(): void
    {
        $instrument = TktInstrument::factory()->withIndicators()->create()->load('indicators');
        $answers = $this->answers($instrument, [3 => 100, 4 => 100, 5 => 100]);

        $this->assertSame(TktCalculationMethod::Sequential, $instrument->calculation_method);
        $this->assertSame(0, TktCalculator::calculate($instrument, $answers)['level']);

        $instrument->calculation_method = TktCalculationMethod::ExcelSummary;
        $this->assertSame(5, TktCalculator::calculate($instrument, $answers)['level']);
    }
}
