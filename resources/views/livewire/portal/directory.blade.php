<?php

use App\Models\Faculty;
use App\Models\ResearcherProfile;
use App\Models\ResearchRecord;
use App\Support\Research\PublicPortal;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Direktori Riset publik: cari dosen (nama, kepakaran, bidang ilmu, judul karya) atau publikasi,
 * dengan filter fakultas, jabatan fungsional, bidang ilmu, kepakaran, indeks, dan tahun.
 */
new #[Layout('layouts.public')] #[Title('Direktori Riset')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: 'dosen')]
    public string $tab = 'dosen';

    #[Url(as: 'fakultas', except: '')]
    public string $faculty = '';

    #[Url(as: 'kepakaran', except: '')]
    public string $expertise = '';

    #[Url(as: 'bidang', except: '')]
    public string $field = '';

    #[Url(as: 'jabatan', except: '')]
    public string $position = '';

    #[Url(as: 'indeks', except: '')]
    public string $index = '';

    #[Url(as: 'sejak', except: '')]
    public string $sinceYear = '';

    public function mount(): void
    {
        $this->normalizeFilters();
    }

    public function updated(string $property): void
    {
        $this->normalizeFilters();
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('q', 'faculty', 'expertise', 'field', 'position', 'index', 'sinceYear');
        $this->resetPage();
    }

    protected function normalizeFilters(): void
    {
        $this->tab = in_array($this->tab, ['dosen', 'publikasi'], true) ? $this->tab : 'dosen';
        $this->q = mb_substr(trim($this->q), 0, 100);
        $this->expertise = mb_substr(trim($this->expertise), 0, 50);
        $this->field = mb_substr(trim($this->field), 0, 150);

        if ($this->faculty !== '' && ! Faculty::whereKey((int) $this->faculty)->exists()) {
            $this->faculty = '';
        }
        if ($this->position !== '' && ! array_key_exists($this->position, ResearcherProfile::FUNCTIONAL_POSITIONS)) {
            $this->position = '';
        }
        if (! in_array($this->index, ['', 'scopus', 'sinta'], true)) {
            $this->index = '';
        }
        if ($this->sinceYear !== '' && ((int) $this->sinceYear < 1950 || (int) $this->sinceYear > now()->year)) {
            $this->sinceYear = '';
        }
    }

    private static function like(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }

    protected function lecturers(): Builder
    {
        $publicationTypes = PublicPortal::publicationTypes();

        return PublicPortal::lecturers()
            ->when($this->faculty !== '', fn (Builder $query) => $query->where('faculty_id', (int) $this->faculty))
            ->when($this->position !== '', fn (Builder $query) => $query->whereHas('researcherProfile', fn (Builder $query) => $query->where('functional_position', $this->position)))
            ->when($this->field !== '', fn (Builder $query) => $query->whereHas('researcherProfile', fn (Builder $query) => $query->where('field_of_study', $this->field)))
            ->when($this->expertise !== '', fn (Builder $query) => $query->whereHas('researcherProfile', fn (Builder $query) => $query->where('expertise', 'like', self::like($this->expertise))))
            ->when($this->q !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', self::like($this->q))
                ->orWhereHas('researcherProfile', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('expertise', 'like', self::like($this->q))
                    ->orWhere('field_of_study', 'like', self::like($this->q))))
                ->orWhereHas('researchRecords', fn (Builder $query) => $query->where('title', 'like', self::like($this->q)))))
            ->with(['researcherProfile', 'faculty', 'studyProgram'])
            ->withCount([
                'researchRecords as publications_count' => fn (Builder $query) => $query->whereIn('type', $publicationTypes),
                'researchRecords as reputable_count' => fn (Builder $query) => $query->whereNotNull('quartile'),
                'researchRecords as ipr_count' => fn (Builder $query) => $query->where('type', 'hki'),
            ])
            ->withSum('researchRecords as citations_sum', 'citations')
            ->orderByDesc('publications_count')
            ->orderBy('name');
    }

    protected function publications(): Builder
    {
        return PublicPortal::records()
            ->whereIn('type', PublicPortal::publicationTypes())
            ->when($this->q !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('title', 'like', self::like($this->q))
                ->orWhere('venue', 'like', self::like($this->q))
                ->orWhere('authors', 'like', self::like($this->q))))
            ->when($this->faculty !== '', fn (Builder $query) => $query->whereHas('user', fn (Builder $query) => $query->where('faculty_id', (int) $this->faculty)))
            ->when($this->expertise !== '', fn (Builder $query) => $query->whereHas('user.researcherProfile', fn (Builder $query) => $query->where('expertise', 'like', self::like($this->expertise))))
            ->when($this->index === 'scopus', fn (Builder $query) => $query->whereNotNull('quartile'))
            ->when($this->index === 'sinta', fn (Builder $query) => $query->whereNotNull('sinta_rank'))
            ->when($this->sinceYear !== '', fn (Builder $query) => $query->where('year', '>=', (int) $this->sinceYear))
            ->with('user')
            ->orderByDesc('year')
            ->latest('id');
    }

    public function with(): array
    {
        $results = $this->tab === 'publikasi' ? $this->publications()->paginate(15) : $this->lecturers()->paginate(12);

        return [
            'results' => $results,
            'faculties' => Faculty::orderBy('name')->get(),
            'fields' => ResearcherProfile::query()
                ->whereIn('user_id', PublicPortal::lecturers()->select('users.id'))
                ->whereNotNull('field_of_study')
                ->distinct()
                ->orderBy('field_of_study')
                ->pluck('field_of_study'),
            'popular' => PublicPortal::popularExpertise(12),
            'hasFilters' => $this->q.$this->faculty.$this->expertise.$this->field.$this->position.$this->index.$this->sinceYear !== '',
        ];
    }
}; ?>

