@if($page->hasPages())
<nav class="d-flex align-items-center gap-2 mt-3" aria-label="Pages">
    @if($page->previousPageUrl())<a class="btn btn-sm btn-light" href="{{ $page->previousPageUrl() }}" rel="prev">Previous</a>@endif
    <span class="text-muted small">Page {{ $page->currentPage() }} of {{ $page->lastPage() }}</span>
    @if($page->nextPageUrl())<a class="btn btn-sm btn-light" href="{{ $page->nextPageUrl() }}" rel="next">Next</a>@endif
</nav>
@endif
