<?php

use App\Enums\GrantStage;
use App\Models\GrantCall;
use App\Models\Setting;
use App\Support\Research\PublicPortal;
use App\Support\Research\ResearchRecap;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Beranda Portal Riset: pencarian dosen/publikasi, angka ringkas, fakultas, kepakaran populer,
 * tren publikasi, publikasi terbaru, dan pembukaan hibah yang sedang berjalan.
 */
new #[Layout('layouts.public')] #[Title('Portal Riset')] class extends Component
{
    public function with(): array
    {
        $recap = new ResearchRecap;
        $publications = $recap->publicationTrend();

        return [
            'institution' => Setting::get('institution_name'),
            'stats' => PublicPortal::stats(),
            'faculties' => PublicPortal::faculties(),
            'expertise' => PublicPortal::popularExpertise(18),
            'latest' => PublicPortal::latestPublications(6),
            'years' => $recap->trendYears(),
            'trendSeries' => [
                ['label' => 'Jurnal bereputasi (Q1–Q4)', 'color' => 'var(--series-1)', 'values' => $publications['reputable']],
                ['label' => 'Terakreditasi SINTA', 'color' => 'var(--series-2)', 'values' => $publications['sinta']],
                ['label' => 'Publikasi lainnya', 'color' => 'var(--series-3)', 'values' => $publications['other']],
            ],
            'openCalls' => GrantCall::inStage(GrantStage::Submission)->with(['stages', 'schemes', 'period'])->get(),
        ];
    }
}; ?>

