<div class="top-progress" data-top-progress role="progressbar" aria-label="Loading" aria-hidden="true" hidden><span class="top-progress-bar"></span></div>
<div class="page-loading-overlay" data-page-loading-overlay hidden>
    <div class="page-loading-card" role="status" aria-live="polite">
        <span class="spinner spinner--lg" aria-hidden="true"></span>
        <p data-page-loading-message>Getting the info now, please wait…</p>
    </div>
</div>
<template data-toast-templates>
    <div data-toast-template>
        <div class="toast toast--success" data-toast-type="success" role="status" data-toast>
            <x-icon name="circle-check" :size="20" /><span data-toast-text></span>
        </div>
        <div class="toast toast--error" data-toast-type="error" role="alert" data-toast>
            <x-icon name="circle-alert" :size="20" /><span data-toast-text></span>
        </div>
    </div>
</template>
