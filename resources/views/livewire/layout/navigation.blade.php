<?php

use App\Livewire\Actions\Logout;
use App\Support\Navigation;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }

    /**
     * Perbarui avatar di sidebar setelah foto profil diganti.
     */
    #[On('profile-photo-updated')]
    public function refreshAvatar(): void
    {
        auth()->user()->refresh();
    }

    public function with(): array
    {
        return [
            'sections' => Navigation::for(auth()->user()),
        ];
    }
}; ?>

<aside id="sb" :class="{ 'open': sidebarOpen }">
    <!-- Logo -->
    <div style="display:flex;align-items:center;gap:12px;padding:18px 20px;border-bottom:1px solid var(--border);flex-shrink:0">
        <x-application-logo size="38" />
        <div class="min-w-0" style="flex:1">
            <x-app-wordmark style="font-size:17px" />
            <div style="font-size:9.5px;color:var(--muted);letter-spacing:.3px;margin-top:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="LPPM {{ \App\Models\Setting::get('institution_name') }}">LPPM {{ \App\Models\Setting::get('institution_name') }}</div>
        </div>
    </div>

    <!-- Nav -->
    <nav id="sb-nav" style="padding:10px">
        @foreach ($sections as $section)
            <p class="nav-section">{{ $section['title'] }}</p>
            @foreach ($section['items'] as $item)
                @if ($item['route'])
                    @php($isActive = request()->routeIs(...explode(',', $item['active'] ?? $item['route'])))
                    <a href="{{ route($item['route']) }}" wire:navigate
                        class="nav-item {{ $isActive ? 'nav-active' : 'nav-inactive' }}">
                        <i class="fa-solid {{ $item['icon'] }}"></i>{{ $item['label'] }}
                    </a>
                @else
                    <span class="nav-item nav-soon" title="Modul dalam pengembangan">
                        <i class="fa-solid {{ $item['icon'] }}"></i>{{ $item['label'] }}
                        <span class="nav-tag">Segera</span>
                    </span>
                @endif
            @endforeach
        @endforeach
    </nav>

    <!-- User card -->
    <div style="padding:12px 14px;border-top:1px solid var(--border);flex-shrink:0" x-data="{ menu: false }" @click.outside="menu = false">
        <div class="relative">
            <div x-show="menu" x-cloak x-transition.opacity class="tp-panel" style="top:auto;bottom:calc(100% + 8px);left:0;right:0">
                <a href="{{ route('profile') }}" wire:navigate class="tp-btn"><i class="fa-solid fa-user-gear"></i>Profil Saya</a>
                <div class="tp-divider"></div>
                <button wire:click="logout" class="tp-btn" style="color:#f87171"><i class="fa-solid fa-right-from-bracket"></i>Keluar</button>
            </div>

            <button type="button" @click="menu = !menu"
                style="display:flex;align-items:center;gap:10px;padding:10px;border-radius:12px;background:var(--surface2);cursor:pointer;width:100%;border:none;text-align:left;color:inherit;font-family:inherit">
                <x-user-avatar :user="auth()->user()" class="a-grad" style="width:34px;height:34px;border-radius:9px;display:grid;place-items:center;flex-shrink:0;font-weight:700;color:#fff;font-size:13px" />
                <div style="flex:1;min-width:0">
                    <div style="font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"
                        x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name"
                        x-on:profile-updated.window="name = $event.detail.name">{{ auth()->user()->name }}</div>
                    <div style="font-size:11px;color:var(--muted)">{{ auth()->user()->roleLabel() }}</div>
                </div>
                <i class="fa-solid fa-ellipsis-vertical" style="color:var(--muted);font-size:12px"></i>
            </button>
        </div>
    </div>
</aside>
