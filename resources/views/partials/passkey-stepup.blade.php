@inject('passkeyStepUp', 'App\Support\Auth\PasskeyStepUp')

@php
    $passkeyPending = $passkeyStepUp->pending(request());
    $passkeyVerified = $passkeyPending !== null && ($passkeyPending['verified'] ?? false) === true;
    $passkeyProgressState = $passkeyVerified ? 'verified' : ($passkeyPending !== null ? 'pending' : 'idle');
    $passkeyAutoOpen = $passkeyPending !== null;
@endphp

<dialog class="app-modal passkey-modal passkey-sheet" data-passkey-step-up-container data-passkey-sheet data-passkey-progress-state="{{ $passkeyProgressState }}" @if ($passkeyAutoOpen) data-passkey-auto-open @endif aria-labelledby="passkey-stepup-heading">
    <div class="app-modal-panel">
        <div class="app-modal-head">
            <h2 id="passkey-stepup-heading"><x-icon name="key-round" :size="20" />Passkey step-up verification</h2>
            <button type="button" class="app-modal-close" data-modal-close aria-label="Close dialog"><x-icon name="x" :size="20" /></button>
        </div>

        <p class="note">
            Applying an approved correction, revoking a grade slip, or resetting another user's MFA
            requires a fresh, action-bound passkey verification. The verification is single-use and expires after 5 minutes.
        </p>

        <ol class="passkey-steps" data-passkey-steps aria-label="Passkey step-up progress">
            <li data-step="1" @if (! $passkeyVerified && $passkeyPending === null) data-state="current" aria-current="step" @else data-state="done" @endif><span class="step-number">Step 1</span><span>Start protected action</span></li>
            <li data-step="2" @if (! $passkeyVerified && $passkeyPending !== null) data-state="current" aria-current="step" @elseif ($passkeyVerified) data-state="done" @endif><span class="step-number">Step 2</span><span>Verify passkey</span></li>
            <li data-step="3" @if ($passkeyVerified) data-state="current" aria-current="step" @endif><span class="step-number">Step 3</span><span>Protected action completes</span></li>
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
                    data-confirm-url="{{ route('profile.security.passkeys.confirm') }}"
                    data-loading-label="Verifying passkey…">
                <x-icon name="key-round" :size="16" />Verify passkey
            </button>
        @else
            <ol class="note">
                <li>Submit the protected action once to start a pending step-up for that exact action.</li>
                <li>Verify your passkey below.</li>
                <li>BAKAS completes the protected action automatically once verification succeeds.</li>
            </ol>
            <button type="button"
                    data-passkey-step-up
                    data-confirm-options-url="{{ route('profile.security.passkeys.confirm-options') }}"
                    data-confirm-url="{{ route('profile.security.passkeys.confirm') }}"
                    data-loading-label="Verifying passkey…">
                <x-icon name="key-round" :size="16" />Verify passkey
            </button>
        @endif

        <div class="skeleton skeleton-line" data-passkey-skeleton hidden aria-hidden="true"></div>

        <p role="status" data-passkey-status hidden></p>

        <p class="note">
            If verification expires or the page changes, start the protected action again. Only the action
            that started the pending step-up can be completed with it.
        </p>
    </div>
</dialog>

@once
    @push('scripts')
        <script src="{{ asset('js/passkey-ceremony.js') }}" defer></script>
    @endpush
@endonce
