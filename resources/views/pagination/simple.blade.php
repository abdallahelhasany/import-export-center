@if ($paginator->hasPages())
    <div class="pager">
        <span class="num">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} &middot; {{ number_format($paginator->total()) }} total</span>
        <span class="actions">
            @if ($paginator->onFirstPage())
                <span class="btn quiet sm" aria-disabled="true">Previous</span>
            @else
                <a class="btn secondary sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
            @endif
            @if ($paginator->hasMorePages())
                <a class="btn secondary sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
            @else
                <span class="btn quiet sm" aria-disabled="true">Next</span>
            @endif
        </span>
    </div>
@endif
