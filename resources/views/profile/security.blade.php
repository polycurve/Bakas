@extends('layouts.app')

@section('title', 'Account security · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Account security</h1>
            <p class="page-subtitle">Signed in as {{ $user->display_name }} ({{ $user->email }}) — role <x-status-badge kind="role" :value="$user->role_code" />.</p>
        </div>
    </div>

    <section class="panel" aria-labelledby="change-password-heading">
        <h2 id="change-password-heading">Change password</h2>

        <form method="POST" action="{{ route('profile.security.password.update') }}" class="form-grid" data-loading-message="Updating your password — please wait.">
            @csrf
            @method('PATCH')

            <label for="current_password">Current password</label>
            <x-password-field id="current_password" name="current_password" autocomplete="current-password" required />

            <label for="new_password">New password</label>
            <x-password-field id="new_password" name="password" autocomplete="new-password" minlength="15" required :strength="true" />

            <label for="password_confirmation">Confirm new password</label>
            <x-password-field id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />

            <button type="submit" data-loading-label="Updating password…">Change password</button>
        </form>
    </section>

    <section class="panel" aria-labelledby="recovery-codes-heading">
        <h2 id="recovery-codes-heading">Recovery codes</h2>

        @if (session('recovery_codes'))
            <p><strong>These codes are shown once and will not be displayed again.</strong></p>
            @include('partials.recovery-codes', ['codes' => session('recovery_codes')])
        @endif

        <form method="POST" action="{{ route('profile.security.recovery-codes.rotate') }}" class="form-grid" data-confirm="Rotate recovery codes? All existing recovery codes will stop working immediately." data-confirm-record="Recovery codes for {{ $user->email }}" data-loading-message="Rotating your recovery codes — please wait.">
            @csrf

            <label for="recovery_current_password">Current password</label>
            <x-password-field id="recovery_current_password" name="current_password" autocomplete="current-password" required />

            <button type="submit" class="button-danger" data-loading-label="Rotating recovery codes…">Rotate recovery codes</button>
            <p class="note">Rotating replaces all existing recovery codes; previously issued codes stop working immediately.</p>
        </form>
    </section>

    @if ($user->role_code === 'STUDENT')
        <section class="panel" aria-labelledby="totp-heading">
            <h2 id="totp-heading">Two-factor authentication (TOTP)</h2>

            @if ($user->two_factor_confirmed_at)
                <p>TOTP is enabled.</p>

                <form method="POST" action="{{ route('profile.security.totp.destroy') }}" class="form-grid" data-confirm="Disable two-factor authentication for this account?" data-confirm-record="TOTP for {{ $user->email }}" data-loading-message="Disabling two-factor authentication — please wait.">
                    @csrf
                    @method('DELETE')

                    <label for="totp_current_password">Current password</label>
                    <x-password-field id="totp_current_password" name="current_password" autocomplete="current-password" required />

                    <button type="submit" class="button-danger" data-loading-label="Disabling TOTP…">Disable TOTP</button>
                </form>
            @elseif (session('totp_enrollment_secret'))
                @if (session('totp_enrollment_qr'))
                    <div style="margin:1rem 0;">
                        <img src="{{ session('totp_enrollment_qr') }}" width="200" height="200"
                             alt="QR code to add {{ $user->email }} to an authenticator app"
                             style="border:1px solid var(--border); border-radius:10px; background:#ffffff; padding:8px;">
                    </div>
                @endif

                <div class="secret-box">
                    <label for="totp_secret">Manual setup key</label>
                    <code id="totp_secret">{{ session('totp_enrollment_secret') }}</code>
                    <p class="note" style="margin-top:0.65rem;">
                        Scan the QR code or enter the key manually in your authenticator app
                        (account {{ config('app.name', 'BAKAS') }}:{{ $user->email }}; time-based,
                        6 digits, 30 seconds), then enter the code the app shows.
                    </p>
                </div>

                <form method="POST" action="{{ route('profile.security.totp.confirm') }}" class="form-grid" data-loading-message="Confirming your authenticator code — please wait.">
                    @csrf

                    <label for="totp_code">Authentication code</label>
                    <input id="totp_code" name="code" type="text" inputmode="numeric" pattern="\s*([0-9]\s*){6}" maxlength="16" required autocomplete="one-time-code" @if ($errors->has('code')) aria-invalid="true" aria-describedby="form-errors" @endif>

                    <button type="submit" data-loading-label="Confirming code…">Confirm TOTP</button>
                </form>
            @else
                <form method="POST" action="{{ route('profile.security.totp.enrollment') }}" class="form-narrow" data-loading-message="Preparing your TOTP setup — please wait.">
                    @csrf

                    <button type="submit" data-loading-label="Starting TOTP setup…">Enable TOTP</button>
                    <p class="note">TOTP is optional for students.</p>
                </form>
            @endif
        </section>
    @else
        <section class="panel" aria-labelledby="totp-staff-heading">
            <h2 id="totp-staff-heading">Two-factor authentication (TOTP)</h2>
            <p class="note">Staff accounts must keep TOTP enabled; contact an administrator for MFA recovery.</p>
        </section>
    @endif

    @if (in_array($user->role_code, ['REGISTRAR', 'ADMINISTRATOR'], true))
        <section class="panel" aria-labelledby="passkeys-heading">
            <h2 id="passkeys-heading">Passkeys</h2>

            @if ($passkeys->isEmpty())
                <div class="empty-state">
                    <span class="empty-icon" aria-hidden="true"><x-icon name="key-round" :size="24" /></span>
                    <div>
                        <p class="empty-title">No passkeys registered.</p>
                        <p class="note">Add one below to use passkey step-up for protected actions.</p>
                    </div>
                </div>
            @else
                @include('partials.timezone-note')
                <div class="table-wrap">
                <table>
                    <caption class="note">Registered passkeys for step-up verification.</caption>
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Created</th>
                            <th scope="col" class="actions-col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($passkeys as $passkey)
                            <tr>
                                <td>{{ $passkey->name }}</td>
                                <td><x-human-date :value="$passkey->created_at" :relative="true" /></td>
                                <td class="actions-cell">
                                    <form method="POST" action="{{ route('profile.security.passkeys.destroy', $passkey->id) }}" data-confirm="Remove this passkey? Protected actions will require another registered passkey." data-confirm-record="Passkey {{ $passkey->name }}" data-loading-message="Removing the passkey — please wait.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="button-danger" data-loading-label="Removing passkey…">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @endif

            <form method="POST" action="{{ route('profile.security.passkeys.store') }}" class="form-grid"
                  data-passkey-register
                  data-options-url="{{ route('profile.security.passkeys.options') }}"
                  data-loading-message="Adding your passkey — complete the browser prompt.">
                @csrf

                <label for="passkey_name">Passkey name</label>
                <input id="passkey_name" name="name" type="text" maxlength="255" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <button type="submit" data-loading-label="Adding passkey…">Add passkey</button>
                <p role="status" data-passkey-status hidden></p>
                <p class="note">
                    Registration runs the WebAuthn ceremony in this browser
                    (<code>navigator.credentials.create</code>). It requires a secure context
                    (HTTPS or localhost) and a WebAuthn-capable browser/authenticator.
                </p>
            </form>

            @once
                <script src="{{ asset('js/passkey-ceremony.js') }}" defer></script>
            @endonce
        </section>
    @endif
@endsection