<div>
    {{-- ── Hero & pencarian ── --}}
    <section class="pub-hero">
        <div class="auth-grid-bg"></div>
        <div class="auth-glow a-bg" style="width:380px;height:380px;top:-120px;right:-80px"></div>
        <div class="auth-glow" style="width:320px;height:320px;bottom:-140px;left:-100px;background:var(--ac2)"></div>

        <div class="pub-container relative">
            <span class="badge badge-accent" style="margin-bottom:16px"><i class="fa-solid fa-circle" style="font-size:6px"></i> Direktori Kepakaran & Riset · {{ $institution }}</span>
            <h1 class="font-display">Temukan <span class="a-text">pakar</span>, publikasi, dan karya riset dosen</h1>
            <p style="font-size:15px;color:var(--sub);margin-top:14px;max-width:640px;line-height:1.7">
                Satu pintu untuk menelusuri kepakaran dosen, publikasi ilmiah, HKI, serta penelitian dan pengabdian kepada masyarakat
                yang dikelola LPPM.
            </p>

            <form method="GET" action="{{ route('directory') }}" class="pub-search" style="margin-top:26px" role="search">
                <i class="fa-solid fa-magnifying-glass" style="color:var(--muted);margin-left:8px"></i>
                <input type="search" name="q" placeholder="Cari nama dosen, kepakaran, atau judul publikasi…" aria-label="Kata pencarian" maxlength="100">
                <select name="tab" aria-label="Cari di">
                    <option value="dosen">Dosen</option>
                    <option value="publikasi">Publikasi</option>
                </select>
                <button type="submit" class="btn btn-primary" style="padding:10px 18px">Cari</button>
            </form>

            @if ($expertise !== [])
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:18px;max-width:760px">
                    <span style="font-size:12px;color:var(--muted)">Kepakaran populer:</span>
                    @foreach (array_slice($expertise, 0, 8) as $item)
                        <a href="{{ route('directory', ['kepakaran' => $item['keyword']]) }}" wire:navigate class="pub-chip">{{ $item['keyword'] }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- ── Angka ringkas ── --}}
    <section class="pub-container" style="margin-top:28px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
            @foreach ([
                ['fa-users', 'Dosen', $stats['lecturers'], 'var(--ac)'],
                ['fa-file-lines', 'Publikasi', $stats['publications'], 'var(--series-1)'],
                ['fa-ranking-star', 'Jurnal Bereputasi (Q1–Q4)', $stats['reputable'], 'var(--series-1)'],
                ['fa-award', 'Terakreditasi SINTA', $stats['sinta'], 'var(--series-2)'],
                ['fa-certificate', 'HKI', $stats['ipr'], 'var(--series-4)'],
                ['fa-flask', 'Penelitian & PkM', $stats['activities'], 'var(--series-5)'],
            ] as [$icon, $label, $value, $color])
                <div class="pub-stat animate-fadeUp">
                    <i class="fa-solid {{ $icon }}" style="color:{{ $color }};font-size:15px"></i>
                    <div class="pub-stat-num font-display" style="margin-top:8px">{{ number_format($value, 0, ',', '.') }}</div>
                    <div class="pub-stat-label">{{ $label }}</div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- ── Fakultas ── --}}
    @if ($faculties->isNotEmpty())
        <section class="pub-section pub-container">
            <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:18px">
                <div>
                    <h2 class="pub-section-title">Jelajahi per Fakultas</h2>
                    <p class="pub-section-sub">Lihat dosen dan karya riset di setiap fakultas.</p>
                </div>
                <a href="{{ route('directory') }}" wire:navigate class="link" style="font-size:13px">Semua dosen <i class="fa-solid fa-arrow-right" style="font-size:10px"></i></a>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px">
                @foreach ($faculties as $item)
                    <a href="{{ route('directory', ['fakultas' => $item['faculty']->id]) }}" wire:navigate class="pub-card">
                        <div style="display:flex;gap:12px;align-items:center">
                            <div class="pub-avatar" style="width:42px;height:42px;font-size:12px">{{ Str::limit($item['faculty']->code, 4, '') }}</div>
                            <div style="font-size:14px;font-weight:600;line-height:1.35">{{ $item['faculty']->name }}</div>
                        </div>
                        <div style="display:flex;gap:16px;font-size:12.5px;color:var(--sub)">
                            <span><strong style="color:var(--text)">{{ $item['lecturers'] }}</strong> dosen</span>
                            <span><strong style="color:var(--text)">{{ $item['publications'] }}</strong> publikasi</span>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ── Tren & kepakaran ── --}}
    <section class="pub-container" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));gap:16px">
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-chart-column a-text"></i>Tren Publikasi Dosen</div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Per tahun terbit, {{ min($years) }}–{{ max($years) }}</div>
                </div>
            </div>
            <div class="card-body">
                <x-charts.stacked-columns :categories="$years" :series="$trendSeries" unit="publikasi" label="Tren publikasi dosen per tahun" />
            </div>
        </div>
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-tags a-text"></i>Kepakaran Dosen</div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">Kata kunci kepakaran terbanyak; klik untuk melihat dosennya</div>
                </div>
            </div>
            <div class="card-body" style="display:flex;gap:8px;flex-wrap:wrap;align-content:flex-start">
                @forelse ($expertise as $item)
                    <a href="{{ route('directory', ['kepakaran' => $item['keyword']]) }}" wire:navigate class="pub-chip">{{ $item['keyword'] }} <small>{{ $item['count'] }}</small></a>
                @empty
                    <div style="font-size:13px;color:var(--muted)">Kepakaran dosen akan tampil setelah dosen melengkapi Profil Riset.</div>
                @endforelse
            </div>
        </div>
    </section>

    {{-- ── Publikasi terbaru ── --}}
    <section class="pub-section pub-container">
        <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:10px">
            <div>
                <h2 class="pub-section-title">Publikasi Terbaru</h2>
                <p class="pub-section-sub">Karya ilmiah terbaru dosen.</p>
            </div>
            <a href="{{ route('directory', ['tab' => 'publikasi']) }}" wire:navigate class="link" style="font-size:13px">Semua publikasi <i class="fa-solid fa-arrow-right" style="font-size:10px"></i></a>
        </div>
        <div class="card" style="padding:4px 20px">
            @forelse ($latest as $record)
                @include('partials.portal.publication-item', ['record' => $record])
            @empty
                <div style="padding:20px 0;font-size:13px;color:var(--muted)">Belum ada publikasi.</div>
            @endforelse
        </div>
    </section>

    {{-- ── Hibah dibuka ── --}}
    <section id="hibah" class="pub-container" style="scroll-margin-top:80px">
        <div class="card" style="overflow:hidden;position:relative">
            <div class="auth-glow a-bg" style="width:260px;height:260px;top:-120px;right:-60px"></div>
            <div class="card-body relative" style="padding:28px">
                <div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;align-items:flex-start">
                    <div style="max-width:560px">
                        <h2 class="pub-section-title">Hibah Internal Penelitian & PkM</h2>
                        <p class="pub-section-sub">Pengajuan, seleksi, pelaksanaan, dan pelaporan hibah internal dikelola melalui {{ config('app.name') }}.</p>
                    </div>
                    <a href="{{ auth()->check() ? route('grants.open') : route('login') }}" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i>Ajukan Proposal</a>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:20px">
                    @forelse ($openCalls as $call)
                        @php($submission = $call->stage(App\Enums\GrantStage::Submission))
                        <div style="border:1px solid var(--border);border-radius:14px;padding:14px;background:var(--surface)">
                            <span class="badge badge-green"><i class="fa-solid fa-door-open"></i>Dibuka</span>
                            <div style="font-size:14px;font-weight:600;margin-top:8px">{{ $call->name }}</div>
                            <div style="font-size:12px;color:var(--muted);margin-top:2px">{{ $call->schemes->pluck('name')->implode(', ') }}</div>
                            @if ($submission)
                                <div style="font-size:12.5px;color:var(--sub);margin-top:8px"><i class="fa-regular fa-calendar"></i> Pengajuan s.d. <strong style="color:var(--text)">{{ $submission->end_date->translatedFormat('d F Y') }}</strong></div>
                            @endif
                        </div>
                    @empty
                        <div style="font-size:13px;color:var(--muted)">Belum ada pembukaan hibah yang sedang menerima proposal. Pantau pengumuman LPPM.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </section>
</div>
