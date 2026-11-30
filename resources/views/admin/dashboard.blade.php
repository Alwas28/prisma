<x-app-layout>
    <x-slot name="header">Dashboard LPPM</x-slot>

    <x-slot name="actions">
        <span class="badge badge-accent hidden sm:inline-flex" style="padding:8px 14px;font-size:12px">
            <i class="fa-solid fa-user-shield"></i>{{ auth()->user()->roleLabel() }}
        </span>
    </x-slot>

    <!-- ── Stat Cards ── -->
    <div class="stat-grid animate-fadeUp">
        @foreach ([
            ['fa-users', 'Total Pengguna', $stats['users'], 'var(--ac)', 'var(--ac-lt)'],
            ['fa-chalkboard-user', 'Dosen Terdaftar', $stats['dosen'], '#818cf8', 'rgba(99,102,241,.14)'],
            ['fa-user-plus', 'Pendaftar Bulan Ini', $stats['new_this_month'], '#34d399', 'rgba(16,185,129,.14)'],
            ['fa-user-slash', 'Akun Nonaktif', $stats['inactive'], '#f87171', 'rgba(239,68,68,.14)'],
        ] as [$icon, $label, $value, $color, $background])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}">
                    <i class="fa-solid {{ $icon }}"></i>
                </div>
                <div>
                    <div class="stat-num">{{ number_format($value, 0, ',', '.') }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>

    @include('partials.announcements-widget', ['announcements' => $announcements])

    <!-- ── Quick Nav ── -->
    <div class="qnav-grid animate-fadeUp d1">
        @foreach ([
            ['fa-calendar-days', 'Periode Hibah', 'var(--ac)', 'var(--ac-lt)', 'admin.periods', $stats['periods'].' periode'],
            ['fa-layer-group', 'Skema Hibah', '#818cf8', 'rgba(99,102,241,.14)', 'admin.schemes', $stats['schemes'].' skema aktif'],
            ['fa-door-open', 'Pembukaan Hibah', '#34d399', 'rgba(16,185,129,.14)', 'admin.calls', $stats['open_calls'].' sedang menerima pengajuan'],
            ['fa-user-check', 'Penugasan Reviewer', '#f87171', 'rgba(239,68,68,.14)', null, 'Segera hadir'],
        ] as [$icon, $label, $color, $background, $route, $caption])
            <a @if ($route) href="{{ route($route) }}" wire:navigate @else aria-disabled="true" title="Modul dalam pengembangan" style="cursor:default" @endif
                class="qnav-item">
                <div class="qnav-icon" style="background:{{ $background }};color:{{ $color }}">
                    <i class="fa-solid {{ $icon }}"></i>
                </div>
                <div class="min-w-0">
                    <div style="font-size:13px;font-weight:600;color:var(--text)">{{ $label }}</div>
                    <div style="font-size:11px;color:var(--muted)">{{ $caption }}</div>
                </div>
                @if ($route)
                    <i class="fa-solid fa-chevron-right" style="margin-left:auto;font-size:10px;color:var(--muted)"></i>
                @endif
            </a>
        @endforeach
    </div>

    <div class="two-col animate-fadeUp d2">
        <!-- ── Pengguna Terbaru ── -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-user-clock a-text"></i>Pengguna Terbaru</div>
                <span class="badge badge-gray">{{ $latestUsers->count() }} terakhir</span>
            </div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>NIDN</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Terdaftar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($latestUsers as $user)
                            <tr>
                                <td class="td-main">
                                    <div style="display:flex;align-items:center;gap:10px">
                                        <x-user-avatar :user="$user" class="a-bg-lt a-text" style="width:30px;height:30px;border-radius:8px;display:grid;place-items:center;font-size:11px;font-weight:700;flex-shrink:0" />
                                        <div class="min-w-0">
                                            <div style="white-space:nowrap">{{ $user->name }}</div>
                                            <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $user->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td><code style="font-size:12px">{{ $user->nidn ?? '—' }}</code></td>
                                <td><span class="badge badge-blue">{{ $user->roleLabel() }}</span></td>
                                <td>
                                    @if ($user->is_active)
                                        <span class="badge badge-green"><i class="fa-solid fa-check" style="font-size:9px"></i>Aktif</span>
                                    @else
                                        <span class="badge badge-red"><i class="fa-solid fa-xmark" style="font-size:9px"></i>Nonaktif</span>
                                    @endif
                                </td>
                                <td style="font-size:12px;white-space:nowrap">{{ $user->created_at->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center" style="padding:28px">Belum ada pengguna.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ── Distribusi Role ── -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-user-shield a-text"></i>Distribusi Role</div>
            </div>
            <div style="padding:8px 0">
                @php($maxCount = max(1, $roles->max('users_count')))
                @foreach ($roles as $role)
                    <div style="padding:10px 20px">
                        <div style="display:flex;justify-content:space-between;font-size:13px">
                            <span style="font-weight:600">{{ $role->label }}</span>
                            <span style="color:var(--muted)">{{ $role->users_count }}</span>
                        </div>
                        <div class="prog-bar">
                            <div class="prog-fill" style="width:{{ $role->users_count / $maxCount * 100 }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- ── Alur Hibah ── -->
    <div class="card animate-fadeUp d3">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-diagram-project a-text"></i>Alur Pengelolaan Hibah</div>
            <span class="badge badge-gray">9 tahap</span>
        </div>
        <div class="card-body grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
            @foreach ([
                ['Persiapan program', 'Periode, skema, pagu, rubrik, instrumen TKT'],
                ['Pengajuan', 'Tim, substansi, RAB, TKT awal, dokumen'],
                ['Verifikasi administrasi', 'Eligibilitas, kelengkapan, batas anggaran'],
                ['Penilaian reviewer', 'Substansi, metode, luaran, RAB, TKT'],
                ['Rekomendasi & penetapan', 'Rekap skor, penetapan oleh pejabat'],
                ['Kontrak & pelaksanaan', 'Kontrak, target, realisasi'],
                ['Monitoring & evaluasi', 'Laporan kemajuan, progres, TKT'],
                ['Laporan akhir & luaran', 'Bukti luaran, pertanggungjawaban, TKT akhir'],
                ['Validasi & penutupan', 'Validasi luaran, penutupan hibah'],
            ] as $index => [$stage, $description])
                <div style="display:flex;gap:12px;padding:12px;border-radius:12px;background:var(--surface2);border:1px solid var(--border)">
                    <div class="a-grad" style="width:28px;height:28px;border-radius:8px;display:grid;place-items:center;color:#fff;font-size:12px;font-weight:700;flex-shrink:0">
                        {{ $index + 1 }}
                    </div>
                    <div>
                        <div style="font-size:13px;font-weight:600">{{ $stage }}</div>
                        <div style="font-size:11.5px;color:var(--muted);margin-top:2px">{{ $description }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
