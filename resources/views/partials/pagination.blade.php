@if ($paginator->hasPages())
    <nav class="pager" aria-label="Navigasi halaman">
        <span class="pager-info">
            Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }} data
        </span>
        <div class="pager-links">
            <button type="button" class="pager-btn" wire:click="previousPage('{{ $paginator->getPageName() }}')" @disabled($paginator->onFirstPage()) title="Sebelumnya">
                <i class="fa-solid fa-chevron-left"></i>
            </button>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="pager-btn" style="cursor:default">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <button type="button" wire:key="page-{{ $page }}" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')"
                            @class(['pager-btn', 'active' => $page == $paginator->currentPage()])>{{ $page }}</button>
                    @endforeach
                @endif
            @endforeach
            <button type="button" class="pager-btn" wire:click="nextPage('{{ $paginator->getPageName() }}')" @disabled(! $paginator->hasMorePages()) title="Berikutnya">
                <i class="fa-solid fa-chevron-right"></i>
            </button>
        </div>
    </nav>
@endif
