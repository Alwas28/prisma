<?php

use App\Enums\ResearchRecordType;
use App\Models\User;
use App\Support\Research\PublicPortal;
use App\Support\Research\ResearchSummary;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Profil publik dosen di Portal Riset: kepakaran, tautan identitas peneliti, metrik, performa publikasi,
 * daftar karya, dan dosen dengan kepakaran serupa. Data pribadi & nominal dana tidak ditampilkan.
 */
new #[Layout('layouts.public')] class extends Component
{
    private const LIST_LIMIT = 100;

    public User $user;

    public function mount(User $user): void
    {
        // Profil yang disembunyikan pemiliknya hanya dapat dipratinjau oleh pemilik itu sendiri.
        abort_unless(PublicPortal::isListed($user) || Auth::id() === $user->id, 404);
        $this->user = $user;
    }

    public function rendering($view): void
    {
        $view->title($this->user->name);
    }

    public function with(): array
    {
        $this->user->load(['researcherProfile', 'faculty', 'studyProgram']);
        $records = $this->user->researchRecords()->with('outputs')->orderByDesc('year')->latest('id')->get();
        $limit = fn ($items) => $items->take(self::LIST_LIMIT)->values();

        return [
            'profile' => $this->user->researcherProfile,
            'counts' => ResearchSummary::counts($this->user),
            'trend' => ResearchSummary::publicationTrend($this->user),
            'publications' => $limit($records->filter(fn ($record) => $record->type->isPublication())),
            'iprs' => $limit($records->where('type', ResearchRecordType::IntellectualProperty)),
            'activities' => $limit($records->filter(fn ($record) => $record->type->group() === 'kegiatan')),
            'totals' => [
                'publikasi' => $records->filter(fn ($record) => $record->type->isPublication())->count(),
                'hki' => $records->where('type', ResearchRecordType::IntellectualProperty)->count(),
                'kegiatan' => $records->filter(fn ($record) => $record->type->group() === 'kegiatan')->count(),
            ],
            'grants' => ResearchSummary::internalGrants($this->user),
            'similar' => PublicPortal::similarProfiles($this->user),
            'isOwner' => Auth::id() === $this->user->id,
            'canManage' => Auth::check() && Auth::id() !== $this->user->id && Auth::user()->can('view-research-profile', $this->user),
        ];
    }
}; ?>

