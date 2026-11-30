<?php

use App\Support\NotificationInbox;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Notifikasi', 'subtitle' => 'Akun'])] #[Title('Notifikasi')] class extends Component
{
    use WithPagination;

    #[Url(as: 'tampil', except: 'semua')]
    public string $filter = 'semua';

    public function updatedFilter(): void
    {
        if (! in_array($this->filter, ['semua', 'belum-dibaca'], true)) {
            $this->filter = 'semua';
        }

        $this->resetPage();
    }

    public function open(string $id): void
    {
        $this->redirect(NotificationInbox::open(Auth::user(), $id), navigate: true);
    }

    public function markAllAsRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
        $this->dispatch('notifications-updated');
        $this->dispatch('toast', type: 'success', message: 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function deleteRead(): void
    {
        $deleted = Auth::user()->readNotifications()->delete();
        $this->resetPage();
        $this->dispatch('toast', type: 'success', message: "{$deleted} notifikasi yang sudah dibaca dihapus.");
    }

    public function with(): array
    {
        $user = Auth::user();

        return [
            'notifications' => ($this->filter === 'belum-dibaca' ? $user->unreadNotifications() : $user->notifications())
                ->latest()
                ->paginate(20),
            'unreadCount' => $user->unreadNotifications()->count(),
            'readCount' => $user->readNotifications()->count(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5" style="max-width:860px">
    <div class="card animate-fadeUp">
        <div class="toolbar">
            <div class="tab-group">
                <button type="button" class="tab-btn {{ $filter === 'semua' ? 'active' : '' }}" wire:click="$set('filter', 'semua')">Semua</button>
                <button type="button" class="tab-btn {{ $filter === 'belum-dibaca' ? 'active' : '' }}" wire:click="$set('filter', 'belum-dibaca')">
                    Belum dibaca @if ($unreadCount) <span class="badge badge-accent" style="margin-left:4px">{{ $unreadCount }}</span> @endif
                </button>
            </div>
            <span wire:loading class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
            <div style="margin-left:auto;display:flex;gap:6px;flex-wrap:wrap">
                @if ($unreadCount)
                    <button type="button" class="btn btn-secondary" style="padding:7px 12px;font-size:12.5px" wire:click="markAllAsRead">
                        <i class="fa-solid fa-check-double"></i>Tandai semua dibaca
                    </button>
                @endif
                @if ($readCount)
                    <button type="button" class="btn btn-secondary" style="padding:7px 12px;font-size:12.5px" wire:click="deleteRead"
                        wire:confirm="Hapus {{ $readCount }} notifikasi yang sudah dibaca?">
                        <i class="fa-solid fa-trash-can"></i>Hapus yang sudah dibaca
                    </button>
                @endif
            </div>
        </div>

        <div>
            @forelse ($notifications as $notification)
                @include('partials.notification-item', ['notification' => $notification])
            @empty
                <div class="empty-state">
                    <div class="empty-icon"><i class="fa-regular fa-bell-slash"></i></div>
                    <div style="font-size:15px;font-weight:600;color:var(--text);margin-top:12px">Tidak ada notifikasi</div>
                    <p style="font-size:13px;margin-top:4px">{{ $filter === 'belum-dibaca' ? 'Semua notifikasi sudah dibaca.' : 'Notifikasi tugas dan perubahan status akan muncul di sini.' }}</p>
                </div>
            @endforelse
        </div>

        {{ $notifications->links('partials.pagination') }}
    </div>
</div>
