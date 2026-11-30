<?php

namespace App\Policies;

use App\Models\ResearchRecord;
use App\Models\User;

class ResearchRecordPolicy
{
    /**
     * Pemilik atau siapa pun yang boleh melihat profil riset pemilik.
     */
    public function view(User $user, ResearchRecord $record): bool
    {
        return $user->can('view-research-profile', $record->user);
    }

    /**
     * Dosen hanya dapat mengubah/menghapus rekam miliknya yang belum diverifikasi LPPM.
     */
    public function update(User $user, ResearchRecord $record): bool
    {
        return $user->is_active && $record->user_id === $user->id && ! $record->isVerified();
    }

    public function delete(User $user, ResearchRecord $record): bool
    {
        return $this->update($user, $record);
    }

    /**
     * Admin LPPM memberi atau mencabut tanda terverifikasi.
     */
    public function verify(User $user, ResearchRecord $record): bool
    {
        return $user->is_active && $user->isAdmin();
    }
}
