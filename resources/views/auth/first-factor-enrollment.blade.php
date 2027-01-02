@extends('layouts.auth')

@section('title', 'Set up two-factor authentication · BAKAS')

@section('content')
    <h1>Set up two-factor authentication</h1>

    <ol class="step-indicator" data-step-indicator aria-label="Two-factor enrollment progress">
        <li data-step="1" data-state="done"><span class="step-number">Step 1</span><span>Scan or add setup key</span></li>
        <li data-step="2" data-state="current" aria-current="step"><span class="step-number">Step 2</span><span>Confirm code</span></li>
        <li data-step="3"><span class="step-number">Step 3</span><span>Save recovery codes</span></li>
    </ol>
    <p class="step-count note">Step 2 of 3</p>

    <p class="note" style="margin-top:0;">
        Scan this QR code in Ente Auth (or Google/Microsoft Authenticator, etc.) — in Ente
        Auth choose <strong>+ → Scan QR</strong>. If you prefer typing, use
        <strong>+ → Enter secret</strong> with the manual setup key below. Then enter the
        6-digit code the app shows.
    </p>

    @if (! empty($qrDataUri))
        <div class="totp-qr" style="text-align:center; margin:1rem 0;">
            <img src="{{ $qrDataUri }}" width="210" height="210"
                 alt="QR code to add {{ $accountLabel ?? 'BAKAS' }} to an authenticator app"
                 style="border:1px solid var(--border); border-radius:10px; background:#ffffff; padding:8px;">
        </div>
    @endif

    <div class="secret-box">
        <label for="secret">Manual setup key</label>
        <code id="secret">{{ $secret }}</code>
        <p class="note" style="margin-top:0.65rem;">
            In your authenticator app choose “Enter setup key”, then paste this key.
            Account: <strong>{{ $accountLabel ?? config('app.name', 'BAKAS') }}</strong> ·
            Type: time-based · 6 digits · 30 seconds.
        </p>
        <p style="margin:0.75rem 0 0 0;">
            <button type="button" class="toggle-button" data-copy-secret
                    data-copy-value="{{ $secret }}"
                    aria-label="Copy setup key">Copy key</button>
            <span role="status" data-copy-status style="font-size:0.85rem; margin-left:0.5rem;"></span>
        </p>
    </div>

    <p><a href="{{ $otpauthUri }}">Open in authenticator app</a></p>

    <form method="POST" action="{{ route('security.first-factor-enrollment.confirm') }}" class="form-narrow" data-loading-message="Confirming your authenticator code — please wait.">
        @csrf

        <label for="code">Authentication code</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="\s*([0-9]\s*){6}" maxlength="16" required
               autocomplete="one-time-code" autofocus placeholder="6-digit code" @if ($errors->has('code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit" data-loading-label="Confirming code…">Confirm and continue</button>
    </form>

    <p class="auth-help">
        Codes change every 30 seconds. If your code is rejected, wait for the next code and try
        again — and make sure your device clock is set automatically.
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
                        status.textContent = ok ? 'Copied.' : 'Copy failed — select the key and copy it manually.';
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
