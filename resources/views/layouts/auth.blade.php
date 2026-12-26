<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="page-auth">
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
                    <div id="form-errors" role="alert" tabindex="-1">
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
