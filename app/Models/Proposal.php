<?php

namespace App\Models;

use App\Enums\GrantStage;
use App\Enums\MemberStatus;
use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use Database\Factories\ProposalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'grant_call_id', 'grant_scheme_id', 'leader_id', 'title', 'summary', 'keywords', 'field_of_study',
    'duration_months', 'location', 'partner', 'tkt_initial', 'tkt_target',
])]
class Proposal extends Model
{
    /** @use HasFactory<ProposalFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProposalStatus::class,
            'submitted_at' => 'datetime',
            'duration_months' => 'integer',
            'tkt_initial' => 'integer',
            'tkt_target' => 'integer',
            'approved_amount' => 'decimal:2',
            'decided_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(GrantCall::class, 'grant_call_id');
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(GrantScheme::class, 'grant_scheme_id');
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProposalMember::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(ProposalSectionContent::class);
    }

    public function budgetItems(): HasMany
    {
        return $this->hasMany(ProposalBudgetItem::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProposalDocument::class);
    }

    public function disbursements(): HasMany
    {
        return $this->hasMany(GrantDisbursement::class)->orderBy('tranche');
    }

    public function monitoringVisits(): HasMany
    {
        return $this->hasMany(MonitoringVisit::class)->orderBy('scheduled_at');
    }

    /**
     * Rencana pencairan dari kontrak: Tahap I setelah kontrak, Tahap II (sisa) setelah laporan kemajuan diterima.
     *
     * @return array<int, array{tranche: int, label: string, percent: int, planned: float, requirement: string, record: ?GrantDisbursement, eligible: bool, issue: ?string}>
     */
    public function disbursementPlan(): array
    {
        $contract = $this->contract;

        if (! $contract) {
            return [];
        }

        $percent = (int) $contract->first_tranche_percent;
        $records = $this->disbursements;

        $plan = [1 => ['tranche' => 1, 'label' => 'Tahap I', 'percent' => $percent, 'planned' => $contract->firstTrancheAmount(), 'requirement' => 'Kontrak tercatat']];
        if ($percent < 100) {
            $plan[2] = ['tranche' => 2, 'label' => 'Tahap II', 'percent' => 100 - $percent, 'planned' => $contract->secondTrancheAmount(), 'requirement' => 'Tahap I dicairkan & laporan kemajuan diterima'];
        }

        foreach ($plan as $tranche => $item) {
            $issue = null;
            if ($tranche === 2) {
                $issue = match (true) {
                    ! $records->firstWhere('tranche', 1) => 'Tahap I belum dicairkan.',
                    $this->report(ReportType::Progress)?->status !== ReportStatus::Accepted => 'Laporan kemajuan belum diterima LPPM.',
                    default => null,
                };
            }

            $plan[$tranche] += [
                'record' => $records->firstWhere('tranche', $tranche),
                'eligible' => $issue === null,
                'issue' => $issue,
            ];
        }

        return $plan;
    }

    public function disbursedTotal(): float
    {
        return (float) $this->disbursements->sum(fn (GrantDisbursement $disbursement) => (float) $disbursement->amount);
    }

    /**
     * Versi RAB yang tersimpan setiap kali proposal diajukan (terbaru dahulu).
     */
    public function budgetVersions(): HasMany
    {
        return $this->hasMany(ProposalBudgetVersion::class)->orderByDesc('version');
    }

    /**
     * Dokumen lama yang diganti/dihapus setelah proposal pernah diajukan (terbaru dahulu).
     */
    public function documentVersions(): HasMany
    {
        return $this->hasMany(ProposalDocumentVersion::class)->orderByDesc('replaced_at')->orderByDesc('id');
    }

    /**
     * Simpan salinan RAB saat ini sebagai versi baru.
     */
    public function snapshotBudget(string $label, ?User $user = null): ProposalBudgetVersion
    {
        $this->load('budgetItems');

        return $this->budgetVersions()->create([
            'version' => (int) $this->budgetVersions()->max('version') + 1,
            'label' => $label,
            'items' => $this->budgetItems->map(fn (ProposalBudgetItem $item) => [
                'category' => $item->category->value,
                'description' => $item->description,
                'volume' => (float) $item->volume,
                'unit' => $item->unit,
                'unit_cost' => (float) $item->unit_cost,
                'total' => $item->total(),
            ])->values()->all(),
            'total' => $this->budgetTotal(),
            'created_by' => $user?->id,
        ]);
    }

    public function isLedBy(User $user): bool
    {
        return $this->leader_id === $user->id;
    }

    public function hasMember(User $user, ?MemberStatus $status = null): bool
    {
        return $this->members
            ->where('user_id', $user->id)
            ->when($status, fn ($members) => $members->where('status', $status))
            ->isNotEmpty();
    }

    public function budgetTotal(): float
    {
        return (float) $this->budgetItems->sum(fn (ProposalBudgetItem $item) => $item->total());
    }

