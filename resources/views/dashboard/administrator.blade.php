<section class="panel">
    <h2>Accounts and security</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-value">{{ $data['active_account_count'] }}</span>
            <span class="stat-label">Active accounts</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['inactive_account_count'] }}</span>
            <span class="stat-label">Inactive accounts</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['pending_first_login_count'] }}</span>
            <span class="stat-label">Awaiting first-login password change</span>
        </li>
        <li class="stat-card">
            <span class="stat-value">{{ $data['staff_without_totp_count'] }}</span>
            <span class="stat-label">Active staff without confirmed two-factor</span>
        </li>
    </ul>

    @if ($data['pending_first_login_count'] === 0)
        <p>No active accounts are pending a first-login password change.</p>
    @endif

    @if ($data['staff_without_totp_count'] === 0)
        <p>Every active staff account has confirmed two-factor authentication.</p>
    @endif

    <p class="note">
        <a href="{{ route('admin.users.index') }}">Open user accounts</a>
        · <a href="{{ route('profile.security') }}">Account security</a>
    </p>
</section>
