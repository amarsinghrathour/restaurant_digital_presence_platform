@if ($records->hasPages())
    <nav class="pagination" aria-label="{{ $paginationLabel }}">
        @if ($records->previousPageUrl())
            <a rel="prev" href="{{ $records->previousPageUrl() }}">Previous</a>
        @endif
        <span>Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>
        @if ($records->nextPageUrl())
            <a rel="next" href="{{ $records->nextPageUrl() }}">Next</a>
        @endif
    </nav>
@endif
