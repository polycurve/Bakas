@extends('layouts.app')

@section('title', 'Grade change request #'.$changeRequest->change_request_id)

@section('content')
    <h1>Grade change request #{{ $changeRequest->change_request_id }}</h1>

    <dl class="meta">
        <dt>Student</dt>
        <dd>{{ $studentName }} ({{ $studentNumber ?? '—' }})</dd>

        <dt>Subject/Section/Term</dt>
        <dd>{{ $subjectCode }} {{ $sectionCode }} — {{ $termCode }}</dd>

        <dt>Requested by</dt>
        <dd>{{ $requesterName }}</dd>

        <dt>Route</dt>
        <dd><x-status-badge kind="route" :value="$changeRequest->route_type" /></dd>

        <dt>Status</dt>
        <dd><x-status-badge kind="change_status" :value="$changeRequest->request_status" /></dd>

        <dt>Requested at (UTC)</dt>
        <dd>{{ $changeRequest->requested_at_utc }}</dd>

        <dt>Reason code</dt>
        <dd><x-status-badge kind="reason_code" :value="$changeRequest->reason_code" /></dd>

        <dt>Reason</dt>
        <dd>{{ $changeRequest->reason_text }}</dd>

        <dt>Evidence reference</dt>
        <dd>{{ $changeRequest->evidence_reference ?? '—' }}</dd>

        <dt>Old mark</dt>
        <dd><x-status-badge kind="mark_type" :value="$changeRequest->old_mark_type" /> {{ $changeRequest->old_percentage_normalized ?? '—' }} / grade {{ $changeRequest->old_grade ?? '—' }}</dd>

        <dt>Proposed mark</dt>
        <dd><x-status-badge kind="mark_type" :value="$changeRequest->proposed_mark_type" /> {{ $changeRequest->proposed_percentage_normalized ?? '—' }} / grade {{ $changeRequest->proposed_grade ?? '—' }}</dd>

        <dt>Applied at (UTC)</dt>
        <dd>{{ $changeRequest->applied_at_utc ?? '—' }}</dd>
    </dl>

    <h2>Approval history</h2>

    @if ($approvals->isEmpty())
        <p>No decisions recorded yet.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Step</th>
                    <th scope="col">Required role</th>
                    <th scope="col">Decision</th>
                    <th scope="col">Decided by</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Decided at (UTC)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($approvals as $approval)
                    <tr>
                        <td>{{ $approval->step_no }}</td>
                        <td><x-status-badge kind="role" :value="$approval->required_role_code" /></td>
                        <td><x-status-badge kind="decision" :value="$approval->decision" /></td>
                        <td>{{ $approval->decided_by_name }}</td>
                        <td>{{ $approval->decision_reason }}</td>
                        <td>{{ $approval->decided_at_utc }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p><a href="{{ route('dashboard') }}">Back to dashboard</a></p>
@endsection
