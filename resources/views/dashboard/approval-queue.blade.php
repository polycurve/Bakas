<section class="panel" aria-labelledby="approval-queue-heading">
    <h2 id="approval-queue-heading">{{ $heading }}</h2>

    @if (! empty($privacyNote))
        <p class="note queue-context" data-privacy-mask-note><x-icon name="shield-check" :size="16" />{{ $privacyNote }}</p>
    @endif

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="list-checks" :size="20" /></span>
            <span class="stat-value">{{ $pendingCount }}</span>
            <span class="stat-label">{{ $pendingLabel }}</span>
            <span class="stat-context">Requests awaiting a decision in your scope</span>
        </li>
    </ul>

    @if ($pendingCount === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="inbox" :size="24" /></span>
            <div>
                <p class="empty-title">{{ $emptyMessage }}</p>
                <p class="note">New requests in your scope will appear here when they are ready for your review.</p>
            </div>
        </div>
        <div class="dash-actions">
            <a class="btn-primary" data-primary-action href="{{ route($queueRoute) }}"><x-icon name="list-checks" :size="16" />{{ $queueLinkLabel }}</a>
        </div>
    @else
        <div class="dash-actions">
            <a class="btn-primary" data-primary-action href="{{ route($queueRoute) }}"><x-icon name="list-checks" :size="16" />{{ $queueLinkLabel }}</a>
        </div>

        @include('partials.timezone-note')
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Request</th>
                    <th scope="col">Student</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Section</th>
                    <th scope="col">Term</th>
                    <th scope="col">Requested</th>
                    <th scope="col" class="actions-col">Review</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $changeRequest)
                    <tr>
                        <td class="col-nowrap">#{{ $changeRequest->change_request_id }}</td>
                        <td>{{ $changeRequest->student_name }} ({{ $changeRequest->student_number ?? '—' }})</td>
                        <td class="col-nowrap">{{ $changeRequest->subject_code }}</td>
                        <td class="col-nowrap">{{ $changeRequest->section_code }}</td>
                        <td class="col-nowrap">{{ $changeRequest->term_code }}</td>
                        <td class="col-nowrap"><x-human-date :value="$changeRequest->requested_at_utc" :relative="true" /></td>
                        <td class="actions-cell">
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
        </div>

        @if ($pendingCount > count($requests))
            <p class="note">Showing the {{ count($requests) }} oldest pending requests.</p>
        @endif
    @endif
</section>
