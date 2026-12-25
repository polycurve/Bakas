<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify grade slip — BAKAS</title>
    <style>
        :root {
            --brand-900: #123B2A;
            --brand-800: #164C38;
            --brand-700: #1F6B4C;
            --ink-900: #17221C;
            --muted-700: #53625A;
            --page-bg: #F7F9F7;
            --surface: #FFFFFF;
            --border: #D9E3DC;
            --control-border: #5F7065;
            --bg: #F7F9F7;
            --text: #17221C;
            --muted: #53625A;
            --focus: #1F6B4C;
            --status-bg: #E9F2ED;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size: 1rem; line-height: 1.5; }
        body { padding: 1.5rem; }
        main.card { max-width: 480px; margin: 0 auto; padding: 2rem; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
        h1 { font-size: 1.4rem; margin: 0 0 1rem 0; font-weight: 600; color: var(--ink-900); }
        p { margin: 0 0 1rem 0; color: var(--text); }
        .note { font-size: 0.875rem; color: var(--muted); }
        label { display: block; font-size: 0.875rem; font-weight: 600; margin: 1rem 0 0.35rem 0; color: var(--text); }
        textarea { width: 100%; padding: 0.55rem 0.65rem; font-size: 1rem; border: 1px solid var(--control-border); border-radius: 6px; background: #ffffff; color: var(--text); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        textarea:focus { outline: 2px solid var(--focus); border-color: var(--focus); }
        [role="status"] { margin: 0 0 1.25rem 0; padding: 0.75rem 1rem; border-radius: 6px; font-size: 1.1rem; font-weight: 600; background: var(--status-bg); color: var(--brand-800); border: 1px solid var(--brand-700); }
        .status-valid { background: #E9F2ED; color: #164C38; border: 1px solid #1F6B4C; }
        .status-superseded { background: #B57919; color: #101A14; border: 1px solid #B57919; }
        .status-revoked, .status-invalid { background: #FDECEA; color: #B42318; border: 1px solid #B42318; }
        button[type="submit"] { margin-top: 1.25rem; padding: 0.6rem 1rem; font-size: 1rem; font-weight: 600; color: #ffffff; background: var(--brand-700); border: none; border-radius: 6px; cursor: pointer; }
        button[type="submit"]:focus { outline: 2px solid var(--focus); }
    </style>
</head>
<body>
    <main class="card">
        <h1>Grade slip verification</h1>

        <p role="status" class="status-{{ $statusKey ?? 'invalid' }}">{{ $statusLabel }}</p>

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
