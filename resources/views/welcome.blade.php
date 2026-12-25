<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BAKAS — Tamper-Evident Grade Management and Verification</title>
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
            --focus: #1F6B4C;
            --status-bg: #E9F2ED;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: var(--page-bg); color: var(--ink-900); font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size: 1rem; line-height: 1.55; }
        a { color: var(--brand-700); }
        a:focus { outline: 2px solid var(--focus); outline-offset: 2px; }

        header.site-header { background: var(--brand-900); color: #ffffff; }
        .header-inner { max-width: 1080px; margin: 0 auto; padding: 1rem 1.5rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
        .brand-lockup { display: flex; align-items: center; gap: 0.7rem; color: #ffffff; text-decoration: none; }
        .brand-mark { width: 38px; height: 38px; border-radius: 9px; background: var(--brand-700); display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .brand-word { font-size: 1.35rem; font-weight: 700; letter-spacing: 0.04em; }
        .brand-sub { font-size: 0.78rem; color: #BFD3C7; display: block; margin-top: -0.2rem; }
        .header-cta { display: inline-block; padding: 0.55rem 1rem; border-radius: 6px; background: #ffffff; color: var(--brand-900); font-weight: 600; text-decoration: none; font-size: 0.95rem; }
        .header-cta:hover { background: var(--status-bg); }
        .header-cta:focus { outline: 2px solid #ffffff; outline-offset: 2px; }

        main { max-width: 1080px; margin: 0 auto; padding: 0 1.5rem 3rem 1.5rem; }
        .hero { padding: 3.5rem 0 2.5rem 0; max-width: 760px; }
        .eyebrow { display: inline-block; font-size: 0.8rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--brand-700); background: var(--status-bg); border-radius: 999px; padding: 0.3rem 0.75rem; margin: 0 0 1.25rem 0; }
        h1 { font-size: 2.35rem; line-height: 1.2; margin: 0 0 1rem 0; font-weight: 700; color: var(--brand-900); max-width: 24ch; }
        .hero p { font-size: 1.1rem; color: var(--muted-700); margin: 0 0 1.75rem 0; max-width: 60ch; }
        .hero-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
        .btn-primary { display: inline-block; padding: 0.7rem 1.2rem; border-radius: 6px; background: var(--brand-700); color: #ffffff; font-weight: 600; text-decoration: none; }
        .btn-primary:hover { background: var(--brand-800); }
        .hero-hint { font-size: 0.9rem; color: var(--muted-700); }

        .features { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.25rem; margin: 0 0 2.5rem 0; }
        .feature { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 1.5rem; }
        .feature-mark { width: 38px; height: 38px; border-radius: 9px; background: var(--status-bg); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 0.85rem; }
        .feature h2 { font-size: 1.05rem; margin: 0 0 0.4rem 0; font-weight: 600; color: var(--ink-900); }
        .feature p { margin: 0; font-size: 0.93rem; color: var(--muted-700); }

        .verify-note { background: var(--surface); border: 1px solid var(--border); border-left: 4px solid var(--brand-700); border-radius: 10px; padding: 1.25rem 1.5rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
        .verify-note p { margin: 0; font-size: 0.95rem; color: var(--ink-900); max-width: 62ch; }
        .verify-note .note-strong { font-weight: 600; }
        footer.site-footer { border-top: 1px solid var(--border); background: var(--surface); }
        .footer-inner { max-width: 1080px; margin: 0 auto; padding: 1.25rem 1.5rem; font-size: 0.82rem; color: var(--muted-700); display: flex; flex-wrap: wrap; gap: 0.5rem 1.5rem; justify-content: space-between; }

        @media (max-width: 860px) {
            .features { grid-template-columns: 1fr; }
            h1 { font-size: 1.85rem; }
            .hero { padding: 2.25rem 0 1.75rem 0; }
        }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <a class="brand-lockup" href="{{ url('/') }}">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#ffffff" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M12 3l7 3v5c0 4.5-2.9 8.4-7 10-4.1-1.6-7-5.5-7-10V6l7-3z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </span>
                <span>
                    <span class="brand-word">BAKAS</span>
                    <span class="brand-sub">Grade management &amp; verification</span>
                </span>
            </a>

            @auth
                <a class="header-cta" href="{{ route('dashboard') }}">Open dashboard</a>
            @else
                <a class="header-cta" href="{{ route('login') }}">Sign in</a>
            @endauth
        </div>
    </header>

    <main>
        <section class="hero" aria-labelledby="hero-heading">
            <p class="eyebrow">Tamper-evident grade management</p>
            <h1 id="hero-heading">Grades you can verify. Changes you can trace.</h1>
            <p>
                BAKAS carries academic grades from approved grading formulas through attested submission
                and multi-person correction approvals — sealing every decision into a hash-chained ledger
                and issuing signed grade slips that anyone can verify.
            </p>
            <div class="hero-actions">
                @auth
                    <a class="btn-primary" href="{{ route('dashboard') }}">Open dashboard</a>
                @else
                    <a class="btn-primary" href="{{ route('login') }}">Sign in to BAKAS</a>
                @endauth
                <span class="hero-hint">Public <a href="{{ route('slips.verify.show', ['token' => str_repeat('0', 64)]) }}">slip verification</a> via the QR code on a grade slip.</span>
            </div>
        </section>

        <section class="features" aria-label="How BAKAS protects grades">
            <article class="feature">
                <span class="feature-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#1F6B4C" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M12 3l7 3v5c0 4.5-2.9 8.4-7 10-4.1-1.6-7-5.5-7-10V6l7-3z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </span>
                <h2>Sealed grade ledger</h2>
                <p>Every submission, approval and applied correction is appended to a hash-chained ledger.
                   Unauthorized changes are detectable, and reconciliation flags mismatches for investigation.</p>
            </article>

            <article class="feature">
                <span class="feature-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#1F6B4C" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <circle cx="9" cy="8" r="3"/>
                        <path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/>
                        <path d="M16 11l2 2 4-4"/>
                    </svg>
                </span>
                <h2>Multi-person corrections</h2>
                <p>Submitted grades cannot be edited directly. Corrections need an instructor request,
                   independent Program Head and College Dean approval (or VPAA after the deadline),
                   and a Registrar to apply them — nobody approves their own request.</p>
            </article>

            <article class="feature">
                <span class="feature-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#1F6B4C" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <rect x="4" y="4" width="6" height="6"/>
                        <rect x="14" y="4" width="6" height="6"/>
                        <rect x="4" y="14" width="6" height="6"/>
                        <path d="M14 16h2v2h-2zM18 18h2v2h-2z"/>
                    </svg>
                </span>
                <h2>Verifiable grade slips</h2>
                <p>The Registrar issues signed PDF slips with a QR code. Anyone can check a slip's status
                   publicly — Valid, Superseded, Revoked or Invalid — without exposing names, student
                   numbers or grades.</p>
            </article>
        </section>

        <section class="verify-note" aria-label="Privacy note">
            <p>
                <span class="note-strong">Privacy by default.</span>
                Students see only their own grades and history; the public slip check discloses validity
                only; external verifiers need no account.
            </p>
        </section>
    </main>

    <footer class="site-footer">
        <div class="footer-inner">
            <span>BAKAS — Tamper-Evident Grade Management and Verification System</span>
            <span>Institutional prototype · synthetic data only · not government- or school-certified</span>
        </div>
    </footer>
</body>
</html>
