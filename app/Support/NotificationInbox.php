<?php

namespace App\Support;

use App\Models\User;

/**
 * Aksi kotak notifikasi yang dipakai lonceng topbar dan halaman Notifikasi.
 */
class NotificationInbox
{
    /**
     * Tandai notifikasi dibaca dan kembalikan tautan tujuannya (hanya tautan internal).
     */
    public static function open(User $user, string $notificationId): string
    {
        $notification = $user->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        $path = $notification->data['path'] ?? null;

        return is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//')
            ? url($path)
            : route('notifications.index');
    }
}
