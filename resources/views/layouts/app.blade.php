<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="antialiased" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">
        <div id="toast-container"></div>

        <div id="ov" x-show="sidebarOpen" x-cloak x-transition.opacity @click="sidebarOpen = false"></div>

        <livewire:layout.navigation />

        <div id="main">
            <header id="header">
                <div style="display:flex;align-items:center;gap:14px;min-width:0">
                    <button class="icon-btn lg:hidden" @click="sidebarOpen = true" title="Menu">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <div class="min-w-0">
                        <div style="font-size:11px;color:var(--muted);margin-bottom:1px">{{ $subtitle ?? 'Selamat datang kembali 👋' }}</div>
                        <h1 class="font-display truncate" style="font-size:18px;font-weight:700">{{ $header ?? 'Dashboard' }}</h1>
                    </div>
                </div>

                <div style="display:flex;align-items:center;gap:10px">
                    <a href="{{ route('help.index') }}" wire:navigate class="icon-btn" title="Panduan Penggunaan"><i class="fa-solid fa-circle-question"></i></a>
                    <livewire:notifications.bell />

                    <!-- Theme panel -->
                    <div class="relative" x-data="{ open: false, mode: simhit.state.mode, accent: simhit.state.accent }" @click.outside="open = false">
                        <button class="icon-btn" @click="open = !open" title="Tampilan">
                            <i class="fa-solid fa-circle-half-stroke"></i>
                        </button>
                        <div class="tp-panel" x-show="open" x-cloak x-transition>
                            <button class="tp-btn" :class="{ active: mode === 'dark' }" @click="simhit.setMode('dark'); mode = 'dark'">
                                <i class="fa-solid fa-moon"></i>Mode Gelap
                            </button>
                            <button class="tp-btn" :class="{ active: mode === 'light' }" @click="simhit.setMode('light'); mode = 'light'">
                                <i class="fa-solid fa-sun"></i>Mode Terang
                            </button>
                            <div class="tp-divider"></div>
                            <div class="tp-section-label">Warna Aksen</div>
                            <div class="color-swatches">
                                <template x-for="c in simhit.accents" :key="c.id">
                                    <button type="button" class="swatch" :class="{ active: accent === c.id }" :title="c.label"
                                        :style="`background:linear-gradient(135deg,${c.ac},${c.ac2})`"
                                        @click="simhit.setAccent(c.id); accent = c.id">
                                        <i class="fa-solid fa-check" x-show="accent === c.id"></i>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{ $actions ?? '' }}
                </div>
            </header>

            <main id="content">
                @if (session('toast'))
                    <div x-data x-init="simhit.toast(@js(session('toast.type', 'success')), @js(session('toast.message')))"></div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </body>
</html>
