@php($tableToolsId = uniqid('t'))
<div class="table-tools" data-table-tools>
    <label class="sr-only" for="table-filter-{{ $tableToolsId }}">Filter visible rows</label>
    <input id="table-filter-{{ $tableToolsId }}" type="search" data-table-filter placeholder="Filter visible rows…" autocomplete="off">
    <button type="button" data-table-density aria-pressed="false"><x-icon name="rows-3" :size="16" />Compact density</button>
    <label class="sr-only" for="table-size-{{ $tableToolsId }}">Rows to show on this page</label>
    <select id="table-size-{{ $tableToolsId }}" data-table-page-size>
        <option value="10">Show 10 rows</option>
        <option value="20" selected>Show 20 rows</option>
        <option value="50">Show 50 rows</option>
        <option value="0">Show all on this page</option>
    </select>
    <span class="note" data-table-count role="status" aria-live="polite">Rows on this page</span>
</div>