<div>
    <section class="pub-hero" style="padding:36px 0 28px">
        <div class="auth-grid-bg"></div>
        <div class="pub-container relative">
            <h1 class="font-display" style="font-size:clamp(24px,3.4vw,34px)">{{ $tab === 'publikasi' ? 'Publikasi Dosen' : 'Direktori Dosen & Kepakaran' }}</h1>
            <p style="font-size:14px;color:var(--sub);margin-top:6px">
                {{ $tab === 'publikasi' ? 'Telusuri artikel, prosiding, dan buku karya dosen.' : 'Cari dosen berdasarkan nama, kepakaran, bidang ilmu, atau judul karyanya.' }}
            </p>
            <div class="pub-search" style="margin-top:18px">
                <i class="fa-solid fa-magnifying-glass" style="color:var(--muted);margin-left:8px"></i>
                <input type="search" wire:model.live.debounce.400ms="q" placeholder="{{ $tab === 'publikasi' ? 'Judul, jurnal, atau penulis…' : 'Nama dosen, kepakaran, atau judul karya…' }}" aria-label="Kata pencarian" maxlength="100">
                <span wire:loading class="a-text" style="margin-right:8px"><i class="fa-solid fa-spinner fa-spin"></i></span>
            </div>
            <div class="tab-group" style="margin-top:16px;display:inline-flex">
                <button type="button" @class(['tab-btn', 'active' => $tab === 'dosen']) wire:click="$set('tab', 'dosen')"><i class="fa-solid fa-user-graduate"></i> Dosen</button>
                <button type="button" @class(['tab-btn', 'active' => $tab === 'publikasi']) wire:click="$set('tab', 'publikasi')"><i class="fa-solid fa-file-lines"></i> Publikasi</button>
            </div>
        </div>
    </section>

    <section class="pub-container dir-layout">
        {{-- Filter --}}
        <aside class="card card-body" style="display:flex;flex-direction:column;gap:14px">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <div style="font-size:14px;font-weight:700"><i class="fa-solid fa-sliders a-text"></i> Filter</div>
                @if ($hasFilters)
                    <button type="button" class="link" style="background:none;border:0;font-size:12px" wire:click="resetFilters">Reset</button>
                @endif
            </div>
            <div>
                <label class="f-label" for="filter-faculty">Fakultas</label>
                <select id="filter-faculty" class="f-input" wire:model.live="faculty" style="width:100%">
                    <option value="">Semua fakultas</option>
                    @foreach ($faculties as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            @if ($tab === 'dosen')
                <div>
                    <label class="f-label" for="filter-position">Jabatan Fungsional</label>
                    <select id="filter-position" class="f-input" wire:model.live="position" style="width:100%">
                        <option value="">Semua jabatan</option>
                        @foreach (App\Models\ResearcherProfile::FUNCTIONAL_POSITIONS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="f-label" for="filter-field">Bidang Ilmu</label>
                    <select id="filter-field" class="f-input" wire:model.live="field" style="width:100%">
                        <option value="">Semua bidang</option>
                        @foreach ($fields as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <div>
                    <label class="f-label" for="filter-index">Indeks</label>
                    <select id="filter-index" class="f-input" wire:model.live="index" style="width:100%">
                        <option value="">Semua</option>
                        <option value="scopus">Jurnal bereputasi (Scopus Q1–Q4)</option>
                        <option value="sinta">Terakreditasi SINTA</option>
                    </select>
                </div>
                <div>
                    <label class="f-label" for="filter-since">Terbit sejak</label>
                    <select id="filter-since" class="f-input" wire:model.live="sinceYear" style="width:100%">
                        <option value="">Semua tahun</option>
                        @foreach (range(now()->year, now()->year - 9) as $year)
                            <option value="{{ $year }}">{{ $year }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <div class="f-label">Kepakaran</div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    @if ($expertise !== '' && ! collect($popular)->contains(fn ($item) => mb_strtolower($item['keyword']) === mb_strtolower($expertise)))
                        <button type="button" class="pub-chip active" wire:click="$set('expertise', '')">{{ $expertise }} <i class="fa-solid fa-xmark" style="font-size:10px"></i></button>
                    @endif
                    @forelse ($popular as $item)
                        @php($active = mb_strtolower($item['keyword']) === mb_strtolower($expertise))
                        <button type="button" @class(['pub-chip', 'active' => $active]) wire:click="$set('expertise', @js($active ? '' : $item['keyword']))">
                            {{ $item['keyword'] }} @if ($active)<i class="fa-solid fa-xmark" style="font-size:10px"></i>@endif
                        </button>
                    @empty
                        <span style="font-size:12px;color:var(--muted)">Belum ada data kepakaran.</span>
                    @endforelse
                </div>
            </div>
        </aside>

        {{-- Hasil --}}
        <div style="min-width:0" wire:loading.class="opacity-60">
            <div style="font-size:12.5px;color:var(--sub);margin-bottom:12px">
                Menampilkan <strong style="color:var(--text)">{{ number_format($results->total(), 0, ',', '.') }}</strong> {{ $tab === 'publikasi' ? 'publikasi' : 'dosen' }}
                @if ($expertise !== '') dengan kepakaran <strong style="color:var(--text)">{{ $expertise }}</strong>@endif
            </div>

            @if ($tab === 'publikasi')
                <div class="card" style="padding:4px 20px">
                    @forelse ($results as $record)
                        <div wire:key="publication-{{ $record->id }}">@include('partials.portal.publication-item', ['record' => $record])</div>
                    @empty
                        <div class="empty-state"><div class="empty-icon"><i class="fa-solid fa-file-circle-question"></i></div><div style="margin-top:10px">Tidak ada publikasi yang cocok.</div></div>
                    @endforelse
                </div>
            @else
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,280px),1fr));gap:12px">
                    @forelse ($results as $lecturer)
                        @php($profile = $lecturer->researcherProfile)
                        <a href="{{ route('directory.profile', $lecturer) }}" wire:navigate wire:key="lecturer-{{ $lecturer->id }}" class="pub-card">
                            <div style="display:flex;gap:12px;align-items:center;min-width:0">
                                <x-user-avatar :user="$lecturer" class="pub-avatar" />
                                <div class="min-w-0">
                                    <div style="font-size:14px;font-weight:700;line-height:1.3">{{ $lecturer->name }}</div>
                                    <div style="font-size:12px;color:var(--muted)">{{ collect([$profile?->functionalPositionLabel(), $lecturer->studyProgram?->fullName() ?? $lecturer->faculty?->name])->filter()->implode(' · ') ?: 'Dosen' }}</div>
                                </div>
                            </div>
                            @if (! empty($profile?->expertise))
                                <div style="display:flex;gap:5px;flex-wrap:wrap">
                                    @foreach (array_slice($profile->expertise, 0, 5) as $keyword)
                                        @php($hit = ($expertise !== '' && str_contains(mb_strtolower($keyword), mb_strtolower($expertise))) || ($q !== '' && str_contains(mb_strtolower($keyword), mb_strtolower($q))))
                                        <span class="badge {{ $hit ? 'badge-accent' : 'badge-gray' }}" style="font-size:10.5px">{{ $keyword }}</span>
                                    @endforeach
                                </div>
                            @endif
                            <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-top:auto;padding-top:10px;border-top:1px solid var(--border)">
                                @foreach ([['Publikasi', $lecturer->publications_count], ['Q1–Q4', $lecturer->reputable_count], ['Sitasi', (int) $lecturer->citations_sum], ['HKI', $lecturer->ipr_count]] as [$label, $value])
                                    <div>
                                        <div style="font-size:15px;font-weight:700">{{ number_format($value, 0, ',', '.') }}</div>
                                        <div style="font-size:10.5px;color:var(--muted)">{{ $label }}</div>
                                    </div>
                                @endforeach
                            </div>
                        </a>
                    @empty
                        <div class="card" style="grid-column:1/-1"><div class="empty-state"><div class="empty-icon"><i class="fa-solid fa-user-slash"></i></div><div style="margin-top:10px">Tidak ada dosen yang cocok dengan pencarian.</div></div></div>
                    @endforelse
                </div>
            @endif

            <div style="margin-top:16px">{{ $results->links('partials.pagination') }}</div>
        </div>
    </section>
</div>
