<?php

use App\Models\HelpArticle;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Satu artikel Panduan Penggunaan beserta artikel lain di kategori yang sama.
 */
new #[Layout('layouts.app', ['header' => 'Panduan Penggunaan', 'subtitle' => 'Petunjuk & bantuan'])] class extends Component
{
    public HelpArticle $article;

    public function mount(HelpArticle $article): void
    {
        abort_unless($article->isVisibleTo(Auth::user()), 404);
        $this->article = $article;
    }

    public function rendering($view): void
    {
        $view->title($this->article->title);
    }

    public function with(): array
    {
        $user = Auth::user();

        return [
            'related' => HelpArticle::query()
                ->where('category', $this->article->category)
                ->whereKeyNot($this->article->id)
                ->when($user->can('manage-help'), fn ($query) => $query->where('is_published', true), fn ($query) => $query->visibleTo($user))
                ->orderBy('sort_order')
                ->orderBy('title')
                ->get(['id', 'title', 'slug']),
            'canManage' => $user->can('manage-help'),
        ];
    }
}; ?>

<div style="display:grid;grid-template-columns:minmax(0,1fr);gap:20px" class="help-layout">
    <article class="card animate-fadeUp">
        <div class="card-body" style="padding:24px 28px">
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;font-size:12.5px">
                <div style="color:var(--muted)">
                    <a href="{{ route('help.index') }}" wire:navigate class="link">Panduan</a>
                    <i class="fa-solid fa-chevron-right" style="font-size:9px;margin:0 6px"></i>
                    <a href="{{ route('help.index', ['kategori' => $article->category]) }}" wire:navigate class="link">{{ $article->categoryLabel() }}</a>
                </div>
                @if ($canManage)
                    <div style="display:flex;gap:6px;align-items:center">
                        @unless ($article->is_published)
                            <span class="badge badge-gray">Draf</span>
                        @endunless
                        <a href="{{ route('help.manage', ['ubah' => $article->id]) }}" wire:navigate class="btn btn-secondary" style="padding:6px 12px;font-size:12px"><i class="fa-solid fa-pen"></i>Ubah</a>
                    </div>
                @endif
            </div>

            <h1 class="font-display" style="font-size:24px;font-weight:700;margin-top:12px;line-height:1.25">{{ $article->title }}</h1>
            @if ($article->summary)
                <p style="font-size:14px;color:var(--sub);margin-top:8px;line-height:1.6">{{ $article->summary }}</p>
            @endif
            <div style="font-size:11.5px;color:var(--muted);margin-top:8px">
                Diperbarui {{ $article->updated_at->translatedFormat('d F Y') }}
                @if ($article->audience) · Untuk: {{ $article->audienceLabel() }} @endif
            </div>

            <div class="help-prose" style="margin-top:20px;border-top:1px solid var(--border);padding-top:18px">
                {{ $article->bodyHtml() }}
            </div>
        </div>
    </article>

    <aside class="flex flex-col gap-4 animate-fadeUp d1">
        @if ($related->isNotEmpty())
            <div class="card">
                <div class="card-header"><div class="card-title"><i class="fa-solid {{ $article->categoryIcon() }} a-text"></i>{{ $article->categoryLabel() }}</div></div>
                <div style="padding:6px 0">
                    @foreach ($related as $item)
                        <a href="{{ route('help.show', $item) }}" wire:navigate class="help-link"><i class="fa-regular fa-file-lines" style="color:var(--muted);margin-top:3px"></i><span style="font-size:13px;color:var(--text)">{{ $item->title }}</span></a>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="card card-body" style="font-size:12.5px;color:var(--sub)">
            <div style="font-weight:600;color:var(--text);margin-bottom:4px"><i class="fa-solid fa-headset a-text"></i> Masih butuh bantuan?</div>
            Hubungi admin LPPM{{ App\Models\Setting::get('contact') ? ' di '.App\Models\Setting::get('contact') : '' }}.
        </div>
    </aside>
</div>
