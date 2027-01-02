@extends('layouts.auth')

@section('title', 'Set up two-factor authentication · BAKAS')
@section('body-class', 'page-auth--compact')

@section('content')
    <h1>Set up two-factor authentication</h1>

    <ol class="step-indicator" data-step-indicator aria-label="Two-factor enrollment progress">
        <li data-step="1" data-state="done"><span class="step-number">Step 1</span><span>Scan or add setup key</span></li>
        <li data-step="2" data-state="current" aria-current="step"><span class="step-number">Step 2</span><span>Confirm code</span></li>
        <li data-step="3"><span class="step-number">Step 3</span><span>Save recovery codes</span></li>
    </ol>
    <p class="step-count note">Step 2 of 3</p>

    <ul class="auth-steps-list">
        <li>Open Ente Auth (or Google/Microsoft Authenticator) and tap <strong>+ → Scan QR</strong>.</li>
        <li>No camera? Choose <strong>+ → Enter secret</strong> and copy the manual setup key below.</li>
        <li>Enter the 6-digit code shown in the app to finish linking your device.</li>
    </ul>

    @if (! empty($qrDataUri))
        <div class="totp-qr">
            <img src="{{ $qrDataUri }}" width="176" height="176"
                 alt="QR code to add {{ $accountLabel ?? 'BAKAS' }} to an authenticator app">
        </div>
    @endif

    <div class="secret-box">
        <label for="secret">Manual setup key</label>
        <code id="secret">{{ $secret }}</code>
        <p class="note secret-meta">
            Account: <strong>{{ $accountLabel ?? config('app.name', 'BAKAS') }}</strong> ·
            Time-based · 6 digits · 30 seconds.
        </p>
        <p class="secret-actions">
            <button type="button" class="toggle-button" data-copy-secret
                    data-copy-value="{{ $secret }}"
                    aria-label="Copy setup key">Copy key</button>
            <span role="status" data-copy-status class="copy-status"></span>
        </p>
    </div>

    <p class="auth-compact-link"><a href="{{ $otpauthUri }}">Open in authenticator app</a></p>

    <form method="POST" action="{{ route('security.first-factor-enrollment.confirm') }}" class="form-narrow" data-loading-message="Confirming your authenticator code, please wait.">
        @csrf

        <label for="code">Authentication code</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="\s*([0-9]\s*){6}" maxlength="16" required
               autocomplete="one-time-code" autofocus placeholder="6-digit code" @if ($errors->has('code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit" data-loading-label="Confirming code…">Confirm and continue</button>
    </form>

    <p class="auth-help">
        Codes refresh every 30 seconds. If rejected, wait for the next code and confirm your device clock is set automatically.
    </p>

    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            var button = document.querySelector('[data-copy-secret]');
            var status = document.querySelector('[data-copy-status]');
            if (!button) {
                return;
            }
            button.addEventListener('click', function () {
                var value = button.getAttribute('data-copy-value') || '';
                function done(ok) {
                    if (status) {
                        status.textContent = ok ? 'Copied.' : 'Copy failed. Select the key and copy it manually.';
                    }
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value).then(function () { done(true); }, function () { done(false); });
                } else {
                    done(false);
                }
            });
        })();
    </script>
@endsection
