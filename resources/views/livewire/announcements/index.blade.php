<?php

use App\Models\Announcement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app', ['header' => 'Pengumuman', 'subtitle' => 'Informasi LPPM'])] #[Title('Pengumuman')] class extends Component
{
    use WithPagination;

    public function with(): array
    {
        return [
            'announcements' => Announcement::visibleTo(Auth::user())->with('author')->paginate(10),
            'canManage' => Gate::allows('manage-announcements'),
        ];
    }
}; ?>

<div class="flex flex-col gap-5" style="max-width:860px">
    @if ($canManage)
        <div class="animate-fadeUp" style="display:flex;justify-content:flex-end">
            <a href="{{ route('announcements.manage') }}" wire:navigate class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px">
                <i class="fa-solid fa-pen-to-square"></i>Kelola Pengumuman
            </a>
        </div>
    @endif

    @forelse ($announcements as $announcement)
        <article id="pengumuman-{{ $announcement->id }}" class="card animate-fadeUp" wire:key="public-announcement-{{ $announcement->id }}"
            style="{{ $announcement->is_pinned ? 'border-color:var(--ac)' : '' }}">
            <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                    @if ($announcement->is_pinned)
                        <span class="badge badge-accent"><i class="fa-solid fa-thumbtack" style="font-size:9px"></i>Disematkan</span>
                    @endif
                    <span style="font-size:11.5px;color:var(--muted)">
                        {{ $announcement->published_at->translatedFormat('d F Y, H:i') }} · {{ $announcement->author?->name ?? 'LPPM' }}
                        @if ($announcement->expires_at)
                            · berlaku s.d. {{ $announcement->expires_at->translatedFormat('d M Y') }}
                        @endif
                    </span>
                </div>
                <h2 style="font-size:16px;font-weight:700">{{ $announcement->title }}</h2>
                <div style="font-size:13.5px;color:var(--sub);line-height:1.65;overflow-wrap:anywhere">{{ $announcement->bodyHtml() }}</div>
            </div>
        </article>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-bullhorn"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada pengumuman</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">Pengumuman dari LPPM akan tampil di sini.</p>
            </div>
        </div>
    @endforelse

    {{ $announcements->links('partials.pagination') }}
</div>
