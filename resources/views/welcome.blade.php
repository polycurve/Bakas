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
                    <x-icon name="shield-check" :size="24" />
                </span>
                <span>
                    <span class="brand-word">BAKAS</span>
                    <span class="brand-sub">Grade management &amp; verification</span>
                </span>
            </a>

            @auth
                <a class="header-cta" href="{{ route('dashboard') }}"><x-icon name="layout-dashboard" :size="16" />Open dashboard</a>
            @else
                <a class="header-cta" href="{{ route('login') }}"><x-icon name="log-in" :size="16" />Sign in</a>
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
                    <a class="btn-primary" href="{{ route('dashboard') }}">Open dashboard<x-icon name="arrow-right" :size="16" /></a>
                @else
                    <a class="btn-primary" href="{{ route('login') }}">Sign in to BAKAS<x-icon name="arrow-right" :size="16" /></a>
                @endauth
                <span class="hero-hint">Public <a href="{{ route('slips.verify.show', ['token' => str_repeat('0', 64)]) }}">slip verification</a> via the QR code on a grade slip.</span>
            </div>
        </section>

        <section class="features" aria-label="How BAKAS protects grades">
            <article class="feature">
                <span class="feature-mark" aria-hidden="true">
                    <x-icon name="shield-check" :size="24" />
                </span>
                <h2>Sealed grade ledger</h2>
                <p>Every submission, approval and applied correction is appended to a hash-chained ledger.
                   Unauthorized changes are detectable, and reconciliation flags mismatches for investigation.</p>
            </article>

            <article class="feature">
                <span class="feature-mark" aria-hidden="true">
                    <x-icon name="user-check" :size="24" />
                </span>
                <h2>Multi-person corrections</h2>
                <p>Submitted grades cannot be edited directly. Corrections need an instructor request,
                   independent Program Head and College Dean approval (or VPAA after the deadline),
                   and a Registrar to apply them — nobody approves their own request.</p>
            </article>

            <article class="feature">
                <span class="feature-mark" aria-hidden="true">
                    <x-icon name="file-check-2" :size="24" />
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

        <section class="status-guide" data-status-guide aria-labelledby="status-guide-heading">
            <h2 id="status-guide-heading">What each slip status means</h2>
            <dl class="status-guide-list">
                <div class="status-guide-item">
                    <dt><span class="status-dot status-dot--valid" aria-hidden="true"></span>Valid</dt>
                    <dd>The slip was issued by BAKAS and has not been superseded or revoked.</dd>
                </div>
                <div class="status-guide-item">
                    <dt><span class="status-dot status-dot--superseded" aria-hidden="true"></span>Superseded</dt>
                    <dd>A newer slip replaced this one for the same term; check the latest slip instead.</dd>
                </div>
                <div class="status-guide-item">
                    <dt><span class="status-dot status-dot--revoked" aria-hidden="true"></span>Revoked</dt>
                    <dd>The Registrar revoked this slip, so it is no longer valid.</dd>
                </div>
                <div class="status-guide-item">
                    <dt><span class="status-dot status-dot--invalid" aria-hidden="true"></span>Invalid</dt>
                    <dd>The code does not match a grade slip issued by BAKAS.</dd>
                </div>
            </dl>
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
