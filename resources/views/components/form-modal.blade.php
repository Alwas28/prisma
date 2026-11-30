@props(['model', 'title', 'subtitle' => null, 'icon' => null, 'maxWidth' => '560px'])

{{-- Modal yang dibuka/ditutup lewat properti boolean Livewire, mis. <x-form-modal model="showForm"> --}}
<div x-data="{ open: $wire.entangle('{{ $model }}') }" x-show="open" x-cloak
    x-transition.opacity.duration.150ms class="modal-backdrop" @keydown.escape.window="open = false">
    <div class="modal-box" style="max-width:{{ $maxWidth }}" @click.outside="open = false"
        x-show="open" x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">
        <div class="modal-head">
            <div style="display:flex;align-items:center;gap:12px;min-width:0">
                @if ($icon)
                    <div class="a-bg-lt a-text" style="width:36px;height:36px;border-radius:10px;display:grid;place-items:center;flex-shrink:0">
                        <i class="fa-solid {{ $icon }}"></i>
                    </div>
                @endif
                <div class="min-w-0">
                    <div style="font-size:16px;font-weight:700">{{ $title }}</div>
                    @if ($subtitle)
                        <div style="font-size:12px;color:var(--muted);margin-top:1px">{{ $subtitle }}</div>
                    @endif
                </div>
            </div>
            <button type="button" class="icon-btn" style="width:32px;height:32px;font-size:13px" @click="open = false" title="Tutup">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        {{ $slot }}
    </div>
</div>
