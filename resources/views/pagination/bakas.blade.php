@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="pagination">
        <p class="pagination-summary" role="status" aria-live="polite">
            Showing {{ $paginator->firstItem() ?? $paginator->count() }} to {{ $paginator->lastItem() ?? $paginator->count() }} of {{ $paginator->total() }} results
        </p>

        <ul class="pagination-list">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pagination-link pagination-link--disabled" aria-disabled="true"><x-icon name="chevron-left" :size="16" />Previous</span>
                @else
                    <a class="pagination-link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><x-icon name="chevron-left" :size="16" />Previous</a>
                @endif
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="pagination-link pagination-link--disabled" aria-disabled="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span class="pagination-link pagination-link--current" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="pagination-link" href="{{ $url }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a class="pagination-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next<x-icon name="chevron-right" :size="16" /></a>
                @else
                    <span class="pagination-link pagination-link--disabled" aria-disabled="true">Next<x-icon name="chevron-right" :size="16" /></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
