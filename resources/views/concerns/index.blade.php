@extends('layouts.app')

@section('title', 'Concerns · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Grade concerns</h1>
            <p class="page-subtitle">Student grade inquiries in your scope. Responses do not change grades; corrections use the grade-change workflow.</p>
        </div>
    </div>

    @if ($isMasked)
        <p class="note queue-context" data-privacy-mask-note><x-icon name="shield-check" :size="16" />Student names and numbers are masked in Program Head views for privacy.</p>
    @endif

    <form method="GET" action="{{ route('concerns.index') }}" class="table-tools" aria-label="Filter concerns by status">
        <label for="concern_status_filter" class="sr-only">Filter by status</label>
        <select id="concern_status_filter" name="status">
            <option value="ALL" @selected($statusFilter === 'ALL')>All statuses</option>
            <option value="OPEN" @selected($statusFilter === 'OPEN')>Open</option>
            <option value="IN_REVIEW" @selected($statusFilter === 'IN_REVIEW')>In review</option>
            <option value="RESOLVED" @selected($statusFilter === 'RESOLVED')>Resolved</option>
            <option value="CLOSED" @selected($statusFilter === 'CLOSED')>Closed</option>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        @if ($statusFilter !== 'ALL')
            <a href="{{ route('concerns.index') }}">Clear filter</a>
        @endif
    </form>

    @if ($tickets->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="message-square" :size="24" /></span>
            <div>
                <p class="empty-title">No concern tickets found.</p>
                <p class="note">Student inquiries in your scope will appear here once opened.</p>
            </div>
        </div>
    @else
        @include('partials.timezone-note')
        <div class="table-wrap">
            <table class="concerns-table" data-table-enhance>
                <thead>
                    <tr>
                        <th scope="col">Ticket</th>
                        <th scope="col">Student</th>
                        <th scope="col">Section</th>
                        <th scope="col">Category</th>
                        <th scope="col">Message</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-date">Opened</th>
                        <th scope="col" class="actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        @php
                            $subjectCode = (string) $ticket->subject_code;
                            $sectionCode = (string) $ticket->section_code;
                            $sectionLabel = preg_match('/^'.preg_quote($subjectCode, '/').'(?:[\s\-_\/]|$)/i', $sectionCode) === 1
                                ? $sectionCode
                                : $subjectCode.' '.$sectionCode;
                        @endphp
                        <tr>
                            <td class="col-nowrap" data-label="Ticket"><a class="table-row-link" href="{{ route('concerns.show', $ticket->ticket_id) }}">#{{ $ticket->ticket_id }}</a></td>
                            <td data-label="Student">
                                <span class="student-name">{{ $ticket->student_name }}</span>
                                <span class="student-number">{{ $ticket->student_number ?? '—' }}</span>
                            </td>
                            <td class="col-nowrap" data-label="Section">{{ $sectionLabel }} · {{ $ticket->term_code }}</td>
                            <td data-label="Category"><x-status-badge kind="concern_category" :value="$ticket->category" /></td>
                            <td class="col-title" data-label="Message" title="{{ $ticket->message }}">{{ $ticket->message }}</td>
                            <td data-label="Status"><x-status-badge kind="ticket_status" :value="$ticket->ticket_status" /></td>
                            <td class="col-date" data-label="Opened"><x-human-date :value="$ticket->opened_at_utc" :relative="true" /></td>
                            <td class="actions-cell" data-label="Actions">
                                <x-row-actions>
                                    <a class="row-menu-item" href="{{ route('concerns.show', $ticket->ticket_id) }}"><x-icon name="file-search" :size="16" />View concern</a>
                                </x-row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $tickets->links() }}
    @endif
@endsection
