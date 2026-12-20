@props(['paginator', 'live' => false])
@if($paginator->hasPages())
    <nav class="pagination abm-compact-pager" aria-label="Navigasi halaman">
        @if($paginator->onFirstPage())
            <span aria-disabled="true">Sebelumnya</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" @if($live) data-reference-page @endif>Sebelumnya</a>
        @endif
        <span>Halaman {{ $paginator->currentPage() }} daripada {{ $paginator->lastPage() }}</span>
        @if($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" @if($live) data-reference-page @endif>Seterusnya</a>
        @else
            <span aria-disabled="true">Seterusnya</span>
        @endif
    </nav>
@endif
