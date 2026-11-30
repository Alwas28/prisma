<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
        <meta name="description" content="Portal Riset {{ \App\Models\Setting::get('institution_name') }}: direktori kepakaran dosen, publikasi, HKI, penelitian, dan pengabdian kepada masyarakat.">
    </head>
    <body class="antialiased">
        <div id="toast-container"></div>

        @php
            $institution = \App\Models\Setting::get('institution_name');
            $hasLogo = \App\Models\Setting::get('logo_path') !== '';
        @endphp

        <header class="pub-header" x-data="{ menu: false, mode: simhit.state.mode }">
            <div class="pub-container pub-header-inner">
                <a href="{{ route('home') }}" wire:navigate class="pub-brand">
                    @if ($hasLogo)
                        <img src="{{ route('settings.logo') }}" alt="Logo {{ $institution }}" style="width:38px;height:38px;object-fit:contain">
                    @else
                        <x-application-logo :size="38" />
                    @endif
                    <span class="min-w-0">
                        <span class="font-display" style="display:block;font-size:16px;font-weight:700;line-height:1.1">Portal <span class="a-text">Riset</span></span>
                        <span style="display:block;font-size:10.5px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">LPPM {{ $institution }}</span>
                    </span>
                </a>

                <nav class="pub-nav" :class="{ 'is-open': menu }">
                    <a href="{{ route('home') }}" wire:navigate @class(['pub-link', 'active' => request()->routeIs('home')])>Beranda</a>
                    <a href="{{ route('directory') }}" wire:navigate @class(['pub-link', 'active' => request()->routeIs('directory') && request('tab') !== 'publikasi'])>Direktori Dosen</a>
                    <a href="{{ route('directory', ['tab' => 'publikasi']) }}" wire:navigate @class(['pub-link', 'active' => request()->routeIs('directory') && request('tab') === 'publikasi'])>Publikasi</a>
                    <a href="{{ route('home') }}#hibah" class="pub-link">Hibah</a>
                </nav>

                <div style="display:flex;align-items:center;gap:8px">
                    <button type="button" class="icon-btn" title="Ganti tema" @click="simhit.toggleMode(); mode = simhit.state.mode">
                        <i class="fa-solid" :class="mode === 'dark' ? 'fa-sun' : 'fa-moon'"></i>
                    </button>
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn btn-primary" style="padding:8px 14px;font-size:12.5px"><i class="fa-solid fa-gauge"></i><span class="pub-hide-sm">Dashboard</span></a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-primary" style="padding:8px 14px;font-size:12.5px"><i class="fa-solid fa-right-to-bracket"></i><span class="pub-hide-sm">Masuk SIMHIT</span></a>
                    @endauth
                    <button type="button" class="icon-btn pub-menu-btn" title="Menu" @click="menu = ! menu"><i class="fa-solid fa-bars"></i></button>
                </div>
            </div>
        </header>

        <main>
            {{ $slot }}
        </main>

        <footer class="pub-footer">
            <div class="pub-container" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:24px">
                <div>
                    <div class="font-display" style="font-size:15px;font-weight:700">{{ \App\Models\Setting::get('lppm_name') }}</div>
                    <div style="font-size:12.5px;color:var(--sub);margin-top:4px">{{ $institution }}</div>
                    @if (\App\Models\Setting::get('address'))
                        <div style="font-size:12px;color:var(--muted);margin-top:8px"><i class="fa-solid fa-location-dot"></i> {{ \App\Models\Setting::get('address') }}</div>
                    @endif
                    @if (\App\Models\Setting::get('contact'))
                        <div style="font-size:12px;color:var(--muted);margin-top:4px"><i class="fa-solid fa-phone"></i> {{ \App\Models\Setting::get('contact') }}</div>
                    @endif
                </div>
                <div>
                    <div style="font-size:13px;font-weight:600;margin-bottom:8px">Jelajahi</div>
                    <div style="display:flex;flex-direction:column;gap:6px;font-size:12.5px">
                        <a href="{{ route('directory') }}" wire:navigate class="pub-foot-link">Direktori Dosen & Kepakaran</a>
                        <a href="{{ route('directory', ['tab' => 'publikasi']) }}" wire:navigate class="pub-foot-link">Publikasi Dosen</a>
                        <a href="{{ route('login') }}" class="pub-foot-link">SIMHIT: Hibah Internal Penelitian & PkM</a>
                    </div>
                </div>
                <div style="font-size:12px;color:var(--muted);line-height:1.7">
                    Data publikasi bersumber dari SISTER, ORCID/OpenAlex, Google Scholar, dan isian dosen; jurnal bereputasi mengacu pada daftar Scimago (SJR).
                    Data berlabel <span class="badge badge-green" style="font-size:10.5px"><i class="fa-solid fa-circle-check"></i>Terverifikasi</span> telah diperiksa LPPM.
                </div>
            </div>
            <div class="pub-container" style="border-top:1px solid var(--border);margin-top:24px;padding-top:16px;font-size:11.5px;color:var(--muted)">
                &copy; {{ date('Y') }} {{ \App\Models\Setting::get('lppm_name') }} · {{ $institution }}
            </div>
        </footer>
    </body>
</html>
