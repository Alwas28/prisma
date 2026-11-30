<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] #[Title('Masuk')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    <div style="margin-bottom:22px">
        <h2 class="font-display" style="font-size:24px;font-weight:700">Masuk ke akun</h2>
        <p style="font-size:13px;color:var(--sub);margin-top:4px">
            Gunakan email institusi atau NIDN dan kata sandi Anda.
        </p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form wire:submit="login" class="flex flex-col gap-4">
        <div>
            <x-input-label for="email" value="Email atau NIDN" />
            <div class="f-input-icon">
                <i class="fa-solid fa-user"></i>
                <x-text-input wire:model="form.email" id="email" type="text" name="email"
                    placeholder="nama@umkendari.ac.id / 09xxxxxxxx" required autofocus autocomplete="username" />
            </div>
            <x-input-error :messages="$errors->get('form.email')" />
        </div>

        <div x-data="{ show: false }">
            <div class="flex items-center justify-between">
                <x-input-label for="password" value="Kata Sandi" />
                @if (Route::has('password.request'))
                    <a class="link" style="font-size:12px;margin-bottom:5px" href="{{ route('password.request') }}" wire:navigate>
                        Lupa kata sandi?
                    </a>
                @endif
            </div>
            <div class="f-input-icon">
                <i class="fa-solid fa-lock"></i>
                <x-text-input wire:model="form.password" id="password" x-bind:type="show ? 'text' : 'password'" type="password"
                    name="password" placeholder="••••••••" required autocomplete="current-password" style="padding-right:42px" />
                <button type="button" class="f-addon" @click="show = !show" :title="show ? 'Sembunyikan' : 'Tampilkan'">
                    <i class="fa-solid" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                </button>
            </div>
            <x-input-error :messages="$errors->get('form.password')" />
        </div>

        <label for="remember" class="inline-flex items-center gap-2 cursor-pointer" style="font-size:13px;color:var(--sub)">
            <input wire:model="form.remember" id="remember" type="checkbox" class="f-check" name="remember">
            Ingat saya di perangkat ini
        </label>

        <x-primary-button class="w-full" style="padding:11px 18px;margin-top:4px" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove wire:target="login"><i class="fa-solid fa-right-to-bracket"></i></span>
            <span wire:loading wire:target="login"><i class="fa-solid fa-spinner fa-spin"></i></span>
            Masuk
        </x-primary-button>
    </form>

    @if (Route::has('register'))
        <div class="auth-divider" style="margin:22px 0 16px">atau</div>

        <p class="text-center" style="font-size:13px;color:var(--sub)">
            Dosen belum memiliki akun?
            <a class="link" href="{{ route('register') }}" wire:navigate>Daftar sekarang</a>
        </p>
    @endif
</div>
