<?php

namespace App\Policies;

use App\Enums\MonitoringStatus;
use App\Models\MonitoringVisit;
use App\Models\User;

class MonitoringVisitPolicy
{
    public function view(User $user, MonitoringVisit $visit): bool
    {
        return $visit->evaluator_id === $user->id || $user->can('view', $visit->proposal);
    }

    /**
     * Admin mengubah atau membatalkan jadwal yang belum dilaksanakan.
     */
    public function update(User $user, MonitoringVisit $visit): bool
    {
        return $user->is_active && $user->isAdmin() && $visit->status === MonitoringStatus::Scheduled;
    }

    /**
     * Evaluator yang ditugaskan (atau admin) mengisi hasil monev pada/sesudah tanggal jadwal.
     */
    public function record(User $user, MonitoringVisit $visit): bool
    {
        return $user->is_active
            && $visit->status === MonitoringStatus::Scheduled
            && ($user->isAdmin() || $visit->evaluator_id === $user->id)
            && $visit->scheduled_at->copy()->startOfDay()->lte(now());
    }

    /**
     * Ketua pengusul menanggapi rekomendasi monev.
     */
    public function followUp(User $user, MonitoringVisit $visit): bool
    {
        return $user->is_active && $visit->proposal->isLedBy($user) && $visit->needsFollowUp();
    }
}
