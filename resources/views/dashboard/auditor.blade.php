<section class="panel" aria-labelledby="auditor-work-heading">
    <h2 id="auditor-work-heading">Ledger and security audit</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="activity" :size="20" /></span>
            <span class="stat-value">{{ $data['audit_event_count'] }}</span>
            <span class="stat-label">Recorded audit events</span>
            <span class="stat-context">Read-only audit trail entries</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="scale" :size="20" /></span>
            <span class="stat-value">{{ $data['ledger_event_count'] }}</span>
            <span class="stat-label">Recorded ledger events</span>
            <span class="stat-context">Hash-chained grade events</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="layers" :size="20" /></span>
            <span class="stat-value">{{ $data['ledger_sequence'] }}</span>
            <span class="stat-label">Latest ledger sequence</span>
            <span class="stat-context">Current ledger head position</span>
        </li>
    </ul>

    <div class="dash-actions">
        <a class="btn-primary" data-primary-action href="{{ route('auditor.security-events') }}"><x-icon name="shield-alert" :size="16" />Security events</a>
        <a class="btn-secondary" href="{{ route('auditor.ledger.verify') }}"><x-icon name="scale" :size="16" />Ledger verification</a>
    </div>

    @if ($data['audit_event_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="activity" :size="24" /></span>
            <div>
                <p class="empty-title">No audit events have been recorded yet.</p>
                <p class="note">Security and account activity will appear here once recorded.</p>
            </div>
        </div>
    @endif

    @if ($data['ledger_event_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="scale" :size="24" /></span>
            <div>
                <p class="empty-title">No ledger events have been recorded yet.</p>
                <p class="note">Submitted grade sheets append sealed ledger events.</p>
            </div>
        </div>
    @endif

    @if (count($data['recent_events']) > 0)
        <h3 class="recent-heading">Recent audit activity</h3>
        @include('partials.timezone-note')
        <ul class="recent-list">
            @foreach ($data['recent_events'] as $event)
                <li>
                    <x-icon name="activity" :size="16" />
                    <span><strong>{{ $event->event_name }}</strong></span>
                    <x-status-badge kind="audit_category" :value="$event->event_category" />
                    <x-status-badge kind="audit_result" :value="$event->result" />
                    <span class="recent-time"><x-human-date :value="$event->occurred_at_utc" :relative="true" /></span>
                </li>
            @endforeach
        </ul>
    @endif
</section>
