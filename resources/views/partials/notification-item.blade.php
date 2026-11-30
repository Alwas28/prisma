@php
    $data = $notification->data;
    $tone = in_array($data['tone'] ?? '', ['accent', 'green', 'red', 'amber', 'blue', 'gray'], true) ? $data['tone'] : 'accent';
    $icon = preg_match('/^fa-[a-z0-9-]+$/', $data['icon'] ?? '') ? $data['icon'] : 'fa-bell';
@endphp
<button type="button" wire:key="notification-{{ $notification->id }}" wire:click="open('{{ $notification->id }}')"
    class="notif-item {{ $notification->read_at ? '' : 'is-unread' }}">
    <span class="notif-icon tone-{{ $tone }}"><i class="fa-solid {{ $icon }}"></i></span>
    <span class="min-w-0" style="flex:1">
        <span style="display:block;font-size:13px;font-weight:{{ $notification->read_at ? 600 : 700 }};color:var(--text)">{{ $data['title'] ?? 'Notifikasi' }}</span>
        <span style="display:block;font-size:12.5px;color:var(--sub);margin-top:2px;{{ ($compact ?? false) ? 'display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden' : '' }}">{{ $data['message'] ?? '' }}</span>
        <span style="display:block;font-size:11px;color:var(--muted);margin-top:4px" title="{{ $notification->created_at->translatedFormat('d M Y H:i') }}">{{ $notification->created_at->diffForHumans() }}</span>
    </span>
    @unless ($notification->read_at)
        <span class="notif-dot" aria-label="Belum dibaca"></span>
    @endunless
</button>
