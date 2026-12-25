<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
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
            --danger-700: #B42318;
            --bg: #F7F9F7;
            --text: #17221C;
            --muted: #53625A;
            --focus: #1F6B4C;
            --error: #B42318;
            --error-bg: #FDECEA;
            --status-bg: #E9F2ED;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size: 1rem; line-height: 1.5; }
        body { padding: 1.5rem; }
        main.card { max-width: 420px; margin: 0 auto; padding: 2rem; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
        h1 { font-size: 1.5rem; margin: 0 0 1.5rem 0; font-weight: 600; color: var(--ink-900); }
        p { margin: 0 0 1rem 0; color: var(--text); }
        .note { font-size: 0.875rem; color: var(--muted); margin-top: 1rem; }
        label { display: block; font-size: 0.875rem; font-weight: 600; margin: 1.25rem 0 0.35rem 0; color: var(--text); }
        input[type="email"],
        input[type="password"],
        input[type="text"],
        input[type="tel"] {
            width: 100%; padding: 0.55rem 0.65rem; font-size: 1rem; border: 1px solid var(--control-border); border-radius: 6px; background: #ffffff; color: var(--text);
        }
        input:focus { outline: 2px solid var(--focus); border-color: var(--focus); }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.9rem; background: #EEF3F0; padding: 0.15rem 0.3rem; border-radius: 4px; word-break: break-all; white-space: pre-wrap; }
        .secret-box { margin: 1rem 0; padding: 1rem; border: 1px dashed var(--control-border); border-radius: 10px; background: #ffffff; }
        ul.codes { list-style: none; padding: 0; margin: 1rem 0 0 0; columns: 4; column-gap: 1rem; }
        ul.codes li { break-inside: avoid; margin: 0 0 0.5rem 0; }
        ul.codes li code { background: #E9F2ED; padding: 0.25rem 0.5rem; border-radius: 4px; }
        button[type="submit"] {
            margin-top: 1.5rem; width: 100%; padding: 0.6rem 1rem; font-size: 1rem; font-weight: 600; color: #ffffff; background: var(--brand-700); border: none; border-radius: 6px; cursor: pointer;
        }
        button[type="submit"]:hover { background: var(--brand-800); }
        button[type="submit"]:focus { outline: 2px solid var(--focus); }
        [role="alert"], [role="status"] { margin: 1rem 0; padding: 0.75rem 1rem; border-radius: 4px; font-size: 0.9rem; }
        [role="alert"] { background: var(--error-bg); color: var(--error); border: 1px solid var(--error); }
        [role="status"] { background: var(--status-bg); color: var(--brand-800); border: 1px solid var(--brand-700); }
        [role="alert"] ul { margin: 0.4rem 0 0 0; padding-left: 1.2rem; }
        [role="alert"] li { margin: 0.2rem 0; }
        a { color: var(--focus); text-decoration: underline; }
        a:focus { outline: 2px solid var(--focus); }
    </style>
</head>
<body>
    <main class="card">
        @yield('content')
    </main>
</body>
</html>
