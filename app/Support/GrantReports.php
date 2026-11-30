<?php

namespace App\Support;

use App\Enums\MonitoringStatus;
use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\ReviewAssignmentStatus;
use App\Models\GrantOutput;
use App\Models\Proposal;
use App\Models\ReviewAssignment;
use App\Models\TktAssessment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Penyusun data rekap & ekspor (blueprint bagian 12), dengan cakupan per periode atau per pembukaan.
 */
class GrantReports
{
    /**
     * Status setelah pengajuan (bukan draft).
     *
     * @var list<ProposalStatus>
     */
    public const SUBMITTED_STATUSES = [
        ProposalStatus::Submitted, ProposalStatus::Returned, ProposalStatus::NotEligible, ProposalStatus::Review,
        ProposalStatus::Approved, ProposalStatus::Rejected, ProposalStatus::Ongoing, ProposalStatus::FinalReport,
        ProposalStatus::Completed,
    ];

    /**
     * @var list<ProposalStatus>
     */
    public const FUNDED_STATUSES = [
        ProposalStatus::Approved, ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed,
    ];

    public function __construct(private ?int $periodId = null, private ?int $callId = null, private ?int $facultyId = null) {}

    /**
     * @return Builder<Proposal>
     */
    public function proposalQuery(): Builder
    {
        return Proposal::query()
            ->when($this->callId, fn (Builder $query) => $query->where('grant_call_id', $this->callId))
            ->when($this->periodId && ! $this->callId, fn (Builder $query) => $query->whereHas('call', fn (Builder $query) => $query->where('grant_period_id', $this->periodId)))
            ->when($this->facultyId, fn (Builder $query) => $query->whereHas('leader', fn (Builder $query) => $query->where('faculty_id', $this->facultyId)));
    }

    /**
     * @return Collection<int, Proposal>
     */
    public function proposals(): Collection
    {
        return $this->proposalQuery()
            ->with(['call.period', 'call.schemes', 'scheme', 'leader.faculty', 'leader.studyProgram', 'members.user', 'budgetItems', 'reviewAssignments', 'contract', 'reports', 'outputs', 'tktAssessments', 'disbursements', 'monitoringVisits'])
            ->orderBy('grant_call_id')
            ->orderBy('code')
            ->get();
    }

