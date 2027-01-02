<section class="panel" aria-labelledby="administrator-work-heading">
    <h2 id="administrator-work-heading">Accounts and security</h2>

    <ul class="stat-grid">
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="users" :size="20" /></span>
            <span class="stat-value">{{ $data['active_account_count'] }}</span>
            <span class="stat-label">Active accounts</span>
            <span class="stat-context">Signed-in eligible accounts</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="user-cog" :size="20" /></span>
            <span class="stat-value">{{ $data['inactive_account_count'] }}</span>
            <span class="stat-label">Inactive accounts</span>
            <span class="stat-context">Deactivated accounts</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="key-round" :size="20" /></span>
            <span class="stat-value">{{ $data['pending_first_login_count'] }}</span>
            <span class="stat-label">Awaiting first-login password change</span>
            <span class="stat-context">Temporary password still in use</span>
        </li>
        <li class="stat-card">
            <span class="stat-icon" aria-hidden="true"><x-icon name="shield-alert" :size="20" /></span>
            <span class="stat-value">{{ $data['staff_without_totp_count'] }}</span>
            <span class="stat-label">Active staff without confirmed two-factor</span>
            <span class="stat-context">Staff accounts needing MFA enrollment</span>
        </li>
    </ul>

    <div class="dash-actions">
        <a class="btn-primary" data-primary-action href="{{ route('admin.users.index') }}"><x-icon name="users" :size="16" />Open user accounts</a>
        <a class="btn-secondary" href="{{ route('admin.users.create') }}"><x-icon name="user-plus" :size="16" />Create account</a>
        <a class="btn-secondary" href="{{ route('profile.security') }}"><x-icon name="shield-check" :size="16" />Account security</a>
    </div>

    @if ($data['pending_first_login_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="circle-check" :size="24" /></span>
            <div>
                <p class="empty-title">No active accounts are pending a first-login password change.</p>
                <p class="note">Every active account has completed its first-login step.</p>
            </div>
        </div>
    @endif

    @if ($data['staff_without_totp_count'] === 0)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="shield-check" :size="24" /></span>
            <div>
                <p class="empty-title">Every active staff account has confirmed two-factor authentication.</p>
                <p class="note">No staff accounts are waiting to complete MFA enrollment.</p>
            </div>
        </div>
    @endif

    @if (count($data['attention_accounts']) > 0)
        <h3 class="recent-heading">Accounts needing attention</h3>
        <ul class="recent-list">
            @foreach ($data['attention_accounts'] as $account)
                <li>
                    <x-icon name="user-round" :size="16" />
                    <span><strong>{{ $account->display_name }}</strong> · {{ $account->email }}</span>
                    <x-status-badge kind="role" :value="$account->role_code" />
                    @if ($account->must_change_password)
                        <x-status-badge kind="password_change" value="REQUIRED" />
                    @endif
                    @if ($account->two_factor_confirmed_at === null && $account->role_code !== 'STUDENT')
                        <x-status-badge kind="active" value="INACTIVE" />
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
