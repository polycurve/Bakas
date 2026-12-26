@php($strengthFieldId = $strengthFieldId ?? 'password')
<div class="password-strength" data-password-strength data-for="{{ $strengthFieldId }}" data-min-length="15">
    <div class="password-strength-track" aria-hidden="true"><span data-password-strength-bar></span></div>
    <p class="note" data-password-strength-text aria-live="polite">Weak — At least 15 characters required.</p>
    <ul class="password-rules">
        <li data-rule="length">At least 15 characters</li>
        <li>Mix letters, numbers or symbols for a stronger password</li>
    </ul>
</div>
