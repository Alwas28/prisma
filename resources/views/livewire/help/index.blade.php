<?php

use App\Models\HelpArticle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Pusat Panduan Penggunaan: pencarian artikel dan daftar per kategori sesuai role pengguna.
 */
new #[Layout('layouts.app', ['header' => 'Panduan Penggunaan', 'subtitle' => 'Petunjuk & bantuan'])] #[Title('Panduan Penggunaan')] class extends Component
{
    #[Url(except: '')]
    public string $q = '';

    #[Url(as: 'kategori', except: '')]
    public string $category = '';

    public function updated(string $property): void
    {
        $this->q = mb_substr(trim($this->q), 0, 100);
        if (! array_key_exists($this->category, HelpArticle::CATEGORIES)) {
            $this->category = '';
        }
    }

    protected function articles(): Builder
    {
        $user = Auth::user();

        return HelpArticle::query()
            ->when($user->can('manage-help'), fn (Builder $query) => $query->where('is_published', true), fn (Builder $query) => $query->visibleTo($user));
    }

    public function with(): array
    {
        $term = mb_substr(trim($this->q), 0, 100);
        $like = '%'.addcslashes($term, '%_\\').'%';
        $category = array_key_exists($this->category, HelpArticle::CATEGORIES) ? $this->category : '';

        $all = $this->articles()->orderBy('sort_order')->orderBy('title')->get(['id', 'category', 'title', 'slug', 'summary', 'audience', 'sort_order']);

        $results = $term === '' ? collect() : $this->articles()
            ->when($category !== '', fn (Builder $query) => $query->where('category', $category))
            ->where(fn (Builder $query) => $query->where('title', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('body', 'like', $like))
            ->limit(50)
            ->get()
            ->sortBy(fn (HelpArticle $article) => [mb_stripos($article->title, $term) === false ? 1 : 0, $article->sort_order, $article->title])
            ->values();

        return [
            'term' => $term,
            'results' => $results,
            'grouped' => $all->when($category !== '', fn ($articles) => $articles->where('category', $category))->groupBy('category')
                ->sortBy(fn ($articles, string $key) => array_search($key, array_keys(HelpArticle::CATEGORIES), true)),
            'counts' => $all->countBy('category'),
            'total' => $all->count(),
            'canManage' => Auth::user()->can('manage-help'),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp relative overflow-hidden">
        <div class="a-grad" style="position:absolute;top:-80px;right:-60px;width:260px;height:260px;border-radius:50%;filter:blur(70px);opacity:.22"></div>
        <div class="card-body relative" style="padding:24px">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start">
                <div>
                    <h2 class="font-display" style="font-size:20px;font-weight:700">Ada yang bisa dibantu?</h2>
                    <p style="font-size:13px;color:var(--sub);margin-top:4px">Cari petunjuk penggunaan SIMHIT, mulai dari mengajukan proposal hingga pelaporan.</p>
                </div>
                @if ($canManage)
                    <a href="{{ route('help.manage') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px"><i class="fa-solid fa-pen-to-square"></i>Kelola Panduan</a>
                @endif
            </div>
            <div class="pub-search" style="margin-top:16px;max-width:none;box-shadow:none">
                <i class="fa-solid fa-magnifying-glass" style="color:var(--muted);margin-left:8px"></i>
                <input type="search" wire:model.live.debounce.300ms="q" placeholder="mis. cara mengajukan proposal, unggah laporan, TKT, sinkron ORCID…" aria-label="Cari panduan" maxlength="100" autofocus>
                <span wire:loading wire:target="q" class="a-text" style="margin-right:8px"><i class="fa-solid fa-spinner fa-spin"></i></span>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:14px">
                <button type="button" @class(['pub-chip', 'active' => $category === '']) wire:click="$set('category', '')">Semua <small>{{ $total }}</small></button>
                @foreach (App\Models\HelpArticle::CATEGORIES as $key => [$label, $icon])
                    @if (($counts[$key] ?? 0) > 0)
                        <button type="button" @class(['pub-chip', 'active' => $category === $key]) wire:click="$set('category', '{{ $key }}')">
                            <i class="fa-solid {{ $icon }}" style="font-size:11px"></i>{{ $label }} <small>{{ $counts[$key] }}</small>
                        </button>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    @if ($term !== '')
        <div class="card animate-fadeUp" wire:loading.class="opacity-60">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-magnifying-glass a-text"></i>{{ $results->count() }} hasil untuk “{{ $term }}”</div>
            </div>
            <div style="padding:4px 20px">
                @forelse ($results as $article)
                    <a href="{{ route('help.show', $article) }}" wire:navigate class="help-result" wire:key="result-{{ $article->id }}">
                        <div style="font-size:11.5px;color:var(--muted)"><i class="fa-solid {{ $article->categoryIcon() }}"></i> {{ $article->categoryLabel() }}</div>
                        <div style="font-size:14.5px;font-weight:600;color:var(--text);margin-top:2px">{{ $article->title }}</div>
                        <div style="font-size:12.5px;color:var(--sub);margin-top:3px;line-height:1.6">{{ $article->excerpt($term) }}</div>
                    </a>
                @empty
                    <div class="empty-state">
                        <div class="empty-icon"><i class="fa-solid fa-circle-question"></i></div>
                        <div style="margin-top:10px">Tidak ada panduan yang cocok. Coba kata lain, atau hubungi admin LPPM.</div>
                    </div>
                @endforelse
            </div>
        </div>
    @else
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,340px),1fr));gap:16px" class="animate-fadeUp d1">
            @forelse ($grouped as $key => $articles)
                <div class="card" wire:key="category-{{ $key }}">
                    <div class="card-header">
                        <div class="card-title"><i class="fa-solid {{ App\Models\HelpArticle::CATEGORIES[$key][1] ?? 'fa-book' }} a-text"></i>{{ App\Models\HelpArticle::CATEGORIES[$key][0] ?? 'Lainnya' }}</div>
                        <span class="badge badge-gray">{{ $articles->count() }}</span>
                    </div>
                    <div style="padding:6px 0">
                        @foreach ($articles as $article)
                            <a href="{{ route('help.show', $article) }}" wire:navigate class="help-link">
                                <i class="fa-regular fa-file-lines" style="color:var(--muted);margin-top:3px"></i>
                                <span class="min-w-0">
                                    <span style="display:block;font-size:13px;font-weight:600;color:var(--text)">{{ $article->title }}</span>
                                    @if ($article->summary)
                                        <span style="display:block;font-size:12px;color:var(--muted);margin-top:1px">{{ Str::limit($article->summary, 110) }}</span>
                                    @endif
                                    @if ($canManage && $article->audience)
                                        <span class="badge badge-gray" style="font-size:10px;margin-top:4px">Untuk: {{ $article->audienceLabel() }}</span>
                                    @endif
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="card" style="grid-column:1/-1">
                    <div class="empty-state">
                        <div class="empty-icon"><i class="fa-solid fa-book-open"></i></div>
                        <div style="margin-top:10px">Belum ada panduan yang diterbitkan.</div>
                    </div>
                </div>
            @endforelse
        </div>
    @endif
</div>
