<?php

namespace Database\Seeders;

use App\Enums\BudgetCategory;
use App\Enums\GrantStage;
use App\Enums\MonitoringMethod;
use App\Enums\MonitoringStatus;
use App\Enums\OutputAchievement;
use App\Enums\OutputType;
use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Contoh hibah yang sudah ditetapkan: satu sedang berjalan (2026) dan satu selesai (2025).
 */
class ImplementationSeeder extends Seeder
{
    public function run(): void
    {
        $pimpinan = User::where('email', 'pimpinan@umkendari.ac.id')->first();
        $admin = User::where('email', 'lppm@umkendari.ac.id')->first();
        $call2026 = GrantCall::where('name', 'Hibah Internal Penelitian & PkM 2026')->with('period')->first();
        $call2025 = GrantCall::where('name', 'Hibah Internal Penelitian & PkM 2025')->with('period')->first();

        if (! $pimpinan || ! $admin || ! $call2026 || ! $call2025) {
            return;
        }

        $call2025->forceFill(['results_published_at' => '2025-04-18 09:00:00', 'results_published_by' => $pimpinan->id])->save();
        $call2026->forceFill(['results_published_at' => '2026-04-17 09:00:00', 'results_published_by' => $pimpinan->id])->save();

        $ongoing = $this->fundedProposal(
            call: $call2026,
            leader: User::where('email', 'dosen4@umkendari.ac.id')->firstOrFail(),
            schemeCode: 'PDP',
            title: 'Model Pembelajaran Berbasis Proyek untuk Meningkatkan Literasi Numerasi Siswa SMP di Kendari',
            amount: 9_500_000,
            pimpinan: $pimpinan,
            status: ProposalStatus::Ongoing,
            contractNumber: '015/KTR/LPPM-UMK/IV/2026',
            admin: $admin,
        );
        $ongoing->reports()->updateOrCreate(['type' => ReportType::Progress], [
            'status' => ReportStatus::Accepted,
            'progress_percent' => 60,
            'activities' => 'Penyusunan perangkat pembelajaran dan uji coba di dua sekolah mitra.',
            'budget_used' => 5_200_000,
            'next_plan' => 'Implementasi penuh dan pengumpulan data posttest.',
        ])->forceFill(['submitted_at' => '2026-10-10 10:00:00', 'evaluator_id' => $admin->id, 'evaluation_findings' => 'Kemajuan sesuai rencana.', 'evaluated_at' => '2026-10-20 10:00:00'])->save();
        $ongoing->outputs()->firstOrCreate(['title' => 'Draf artikel: Efektivitas PjBL terhadap literasi numerasi'], [
            'type' => OutputType::JournalArticle,
            'achievement' => OutputAchievement::Submitted,
            'reference' => 'https://jurnal.example.ac.id/submission/123',
        ]);

        $completed = $this->fundedProposal(
            call: $call2025,
            leader: User::where('email', 'dosen5@umkendari.ac.id')->firstOrFail(),
            schemeCode: 'PKM-DB',
            title: 'Pendampingan Pengolahan Hasil Perikanan Berbasis Kelompok Wanita di Desa Binaan',
            amount: 10_000_000,
            pimpinan: $pimpinan,
            status: ProposalStatus::Completed,
            contractNumber: '022/KTR/LPPM-UMK/IV/2025',
            admin: $admin,
        );
        $completed->forceFill(['partner' => 'Kelompok Wanita Nelayan Desa Binaan', 'completed_at' => '2025-12-30 10:00:00'])->save();
        foreach ([ReportType::Progress, ReportType::Final] as $type) {
            $completed->reports()->updateOrCreate(['type' => $type], [
                'status' => ReportStatus::Accepted,
                'progress_percent' => $type === ReportType::Final ? 100 : 65,
                'activities' => 'Pelatihan pengolahan dan pengemasan produk olahan ikan.',
                'budget_used' => $type === ReportType::Final ? 9_850_000 : 6_000_000,
            ])->forceFill(['submitted_at' => now()->subYear(), 'evaluator_id' => $admin->id, 'evaluation_findings' => 'Diterima.', 'evaluated_at' => now()->subYear()])->save();
        }
        $completed->outputs()->firstOrCreate(['title' => 'Video kegiatan pendampingan kelompok wanita nelayan'], [
            'type' => OutputType::Video,
            'achievement' => OutputAchievement::Published,
            'reference' => 'https://youtube.example/watch?v=pkm2025',
        ])->forceFill(['validation_status' => OutputValidationStatus::Valid, 'validated_by' => $admin->id, 'validated_at' => now()->subYear()])->save();

        // Pencairan & monev contoh.
        $reviewer = User::where('email', 'reviewer@umkendari.ac.id')->first();
        $ongoing->disbursements()->updateOrCreate(['tranche' => 1], [
            'amount' => $ongoing->contract->firstTrancheAmount(),
            'disbursed_on' => '2026-05-05',
            'reference' => 'SP2D-0412/2026',
            'recorded_by' => $admin->id,
        ]);
        $ongoing->monitoringVisits()->firstOrCreate(['scheduled_at' => '2026-10-15 09:00:00'], [
            'method' => MonitoringMethod::SiteVisit,
            'location' => 'SMP mitra, Kendari',
            'evaluator_id' => $reviewer?->id ?? $admin->id,
            'status' => MonitoringStatus::Completed,
            'target_fit' => 'sebagian',
            'findings' => 'Perangkat pembelajaran sudah diuji coba; pengumpulan data posttest belum dimulai.',
            'recommendation' => 'Percepat pengumpulan data posttest dan lampirkan dokumentasi kegiatan.',
            'completed_at' => '2026-10-15 12:00:00',
            'created_by' => $admin->id,
        ]);
        $ongoing->monitoringVisits()->firstOrCreate(['scheduled_at' => now()->addDays(10)->setTime(9, 0)->toDateTimeString()], [
            'method' => MonitoringMethod::Presentation,
            'location' => 'Ruang rapat LPPM',
            'evaluator_id' => $reviewer?->id ?? $admin->id,
            'status' => MonitoringStatus::Scheduled,
            'created_by' => $admin->id,
        ]);
        foreach ([1, 2] as $tranche) {
            $completed->disbursements()->updateOrCreate(['tranche' => $tranche], [
                'amount' => $tranche === 1 ? $completed->contract->firstTrancheAmount() : $completed->contract->secondTrancheAmount(),
                'disbursed_on' => $tranche === 1 ? '2025-05-02' : '2025-10-20',
                'reference' => "SP2D-02{$tranche}/2025",
                'recorded_by' => $admin->id,
            ]);
        }
    }

