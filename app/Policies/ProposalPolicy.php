<?php

namespace App\Policies;

use App\Enums\GrantStage;
use App\Enums\MonitoringStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\ReviewAssignmentStatus;
use App\Models\GrantCall;
use App\Models\GrantReport;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;

/**
 * Otorisasi proposal per objek dan tahap proses (blueprint bagian 3 & 13).
 */
class ProposalPolicy
{
    /**
     * Ketua, anggota tim, admin, pimpinan/auditor, dan reviewer yang bebas konflik dapat melihat proposal.
     */
    public function view(User $user, Proposal $proposal): bool
    {
        return $proposal->isLedBy($user)
            || $proposal->hasMember($user)
            || $user->isAdmin()
            || $user->hasRole(Role::PIMPINAN)
            || ($user->hasRole(Role::AUDITOR) && ($user->scopedFacultyId() === null || $proposal->leader?->faculty_id === $user->scopedFacultyId()))
            || $proposal->monitoringVisits()
                ->where('evaluator_id', $user->id)
                ->where('status', '!=', MonitoringStatus::Cancelled)
                ->exists()
            || $proposal->reviewAssignments()
                ->where('reviewer_id', $user->id)
                ->whereIn('status', [ReviewAssignmentStatus::InProgress, ReviewAssignmentStatus::Submitted])
                ->exists();
    }

    /**
     * Dosen dapat membuat proposal pada pembukaan yang tahap pengajuannya sedang berlangsung.
     */
    public function create(User $user, GrantCall $call): bool
    {
        return $user->is_active
            && $user->hasRole(Role::DOSEN)
            && $call->isStageOpen(GrantStage::Submission);
    }

    /**
     * Hanya ketua yang dapat mengubah proposal, selama masih draft dan tahap pengajuan dibuka.
     */
    public function update(User $user, Proposal $proposal): bool
    {
        return $proposal->isLedBy($user)
            && $proposal->status->isEditable()
            && $proposal->isSubmissionOpen();
    }

    public function submit(User $user, Proposal $proposal): bool
    {
        return $this->update($user, $proposal);
    }

    public function delete(User $user, Proposal $proposal): bool
    {
        return $proposal->isLedBy($user) && $proposal->status === ProposalStatus::Draft;
    }

    /**
     * Admin menugaskan reviewer untuk proposal yang lolos verifikasi administrasi.
     */
    public function assignReviewer(User $user, Proposal $proposal): bool
    {
        return $user->is_active && $user->isAdmin() && $proposal->status === ProposalStatus::Review;
    }

    /**
     * Admin LPPM memverifikasi proposal yang diajukan selama tahap verifikasi administrasi berlangsung.
     */
    public function verify(User $user, Proposal $proposal): bool
    {
        return $user->is_active
            && $user->isAdmin()
            && $proposal->status === ProposalStatus::Submitted
            && $proposal->call->isStageOpen(GrantStage::AdministrativeCheck);
    }

    /**
     * Pimpinan (pejabat penetap) menetapkan atau menolak proposal sebelum hasil diumumkan.
     */
    public function decide(User $user, Proposal $proposal): bool
    {
        return $user->is_active
            && $user->hasRole(Role::PIMPINAN)
            && in_array($proposal->status, [ProposalStatus::Review, ProposalStatus::Approved, ProposalStatus::Rejected], true)
            && $proposal->call->isDecisionWindowOpen();
    }

    /**
     * Admin mencatat kontrak untuk proposal yang ditetapkan, setelah hasil diumumkan.
     * Kontrak baru dicatat pada tahap kontrak (atau pelaksanaan bila tahap kontrak tidak dijadwalkan);
     * koreksi kontrak masih boleh selama pelaksanaan.
     */
    public function recordContract(User $user, Proposal $proposal): bool
    {
        if (! $user->is_active || ! $user->isAdmin() || ! $proposal->call->hasPublishedResults()) {
            return false;
        }

        return match ($proposal->status) {
            ProposalStatus::Approved => $proposal->call->isStageOpenOrFallback(GrantStage::Contract, GrantStage::Implementation),
            ProposalStatus::Ongoing => true,
            default => false,
        };
    }

    /**
     * Ketua mengisi dan mengajukan laporan kemajuan/akhir pada jadwalnya.
     */
    public function submitReport(User $user, Proposal $proposal, ReportType $type): bool
    {
        if (! $proposal->isLedBy($user) || ! $proposal->isReportWindowOpen($type)) {
            return false;
        }

        $report = $proposal->reports()->where('type', $type)->first();
        $editable = ! $report || $report->status->isEditable();

        return match ($type) {
            ReportType::Progress => $proposal->status === ProposalStatus::Ongoing && $editable,
            ReportType::Final => $editable && (
                $proposal->status === ProposalStatus::Ongoing
                || ($proposal->status === ProposalStatus::FinalReport && $report?->status === ReportStatus::NeedsRevision)
            ),
        };
    }

    /**
     * Ketua mencatat luaran selama pelaksanaan, atau saat laporan akhir diminta diperbaiki.
     */
    public function manageOutputs(User $user, Proposal $proposal): bool
    {
        if (! $proposal->isLedBy($user) || ! $proposal->isOutputWindowOpen()) {
            return false;
        }

        $finalReport = $proposal->reports()->where('type', ReportType::Final)->first();

        return $proposal->status === ProposalStatus::Ongoing
            || ($proposal->status === ProposalStatus::FinalReport && $finalReport?->status === ReportStatus::NeedsRevision);
    }

    /**
     * Ketua mengukur TKT akhir bersama penyusunan laporan akhir.
     */
    public function measureFinalTkt(User $user, Proposal $proposal): bool
    {
        return $proposal->scheme->requires_tkt
            && $this->submitReport($user, $proposal, ReportType::Final);
    }

    public function evaluateReport(User $user, Proposal $proposal, GrantReport $report): bool
    {
        return $user->is_active
            && $user->isAdmin()
            && $report->proposal_id === $proposal->id
            && $report->status === ReportStatus::Submitted;
    }

    public function validateOutputs(User $user, Proposal $proposal): bool
    {
        return $user->is_active && $user->isAdmin() && $proposal->isInImplementation();
    }

    /**
     * Admin mencatat pencairan termin yang syaratnya terpenuhi dan belum dicairkan.
     */
    public function recordDisbursement(User $user, Proposal $proposal, int $tranche): bool
    {
        if (! $user->is_active || ! $user->isAdmin()
            || ! in_array($proposal->status, [ProposalStatus::Ongoing, ProposalStatus::FinalReport, ProposalStatus::Completed], true)) {
            return false;
        }

        $item = $proposal->disbursementPlan()[$tranche] ?? null;

        return $item !== null && $item['eligible'] && $item['record'] === null;
    }

    /**
     * Admin menjadwalkan monev selama hibah berjalan.
     */
    public function scheduleMonitoring(User $user, Proposal $proposal): bool
    {
        return $user->is_active
            && $user->isAdmin()
            && in_array($proposal->status, [ProposalStatus::Ongoing, ProposalStatus::FinalReport], true);
    }

    /**
     * Admin menutup hibah setelah seluruh syarat penutupan terpenuhi.
     */
    public function close(User $user, Proposal $proposal): bool
    {
        return $user->is_active
            && $user->isAdmin()
            && $proposal->status === ProposalStatus::FinalReport
            && $proposal->closureIssues() === [];
    }
}
