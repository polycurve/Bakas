@extends('layouts.auth')

@section('title', 'Save your recovery codes · BAKAS')
@section('body-class', 'page-auth--compact')

@section('content')
    <h1>Save your recovery codes</h1>

    <ol class="step-indicator" data-step-indicator aria-label="Two-factor enrollment progress">
        <li data-step="1" data-state="done"><span class="step-number">Step 1</span><span>Scan or add setup key</span></li>
        <li data-step="2" data-state="done"><span class="step-number">Step 2</span><span>Confirm code</span></li>
        <li data-step="3" data-state="current" aria-current="step"><span class="step-number">Step 3</span><span>Save recovery codes</span></li>
    </ol>
    <p class="step-count note">Step 3 of 3</p>

    <div class="auth-steps-status" role="status">
        <ul class="auth-steps-list">
            <li>Two-factor authentication is confirmed.</li>
            <li>Copy, download, or print these codes now. They will not be shown again.</li>
            <li>Each code works once if you lose access to your authenticator app.</li>
        </ul>
    </div>

    @include('partials.recovery-codes', ['codes' => $codes])

    <form method="POST" action="{{ route('security.first-factor-enrollment.acknowledge') }}" class="form-narrow" data-recovery-ack-form data-loading-message="Finishing two-factor setup, please wait.">
        @csrf

        <div class="recovery-ack-warning" role="alert" data-recovery-ack-warning hidden>
            <p><strong>Have you saved your recovery codes?</strong></p>
            <p class="note">You have not copied, downloaded, or printed them yet. Once you continue, these codes will not be shown again.</p>
            <div class="recovery-ack-actions">
                <button type="button" class="btn-secondary" data-recovery-ack-cancel>Go back and save codes</button>
                <button type="submit" class="button-danger" data-recovery-ack-override data-loading-label="Continuing…">I did save them</button>
            </div>
        </div>

        <button type="submit" data-recovery-ack-submit data-loading-label="Continuing…">I have saved my recovery codes</button>
    </form>
@endsection
