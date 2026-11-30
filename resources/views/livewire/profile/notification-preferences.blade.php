<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    public bool $notifyByEmail = true;

    public function mount(): void
    {
        $this->notifyByEmail = (bool) Auth::user()->notify_by_email;
    }

    public function updatedNotifyByEmail(): void
    {
        Auth::user()->update(['notify_by_email' => $this->notifyByEmail]);

        $this->dispatch('toast', type: 'success', message: $this->notifyByEmail
            ? 'Notifikasi email diaktifkan.'
            : 'Notifikasi email dimatikan. Notifikasi tetap muncul di aplikasi.');
    }
}; ?>

<section>
    <header>
        <h2 class="text-lg font-semibold text-[color:var(--text)]">Notifikasi</h2>
        <p class="mt-1 text-sm text-[color:var(--sub)]">
            Notifikasi tugas dan perubahan status selalu tampil di lonceng aplikasi. Atur apakah salinannya juga dikirim ke email Anda.
        </p>
    </header>

    <label class="switch mt-6">
        <span>
            <span style="display:block;font-size:13px;font-weight:600">Kirim notifikasi ke email</span>
            <span style="display:block;font-size:11.5px;color:var(--muted)">{{ Auth::user()->email }}</span>
        </span>
        <input type="checkbox" wire:model.live="notifyByEmail">
        <span class="switch-track"></span>
    </label>
</section>