    /**
     * Pagu maksimal skema ini pada pembukaan hibah terkait.
     */
    public function budgetLimit(): ?float
    {
        $pivot = $this->call->schemes->firstWhere('id', $this->grant_scheme_id)?->pivot;

        return $pivot ? (float) $pivot->budget_limit : null;
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function contract(): HasOne
    {
        return $this->hasOne(GrantContract::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(GrantReport::class);
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(GrantOutput::class)->orderBy('id');
    }

    public function report(ReportType $type): ?GrantReport
    {
        return $this->reports->firstWhere('type', $type);
    }

    /**
     * Status yang boleh dilihat seseorang: hasil penetapan disamarkan sebagai "Penilaian"
     * bagi pengusul/reviewer sampai hasil diumumkan.
     */
    public function statusFor(?User $viewer): ProposalStatus
    {
        $privileged = $viewer && ($viewer->isAdmin() || $viewer->hasRole(Role::PIMPINAN, Role::AUDITOR));

        if (! $privileged
            && in_array($this->status, [ProposalStatus::Approved, ProposalStatus::Rejected], true)
            && ! $this->call->hasPublishedResults()) {
            return ProposalStatus::Review;
        }

        return $this->status;
    }

    /**
     * Proposal sedang dalam masa pelaksanaan (setelah kontrak) atau pelaporan akhir.
     */
    public function isInImplementation(): bool
    {
        return in_array($this->status, [ProposalStatus::Ongoing, ProposalStatus::FinalReport], true);
    }

    public function isReportWindowOpen(ReportType $type): bool
    {
        [$stage, $fallback] = $type->stages();

        return $this->call->isStageOpenOrFallback($stage, $fallback);
    }

    /**
     * Luaran dapat dicatat selama pelaksanaan, monev, atau pelaporan akhir.
     */
    public function isOutputWindowOpen(): bool
    {
        return $this->call->isStageOpen(GrantStage::Implementation)
            || $this->call->isStageOpen(GrantStage::Monitoring)
            || $this->call->isStageOpen(GrantStage::FinalReport);
    }

    public function averageReviewScore(): ?float
    {
        $submitted = $this->reviewAssignments->where('status', ReviewAssignmentStatus::Submitted);

        return $submitted->isEmpty() ? null : round((float) $submitted->avg(fn ($assignment) => (float) $assignment->total_score), 1);
    }

    /**
     * Syarat penutupan hibah: laporan kemajuan & akhir diterima, luaran tervalidasi, TKT akhir tervalidasi.
     *
     * @return list<string>
     */
    public function closureIssues(): array
    {
        $this->loadMissing(['reports', 'outputs', 'scheme', 'tktAssessments']);
        $issues = [];

        if ($this->report(ReportType::Progress)?->status !== ReportStatus::Accepted) {
            $issues[] = 'Laporan kemajuan belum diterima.';
        }
        if ($this->report(ReportType::Final)?->status !== ReportStatus::Accepted) {
            $issues[] = 'Laporan akhir belum diterima.';
        }
        if ($this->outputs->isEmpty()) {
            $issues[] = 'Belum ada luaran yang dicatat.';
        } elseif ($this->outputs->contains('validation_status', OutputValidationStatus::Pending)) {
            $issues[] = 'Masih ada luaran yang belum divalidasi.';
        } elseif (! $this->outputs->contains('validation_status', OutputValidationStatus::Valid)) {
            $issues[] = 'Belum ada luaran yang dinyatakan valid.';
        }
        if ($this->scheme->requires_tkt && $this->finalTktAssessment()?->status !== TktAssessmentStatus::Validated) {
            $issues[] = 'TKT akhir belum divalidasi.';
        }

        return $issues;
    }

    public function reviewAssignments(): HasMany
    {
        return $this->hasMany(ReviewAssignment::class);
    }

    public function tktAssessments(): HasMany
    {
        return $this->hasMany(TktAssessment::class);
    }

    /**
     * Pengukuran TKT awal (diisi saat pengajuan).
     */
    public function initialTktAssessment(): ?TktAssessment
    {
        return $this->tktAssessments->firstWhere('stage', TktAssessmentStage::Initial);
    }

    /**
     * Pengukuran TKT akhir (diisi bersama laporan akhir).
     */
    public function finalTktAssessment(): ?TktAssessment
    {
        return $this->tktAssessments->firstWhere('stage', TktAssessmentStage::Final);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ProposalVerification::class)->latest('id');
    }

    /**
     * Apakah proposal saat ini boleh diisi dan diajukan menurut jadwal pembukaan:
     * draft selama tahap pengajuan; proposal yang dikembalikan selama tahap pengajuan
     * atau verifikasi administrasi.
     */
    public function isSubmissionOpen(): bool
    {
        if ($this->call->isStageOpen(GrantStage::Submission)) {
            return true;
        }

        return $this->status === ProposalStatus::Returned
            && $this->call->isStageOpen(GrantStage::AdministrativeCheck);
    }

    /**
     * Isi bagian substansi, diindeks dengan kunci bagian.
     *
     * @return array<string, string>
     */
    public function sectionContents(): array
    {
        return $this->sections->mapWithKeys(fn (ProposalSectionContent $section) => [
            $section->section_key->value => (string) $section->content,
        ])->all();
    }

    /**
     * Tandai proposal sebagai diajukan dan beri nomor proposal.
     */
    public function markAsSubmitted(): void
    {
        $this->forceFill([
            'status' => ProposalStatus::Submitted,
            'submitted_at' => now(),
            'code' => $this->code ?? sprintf('%s-%d-%04d', $this->scheme->code, $this->call->period->year, $this->id),
        ])->save();
    }
}
