@inject('passkeyStepUp', 'App\Support\Auth\PasskeyStepUp')

@php
    $passkeyPending = $passkeyStepUp->pending(request());
    $passkeyVerified = $passkeyPending !== null && ($passkeyPending['verified'] ?? false) === true;
@endphp

<section class="panel" aria-labelledby="passkey-stepup-heading" data-passkey-step-up-container>
    <h2 id="passkey-stepup-heading">Passkey step-up verification</h2>

    <p class="note">
        Applying an approved correction, revoking a grade slip, or resetting another user's MFA
        requires a fresh, action-bound passkey verification. The verification is single-use and expires after 5 minutes.
    </p>

    <ol class="note">
        <li>Submit the protected action once to start a pending step-up for that exact action.</li>
        <li>Verify your passkey below.</li>
        <li>BAKAS completes the protected action automatically once verification succeeds.</li>
    </ol>

    @if ($passkeyVerified)
        <p role="status">Passkey verified for this action. Submit the protected action once to finish.</p>
    @elseif ($passkeyPending !== null)
        <p role="status">Step 2 of 3: verify your passkey for the pending action, then BAKAS completes it automatically.</p>
        <button type="button"
                data-passkey-step-up
                data-pending-action="{{ $passkeyPending['action'] }}"
                data-pending-target="{{ $passkeyPending['target_id'] }}"
                data-confirm-options-url="{{ route('profile.security.passkeys.confirm-options') }}"
                data-confirm-url="{{ route('profile.security.passkeys.confirm') }}">
            Verify passkey
        </button>
    @else
        <button type="button"
                data-passkey-step-up
                data-confirm-options-url="{{ route('profile.security.passkeys.confirm-options') }}"
                data-confirm-url="{{ route('profile.security.passkeys.confirm') }}">
            Verify passkey
        </button>
    @endif

    <p role="status" data-passkey-status></p>

    <p class="note">
        If verification expires or the page changes, start the protected action again. Only the action
        that started the pending step-up can be completed with it.
    </p>
</section>

@once
    @push('scripts')
        <script src="{{ asset('js/passkey-ceremony.js') }}" defer></script>
    @endpush
@endonce
