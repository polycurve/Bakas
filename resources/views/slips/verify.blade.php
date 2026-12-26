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
        <h1>Grade slip verification</h1>

        @php
            $statusIcon = match ($statusKey ?? 'invalid') {
                'valid' => 'circle-check',
                'superseded' => 'clock',
                default => 'circle-x',
            };
        @endphp
        <p role="status" class="status-{{ $statusKey ?? 'invalid' }}"><x-icon :name="$statusIcon" :size="24" /><span>{{ $statusLabel }}</span></p>

        <p class="note">This page never displays names, student numbers, or grades.</p>

        @if ($token !== null && $canCompare)
            <form method="POST" action="{{ route('slips.verify.compare', ['token' => $token]) }}">
                @csrf

                <label for="printed">Printed slip contents</label>
                <textarea id="printed" name="printed" rows="5" required placeholder="One per line: SUBJECT_CODE GRADE">{{ old('printed') }}</textarea>

                @if (session('compare_result'))
                    <p role="status">{{ session('compare_result') }}</p>
                @endif

                <button type="submit">Compare</button>
            </form>
        @endif
    </main>
</body>
</html>
