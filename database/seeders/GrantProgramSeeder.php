<?php

namespace Database\Seeders;

use App\Enums\ActivityType;
use App\Enums\GrantStage;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\GrantScheme;
use Illuminate\Database\Seeder;

/**
 * Data dummy periode, skema, dan pembukaan hibah. Nama, pagu, kuota, dan jadwal
 * hanya contoh, bukan ketentuan resmi LPPM UM Kendari.
 */
class GrantProgramSeeder extends Seeder
{
    /**
     * Pagu maksimal per proposal (Rp) dan kuota judul per skema, berbeda setiap tahun.
     *
     * @var array<int, array<string, array{0: int, 1: int}>>
     */
    private const ALLOCATIONS = [
        2025 => ['PDP' => [8_000_000, 30], 'PTK' => [15_000_000, 12], 'PKI' => [20_000_000, 5], 'PKM-DB' => [10_000_000, 15], 'PKM-KM' => [12_000_000, 10]],
        2026 => ['PDP' => [10_000_000, 25], 'PTK' => [17_500_000, 10], 'PKI' => [22_500_000, 6], 'PKM-DB' => [12_500_000, 15], 'PKM-KM' => [15_000_000, 8]],
        2027 => ['PDP' => [12_000_000, 20], 'PTK' => [20_000_000, 10], 'PKI' => [25_000_000, 6], 'PKM-DB' => [15_000_000, 12], 'PKM-KM' => [17_500_000, 8]],
    ];

    public function run(): void
    {
        $schemes = [
            ['code' => 'PDP', 'name' => 'Penelitian Dosen Pemula', 'activity_type' => ActivityType::Research, 'max_members' => 2, 'requires_tkt' => false],
            ['code' => 'PTK', 'name' => 'Penelitian Terapan Kompetitif', 'activity_type' => ActivityType::Research, 'max_members' => 3, 'requires_tkt' => true],
            ['code' => 'PKI', 'name' => 'Penelitian Kolaborasi Internal', 'activity_type' => ActivityType::Research, 'max_members' => 4, 'requires_tkt' => true],
            ['code' => 'PKM-DB', 'name' => 'PkM Desa Binaan', 'activity_type' => ActivityType::CommunityService, 'max_members' => 3, 'requires_tkt' => false],
            ['code' => 'PKM-KM', 'name' => 'PkM Kemitraan Masyarakat', 'activity_type' => ActivityType::CommunityService, 'max_members' => 3, 'requires_tkt' => true],
        ];

        foreach ($schemes as $scheme) {
            GrantScheme::updateOrCreate(['code' => $scheme['code']], [
                ...$scheme,
                'duration_months' => 8,
                'description' => "Skema {$scheme['name']}.",
                'requirements' => "Ketua pengusul dosen tetap UM Kendari.\nMelampirkan proposal sesuai template.\nMelampirkan surat pernyataan orisinalitas.",
                'is_active' => true,
            ]);
        }

        foreach ([2025, 2026, 2027] as $year) {
            GrantPeriod::updateOrCreate(['year' => $year], [
                'description' => "Tahun anggaran hibah internal LPPM UM Kendari {$year}.",
            ]);
        }

        $this->seedCall(2025, 'Hibah Internal Penelitian & PkM 2025', true, null, [
            GrantStage::Submission->value => ['2025-02-03', '2025-03-14'],
            GrantStage::AdministrativeCheck->value => ['2025-03-17', '2025-03-24'],
            GrantStage::Review->value => ['2025-03-25', '2025-04-11'],
            GrantStage::Announcement->value => ['2025-04-18', '2025-04-18'],
            GrantStage::Contract->value => ['2025-04-21', '2025-04-30'],
            GrantStage::Implementation->value => ['2025-05-02', '2025-11-28'],
            GrantStage::Monitoring->value => ['2025-08-04', '2025-08-22'],
            GrantStage::FinalReport->value => ['2025-12-01', '2025-12-19'],
            GrantStage::OutputValidation->value => ['2025-12-22', '2025-12-31'],
        ]);

        $this->seedCall(2026, 'Hibah Internal Penelitian & PkM 2026', true, null, [
            GrantStage::Submission->value => ['2026-02-02', '2026-03-13'],
            GrantStage::AdministrativeCheck->value => ['2026-03-16', '2026-03-23'],
            GrantStage::Review->value => ['2026-03-24', '2026-04-10'],
            GrantStage::Announcement->value => ['2026-04-17', '2026-04-17'],
            GrantStage::Contract->value => ['2026-04-20', '2026-04-30'],
            GrantStage::Implementation->value => ['2026-05-04', '2026-11-27'],
            GrantStage::Monitoring->value => ['2026-10-05', '2026-10-30'],
            GrantStage::FinalReport->value => ['2026-11-30', '2026-12-18'],
            GrantStage::OutputValidation->value => ['2026-12-21', '2026-12-31'],
        ]);

        $this->seedCall(2027, 'Hibah Internal Penelitian 2027 — Gelombang 1', true, ActivityType::Research, [
            GrantStage::Submission->value => ['2026-10-01', '2026-11-15'],
            GrantStage::AdministrativeCheck->value => ['2026-11-16', '2026-11-23'],
            GrantStage::Review->value => ['2026-11-24', '2026-12-11'],
            GrantStage::Announcement->value => ['2026-12-18', '2026-12-18'],
            GrantStage::Contract->value => ['2027-01-04', '2027-01-15'],
            GrantStage::Implementation->value => ['2027-01-18', '2027-08-31'],
            GrantStage::Monitoring->value => ['2027-05-03', '2027-05-21'],
            GrantStage::FinalReport->value => ['2027-09-01', '2027-09-30'],
            GrantStage::OutputValidation->value => ['2027-10-01', '2027-10-15'],
        ]);

        $this->seedCall(2027, 'Hibah Internal PkM 2027 — Gelombang 2', false, ActivityType::CommunityService, [
            GrantStage::Submission->value => ['2027-01-11', '2027-02-12'],
            GrantStage::Review->value => ['2027-02-22', '2027-03-12'],
            GrantStage::Announcement->value => ['2027-03-19', '2027-03-19'],
            GrantStage::Implementation->value => ['2027-04-05', '2027-10-29'],
        ]);
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $schedule
     */
    private function seedCall(int $year, string $name, bool $published, ?ActivityType $onlyType, array $schedule): void
    {
        $period = GrantPeriod::where('year', $year)->firstOrFail();

        $call = GrantCall::updateOrCreate(['grant_period_id' => $period->id, 'name' => $name], [
            'description' => $onlyType ? "Khusus skema {$onlyType->longLabel()}." : 'Seluruh skema penelitian dan PkM.',
            'is_published' => $published,
        ]);

        $call->schemes()->sync(
            GrantScheme::query()
                ->when($onlyType, fn ($query) => $query->where('activity_type', $onlyType))
                ->get(['id', 'code'])
                ->mapWithKeys(fn ($scheme) => [$scheme->id => [
                    'budget_limit' => self::ALLOCATIONS[$year][$scheme->code][0],
                    'quota' => self::ALLOCATIONS[$year][$scheme->code][1],
                ]])
                ->all()
        );

        foreach ($schedule as $stage => [$start, $end]) {
            $call->stages()->updateOrCreate(['stage' => $stage], ['start_date' => $start, 'end_date' => $end]);
        }
    }
}
