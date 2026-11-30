<?php

namespace App\Policies;

use App\Enums\GrantStage;
use App\Enums\ProposalStatus;
use App\Enums\ReviewAssignmentStatus;
use App\Models\ReviewAssignment;
use App\Models\Role;
use App\Models\User;

/**
 * Otorisasi penilaian reviewer (blueprint bagian 9.3): akses terbatas pada penugasan sendiri,
 * deklarasi konflik sebelum menilai, dan penilaian terkunci setelah dikirim.
 */
class ReviewAssignmentPolicy
{
    public function view(User $user, ReviewAssignment $assignment): bool
    {
        return $assignment->reviewer_id === $user->id || $user->isAdmin();
    }

    public function declare(User $user, ReviewAssignment $assignment): bool
    {
        return $this->isAssignedReviewer($user, $assignment)
            && $assignment->status === ReviewAssignmentStatus::Assigned;
    }

    /**
     * Mengisi skor selama tahap penilaian & seleksi berlangsung.
     */
    public function score(User $user, ReviewAssignment $assignment): bool
    {
        return $this->isAssignedReviewer($user, $assignment)
            && $assignment->status === ReviewAssignmentStatus::InProgress
            && $assignment->proposal->status === ProposalStatus::Review
            && $assignment->proposal->call->isStageOpen(GrantStage::Review);
    }

    /**
     * Membuka kembali penilaian yang sudah dikirim (wajib alasan).
     */
    public function reopen(User $user, ReviewAssignment $assignment): bool
    {
        return $user->is_active && $user->isAdmin() && $assignment->status === ReviewAssignmentStatus::Submitted;
    }

    /**
     * Mencabut penugasan yang belum dikirim.
     */
    public function delete(User $user, ReviewAssignment $assignment): bool
    {
        return $user->is_active && $user->isAdmin() && $assignment->status !== ReviewAssignmentStatus::Submitted;
    }

    private function isAssignedReviewer(User $user, ReviewAssignment $assignment): bool
    {
        return $user->is_active
            && $user->hasRole(Role::REVIEWER)
            && $assignment->reviewer_id === $user->id;
    }
}