    /**
     * Ringkasan untuk halaman laporan.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $proposals = $this->proposals();
        $submitted = $proposals->filter(fn (Proposal $proposal) => in_array($proposal->status, self::SUBMITTED_STATUSES, true));
        $funded = $proposals->filter(fn (Proposal $proposal) => in_array($proposal->status, self::FUNDED_STATUSES, true));
        $realization = $funded->sum(fn (Proposal $proposal) => $this->realization($proposal) ?? 0);
        $outputs = $proposals->flatMap->outputs;

        return [
            'funnel' => [
                'Draft' => $proposals->where('status', ProposalStatus::Draft)->count(),
                'Diajukan' => $submitted->count(),
                'Lolos Administrasi' => $submitted->whereNotIn('status', [ProposalStatus::Submitted, ProposalStatus::Returned, ProposalStatus::NotEligible])->count(),
                'Didanai' => $funded->count(),
                'Selesai' => $proposals->where('status', ProposalStatus::Completed)->count(),
            ],
            'rejected' => [
                'Tidak Lolos Administrasi' => $proposals->where('status', ProposalStatus::NotEligible)->count(),
                'Tidak Didanai' => $proposals->where('status', ProposalStatus::Rejected)->count(),
            ],
            'budget' => [
                'requested' => $submitted->sum(fn (Proposal $proposal) => $proposal->budgetTotal()),
                'approved' => (float) $funded->sum(fn (Proposal $proposal) => (float) $proposal->approved_amount),
                'realized' => (float) $realization,
                'disbursed' => (float) $funded->sum(fn (Proposal $proposal) => $proposal->disbursedTotal()),
            ],
            'schemes' => $submitted->groupBy(fn (Proposal $proposal) => $proposal->scheme->code)
                ->map(fn (Collection $items) => [
                    'name' => $items->first()->scheme->name,
                    'submitted' => $items->count(),
                    'funded' => $items->filter(fn (Proposal $proposal) => in_array($proposal->status, self::FUNDED_STATUSES, true))->count(),
                    'approved' => (float) $items->sum(fn (Proposal $proposal) => (float) $proposal->approved_amount),
                ])
                ->sortKeys(),
            'faculties' => $submitted->groupBy(fn (Proposal $proposal) => $proposal->leader->faculty?->name ?? 'Belum diisi')
                ->map(fn (Collection $items) => [
                    'submitted' => $items->count(),
                    'funded' => $items->filter(fn (Proposal $proposal) => in_array($proposal->status, self::FUNDED_STATUSES, true))->count(),
                    'approved' => (float) $items->sum(fn (Proposal $proposal) => (float) $proposal->approved_amount),
                ])
                ->sortKeys(),
            'fields' => $submitted->groupBy(fn (Proposal $proposal) => $proposal->field_of_study ?: 'Tidak diisi')
                ->map->count()
                ->sortDesc()
                ->take(10),
            'tkt' => $this->tktDistribution($proposals),
            'outputs' => [
                'byType' => $outputs->groupBy(fn (GrantOutput $output) => $output->type->label())->map->count()->sortDesc(),
                'byValidation' => collect(OutputValidationStatus::cases())
                    ->mapWithKeys(fn (OutputValidationStatus $status) => [$status->label() => $outputs->where('validation_status', $status)->count()]),
            ],
            'pending' => [
                'Menunggu verifikasi' => $proposals->where('status', ProposalStatus::Submitted)->count(),
                'Penilaian reviewer belum selesai' => $proposals->flatMap->reviewAssignments
                    ->whereIn('status', [ReviewAssignmentStatus::Assigned, ReviewAssignmentStatus::InProgress])->count(),
                'Menunggu penetapan' => $proposals->where('status', ProposalStatus::Review)->count(),
                'Kontrak belum dicatat' => $proposals->where('status', ProposalStatus::Approved)->filter(fn (Proposal $proposal) => ! $proposal->contract)->count(),
                'Laporan menunggu evaluasi' => $proposals->flatMap->reports->where('status', ReportStatus::Submitted)->count(),
                'Luaran menunggu validasi' => $outputs->where('validation_status', OutputValidationStatus::Pending)->count(),
                'Monev menunggu tindak lanjut' => $proposals->flatMap->monitoringVisits->filter->needsFollowUp()->count(),
            ],
        ];
    }

    /**
     * Sebaran TKT awal (tervalidasi atau hasil hitung), target, dan akhir.
     *
     * @param  Collection<int, Proposal>  $proposals
     * @return array<string, array<int, int>>
     */
    public function tktDistribution(Collection $proposals): array
    {
        $empty = array_fill(0, 10, 0);
        $distribution = ['Awal' => $empty, 'Target' => $empty, 'Akhir' => $empty];

        foreach ($proposals->filter(fn (Proposal $proposal) => $proposal->scheme->requires_tkt && $proposal->status !== ProposalStatus::Draft) as $proposal) {
            if (($initial = self::tktLevel($proposal->initialTktAssessment())) !== null) {
                $distribution['Awal'][$initial]++;
            }
            if ($proposal->tkt_target) {
                $distribution['Target'][$proposal->tkt_target]++;
            }
            if (($final = self::tktLevel($proposal->finalTktAssessment())) !== null) {
                $distribution['Akhir'][$final]++;
            }
        }

        return $distribution;
    }

    public static function tktLevel(?TktAssessment $assessment): ?int
    {
        if (! $assessment) {
            return null;
        }

        return $assessment->validated_level ?? $assessment->calculated_level;
    }