    private function fundedProposal(
        GrantCall $call, User $leader, string $schemeCode, string $title, int $amount,
        User $pimpinan, ProposalStatus $status, string $contractNumber, User $admin,
    ): Proposal {
        $proposal = Proposal::updateOrCreate(['grant_call_id' => $call->id, 'leader_id' => $leader->id], [
            'grant_scheme_id' => GrantScheme::where('code', $schemeCode)->value('id'),
            'title' => $title,
            'summary' => 'Contoh hibah yang telah ditetapkan untuk keperluan uji coba sistem.',
            'keywords' => 'contoh, hibah, pelaksanaan',
            'field_of_study' => 'Pendidikan',
            'duration_months' => 8,
        ]);

        if ($proposal->budgetItems()->doesntExist()) {
            $proposal->budgetItems()->create([
                'category' => BudgetCategory::DataCollection, 'description' => 'Kegiatan lapangan', 'volume' => 1, 'unit' => 'paket', 'unit_cost' => $amount,
            ]);
        }

        $proposal->forceFill([
            'status' => $status,
            'submitted_at' => $proposal->submitted_at ?? $call->stage(GrantStage::Submission)?->end_date,
            'code' => $proposal->code ?? sprintf('%s-%d-%04d', $schemeCode, $call->period->year, $proposal->id),
            'approved_amount' => $amount,
            'decided_by' => $pimpinan->id,
            'decided_at' => $call->results_published_at,
        ])->save();

        $proposal->contract()->updateOrCreate([], [
            'contract_number' => $contractNumber,
            'signed_at' => $call->results_published_at->copy()->addDays(5),
            'amount' => $amount,
            'first_tranche_percent' => 70,
            'recorded_by' => $admin->id,
        ]);

        return $proposal;
    }
}
