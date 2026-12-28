/*
 * BAKAS passkey ceremonies (registration + action-bound step-up).
 *
 * Server endpoints (app/Http/Controllers/Profile/PasskeyController.php):
 *   POST /profile/security/passkeys/options         -> { options } (browser array)
 *   POST /profile/security/passkeys                 { name, credential } (form/JSON)
 *   POST /profile/security/passkeys/confirm/options -> { options } or 409 (no pending step-up)
 *   POST /profile/security/passkeys/confirm         { credential } -> { verified: true }
 *
 * WebAuthn requires a secure context (HTTPS or localhost). On plain-HTTP
 * origins (e.g. http://bakas.test) navigator.credentials is unavailable and
 * this script reports that clearly instead of failing silently.
 */
(function () {
    'use strict';

    function base64UrlToBuffer(value) {
        var base64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
        while (base64.length % 4 !== 0) {
            base64 += '=';
        }
        var binary = window.atob(base64);
        var bytes = new Uint8Array(binary.length);
        for (var i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }
        return bytes.buffer;
    }

    function bufferToBase64Url(buffer) {
        var bytes = new Uint8Array(buffer);
        var binary = '';
        for (var i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i]);
        }
        return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function normalizeCreationOptions(options) {
        var normalized = Object.assign({}, options);
        normalized.challenge = base64UrlToBuffer(options.challenge);
        if (options.user && options.user.id) {
            normalized.user = Object.assign({}, options.user, {
                id: base64UrlToBuffer(options.user.id),
            });
        }
        if (Array.isArray(options.excludeCredentials)) {
            normalized.excludeCredentials = options.excludeCredentials.map(function (entry) {
                return Object.assign({}, entry, { id: base64UrlToBuffer(entry.id) });
            });
        }
        return normalized;
    }

    function normalizeRequestOptions(options) {
        var normalized = Object.assign({}, options);
        normalized.challenge = base64UrlToBuffer(options.challenge);
        if (Array.isArray(options.allowCredentials)) {
            normalized.allowCredentials = options.allowCredentials.map(function (entry) {
                return Object.assign({}, entry, { id: base64UrlToBuffer(entry.id) });
            });
        }
        return normalized;
    }

    function credentialToJSON(credential) {
        if (typeof credential.toJSON === 'function') {
            return credential.toJSON();
        }
        var response = {
            clientDataJSON: bufferToBase64Url(credential.response.clientDataJSON),
        };
        if (credential.response.attestationObject) {
            response.attestationObject = bufferToBase64Url(credential.response.attestationObject);
        }
        if (credential.response.authenticatorData) {
            response.authenticatorData = bufferToBase64Url(credential.response.authenticatorData);
        }
        if (credential.response.signature) {
            response.signature = bufferToBase64Url(credential.response.signature);
        }
        if (credential.response.userHandle) {
            response.userHandle = bufferToBase64Url(credential.response.userHandle);
        }
        return {
            id: credential.id,
            rawId: bufferToBase64Url(credential.rawId),
            type: credential.type,
            response: response,
            clientExtensionResults: credential.getClientExtensionResults
                ? credential.getClientExtensionResults()
                : {},
        };
    }

    function csrfToken(scope) {
        var root = scope || document;
        var input = root.querySelector('input[name="_token"]');
        return input ? input.value : '';
    }

    function setStatus(container, message) {
        var target = (container && container.querySelector('[data-passkey-status]'))
            || document.querySelector('[data-passkey-status]');
        if (target) {
            target.textContent = message;
            target.hidden = message === '';
        }
        var sheet = document.querySelector('[data-passkey-step-up-container]')
            || (container && container.closest ? container.closest('[data-passkey-step-up-container]') : null);
        if (sheet) {
            var state = 'idle';
            if (/Requesting|Waiting/i.test(message)) {
                state = 'waiting';
            } else if (/Verifying|Registering/i.test(message)) {
                state = 'verifying';
            } else if (/verified|Completing/i.test(message)) {
                state = 'complete';
            } else if (/cancelled|failed|did not complete|No pending|requires a secure context|unavailable/i.test(message)) {
                state = 'error';
            }
            sheet.setAttribute('data-passkey-progress-state', state);
            var skeleton = sheet.querySelector('[data-passkey-skeleton]');
            if (skeleton) {
                skeleton.hidden = !(state === 'waiting' || state === 'verifying');
            }
        }
    }

    function setButtonBusy(button, busy, label) {
        if (!button || button.tagName !== 'BUTTON') {
            return;
        }
        if (busy) {
            if (!button.hasAttribute('data-idle-html')) {
                button.setAttribute('data-idle-html', button.innerHTML);
            }
            var spinner = document.createElement('span');
            spinner.className = 'btn-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            var text = document.createElement('span');
            text.textContent = label || button.getAttribute('data-loading-label') || 'Working…';
            button.textContent = '';
            button.appendChild(spinner);
            button.appendChild(text);
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.classList.add('is-loading');
        } else {
            if (button.hasAttribute('data-idle-html')) {
                button.innerHTML = button.getAttribute('data-idle-html');
                button.removeAttribute('data-idle-html');
            }
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.classList.remove('is-loading');
        }
    }

    function supportError() {
        if (!window.isSecureContext) {
            return 'Passkey ceremonies require a secure context (HTTPS, or localhost). '
                + 'The current origin (' + window.location.origin + ') is not a secure context, '
                + 'so the browser does not expose navigator.credentials.';
        }
        if (!navigator.credentials || typeof navigator.credentials.create !== 'function'
            || typeof navigator.credentials.get !== 'function') {
            return 'This browser does not expose the WebAuthn credentials API '
                + '(navigator.credentials.create/get unavailable).';
        }
        return null;
    }

    function jsonFetch(url, payload, scope) {
        return window.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(scope),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(payload || {}),
        });
    }

    function handleRegistrationForm(form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var container = form.closest('[data-passkey-container]') || form.parentElement;
            var submitButton = form.querySelector('button[type="submit"]');
            if (submitButton && submitButton.disabled) {
                return;
            }
            var unsupported = supportError();
            if (unsupported) {
                setStatus(container, unsupported);
                return;
            }
            var nameInput = form.querySelector('input[name="name"]');
            var name = nameInput ? nameInput.value.trim() : '';
            if (!name) {
                setStatus(container, 'Enter a passkey name first.');
                return;
            }
            setButtonBusy(submitButton, true, 'Adding passkey…');
            setStatus(container, 'Waiting for your authenticator…');
            jsonFetch(form.getAttribute('data-options-url'), {}, form)
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Registration options request failed (' + response.status + ').');
                    }
                    return response.json();
                })
                .then(function (body) {
                    var publicKey = normalizeCreationOptions(body.options);
                    return navigator.credentials.create({ publicKey: publicKey });
                })
                .then(function (credential) {
                    setStatus(container, 'Registering passkey…');
                    return jsonFetch(form.getAttribute('action'), {
                        name: name,
                        credential: credentialToJSON(credential),
                    }, form);
                })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Passkey registration failed (' + response.status + ').');
                    }
                    window.location.reload();
                })
                .catch(function (error) {
                    setButtonBusy(submitButton, false);
                    if (error && error.name === 'NotAllowedError') {
                        setStatus(container, 'Passkey ceremony was cancelled or timed out.');
                    } else {
                        setStatus(container, 'Passkey registration did not complete: ' + (error && error.message ? error.message : error));
                    }
                });
        });
    }

    function resumeProtectedForm(button) {
        var action = button.getAttribute('data-pending-action');
        var target = button.getAttribute('data-pending-target');
        if (!action || !target) {
            return false;
        }
        var forms = document.querySelectorAll('form[data-passkey-protected-form]');
        for (var i = 0; i < forms.length; i++) {
            if (forms[i].getAttribute('data-passkey-action') === action
                && forms[i].getAttribute('data-passkey-target') === target) {
                forms[i].setAttribute('data-passkey-resume', '1');
                if (typeof forms[i].requestSubmit === 'function') {
                    forms[i].requestSubmit();
                } else {
                    forms[i].submit();
                }
                return true;
            }
        }
        return false;
    }

    function handleStepUpButton(button) {
        button.addEventListener('click', function () {
            if (button.disabled) {
                return;
            }
            var container = button.closest('[data-passkey-step-up-container]') || button.parentElement;
            var unsupported = supportError();
            if (unsupported) {
                setStatus(container, unsupported);
                return;
            }
            setButtonBusy(button, true, 'Verifying passkey…');
            setStatus(container, 'Requesting a step-up challenge…');
            jsonFetch(button.getAttribute('data-confirm-options-url'), {}, container)
                .then(function (response) {
                    if (response.status === 409) {
                        setStatus(container, 'No pending step-up action. Submit the protected action first, '
                            + 'then verify your passkey here to complete it.');
                        return null;
                    }
                    if (!response.ok) {
                        throw new Error('Step-up options request failed (' + response.status + ').');
                    }
                    return response.json();
                })
                .then(function (body) {
                    if (!body) {
                        return null;
                    }
                    setStatus(container, 'Waiting for your authenticator…');
                    var publicKey = normalizeRequestOptions(body.options);
                    return navigator.credentials.get({ publicKey: publicKey });
                })
                .then(function (credential) {
                    if (!credential) {
                        return null;
                    }
                    setStatus(container, 'Verifying passkey…');
                    return jsonFetch(button.getAttribute('data-confirm-url'), {
                        credential: credentialToJSON(credential),
                    }, container);
                })
                .then(function (response) {
                    if (!response) {
                        setButtonBusy(button, false);
                        return;
                    }
                    if (!response.ok) {
                        setButtonBusy(button, false);
                        setStatus(container, 'Passkey verification failed (' + response.status + '). Try again.');
                        return;
                    }
                    if (resumeProtectedForm(button)) {
                        setStatus(container, 'Passkey verified. Completing the protected action…');
                        return;
                    }
                    setButtonBusy(button, false);
                    setStatus(container, 'Passkey verified for this action. You may now submit the '
                        + 'protected action once; this verification is single-use.');
                })
                .catch(function (error) {
                    setButtonBusy(button, false);
                    if (error && error.name === 'NotAllowedError') {
                        setStatus(container, 'Passkey ceremony was cancelled or timed out.');
                    } else {
                        setStatus(container, 'Passkey verification did not complete: ' + (error && error.message ? error.message : error));
                    }
                });
        });
    }

    function init() {
        document.querySelectorAll('form[data-passkey-register]').forEach(handleRegistrationForm);
        document.querySelectorAll('button[data-passkey-step-up]').forEach(handleStepUpButton);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.BakasPasskeys = {
        supportError: supportError,
        normalizeCreationOptions: normalizeCreationOptions,
        normalizeRequestOptions: normalizeRequestOptions,
        credentialToJSON: credentialToJSON,
        base64UrlToBuffer: base64UrlToBuffer,
        bufferToBase64Url: bufferToBase64Url,
    };
})();
