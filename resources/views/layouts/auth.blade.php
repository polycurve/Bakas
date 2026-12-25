<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
    <style>
        /* BAKAS design tokens — blueprint §9.2. See DESIGN.md (repo root). */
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
            --on-brand-muted: #BFD3C7;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size: 1rem; line-height: 1.5; }
        .auth-shell { display: flex; min-height: 100vh; align-items: stretch; }

        /* Brand panel (left): identity mark, promise, principles. Flat, calm. */
        .auth-brand {
            flex: 0 0 44%; max-width: 560px; background: var(--brand-900); color: #ffffff;
            padding: 3rem 3rem 2rem 3rem; display: flex; flex-direction: column;
        }
        .brand-lockup { display: flex; align-items: center; gap: 0.75rem; color: #ffffff; text-decoration: none; }
        .brand-mark {
            width: 44px; height: 44px; border-radius: 10px; background: var(--brand-700);
            display: inline-flex; align-items: center; justify-content: center; flex: none;
        }
        .brand-word { font-size: 1.6rem; font-weight: 700; letter-spacing: 0.04em; }
        .brand-tagline { margin: 1.75rem 0 1rem 0; font-size: 1.5rem; font-weight: 600; line-height: 1.3; color: #ffffff; max-width: 22ch; }
        .brand-lede { color: var(--on-brand-muted); font-size: 0.95rem; max-width: 42ch; margin: 0 0 1.75rem 0; }
        .brand-points { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.85rem; }
        .brand-points li { display: flex; gap: 0.65rem; align-items: flex-start; color: #EAF2ED; font-size: 0.9rem; }
        .brand-points svg { flex: none; margin-top: 0.15rem; }
        .brand-foot { margin-top: auto; padding-top: 2rem; color: var(--on-brand-muted); font-size: 0.78rem; }

        /* Form side (right): one calm card on the pale canvas. */
        .auth-main { flex: 1 1 auto; display: flex; align-items: center; justify-content: center; padding: 2rem; }
        main.card { width: 100%; max-width: 420px; padding: 2rem; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
        h1 { font-size: 1.5rem; margin: 0 0 1.25rem 0; font-weight: 600; color: var(--ink-900); }
        p { margin: 0 0 1rem 0; color: var(--text); }
        .note { font-size: 0.875rem; color: var(--muted-700); margin: 1rem 0 0 0; }
        .auth-help { margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid var(--border); font-size: 0.82rem; color: var(--muted-700); }
        .auth-links { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin-top: 1rem; font-size: 0.9rem; }
        label { display: block; font-size: 0.875rem; font-weight: 600; margin: 1.15rem 0 0.35rem 0; color: var(--text); }
        input[type="email"],
        input[type="password"],
        input[type="text"],
        input[type="tel"] {
            width: 100%; padding: 0.6rem 0.7rem; font-size: 1rem; border: 1px solid var(--control-border); border-radius: 6px; background: #ffffff; color: var(--text);
        }
        .password-field { display: flex; gap: 0.5rem; }
        .password-field input { flex: 1 1 auto; min-width: 0; }
        button.toggle-button {
            flex: 0 0 auto; padding: 0 0.85rem; font-size: 0.85rem; font-weight: 600; color: var(--brand-700);
            background: #ffffff; border: 1px solid var(--control-border); border-radius: 6px; cursor: pointer;
        }
        button.toggle-button:hover { background: var(--status-bg); }
        input:focus, select:focus, button:focus, a:focus { outline: 2px solid var(--focus); outline-offset: 2px; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.9rem; background: #EEF3F0; padding: 0.15rem 0.3rem; border-radius: 4px; word-break: break-all; white-space: pre-wrap; }
        .secret-box { margin: 1rem 0; padding: 1rem; border: 1px dashed var(--control-border); border-radius: 10px; background: #ffffff; }
        ul.codes { list-style: none; padding: 0; margin: 1rem 0 0 0; columns: 4; column-gap: 1rem; }
        ul.codes li { break-inside: avoid; margin: 0 0 0.5rem 0; }
        ul.codes li code { background: #E9F2ED; padding: 0.25rem 0.5rem; border-radius: 4px; }
        button[type="submit"] {
            margin-top: 1.5rem; width: 100%; padding: 0.65rem 1rem; font-size: 1rem; font-weight: 600; color: #ffffff; background: var(--brand-700); border: none; border-radius: 6px; cursor: pointer;
        }
        button[type="submit"]:hover { background: var(--brand-800); }
        [role="alert"], [role="status"] { margin: 1rem 0; padding: 0.75rem 1rem; border-radius: 6px; font-size: 0.9rem; }
        [role="alert"] { background: var(--error-bg); color: var(--error); border: 1px solid var(--error); }
        [role="status"] { background: var(--status-bg); color: var(--brand-800); border: 1px solid var(--brand-700); }
        [role="alert"] ul { margin: 0.4rem 0 0 0; padding-left: 1.2rem; }
        [role="alert"] li { margin: 0.2rem 0; }
        a { color: var(--brand-700); }
        a:focus { outline: 2px solid var(--focus); }

        @media (max-width: 899px) {
            .auth-shell { flex-direction: column; }
            .auth-brand { flex: none; max-width: none; padding: 1.25rem 1.5rem; }
            .brand-tagline { margin: 1rem 0 0 0; font-size: 1.05rem; }
            .brand-lede, .brand-points, .brand-foot { display: none; }
            .auth-main { align-items: flex-start; padding: 1.25rem 1rem 2rem 1rem; }
            main.card { padding: 1.5rem; }
            ul.codes { columns: 2; }
        }
    </style>
</head>
<body>
    <div class="auth-shell">
        <aside class="auth-brand" aria-label="About BAKAS">
            <a class="brand-lockup" href="{{ route('login') }}">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="#ffffff" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M12 3l7 3v5c0 4.5-2.9 8.4-7 10-4.1-1.6-7-5.5-7-10V6l7-3z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </span>
                <span class="brand-word">BAKAS</span>
            </a>

            <p class="brand-tagline">Tamper-evident grade management and verification</p>
            <p class="brand-lede">
                Grades move through approved formulas, attested submission and multi-person correction
                approvals — and every decision is sealed into a verifiable ledger.
            </p>

            <ul class="brand-points">
                <li>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8FC7A6" stroke-width="2.2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M5 12l4 4 10-10"/>
                    </svg>
                    <span>Every grade change is recorded in a hash-chained ledger</span>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8FC7A6" stroke-width="2.2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M5 12l4 4 10-10"/>
                    </svg>
                    <span>Students see only their own records</span>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8FC7A6" stroke-width="2.2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M5 12l4 4 10-10"/>
                    </svg>
                    <span>Public slip checks reveal validity — never personal data</span>
                </li>
            </ul>

            <p class="brand-foot">Institutional prototype · synthetic data only</p>
        </aside>

        <div class="auth-main">
            <main class="card">
                @if (session('status'))
                    <p role="status">{{ session('status') }}</p>
                @endif

                @if ($errors->any())
                    <div role="alert">
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
