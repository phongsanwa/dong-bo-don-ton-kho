<nav class="pagination" aria-label="Phân trang">
    <span>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} trong {{ $paginator->total() }}</span>
    @if ($paginator->hasPages())
        @if (! $paginator->onFirstPage()) <a href="{{ $paginator->previousPageUrl() }}" rel="prev">Trước</a> @endif
        <span>Trang {{ $paginator->currentPage() }}/{{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages()) <a href="{{ $paginator->nextPageUrl() }}" rel="next">Sau</a> @endif
    @endif
</nav>
