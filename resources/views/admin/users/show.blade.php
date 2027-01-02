@extends('layouts.app')

@section('title', 'User account · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $user->display_name }}</h1>
            <p class="page-subtitle">Account details, update and MFA reset for this user.</p>
        </div>
    </div>

    @include('partials.timezone-note')

    @if (! empty($temporaryPassword))
        <div role="status" class="temp-password-banner">
            <div>
                <p><strong>Temporary password (shown once):</strong></p>
                <p class="temp-password-row">
                    <span id="temporary-password"><code>{{ $temporaryPassword }}</code></span>
                    <button type="button" class="btn-secondary" data-copy-text data-copy-target="temporary-password" aria-label="Copy temporary password"><x-icon name="copy" :size="16" />Copy password</button>
                    <span role="status" class="copy-status" data-copy-feedback hidden></span>
                </p>
                <p class="note">Account created. Share this temporary password securely; it is not stored in the session and will not be shown again. The user must change it at first login.</p>
            </div>
        </div>
    @endif

    <section class="panel" aria-labelledby="account-details-heading">
        <h2 id="account-details-heading">Account details</h2>

        <dl class="meta">
            <dt>Display name</dt>
            <dd>{{ $user->display_name }}</dd>
            <dt>Email</dt>
            <dd>{{ $user->email }}</dd>
            <dt>Role</dt>
            <dd><x-status-badge kind="role" :value="$user->role_code" /></dd>
            <dt>Active</dt>
            <dd><x-status-badge kind="active" :value="$user->is_active ? 'ACTIVE' : 'INACTIVE'" /></dd>
            <dt>Must change password</dt>
            <dd><x-status-badge kind="password_change" :value="$user->must_change_password ? 'REQUIRED' : 'NOT_REQUIRED'" /></dd>
            <dt>Student number</dt>
            <dd>{{ $user->student_number ?? '—' }}</dd>
            <dt>Last login</dt>
            <dd><x-human-date :value="$user->last_login_at_utc" :relative="true" /></dd>
        </dl>
    </section>

    <section class="panel" aria-labelledby="update-account-heading">
        <h2 id="update-account-heading">Update account</h2>

        <form method="POST" action="{{ route('admin.users.update', $user) }}" class="form-grid">
            @csrf
            @method('PATCH')

            <label for="email">Email address</label>
            <input id="email" name="email" type="email" required autocomplete="email" value="{{ old('email', $user->email) }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <label for="display_name">Display name</label>
            <input id="display_name" name="display_name" type="text" required value="{{ old('display_name', $user->display_name) }}" @if ($errors->has('display_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <label for="role_code">Role</label>
            <select id="role_code" name="role_code" required @if ($errors->has('role_code')) aria-invalid="true" aria-describedby="form-errors" @endif>
                @foreach (array_merge(['INSTRUCTOR', 'PROGRAM_HEAD', 'COLLEGE_DEAN', 'VPAA', 'REGISTRAR', 'STUDENT'], $user->role_code === 'ADMINISTRATOR' ? ['ADMINISTRATOR'] : [], ['AUDITOR']) as $role)
                    <option value="{{ $role }}" @selected(old('role_code', $user->role_code) === $role)>{{ \App\Support\Ui\StatusCatalog::label('role', $role) }}</option>
                @endforeach
            </select>
            <p class="note">Administrator is bootstrap-only: it can be retained for an existing administrator, but cannot be assigned to another account here.</p>

            <label for="is_active">Active status</label>
            <select id="is_active" name="is_active" required @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="form-errors" @endif>
                <option value="1" @selected((string) old('is_active', (int) $user->is_active) === '1')>Active</option>
                <option value="0" @selected((string) old('is_active', (int) $user->is_active) === '0')>Inactive</option>
            </select>

            <label for="student_number">Student number</label>
            <input id="student_number" name="student_number" type="text" value="{{ old('student_number', $user->student_number) }}" @if ($errors->has('student_number')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <label for="update_reason">Reason</label>
            <input id="update_reason" name="reason" type="text" value="{{ old('reason') }}" @if ($errors->has('reason')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <label for="update_current_password">Your current password</label>
            <x-password-field id="update_current_password" name="current_password" autocomplete="current-password" />
            <p class="note">Required for sensitive changes (email, student number, role or active status), together with a reason above and your current authenticator code below.</p>

            <label for="update_totp_code">Authenticator code</label>
            <input id="update_totp_code" name="totp_code" type="text" inputmode="numeric" pattern="\s*([0-9]\s*){6}" maxlength="16" autocomplete="one-time-code" @if ($errors->has('totp_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <button type="submit" data-loading-label="Saving changes…">Save changes</button>
        </form>
    </section>

    <section class="panel" aria-labelledby="reset-mfa-heading">
        <h2 id="reset-mfa-heading">Reset MFA</h2>

        <p class="note">
            This clears the user's TOTP secret, recovery codes and registered passkeys. A reason is required,
            and the action requires step-up with your registered passkey. The user must re-enroll MFA at their next sign-in.
        </p>

        <form method="POST" action="{{ route('admin.users.mfa-reset', $user) }}"
              data-confirm="Reset MFA for this user? This clears their TOTP secret, recovery codes and registered passkeys."
              data-confirm-record="User: {{ $user->display_name }} ({{ $user->email }})"
              data-passkey-protected-form
              data-passkey-action="{{ \App\Support\Auth\PasskeyStepUp::ACTION_ADMIN_MFA_RESET }}"
              data-passkey-target="{{ $user->user_id }}">
            @csrf

            <label for="mfa_reset_reason">Reason for MFA reset</label>
            <input id="mfa_reset_reason" name="reason" type="text" required value="{{ old('reason') }}" @if ($errors->has('reason')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <button type="submit" class="button-danger" data-loading-label="Resetting user MFA…">Reset user MFA</button>
        </form>
    </section>

    @include('partials.passkey-stepup')

    <p><a href="{{ route('admin.users.index') }}">Back to user accounts</a></p>
@endsection
