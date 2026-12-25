<section class="panel" aria-labelledby="passkey-stepup-heading" data-passkey-step-up-container>
    <h2 id="passkey-stepup-heading">Passkey step-up verification</h2>

    <p class="note">
        Protected actions (applying an approved correction, revoking a grade slip, resetting
        another user's MFA) require a fresh, action-bound passkey verification. Submit the
        protected action once — that starts a pending step-up — then verify here and submit
        it again. The verification is single-use and tied to that action.
    </p>

    <button type="button"
            data-passkey-step-up
            data-confirm-options-url="{{ route('profile.security.passkeys.confirm-options') }}"
            data-confirm-url="{{ route('profile.security.passkeys.confirm') }}">
        Verify passkey
    </button>

    <p role="status" data-passkey-status></p>
</section>

@once
    @push('scripts')
        <script src="{{ asset('js/passkey-ceremony.js') }}" defer></script>
    @endpush
@endonce
