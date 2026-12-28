<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify grade slip — BAKAS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="page-verify">
    <main class="card">
        <div class="verify-brand">
            <span class="brand-mark" aria-hidden="true"><x-icon name="shield-check" :size="24" /></span>
            <span class="verify-brand-text">
                <span class="verify-brand-name">BAKAS</span>
                <span class="verify-brand-sub">Tamper-evident grade management and verification</span>
            </span>
        </div>

        <h1>Grade slip verification</h1>

        @php
            $statusIcon = match ($statusKey ?? 'invalid') {
                'valid' => 'circle-check',
                'superseded' => 'clock',
                default => 'circle-x',
            };
            $statusMeaning = match ($statusKey ?? 'invalid') {
                'valid' => 'This slip was issued by BAKAS and has not been superseded or revoked.',
                'superseded' => 'A newer slip has replaced this one for the same term; check the latest slip instead.',
                'revoked' => 'The Registrar revoked this slip, so it is no longer valid.',
                default => 'This code does not match a grade slip issued by BAKAS.',
            };
        @endphp
        <p role="status" class="status-{{ $statusKey ?? 'invalid' }}"><x-icon :name="$statusIcon" :size="24" /><span>{{ $statusLabel }}</span></p>
        <p class="status-meaning" data-status-meaning>{{ $statusMeaning }}</p>

        <p class="note">This page never displays names, student numbers, or grades.</p>
        <p class="note">Optional comparison checks printed subject codes and grades without showing or storing them here.</p>

        @if ($token !== null && $canCompare)
            <form method="POST" action="{{ route('slips.verify.compare', ['token' => $token]) }}" data-loading-message="Comparing with the issued slip — please wait.">
                @csrf

                <label for="printed">Printed slip contents</label>
                <textarea id="printed" name="printed" rows="5" required placeholder="One per line: SUBJECT_CODE GRADE">{{ old('printed') }}</textarea>

                @if (session('compare_result'))
                    <p role="status">{{ session('compare_result') }}</p>
                @endif

                <button type="submit" data-loading-label="Comparing…">Compare</button>
            </form>
        @endif
    </main>
</body>
</html>
