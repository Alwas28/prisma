<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/**
 * Otorisasi manajemen pengguna. Super Admin mengelola semua akun; Admin LPPM hanya
 * mengelola akun yang tidak memiliki role terlindungi (lihat Role::PROTECTED_ROLES).
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->isAdmin();
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, User $target): bool
    {
        if (! $this->viewAny($actor)) {
            return false;
        }

        return $actor->hasRole(Role::SUPER_ADMIN) || ! $target->hasRole(...Role::PROTECTED_ROLES);
    }

    /**
     * Mengaktifkan/menonaktifkan akun: tidak untuk diri sendiri, dan Super Admin aktif terakhir tidak boleh dinonaktifkan.
     */
    public function toggleActive(User $actor, User $target): bool
    {
        if (! $this->update($actor, $target) || $actor->is($target)) {
            return false;
        }

        return ! ($target->is_active && $target->isLastActiveSuperAdmin());
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $this->update($actor, $target);
    }
}
