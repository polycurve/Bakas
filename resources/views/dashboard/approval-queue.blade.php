<section class="panel">
    <h2>{{ $heading }}</h2>

    @if ($pendingCount === 0)
        <p>{{ $emptyMessage }}</p>
    @else
        <p>{{ $pendingLabel }}: <strong>{{ $pendingCount }}</strong>.</p>

        <table>
            <thead>
                <tr>
                    <th scope="col">Request</th>
                    <th scope="col">Student</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Section</th>
                    <th scope="col">Term</th>
                    <th scope="col">Requested (UTC)</th>
                    <th scope="col">Review</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $changeRequest)
                    <tr>
                        <td>#{{ $changeRequest->change_request_id }}</td>
                        <td>{{ $changeRequest->student_name }} ({{ $changeRequest->student_number ?? '—' }})</td>
                        <td>{{ $changeRequest->subject_code }}</td>
                        <td>{{ $changeRequest->section_code }}</td>
                        <td>{{ $changeRequest->term_code }}</td>
                        <td>{{ $changeRequest->requested_at_utc }}</td>
                        <td>
                            @if ($changeRequest->unassigned_approver ?? false)
                                <x-status-badge kind="approver_assignment" value="UNASSIGNED" />
                                <span class="note">The Registrar (Sections) or an Administrator must assign a {{ $changeRequest->approver_role_label ?? 'approver' }}.</span>
                            @else
                                <a href="{{ route('changes.show', $changeRequest->change_request_id) }}">Review request</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($pendingCount > count($requests))
            <p class="note">Showing the {{ count($requests) }} oldest pending requests.</p>
        @endif
    @endif

    <p class="note"><a href="{{ route($queueRoute) }}">{{ $queueLinkLabel }}</a></p>
</section>
