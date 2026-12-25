<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify grade slip — BAKAS</title>
    <style>
        :root {
            --bg: #ffffff;
            --surface: #f8f9fa;
            --text: #1a1a1a;
            --muted: #666666;
            --border: #cccccc;
            --focus: #0057b8;
            --status-bg: #eef6ff;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size: 1rem; line-height: 1.5; }
        body { padding: 1.5rem; }
        main.card { max-width: 480px; margin: 0 auto; padding: 2rem; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); }
        h1 { font-size: 1.4rem; margin: 0 0 1rem 0; font-weight: 600; }
        p { margin: 0 0 1rem 0; color: var(--text); }
        .note { font-size: 0.875rem; color: var(--muted); }
        label { display: block; font-size: 0.875rem; font-weight: 600; margin: 1rem 0 0.35rem 0; color: var(--text); }
        textarea { width: 100%; padding: 0.55rem 0.65rem; font-size: 1rem; border: 1px solid var(--border); border-radius: 4px; background: #ffffff; color: var(--text); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        textarea:focus { outline: 2px solid var(--focus); border-color: var(--focus); }
        [role="status"] { margin: 0 0 1.25rem 0; padding: 0.75rem 1rem; border-radius: 4px; font-size: 1.1rem; font-weight: 600; background: var(--status-bg); color: #004085; border: 1px solid #b3d7ff; }
        button[type="submit"] { margin-top: 1.25rem; padding: 0.6rem 1rem; font-size: 1rem; font-weight: 600; color: #ffffff; background: var(--focus); border: none; border-radius: 4px; cursor: pointer; }
        button[type="submit"]:focus { outline: 2px solid var(--focus); }
    </style>
</head>
<body>
    <main class="card">
        <h1>Grade slip verification</h1>

        <p role="status">{{ $statusLabel }}</p>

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
