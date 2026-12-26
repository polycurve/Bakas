@extends('layouts.app')

@section('title', 'Account security · BAKAS')

@section('content')
    <h1>Account security</h1>

    <p>Signed in as {{ $user->display_name }} ({{ $user->email }}) — role <x-status-badge kind="role" :value="$user->role_code" />.</p>

    <section class="panel" aria-labelledby="change-password-heading">
        <h2 id="change-password-heading">Change password</h2>

        <form method="POST" action="{{ route('profile.security.password.update') }}">
            @csrf
            @method('PATCH')

            <label for="current_password">Current password</label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required @if ($errors->has('current_password')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <label for="new_password">New password</label>
            <input id="new_password" name="password" type="password" autocomplete="new-password" minlength="15" required data-password-strength-input @if ($errors->has('password')) aria-invalid="true" aria-describedby="form-errors" @endif>
            @include('partials.password-strength', ['strengthFieldId' => 'new_password'])

            <label for="password_confirmation">Confirm new password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required @if ($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <button type="submit">Change password</button>
        </form>
    </section>

    <section class="panel" aria-labelledby="recovery-codes-heading">
        <h2 id="recovery-codes-heading">Recovery codes</h2>

        @if (session('recovery_codes'))
            <p><strong>These codes are shown once and will not be displayed again.</strong></p>
            <ul class="codes">
                @foreach (session('recovery_codes') as $code)
                    <li><code>{{ $code }}</code></li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('profile.security.recovery-codes.rotate') }}" data-confirm="Rotate recovery codes? All existing recovery codes will stop working immediately." data-confirm-record="Recovery codes for {{ $user->email }}">
            @csrf

            <label for="recovery_current_password">Current password</label>
            <input id="recovery_current_password" name="current_password" type="password" autocomplete="current-password" required @if ($errors->has('current_password')) aria-invalid="true" aria-describedby="form-errors" @endif>

            <button type="submit" class="button-danger">Rotate recovery codes</button>
            <p class="note">Rotating replaces all existing recovery codes; previously issued codes stop working immediately.</p>
        </form>
    </section>

    @if ($user->role_code === 'STUDENT')
        <section class="panel" aria-labelledby="totp-heading">
            <h2 id="totp-heading">Two-factor authentication (TOTP)</h2>

            @if ($user->two_factor_confirmed_at)
                <p>TOTP is enabled.</p>

                <form method="POST" action="{{ route('profile.security.totp.destroy') }}" data-confirm="Disable two-factor authentication for this account?" data-confirm-record="TOTP for {{ $user->email }}">
                    @csrf
                    @method('DELETE')

                    <label for="totp_current_password">Current password</label>
                    <input id="totp_current_password" name="current_password" type="password" autocomplete="current-password" required @if ($errors->has('current_password')) aria-invalid="true" aria-describedby="form-errors" @endif>

                    <button type="submit" class="button-danger">Disable TOTP</button>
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

                <form method="POST" action="{{ route('profile.security.totp.confirm') }}">
                    @csrf

                    <label for="totp_code">Authentication code</label>
                    <input id="totp_code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" @if ($errors->has('code')) aria-invalid="true" aria-describedby="form-errors" @endif>

                    <button type="submit">Confirm TOTP</button>
                </form>
            @else
                <form method="POST" action="{{ route('profile.security.totp.enrollment') }}">
                    @csrf

                    <button type="submit">Enable TOTP</button>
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
                <p>No passkeys registered.</p>
            @else
                <table>
                    <caption class="note">Registered passkeys for step-up verification.</caption>
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Created</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($passkeys as $passkey)
                            <tr>
                                <td>{{ $passkey->name }}</td>
                                <td>{{ $passkey->created_at }}</td>
                                <td>
                                    <form method="POST" action="{{ route('profile.security.passkeys.destroy', $passkey->id) }}" data-confirm="Remove this passkey? Protected actions will require another registered passkey." data-confirm-record="Passkey {{ $passkey->name }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="button-danger">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <form method="POST" action="{{ route('profile.security.passkeys.store') }}"
                  data-passkey-register
                  data-options-url="{{ route('profile.security.passkeys.options') }}">
                @csrf

                <label for="passkey_name">Passkey name</label>
                <input id="passkey_name" name="name" type="text" maxlength="255" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <button type="submit">Add passkey</button>
                <p role="status" data-passkey-status></p>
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
