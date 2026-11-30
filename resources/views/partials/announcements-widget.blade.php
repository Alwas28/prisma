{{-- Pengumuman terbaru untuk dashboard; $announcements: koleksi Announcement yang terlihat oleh pengguna. --}}
@if ($announcements->isNotEmpty())
    <div class="card animate-fadeUp d1">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-bullhorn a-text"></i>Pengumuman</div>
            <a href="{{ route('announcements.index') }}" wire:navigate class="link" style="font-size:12.5px">Lihat semua</a>
        </div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:14px">
            @foreach ($announcements as $announcement)
                <a href="{{ route('announcements.index') }}#pengumuman-{{ $announcement->id }}" wire:navigate style="display:flex;gap:12px;align-items:flex-start">
                    <span class="notif-icon tone-{{ $announcement->is_pinned ? 'accent' : 'gray' }}">
                        <i class="fa-solid {{ $announcement->is_pinned ? 'fa-thumbtack' : 'fa-bullhorn' }}"></i>
                    </span>
                    <span class="min-w-0">
                        <span style="display:block;font-size:13.5px;font-weight:700;color:var(--text)">{{ $announcement->title }}</span>
                        <span style="display:block;font-size:12.5px;color:var(--sub)">{{ Str::limit(preg_replace('/\s+/', ' ', $announcement->body), 160) }}</span>
                        <span style="display:block;font-size:11px;color:var(--muted);margin-top:2px">{{ $announcement->published_at->translatedFormat('d M Y') }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
@endif
