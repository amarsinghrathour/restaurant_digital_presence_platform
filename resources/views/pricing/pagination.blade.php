@if ($records->hasPages())
    <nav class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-3" aria-label="{{ $paginationLabel }}">
        <span class="small text-body-secondary">Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>
        <div class="tableleaf-actions">
            @if ($records->previousPageUrl())
                <a class="btn btn-outline-secondary btn-sm" rel="prev" href="{{ $records->previousPageUrl() }}">Previous</a>
            @endif
            @if ($records->nextPageUrl())
                <a class="btn btn-outline-secondary btn-sm" rel="next" href="{{ $records->nextPageUrl() }}">Next</a>
            @endif
        </div>
    </nav>
@endif
