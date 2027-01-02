<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="page-auth @yield('body-class')">
    @include('partials.loading-assurance')
    <div class="auth-shell">
        <aside class="auth-brand" aria-label="About BAKAS">
            <a class="brand-lockup" href="{{ route('login') }}">
                <span class="brand-mark" aria-hidden="true">
                    <x-icon name="shield-check" :size="24" />
                </span>
                <span class="brand-word">BAKAS</span>
            </a>

            <p class="brand-tagline">Tamper-evident grade management and verification</p>
            <p class="brand-lede">
                Grades move through approved formulas, attested submission and multi-person correction
                approvals, and every decision is sealed into a verifiable ledger.
            </p>

            <ul class="brand-points">
                <li>
                    <x-icon name="check" :size="16" />
                    <span>Every grade change is recorded in a hash-chained ledger</span>
                </li>
                <li>
                    <x-icon name="check" :size="16" />
                    <span>Students see only their own records</span>
                </li>
                <li>
                    <x-icon name="check" :size="16" />
                    <span>Public slip checks reveal validity, never personal data</span>
                </li>
            </ul>

            <p class="brand-foot">Institutional prototype · synthetic data only</p>
        </aside>

        <div class="auth-main">
            <main class="card">
                @if (session('status'))
                    <p role="status"><x-icon name="circle-check" :size="20" /><span>{{ session('status') }}</span></p>
                @endif

                @if ($errors->any())
                    <div id="form-errors" role="alert" tabindex="-1">
                        <x-icon name="circle-alert" :size="20" />
                        <div>
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