<div>
    {{-- ── Identitas ── --}}
    <section class="pub-hero" style="padding:36px 0 30px">
        <div class="auth-grid-bg"></div>
        <div class="auth-glow a-bg" style="width:320px;height:320px;top:-140px;right:-60px"></div>
        <div class="pub-container relative">
            <a href="{{ route('directory') }}" wire:navigate class="link" style="font-size:12.5px"><i class="fa-solid fa-arrow-left" style="font-size:10px"></i> Direktori Dosen</a>

            @if ($isOwner && $profile?->hide_from_portal)
                <div class="alert alert-warning" style="margin-top:14px">
                    <i class="fa-solid fa-eye-slash" style="margin-top:2px"></i>
                    <span>Profil Anda <strong>disembunyikan</strong> dari Portal Riset. Halaman ini hanya pratinjau untuk Anda; pengunjung lain tidak dapat membukanya. Ubah di <a href="{{ route('research.profile') }}" class="link">Profil Riset</a>.</span>
                </div>
            @endif

            <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap;margin-top:16px">
                <x-user-avatar :user="$user" class="pub-avatar" style="width:96px;height:96px;font-size:30px;border-radius:26px" />
                <div style="flex:1;min-width:240px">
                    <h1 class="font-display" style="font-size:clamp(22px,3vw,30px)">{{ $user->name }}</h1>
                    <div style="font-size:13.5px;color:var(--sub);margin-top:4px">
                        {{ collect([$profile?->functionalPositionLabel(), $user->studyProgram?->fullName(), $user->faculty?->name])->filter()->implode(' · ') ?: 'Dosen' }}
                    </div>
                    @if ($profile?->field_of_study)
                        <div style="font-size:12.5px;color:var(--muted);margin-top:4px"><i class="fa-solid fa-book-open-reader"></i> Bidang ilmu: {{ $profile->field_of_study }}</div>
                    @endif
                    @if (! empty($profile?->expertise))
                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:12px">
                            @foreach ($profile->expertise as $keyword)
                                <a href="{{ route('directory', ['kepakaran' => $keyword]) }}" wire:navigate class="pub-chip">{{ $keyword }}</a>
                            @endforeach
                        </div>
                    @endif
                    @if ($profile?->bio)
                        <p style="font-size:13.5px;color:var(--sub);line-height:1.7;margin-top:12px;max-width:760px">{{ $profile->bio }}</p>
                    @endif

                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
                        @foreach ([
                            ['fa-brands fa-orcid', 'ORCID', $profile?->orcidUrl()],
                            ['fa-solid fa-ranking-star', 'SINTA', $profile?->sintaUrl()],
                            ['fa-solid fa-magnifying-glass-chart', 'Scopus', $profile?->scopusUrl()],
                            ['fa-brands fa-google-scholar', 'Google Scholar', $profile?->scholarUrl()],
                        ] as [$icon, $label, $url])
                            @if ($url)
                                <a href="{{ $url }}" target="_blank" rel="noopener nofollow" class="btn btn-secondary" style="padding:6px 12px;font-size:12px"><i class="{{ $icon }}"></i>{{ $label }}</a>
                            @endif
                        @endforeach
                        @if ($isOwner)
                            <a href="{{ route('research.profile') }}" class="btn btn-primary" style="padding:6px 12px;font-size:12px"><i class="fa-solid fa-pen"></i>Kelola Profil Riset</a>
                        @elseif ($canManage)
                            <a href="{{ route('research.show', $user) }}" class="btn btn-primary" style="padding:6px 12px;font-size:12px"><i class="fa-solid fa-shield-halved"></i>Lihat di {{ config('app.name') }}</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ── Metrik ── --}}
    <section class="pub-container" style="margin-top:24px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px">
            @foreach ([
                ['Publikasi', $counts['publications']],
                ['Jurnal Q1–Q4', $counts['reputable']],
                ['Sitasi', $counts['citations']],
                ['HKI', $counts['ipr']],
                ['Skor SINTA', $profile?->sinta_score],
                ['h-index Scopus', $profile?->h_index_scopus],
                ['h-index Scholar', $profile?->h_index_scholar],
            ] as [$label, $value])
                <div class="pub-stat">
                    <div class="pub-stat-num font-display" style="font-size:24px">{{ $value !== null ? number_format($value, 0, ',', '.') : '—' }}</div>
                    <div class="pub-stat-label">{{ $label }}</div>
                </div>
            @endforeach
        </div>
        @if ($profile?->metrics_updated_on)
            <div style="font-size:11.5px;color:var(--muted);margin-top:6px">Skor SINTA & h-index per {{ $profile->metrics_updated_on->translatedFormat('d F Y') }}.</div>
        @endif
    </section>

    <section class="pub-container" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:20px;margin-top:20px;align-items:start">
        <div class="flex flex-col gap-5" style="grid-column:1/-1">
            @include('partials.research.performance-chart', ['trend' => $trend])
        </div>

        {{-- ── Karya ── --}}
        <div class="card" style="grid-column:1/-1" x-data="{ tab: 'publikasi' }">
            <div style="padding:12px 16px;border-bottom:1px solid var(--border)">
                <div class="tab-group" style="display:inline-flex;flex-wrap:wrap">
                    <button type="button" class="tab-btn" :class="{ active: tab === 'publikasi' }" @click="tab = 'publikasi'">Publikasi ({{ $totals['publikasi'] }})</button>
                    <button type="button" class="tab-btn" :class="{ active: tab === 'hki' }" @click="tab = 'hki'">HKI ({{ $totals['hki'] }})</button>
                    <button type="button" class="tab-btn" :class="{ active: tab === 'kegiatan' }" @click="tab = 'kegiatan'">Penelitian & Pengabdian ({{ $totals['kegiatan'] + $grants->count() }})</button>
                </div>
            </div>

            <div x-show="tab === 'publikasi'" style="padding:4px 20px">
                @forelse ($publications as $record)
                    @include('partials.portal.publication-item', ['record' => $record, 'showOwner' => false])
                @empty
                    <div style="padding:20px 0;font-size:13px;color:var(--muted)">Belum ada publikasi tercatat.</div>
                @endforelse
                @if ($totals['publikasi'] > $publications->count())
                    <div style="padding:12px 0;font-size:12px;color:var(--muted)">Menampilkan {{ $publications->count() }} publikasi terbaru dari {{ $totals['publikasi'] }}.</div>
                @endif
            </div>

            <div x-show="tab === 'hki'" x-cloak style="padding:4px 20px">
                @forelse ($iprs as $record)
                    <div class="pub-pub-item">
                        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
                            <span class="badge badge-amber"><i class="fa-solid fa-certificate"></i>{{ $record->iprKindLabel() ?? 'HKI' }}</span>
                            <span style="font-size:11.5px;color:var(--muted)">{{ collect([$record->year, $record->iprStatusLabel()])->filter()->implode(' · ') }}</span>
                            @if ($record->isVerified())
                                <span class="badge badge-green"><i class="fa-solid fa-circle-check"></i>Terverifikasi</span>
                            @endif
                        </div>
                        <div style="font-size:14px;font-weight:600">{{ $record->title }}</div>
                        <div style="font-size:12.5px;color:var(--sub);margin-top:3px">{{ collect([$record->ipr_number ? 'No. '.$record->ipr_number : null, $record->venue])->filter()->implode(' · ') }}</div>
                    </div>
                @empty
                    <div style="padding:20px 0;font-size:13px;color:var(--muted)">Belum ada HKI tercatat.</div>
                @endforelse
            </div>

            <div x-show="tab === 'kegiatan'" x-cloak style="padding:4px 20px">
                @foreach ($grants as $grant)
                    <div class="pub-pub-item">
                        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
                            <span class="badge {{ $grant->scheme->activity_type->badge() }}">{{ $grant->scheme->activity_type->label() }}</span>
                            <span class="badge badge-green"><i class="fa-solid fa-award"></i>Hibah Internal</span>
                            <span style="font-size:11.5px;color:var(--muted)">{{ $grant->call?->period?->year }} · {{ $grant->leader_id === $user->id ? 'Ketua' : 'Anggota' }}</span>
                        </div>
                        <div style="font-size:14px;font-weight:600">{{ $grant->title }}</div>
                        <div style="font-size:12.5px;color:var(--sub);margin-top:3px">{{ $grant->scheme->name }}{{ $grant->partner ? ' · Mitra: '.$grant->partner : '' }}</div>
                    </div>
                @endforeach
                @foreach ($activities as $record)
                    <div class="pub-pub-item">
                        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
                            <span class="badge badge-gray"><i class="fa-solid {{ $record->type->icon() }}"></i>{{ $record->type->label() }}</span>
                            @if ($record->scope)
                                <span class="badge {{ $record->scope->badge() }}">{{ $record->scope->label() }}</span>
                            @endif
                            <span style="font-size:11.5px;color:var(--muted)">{{ collect([$record->yearLabel(), $record->role ? App\Models\ResearchRecord::ROLES[$record->role] : null])->filter()->implode(' · ') }}</span>
                            @if ($record->isVerified())
                                <span class="badge badge-green"><i class="fa-solid fa-circle-check"></i>Terverifikasi</span>
                            @endif
                        </div>
                        <div style="font-size:14px;font-weight:600">{{ $record->title }}</div>
                        <div style="font-size:12.5px;color:var(--sub);margin-top:3px">{{ collect([$record->venue, $record->funding_category?->label(), $record->funding_source])->filter()->unique()->implode(' · ') }}</div>
                        @if ($record->outputs->isNotEmpty())
                            <div style="font-size:12px;color:var(--muted);margin-top:4px"><i class="fa-solid fa-box-open" style="font-size:10px"></i> Luaran: {{ $record->outputs->map(fn ($output) => $output->type->label().' “'.Str::limit($output->title, 60).'”')->implode('; ') }}</div>
                        @endif
                    </div>
                @endforeach
                @if ($grants->isEmpty() && $activities->isEmpty())
                    <div style="padding:20px 0;font-size:13px;color:var(--muted)">Belum ada penelitian atau pengabdian tercatat.</div>
                @endif
            </div>
        </div>

        {{-- ── Profil serupa ── --}}
        @if ($similar->isNotEmpty())
            <div style="grid-column:1/-1">
                <h2 class="pub-section-title" style="font-size:18px;margin-bottom:12px">Dosen dengan Kepakaran Serupa</h2>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,250px),1fr));gap:12px">
                    @foreach ($similar as $item)
                        <a href="{{ route('directory.profile', $item['user']) }}" wire:navigate class="pub-card">
                            <div style="display:flex;gap:10px;align-items:center;min-width:0">
                                <x-user-avatar :user="$item['user']" class="pub-avatar" style="width:40px;height:40px;font-size:14px" />
                                <div class="min-w-0">
                                    <div style="font-size:13.5px;font-weight:600;line-height:1.3">{{ $item['user']->name }}</div>
                                    <div style="font-size:11.5px;color:var(--muted)">{{ $item['user']->studyProgram?->fullName() ?? $item['user']->faculty?->name ?? 'Dosen' }}</div>
                                </div>
                            </div>
                            <div style="display:flex;gap:4px;flex-wrap:wrap">
                                @foreach ($item['matches'] as $keyword)
                                    <span class="badge badge-accent" style="font-size:10.5px">{{ $keyword }}</span>
                                @endforeach
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </section>
</div>
