@php($strengthFieldId = $strengthFieldId ?? 'password')
<div class="password-strength" data-password-strength data-for="{{ $strengthFieldId }}" data-min-length="15">
    <div class="password-strength-track" aria-hidden="true"><span data-password-strength-bar></span></div>
    <p class="note" data-password-strength-text aria-live="polite">Weak — At least 15 characters required.</p>
    <p class="note password-strength-summary" data-password-strength-summary aria-live="polite">0 of 5 password tips met</p>
    <ul class="password-rules password-rules--required">
        <li data-rule="length" data-password-tip="length" data-met="false">
            <span class="password-rule-mark" aria-hidden="true"><x-icon name="check" :size="16" /></span>
            <span>At least 15 characters (required)</span>
        </li>
    </ul>
    <p class="password-strength-tips-heading">Recommendations for a stronger password</p>
    <ul class="password-rules password-rules--tips">
        <li data-rule="uppercase" data-password-tip="uppercase" data-met="false">
            <span class="password-rule-mark" aria-hidden="true"><x-icon name="check" :size="16" /></span>
            <span>Has an uppercase letter</span>
        </li>
        <li data-rule="lowercase" data-password-tip="lowercase" data-met="false">
            <span class="password-rule-mark" aria-hidden="true"><x-icon name="check" :size="16" /></span>
            <span>Has a lowercase letter</span>
        </li>
        <li data-rule="number" data-password-tip="number" data-met="false">
            <span class="password-rule-mark" aria-hidden="true"><x-icon name="check" :size="16" /></span>
            <span>Has a number</span>
        </li>
        <li data-rule="symbol" data-password-tip="symbol" data-met="false">
            <span class="password-rule-mark" aria-hidden="true"><x-icon name="check" :size="16" /></span>
            <span>Has a symbol</span>
        </li>
    </ul>
</div>
