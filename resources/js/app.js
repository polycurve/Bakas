/*
 * BAKAS shared frontend behaviour (loaded through Vite).
 *
 * 1. Confirmation prompt for destructive forms marked with data-confirm.
 *    A form resumed by the passkey step-up flow (data-passkey-resume) skips
 *    the prompt because the user already confirmed the action.
 * 2. Password visibility toggle for [data-password-toggle] buttons.
 */
(function () {
    'use strict';

    function initConfirmPrompts() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            var message = form instanceof HTMLFormElement ? form.getAttribute('data-confirm') : null;

            if (form instanceof HTMLFormElement && form.hasAttribute('data-passkey-resume')) {
                form.removeAttribute('data-passkey-resume');
                message = null;
            }

            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    }

    function initPasswordToggles() {
        document.querySelectorAll('[data-password-toggle]').forEach(function (toggle) {
            var input = document.getElementById(toggle.getAttribute('aria-controls'));
            if (!input) {
                return;
            }
            toggle.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
                toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                toggle.textContent = show ? 'Hide' : 'Show';
                input.focus();
            });
        });
    }

    function init() {
        initConfirmPrompts();
        initPasswordToggles();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
