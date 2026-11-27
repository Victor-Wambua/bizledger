@if ($paginator->hasPages())
<nav class="pager" aria-label="Pagination">
 @if($paginator->onFirstPage())<span aria-disabled="true">‹ Newer</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Newer</a>@endif
 <span class="active" aria-current="page">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
 @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">Older ›</a>@else<span aria-disabled="true">Older ›</span>@endif
</nav>
@endif
