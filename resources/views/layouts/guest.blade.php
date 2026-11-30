<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-force-mode="light">
    <head>
        @include('partials.head')
    </head>
    <body class="antialiased" data-force-mode="light">
        <div id="toast-container"></div>

        <div class="auth-shell">
            <!-- ══════════ Panel identitas ══════════ -->
            <aside class="auth-hero">
                <div class="auth-grid-bg"></div>
                <div class="auth-glow a-bg" style="width:340px;height:340px;top:-90px;left:-80px"></div>
                <div class="auth-glow" style="width:300px;height:300px;bottom:-60px;right:-60px;background:var(--ac2)"></div>

                <div class="relative flex items-center gap-3">
                    <x-application-logo />
                    <div>
                        <div class="font-display" style="font-size:19px;font-weight:700;line-height:1.1">
                            SIM<span class="a-text">HIT</span>
                        </div>
                        <div style="font-size:10.5px;color:var(--muted);letter-spacing:.3px;margin-top:2px">LPPM Universitas Muhammadiyah Kendari</div>
                    </div>
                </div>

                <div class="relative" style="max-width:500px">
                    <span class="badge badge-accent" style="margin-bottom:16px">
                        <i class="fa-solid fa-circle" style="font-size:6px"></i> Hibah Internal Penelitian &amp; PkM
                    </span>
                    <h1 class="font-display" style="font-size:38px;font-weight:700;line-height:1.12;letter-spacing:-.5px">
                        Sistem Informasi Manajemen
                        <span class="a-text">Hibah Internal</span>
                    </h1>
                    <p style="font-size:14px;color:var(--sub);margin-top:14px;line-height:1.7">
                        Ajukan, pantau, dan laporkan hibah penelitian serta pengabdian kepada masyarakat
                        dalam satu platform, lengkap dengan pengukuran Tingkat Kesiapterapan Teknologi (TKT).
                    </p>

                    <div class="grid grid-cols-2 gap-3" style="margin-top:28px">
                        @foreach ([
                            ['fa-file-signature', 'Pengajuan', 'Proposal & dokumen', '#818cf8', 'rgba(99,102,241,.14)'],
                            ['fa-scale-balanced', 'Seleksi', 'Verifikasi & reviewer', '#34d399', 'rgba(16,185,129,.14)'],
                            ['fa-gauge-high', 'Pengukuran TKT', 'Indikator & bukti', 'var(--ac)', 'var(--ac-lt)'],
                            ['fa-chart-line', 'Monitoring', 'Luaran & laporan', '#f87171', 'rgba(239,68,68,.14)'],
                        ] as [$icon, $label, $caption, $color, $background])
                            <div class="auth-feature">
                                <div class="qnav-icon" style="background:{{ $background }};color:{{ $color }}">
                                    <i class="fa-solid {{ $icon }}"></i>
                                </div>
                                <div class="min-w-0">
                                    <div style="font-size:13px;font-weight:600">{{ $label }}</div>
                                    <div style="font-size:11.5px;color:var(--muted)">{{ $caption }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="relative" style="font-size:11.5px;color:var(--muted)">
                    &copy; {{ date('Y') }} LPPM Universitas Muhammadiyah Kendari
                </div>
            </aside>

            <!-- ══════════ Panel formulir ══════════ -->
            <main class="auth-panel">
                <div class="flex items-center gap-3 lg:hidden">
                    <x-application-logo size="34" />
                    <div class="font-display" style="font-size:17px;font-weight:700">SIM<span class="a-text">HIT</span></div>
                </div>

                <div class="flex-1 flex items-center justify-center" style="padding:24px 0">
                    <div class="w-full auth-card animate-fadeUp" style="max-width:{{ $width ?? '440px' }}">
                        {{ $slot }}
                    </div>
                </div>

                <p class="text-center" style="font-size:11.5px;color:var(--muted)">
                    Butuh bantuan? Hubungi Admin LPPM UM Kendari.
                </p>
            </main>
        </div>
    </body>
</html>
