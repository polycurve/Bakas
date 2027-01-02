<section class="panel" aria-labelledby="registrar-work-heading">
    <h2 id="registrar-work-heading">Corrections and grade slips</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="file-check-2" :size="20" /></span>
            <span class="stat-value">{{ $data['approved_count'] }}</span>
            <span class="stat-label">Approved corrections awaiting application</span>
            <span class="stat-context">Ready for Registrar application</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="scroll-text" :size="20" /></span>
            <span class="stat-value">{{ $data['valid_slip_count'] }}</span>
            <span class="stat-label">Valid grade slips</span>
            <span class="stat-context">Currently verifiable slips</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="clock" :size="20" /></span>
            <span class="stat-value">{{ $data['superseded_slip_count'] }}</span>
            <span class="stat-label">Superseded grade slips</span>
            <span class="stat-context">Replaced by a newer version</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="ban" :size="20" /></span>
            <span class="stat-value">{{ $data['revoked_slip_count'] }}</span>
            <span class="stat-label">Revoked grade slips</span>
            <span class="stat-context">Revoked slips no longer valid</span>
        </li>
    </ul>

    <div class="dash-actions">
        @if ($data['approved_count'] > 0)
            <a class="btn-primary" data-primary-action href="{{ route('registrar.changes.approved') }}"><x-icon name="file-check-2" :size="16" />Open approved corrections for application</a>
            <a class="btn-secondary" href="{{ route('registrar.slips.index') }}"><x-icon name="scroll-text" :size="16" />Grade slips</a>
        @else
            <a class="btn-primary" data-primary-action href="{{ route('registrar.slips.index') }}"><x-icon name="scroll-text" :size="16" />Open grade slips</a>
        @endif
        <a class="btn-secondary" href="{{ route('registrar.ledger.verify') }}"><x-icon name="scale" :size="16" />Ledger verification</a>
        <a class="btn-secondary" href="{{ route('registrar.deadlines.index') }}"><x-icon name="calendar-clock" :size="16" />Deadlines and INC tracker</a>
    </div>

    @if ($data['approved_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="file-check-2" :size="24" /></span>
            <div>
                <p class="empty-title">No approved corrections are waiting to be applied.</p>
                <p class="note">Fully approved corrections will appear here for Registrar application.</p>
            </div>
        </div>
    @endif

    @if ($data['valid_slip_count'] + $data['superseded_slip_count'] + $data['revoked_slip_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="scroll-text" :size="24" /></span>
            <div>
                <p class="empty-title">No grade slips have been issued yet.</p>
                <p class="note">Issue a term grade slip from the Grade slips page.</p>
            </div>
        </div>
    @elseif (count($data['recent_slips']) > 0)
        <h3 class="recent-heading">Recent grade slips</h3>
        @include('partials.timezone-note')
        <ul class="recent-list">
            @foreach ($data['recent_slips'] as $slip)
                <li>
                    <x-icon name="scroll-text" :size="16" />
                    <span><strong>{{ $slip->student_name }}</strong> · {{ $slip->term_code }} v{{ $slip->version_no }}</span>
                    <x-status-badge kind="slip_status" :value="$slip->slip_status" />
                    <span class="recent-time"><x-human-date :value="$slip->issued_at_utc" :relative="true" /></span>
                </li>
            @endforeach
        </ul>
    @endif

    <p class="note">Ledger verification: latest recorded ledger sequence: {{ $data['ledger_sequence'] }}</p>
</section>
