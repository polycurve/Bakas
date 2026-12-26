@extends('layouts.app')

@section('title', $title)

@section('content')
    <h1>{{ $title }}</h1>

    @if (request()->routeIs('changes.queues.vpaa'))
        <p class="note">Timely requests accepted within the two-week intake window remain processable after the cutoff; no separate decision deadline is invented.</p>
    @endif

    @if ($requests->isEmpty())
        <p>No requests in this queue.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Request</th>
                    <th scope="col">Student</th>
                    <th scope="col">Subject/Section</th>
                    <th scope="col">Route</th>
                    <th scope="col">Status</th>
                    <th scope="col">Requested (UTC)</th>
                    <th scope="col">Old → Proposed</th>
                    <th scope="col">Review</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $r)
                    <tr>
                        <td>#{{ $r->change_request_id }}</td>
                        <td>{{ $r->student_name }} ({{ $r->student_number ?? '—' }})</td>
                        <td>{{ $r->subject_code }} {{ $r->section_code }} — {{ $r->term_code }}</td>
                        <td><x-status-badge kind="route" :value="$r->route_type" /></td>
                        <td><x-status-badge kind="change_status" :value="$r->request_status" /></td>
                        <td>{{ $r->requested_at_utc }}</td>
                        <td>
                            <x-status-badge kind="mark_type" :value="$r->old_mark_type" /> {{ $r->old_grade ?? $r->old_percentage_normalized ?? '' }} →
                            <x-status-badge kind="mark_type" :value="$r->proposed_mark_type" /> {{ $r->proposed_grade ?? $r->proposed_percentage_normalized ?? '' }}
                        </td>
                        <td>
                            @if ($r->unassigned_approver)
                                <x-status-badge kind="approver_assignment" value="UNASSIGNED" />
                                <p class="note">The Registrar (Sections) or an Administrator must assign a {{ $r->approver_role_label }} before this request can be reviewed.</p>
                            @else
                                <a href="{{ route('changes.show', $r->change_request_id) }}">Review request</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="note">Open a request to review its details and approval history before recording a decision.</p>
    @endif
@endsection
