<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BAKAS — Tamper-Evident Grade Management and Verification</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="page-public">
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
