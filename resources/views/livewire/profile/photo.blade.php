<?php

use App\Support\Audit;
use App\Support\ProfilePhoto;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Unggah/hapus foto profil pengguna yang sedang masuk. Dipakai di Profil Saya dan Profil Riset.
 */
new class extends Component
{
    use WithFileUploads;

    public mixed $photo = null;

    public function updatedPhoto(): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.ProfilePhoto::MAX_KILOBYTES, 'dimensions:min_width=120,min_height=120'],
        ], [
            'photo.dimensions' => 'Foto minimal berukuran 120×120 piksel.',
        ], ['photo' => 'foto profil']);

        try {
            ProfilePhoto::store(Auth::user(), $this->photo);
        } catch (RuntimeException $exception) {
            $this->addError('photo', $exception->getMessage());

            return;
        } finally {
            $this->photo = null;
        }

        Audit::log('user.photo_updated', Auth::user(), 'Mengganti foto profil');
        $this->dispatch('profile-photo-updated');
        $this->dispatch('toast', type: 'success', message: 'Foto profil diperbarui.');
    }

    public function removePhoto(): void
    {
        ProfilePhoto::remove(Auth::user());

        Audit::log('user.photo_updated', Auth::user(), 'Menghapus foto profil');
        $this->dispatch('profile-photo-updated');
        $this->dispatch('toast', type: 'success', message: 'Foto profil dihapus.');
    }

    public function with(): array
    {
        return ['user' => Auth::user()->fresh()];
    }
}; ?>

<div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
    <x-user-avatar :user="$user" class="a-grad" style="width:84px;height:84px;border-radius:22px;display:grid;place-items:center;color:#fff;font-weight:700;font-size:26px;flex-shrink:0" />
    <div style="display:flex;flex-direction:column;gap:8px;min-width:0">
        <div>
            <div style="font-size:14px;font-weight:600">Foto Profil</div>
            <div style="font-size:12px;color:var(--muted)">JPG/PNG/WEBP, maks. {{ \App\Support\ProfilePhoto::MAX_KILOBYTES / 1024 }} MB. Dipotong persegi otomatis; tampil di {{ config('app.name') }} dan Portal Riset.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <label class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px;cursor:pointer">
                <i class="fa-solid fa-camera" wire:loading.remove wire:target="photo"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="photo"></i>{{ $user->photo_path ? 'Ganti Foto' : 'Unggah Foto' }}
                <input type="file" accept="image/jpeg,image/png,image/webp" wire:model="photo" style="display:none">
            </label>
            @if ($user->photo_path)
                <button type="button" class="btn btn-danger" style="padding:7px 14px;font-size:12.5px" wire:click="removePhoto" wire:confirm="Hapus foto profil?">
                    <i class="fa-solid fa-trash-can"></i>Hapus
                </button>
            @endif
        </div>
        @error('photo') <div class="f-error">{{ $message }}</div> @enderror
    </div>
</div>