    /**
     * Realisasi dana: dari laporan akhir bila ada, selain itu dari laporan kemajuan.
     */
    public function realization(Proposal $proposal): ?float
    {
        $report = $proposal->report(ReportType::Final) ?? $proposal->report(ReportType::Progress);

        return $report?->budget_used !== null ? (float) $report->budget_used : null;
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>, 2: list<int>}
     */
    public function proposalSheet(): array
    {
        $headers = [
            'No', 'Kode', 'Judul', 'Ketua', 'NIDN Ketua', 'Anggota', 'Skema', 'Jenis', 'Bidang Ilmu', 'Pembukaan', 'Status',
            'Tanggal Diajukan', 'RAB Diajukan', 'Rata-rata Nilai', 'Jumlah Reviewer', 'Dana Disetujui', 'Nomor Kontrak',
            'Nilai Kontrak', 'Realisasi Dana', 'TKT Awal', 'Target TKT', 'TKT Akhir', 'Jumlah Luaran', 'Luaran Valid', 'Tanggal Selesai',
            'Fakultas Ketua', 'Prodi Ketua', 'Dana Dicairkan', 'Monev Selesai',
        ];

        $rows = $this->proposals()->values()->map(fn (Proposal $proposal, int $index) => [
            $index + 1,
            $proposal->code ?? '(draft)',
            $proposal->title,
            $proposal->leader->name,
            $proposal->leader->nidn,
            $proposal->members->map(fn ($member) => $member->user->name)->implode('; '),
            $proposal->scheme->code,
            $proposal->scheme->activity_type->label(),
            $proposal->field_of_study,
            $proposal->call->name,
            $proposal->status->label(),
            $proposal->submitted_at?->format('Y-m-d'),
            $proposal->budgetTotal(),
            $proposal->averageReviewScore(),
            $proposal->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted)->count(),
            $proposal->approved_amount !== null ? (float) $proposal->approved_amount : null,
            $proposal->contract?->contract_number,
            $proposal->contract ? (float) $proposal->contract->amount : null,
            $this->realization($proposal),
            self::tktLevel($proposal->initialTktAssessment()),
            $proposal->tkt_target,
            self::tktLevel($proposal->finalTktAssessment()),
            $proposal->outputs->count(),
            $proposal->outputs->where('validation_status', OutputValidationStatus::Valid)->count(),
            $proposal->completed_at?->format('Y-m-d'),
            $proposal->leader->faculty?->name,
            $proposal->leader->studyProgram?->fullName(),
            $proposal->disbursements->isNotEmpty() ? $proposal->disbursedTotal() : null,
            $proposal->monitoringVisits->where('status', MonitoringStatus::Completed)->count(),
        ])->all();

        return [$headers, $rows, [12, 15, 17, 18, 27]];
    }

    /**
     * Rekap per penugasan reviewer dan rincian skor per kriteria.
     *
     * @return array{summary: array{0: list<string>, 1: list<list<mixed>>, 2: list<int>}, scores: array{0: list<string>, 1: list<list<mixed>>, 2: list<int>}}
     */
    public function reviewSheets(): array
    {
        $assignments = ReviewAssignment::query()
            ->with(['proposal.scheme', 'reviewer', 'scores'])
            ->whereIn('proposal_id', $this->proposalQuery()->select('id'))
            ->orderBy('proposal_id')
            ->get();

        $summary = $assignments->map(fn (ReviewAssignment $assignment) => [
            $assignment->proposal->code,
            $assignment->proposal->title,
            $assignment->proposal->scheme->code,
            $assignment->reviewer->name,
            $assignment->status->label(),
            $assignment->total_score !== null ? (float) $assignment->total_score : null,
            $assignment->recommendation?->label(),
            $assignment->recommended_amount !== null ? (float) $assignment->recommended_amount : null,
            $assignment->general_comment,
            $assignment->conflict_note,
            $assignment->submitted_at?->format('Y-m-d H:i'),
        ])->all();

        $scores = $assignments->flatMap(fn (ReviewAssignment $assignment) => $assignment->scores->map(fn ($score) => [
            $assignment->proposal->code,
            $assignment->reviewer->name,
            $score->criterion_name,
            $score->weight,
            $score->score,
            $score->score !== null ? $score->score * $score->weight : null,
            $score->comment,
        ]))->values()->all();

        return [
            'summary' => [
                ['Kode', 'Judul', 'Skema', 'Reviewer', 'Status', 'Nilai', 'Rekomendasi', 'Usulan Dana', 'Komentar Umum', 'Konflik Kepentingan', 'Dikirim'],
                $summary,
                [7],
            ],
            'scores' => [
                ['Kode', 'Reviewer', 'Kriteria', 'Bobot (%)', 'Skor', 'Nilai', 'Komentar'],
                $scores,
                [],
            ],
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>, 2: list<int>}
     */
    public function outputSheet(): array
    {
        $outputs = GrantOutput::query()
            ->with(['proposal.leader', 'proposal.scheme', 'validator'])
            ->whereIn('proposal_id', $this->proposalQuery()->select('id'))
            ->orderBy('proposal_id')
            ->get();

        $rows = $outputs->map(fn (GrantOutput $output) => [
            $output->proposal->code,
            $output->proposal->title,
            $output->proposal->leader->name,
            $output->proposal->scheme->code,
            $output->type->label(),
            $output->title,
            $output->achievement->label(),
            $output->reference,
            $output->validation_status->label(),
            $output->validation_note,
            $output->validator?->name,
            $output->validated_at?->format('Y-m-d'),
        ])->all();

        return [
            ['Kode Proposal', 'Judul Proposal', 'Ketua', 'Skema', 'Jenis Luaran', 'Judul Luaran', 'Capaian', 'Tautan/Identitas', 'Validasi', 'Catatan Validasi', 'Validator', 'Tanggal Validasi'],
            $rows,
            [],
        ];
    }
}
