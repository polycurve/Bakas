@extends('layouts.app')

@section('title', $title)

@section('content')
    <h1>{{ $title }}</h1>

    @if (request()->routeIs('changes.queues.vpaa'))
        <p class="note">Timely requests accepted within the two-week intake window remain processable after the cutoff; no separate decision deadline is invented.</p>
    @endif

    @if (auth()->user()->role_code === 'PROGRAM_HEAD')
        <p class="note queue-context" data-privacy-mask-note><x-icon name="shield-check" :size="16" />Student names and numbers are masked in Program Head views for privacy.</p>
    @endif

    @if ($requests->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="inbox" :size="24" /></span>
            <div>
                <p class="empty-title">No requests in this queue.</p>
                <p class="note">Requests in your scope will appear here when they are ready for review.</p>
            </div>
        </div>
    @else
        <p class="note queue-context"><x-icon name="list-checks" :size="16" />Only requests in your scope are listed. Unassigned approver rows stay visible but cannot be reviewed until an approver is assigned.</p>
        @include('partials.timezone-note')
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Request</th>
                    <th scope="col">Student</th>
                    <th scope="col">Subject/Section</th>
                    <th scope="col">Route</th>
                    <th scope="col">Status</th>
                    <th scope="col">Requested</th>
                    <th scope="col" class="col-num">Old → Proposed</th>
                    <th scope="col" class="actions-col">Review</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $r)
                    <tr>
                        <td class="col-nowrap">@if ($r->unassigned_approver)#{{ $r->change_request_id }}@else<a class="table-row-link" href="{{ route('changes.show', $r->change_request_id) }}">#{{ $r->change_request_id }}</a>@endif</td>
                        <td>{{ $r->student_name }} ({{ $r->student_number ?? '—' }})</td>
                        <td class="col-nowrap">{{ $r->subject_code }} {{ $r->section_code }}: {{ $r->term_code }}</td>
                        <td><x-status-badge kind="route" :value="$r->route_type" /></td>
                        <td><x-status-badge kind="change_status" :value="$r->request_status" /></td>
                        <td class="col-nowrap"><x-human-date :value="$r->requested_at_utc" :relative="true" /></td>
                        <td class="col-num">
                            <x-status-badge kind="mark_type" :value="$r->old_mark_type" /> {{ $r->old_grade !== null ? \App\Support\Ui\NumberFormat::grade($r->old_grade) : \App\Support\Ui\NumberFormat::normalizedPercent($r->old_percentage_normalized) }} →
                            <x-status-badge kind="mark_type" :value="$r->proposed_mark_type" /> {{ $r->proposed_grade !== null ? \App\Support\Ui\NumberFormat::grade($r->proposed_grade) : \App\Support\Ui\NumberFormat::normalizedPercent($r->proposed_percentage_normalized) }}
                        </td>
                        <td class="actions-cell">
                            @if ($r->unassigned_approver)
                                <x-status-badge kind="approver_assignment" value="UNASSIGNED" />
                                <p class="note">The Registrar (Sections) or an Administrator must assign a {{ $r->approver_role_label }} before this request can be reviewed.</p>
                            @else
                                <x-row-actions>
                                    <a class="row-menu-item" href="{{ route('changes.show', $r->change_request_id) }}"><x-icon name="file-search" :size="16" />Review request</a>
                                </x-row-actions>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        <p class="note">Open a request to review its details and approval history before recording a decision.</p>
    @endif
@endsection
