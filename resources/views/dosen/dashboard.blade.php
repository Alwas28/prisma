<x-app-layout>
    <x-slot name="header">Dashboard</x-slot>

    <!-- ── Sambutan ── -->
    <div class="card animate-fadeUp relative overflow-hidden">
        <div class="a-grad" style="position:absolute;top:-80px;right:-60px;width:260px;height:260px;border-radius:50%;filter:blur(70px);opacity:.25"></div>
        <div class="card-body relative flex flex-col md:flex-row md:items-center justify-between gap-4" style="padding:24px">
            <div>
                <div style="font-size:12px;color:var(--muted)">Halo,</div>
                <h2 class="font-display" style="font-size:22px;font-weight:700;margin-top:2px">{{ $user->name }}</h2>
                <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
                    <span class="badge badge-accent"><i class="fa-solid fa-chalkboard-user"></i>{{ $user->roleLabel() }}</span>
                    @if ($user->nidn)
                        <span class="badge badge-gray">NIDN {{ $user->nidn }}</span>
                    @endif
                </div>
            </div>
            <a href="{{ route('grants.open') }}" wire:navigate class="btn btn-primary">
                <i class="fa-solid fa-plus"></i>Ajukan Proposal
            </a>
        </div>
    </div>

    @if ($pendingInvitations > 0)
        <a href="{{ route('proposals.index') }}" wire:navigate class="alert alert-info animate-fadeUp" style="text-decoration:none;border-color:var(--ac)">
            <i class="fa-solid fa-envelope-open-text a-text" style="margin-top:2px"></i>
            <span style="flex:1">Anda memiliki <strong style="color:var(--text)">{{ $pendingInvitations }} undangan</strong> menjadi anggota tim yang menunggu persetujuan.</span>
            <span class="link">Tinjau <i class="fa-solid fa-arrow-right" style="font-size:10px"></i></span>
        </a>
    @endif

    @if ($missingResearchIds !== [])
        <a href="{{ route('research.profile') }}" wire:navigate class="alert alert-warning animate-fadeUp" style="text-decoration:none">
            <i class="fa-solid fa-id-badge" style="margin-top:2px"></i>
            <span style="flex:1">
                Lengkapi identitas peneliti Anda: <strong>{{ implode(', ', $missingResearchIds) }}</strong>.
                {{ $researchIdsRequired ? 'Wajib diisi sebelum mengajukan proposal hibah.' : '' }}
            </span>
            <span class="link">Profil Riset <i class="fa-solid fa-arrow-right" style="font-size:10px"></i></span>
        </a>
    @endif

    @include('partials.announcements-widget', ['announcements' => $announcements])

    <!-- ── Stat Cards ── -->
    <div class="stat-grid animate-fadeUp d1">
        @foreach ([
            ['fa-pen', 'Draft Proposal', $stats['draft'], 'var(--ac)', 'var(--ac-lt)'],
            ['fa-paper-plane', 'Proposal Diajukan', $stats['submitted'], '#818cf8', 'rgba(99,102,241,.14)'],
            ['fa-award', 'Hibah Didanai', $stats['funded'], '#34d399', 'rgba(16,185,129,.14)'],
            ['fa-users', 'Anggota Tim Lain', $stats['memberships'], '#f87171', 'rgba(239,68,68,.14)'],
        ] as [$icon, $label, $value, $color, $background])
            <div class="stat-card">
                <div class="stat-icon" style="background:{{ $background }};color:{{ $color }}">
                    <i class="fa-solid {{ $icon }}"></i>
                </div>
                <div>
                    <div class="stat-num">{{ $value }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>

    @if ($researchTrend)
        <div class="card animate-fadeUp d2">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-chart-column a-text"></i>Tren Publikasi Dosen</div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Seluruh dosen, {{ min($researchTrend['years']) }}–{{ max($researchTrend['years']) }}</div>
                </div>
                <a href="{{ route('research.index') }}" wire:navigate class="link" style="font-size:12.5px">Rekap Riset Dosen <i class="fa-solid fa-arrow-right" style="font-size:10px"></i></a>
            </div>
            <div class="card-body">
                <x-charts.stacked-columns :categories="$researchTrend['years']" :series="$researchTrend['series']" unit="publikasi" label="Tren publikasi dosen per tahun" />
            </div>
        </div>
    @endif

    @if ($openCalls->isNotEmpty())
        <div class="card animate-fadeUp d2">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-door-open a-text"></i>Hibah Sedang Dibuka</div>
                <a href="{{ route('grants.open') }}" wire:navigate class="link" style="font-size:12.5px">Lihat semua <i class="fa-solid fa-arrow-right" style="font-size:10px"></i></a>
            </div>
            <div style="padding:8px 0">
                @foreach ($openCalls as $call)
                    @php $submission = $call->stage(\App\Enums\GrantStage::Submission); @endphp
                    <a href="{{ route('grants.open') }}" wire:navigate class="document-row" style="text-decoration:none;color:inherit">
                        <div class="document-icon is-uploaded" style="background:var(--ac-lt);color:var(--ac)"><i class="fa-solid fa-door-open"></i></div>
                        <div class="min-w-0" style="flex:1">
                            <div style="font-size:13.5px;font-weight:600">{{ $call->name }}</div>
                            <div style="font-size:12px;color:var(--muted)">{{ $call->schemes_count }} skema · batas {{ $submission->end_date->translatedFormat('d M Y') }}</div>
                        </div>
                        <span class="badge badge-green" style="white-space:nowrap">{{ (int) now()->startOfDay()->diffInDays($submission->end_date) }} hari lagi</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="two-col animate-fadeUp d2">
        <!-- ── Proposal Saya ── -->
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-folder-open a-text"></i>Proposal Saya</div>
                @if ($ledProposals->isNotEmpty())
                    <a href="{{ route('proposals.index') }}" wire:navigate class="link" style="font-size:12.5px">Semua <i class="fa-solid fa-arrow-right" style="font-size:10px"></i></a>
                @endif
            </div>
            @forelse ($ledProposals->take(5) as $proposal)
                <a href="{{ $proposal->status->isEditable() ? route('proposals.edit', $proposal) : route('proposals.show', $proposal) }}" wire:navigate
                    class="document-row" style="text-decoration:none;color:inherit">
                    <div class="min-w-0" style="flex:1">
                        <div style="font-size:13.5px;font-weight:600" class="truncate">{{ $proposal->title }}</div>
                        <div style="font-size:12px;color:var(--muted)">{{ $proposal->scheme->code }} · {{ $proposal->call->name }}</div>
                    </div>
                    @php $visibleStatus = $proposal->statusFor($user); @endphp
                    <span class="badge {{ $visibleStatus->badge() }}" style="white-space:nowrap">{{ $visibleStatus->label() }}</span>
                </a>
            @empty
                <div class="card-body text-center" style="padding:48px 20px">
                    <div class="a-bg-lt a-text" style="width:56px;height:56px;border-radius:16px;display:grid;place-items:center;margin:0 auto;font-size:22px">
                        <i class="fa-solid fa-folder-plus"></i>
                    </div>
                    <div class="font-display" style="font-size:16px;font-weight:600;margin-top:14px">Belum ada proposal</div>
                    <p style="font-size:13px;color:var(--sub);margin-top:4px;max-width:380px;margin-left:auto;margin-right:auto">
                        Proposal hibah penelitian dan PkM yang Anda ajukan akan tampil di sini beserta status prosesnya.
                    </p>
                </div>
            @endforelse
        </div>

        <!-- ── Kelengkapan Profil ── -->
        @php
            $checks = [
                ['Nama lengkap', filled($user->name)],
                ['NIDN / NIDK', filled($user->nidn)],
                ['Email', filled($user->email)],
                ['No. HP / WhatsApp', filled($user->phone)],
                ['Program Studi', filled($user->study_program_id)],
            ];
            $completion = round(collect($checks)->where(1, true)->count() / count($checks) * 100);
        @endphp
        <div class="card">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-id-badge a-text"></i>Kelengkapan Profil</div>
                <span class="badge {{ $completion === 100.0 ? 'badge-green' : 'badge-amber' }}">{{ $completion }}%</span>
            </div>
            <div class="card-body">
                <div class="prog-bar" style="margin-top:0;margin-bottom:14px">
                    <div class="prog-fill" style="width:{{ $completion }}%"></div>
                </div>
                <div class="flex flex-col gap-2">
                    @foreach ($checks as [$label, $done])
                        <div style="display:flex;align-items:center;gap:10px;font-size:13px">
                            <i class="fa-solid {{ $done ? 'fa-circle-check' : 'fa-circle' }}" style="color:{{ $done ? '#34d399' : 'var(--border)' }}"></i>
                            <span style="color:{{ $done ? 'var(--text)' : 'var(--muted)' }}">{{ $label }}</span>
                        </div>
                    @endforeach
                </div>
                <a href="{{ route('profile') }}" wire:navigate class="btn btn-secondary w-full" style="margin-top:16px">
                    <i class="fa-solid fa-user-pen"></i>Perbarui Profil
                </a>
            </div>
        </div>
    </div>

    <!-- ── Alur Pengajuan ── -->
    <div class="card animate-fadeUp d3">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-route a-text"></i>Alur Pengajuan Hibah</div>
        </div>
        <div class="card-body grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(190px,1fr))">
            @foreach ([
                ['fa-users', 'Susun tim', 'Ketua & anggota pengusul'],
                ['fa-pen-to-square', 'Isi proposal', 'Substansi, RAB, jadwal, luaran'],
                ['fa-gauge-high', 'Ukur TKT', 'Jawab indikator & unggah bukti'],
                ['fa-paper-plane', 'Ajukan', 'Verifikasi & penilaian reviewer'],
                ['fa-chart-line', 'Laksanakan', 'Kontrak, monev, laporan & luaran'],
            ] as $index => [$icon, $title, $description])
                <div style="display:flex;gap:12px;padding:12px;border-radius:12px;background:var(--surface2);border:1px solid var(--border)">
                    <div class="a-bg-lt a-text" style="width:34px;height:34px;border-radius:10px;display:grid;place-items:center;flex-shrink:0;font-size:13px">
                        <i class="fa-solid {{ $icon }}"></i>
                    </div>
                    <div>
                        <div style="font-size:13px;font-weight:600">{{ $index + 1 }}. {{ $title }}</div>
                        <div style="font-size:11.5px;color:var(--muted);margin-top:2px">{{ $description }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
