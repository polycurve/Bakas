<section class="panel">
    <h2>Corrections and grade slips</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-value">{{ $data['approved_count'] }}</span>
            <span class="stat-label">Approved corrections awaiting application</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['valid_slip_count'] }}</span>
            <span class="stat-label">Valid grade slips</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['superseded_slip_count'] }}</span>
            <span class="stat-label">Superseded grade slips</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['revoked_slip_count'] }}</span>
            <span class="stat-label">Revoked grade slips</span>
        </li>
    </ul>

    @if ($data['approved_count'] === 0)
        <p>No approved corrections are waiting to be applied.</p>
    @else
        <p><a href="{{ route('registrar.changes.approved') }}">Open approved corrections for application</a></p>
    @endif

    @if ($data['valid_slip_count'] + $data['superseded_slip_count'] + $data['revoked_slip_count'] === 0)
        <p>No grade slips have been issued yet.</p>
    @endif

    <p class="note">
        <a href="{{ route('registrar.slips.index') }}">Grade slips</a>
        · <a href="{{ route('registrar.ledger.verify') }}">Ledger verification</a> (latest recorded ledger sequence: {{ $data['ledger_sequence'] }})
        · <a href="{{ route('registrar.deadlines.index') }}">Deadlines and INC tracker</a>
    </p>
</section>
