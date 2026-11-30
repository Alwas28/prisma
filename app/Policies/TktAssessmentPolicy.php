<?php

namespace App\Policies;

use App\Enums\GrantStage;
use App\Enums\ReportType;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\Role;
use App\Models\TktAssessment;
use App\Models\User;

/**
 * Otorisasi pengukuran TKT: pengisian oleh ketua, validasi oleh Validator TKT yang ditugaskan.
 */
class TktAssessmentPolicy
{
    public function view(User $user, TktAssessment $assessment): bool
    {
        return $user->can('view', $assessment->proposal)
            || $assessment->validator_id === $user->id;
    }

    /**
     * TKT awal: diisi selama proposal dapat diubah, atau direvisi atas permintaan validator
     * selama tahap penilaian. TKT akhir: diisi bersama laporan akhir, atau direvisi atas
     * permintaan validator selama tahap laporan akhir/validasi luaran.
     */
    public function update(User $user, TktAssessment $assessment): bool
    {
        $proposal = $assessment->proposal;

        if (! $proposal->isLedBy($user) || $assessment->status === TktAssessmentStatus::Validated) {
            return false;
        }

        if ($assessment->stage === TktAssessmentStage::Final) {
            return $user->can('measureFinalTkt', $proposal)
                || ($assessment->status === TktAssessmentStatus::NeedsRevision
                    && ($proposal->isReportWindowOpen(ReportType::Final) || $proposal->call->isStageOpen(GrantStage::OutputValidation)));
        }

        if ($user->can('update', $proposal)) {
            return true;
        }

        return $assessment->status === TktAssessmentStatus::NeedsRevision
            && $proposal->call->isStageOpen(GrantStage::Review);
    }

    /**
     * Admin menugaskan validator untuk asesmen yang sudah diajukan.
     */
    public function assign(User $user, TktAssessment $assessment): bool
    {
        return $user->is_active
            && $user->isAdmin()
            && $assessment->status !== TktAssessmentStatus::Draft;
    }

    /**
     * Validator yang ditugaskan memvalidasi TKT awal selama tahap penilaian;
     * TKT akhir dapat divalidasi kapan saja setelah diajukan.
     */
    public function validate(User $user, TktAssessment $assessment): bool
    {
        return $user->is_active
            && $user->hasRole(Role::VALIDATOR_TKT)
            && $assessment->validator_id === $user->id
            && $assessment->status === TktAssessmentStatus::Submitted
            && ($assessment->stage === TktAssessmentStage::Final
                || $assessment->proposal->call->isStageOpen(GrantStage::Review));
    }
}
