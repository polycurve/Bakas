<section class="panel">
    <h2>Ledger and security audit</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-value">{{ $data['audit_event_count'] }}</span>
            <span class="stat-label">Recorded audit events</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['ledger_event_count'] }}</span>
            <span class="stat-label">Recorded ledger events</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['ledger_sequence'] }}</span>
            <span class="stat-label">Latest ledger sequence</span>
        </li>
    </ul>

    @if ($data['audit_event_count'] === 0)
        <p>No audit events have been recorded yet.</p>
    @endif

    @if ($data['ledger_event_count'] === 0)
        <p>No ledger events have been recorded yet.</p>
    @endif

    <p class="note">
        <a href="{{ route('auditor.security-events') }}">Security events</a>
        · <a href="{{ route('auditor.ledger.verify') }}">Ledger verification</a>
    </p>
</section>
