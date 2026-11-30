{{-- Satu publikasi di portal publik. Variabel: $record (ResearchRecord, relasi user dimuat), $showOwner (bool, bawaan true) --}}
<div class="pub-pub-item">
    <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
        <span style="font-size:11.5px;color:var(--muted)"><i class="fa-solid {{ $record->type->icon() }}"></i> {{ $record->type->label() }}{{ $record->year ? ' · '.$record->year : '' }}</span>
        @if ($record->quartile)
            <span class="badge badge-accent" title="Terindeks Scopus (Scimago)">Scopus {{ $record->quartile }}</span>
        @endif
        @if ($record->sinta_rank)
            <span class="badge badge-blue">SINTA {{ $record->sinta_rank }}</span>
        @endif
        @if ($record->isVerified())
            <span class="badge badge-green" title="Diperiksa LPPM"><i class="fa-solid fa-circle-check"></i>Terverifikasi</span>
        @endif
    </div>
    <div style="font-size:14px;font-weight:600;line-height:1.45">
        @if ($record->link())
            <a href="{{ $record->link() }}" target="_blank" rel="noopener nofollow" style="color:var(--text);text-decoration:none" class="hover:underline">{{ $record->title }}</a>
        @else
            {{ $record->title }}
        @endif
    </div>
    <div style="font-size:12.5px;color:var(--sub);margin-top:3px">
        {{ collect([$record->venue, $record->citations ? $record->citations.' sitasi' : null, $record->doi ? 'DOI '.$record->doi : null])->filter()->implode(' · ') }}
    </div>
    @if ($showOwner ?? true)
        <a href="{{ route('directory.profile', $record->user) }}" wire:navigate class="link" style="font-size:12.5px;display:inline-flex;align-items:center;gap:6px;margin-top:6px">
            <i class="fa-solid fa-user-graduate" style="font-size:11px"></i>{{ $record->user->name }}
        </a>
    @elseif ($record->authors)
        <div style="font-size:12px;color:var(--muted);margin-top:4px">{{ Str::limit($record->authors, 180) }}</div>
    @endif
</div>
