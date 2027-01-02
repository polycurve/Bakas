<section class="search-results panel" data-search-results aria-labelledby="search-results-heading">
    <div class="search-results-head">
        <h2 id="search-results-heading">Search results</h2>
        <a class="search-clear" href="{{ route('dashboard') }}" data-no-loading><x-icon name="x" :size="16" />Clear search</a>
    </div>

    <p class="note search-count" data-search-result-count role="status" aria-live="polite">
        @if ($search['total'] === 0)
            0 results found.
        @else
            {{ $search['total'] }} {{ $search['total'] === 1 ? 'result' : 'results' }} found.
        @endif
    </p>

    @if ($search['total'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="search-x" :size="24" /></span>
            <div>
                <p class="empty-title">No matching sections, subjects, or students in your scope.</p>
                <p class="note">Try a different code or student number, or browse the navigation.</p>
            </div>
        </div>
    @else
        <p class="note">Showing record matches your role may already view. No grade values are included.</p>

        <div class="search-groups">
            @if (count($search['groups']['sections']) > 0)
                <div class="search-group">
                    <h3><x-icon name="layers" :size="16" />Sections</h3>
                    <ul class="search-list">
                        @foreach ($search['groups']['sections'] as $result)
                            <li>
                                <a href="{{ $result['url'] }}">
                                    <x-icon name="chevron-right" :size="16" />
                                    <span class="search-result-body">
                                        <span class="search-label">{{ $result['label'] }}</span>
                                        <span class="search-context">{{ $result['context'] }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (count($search['groups']['subjects']) > 0)
                <div class="search-group">
                    <h3><x-icon name="book-open" :size="16" />Subjects</h3>
                    <ul class="search-list">
                        @foreach ($search['groups']['subjects'] as $result)
                            <li>
                                <a href="{{ $result['url'] }}">
                                    <x-icon name="chevron-right" :size="16" />
                                    <span class="search-result-body">
                                        <span class="search-label">{{ $result['label'] }}</span>
                                        <span class="search-context">{{ $result['context'] }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (count($search['groups']['students']) > 0)
                <div class="search-group">
                    <h3><x-icon name="graduation-cap" :size="16" />Students</h3>
                    @if (auth()->user()?->role_code === 'PROGRAM_HEAD')
                        <p class="note" data-privacy-mask-note>Student names and numbers are masked in Program Head views for privacy.</p>
                    @endif
                    <ul class="search-list">
                        @foreach ($search['groups']['students'] as $result)
                            <li>
                                <a href="{{ $result['url'] }}">
                                    <x-icon name="chevron-right" :size="16" />
                                    <span class="search-result-body">
                                        <span class="search-label">{{ $result['label'] }}</span>
                                        <span class="search-context">{{ $result['context'] }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endif
</section>
