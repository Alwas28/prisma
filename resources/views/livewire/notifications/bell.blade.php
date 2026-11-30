<?php

use App\Support\NotificationInbox;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

/**
 * Lonceng notifikasi di topbar: jumlah belum dibaca dan 8 notifikasi terbaru. Diperbarui tiap 60 detik.
 */
new class extends Component
{
    public function open(string $id): void
    {
        $this->redirect(NotificationInbox::open(Auth::user(), $id), navigate: true);
    }

    public function markAllAsRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    /**
     * Segarkan jumlah ketika halaman Notifikasi mengubah status baca.
     */
    #[On('notifications-updated')]
    public function refreshCount(): void {}

    public function with(): array
    {
        $user = Auth::user();

        return [
            'unreadCount' => $user->unreadNotifications()->count(),
            'latest' => $user->notifications()->latest()->limit(8)->get(),
        ];
    }
}; ?>

<div class="relative" x-data="{ open: false }" @click.outside="open = false" wire:poll.60s>
    <button type="button" class="icon-btn" title="Notifikasi" @click="open = ! open" aria-label="Notifikasi{{ $unreadCount ? " ({$unreadCount} belum dibaca)" : '' }}">
        <i class="fa-solid fa-bell"></i>
        @if ($unreadCount > 0)
            <span class="notif-count">{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
        @endif
    </button>

    <div class="notif-panel" x-show="open" x-cloak x-transition>
        <div class="notif-head">
            <div style="font-size:14px;font-weight:700">Notifikasi</div>
            @if ($unreadCount > 0)
                <button type="button" class="link" style="font-size:12px" wire:click="markAllAsRead">Tandai semua dibaca</button>
            @endif
        </div>

        <div class="notif-list">
            @forelse ($latest as $notification)
                @include('partials.notification-item', ['notification' => $notification, 'compact' => true])
            @empty
                <div style="padding:28px 16px;text-align:center;font-size:13px;color:var(--muted)">
                    <i class="fa-regular fa-bell-slash" style="font-size:20px;display:block;margin-bottom:8px"></i>
                    Belum ada notifikasi.
                </div>
            @endforelse
        </div>

        <a href="{{ route('notifications.index') }}" wire:navigate class="a-text"
            style="display:block;padding:10px;text-align:center;font-size:12.5px;font-weight:600;border-top:1px solid var(--border)">
            Lihat semua notifikasi
        </a>
    </div>
</div>
