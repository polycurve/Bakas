<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
    <style>
        /* BAKAS design tokens (blueprint §9.2). See DESIGN.md (repo root). */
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
            --warning-700: #B57919;
            --warning-text: #101A14;
            --danger-700: #B42318;
            --bg: #F7F9F7;
            --text: #17221C;
            --muted: #53625A;
            --focus: #1F6B4C;
            --error: #B42318;
            --error-bg: #FDECEA;
            --status-bg: #E9F2ED;
            --header-bg: #123B2A;
            --header-text: #FFFFFF;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size: 1rem; line-height: 1.5; }
        .shell { display: flex; align-items: stretch; min-height: 100vh; }
        .sidebar {
            width: 248px; flex: 0 0 248px; background: var(--brand-900); color: var(--header-text);
            padding: 1.5rem 1rem; display: flex; flex-direction: column; gap: 1.25rem;
            position: sticky; top: 0; height: 100vh; overflow-y: auto;
        }
        .sidebar .brand { color: var(--header-text); font-weight: 700; font-size: 1.35rem; letter-spacing: 0.02em; color: #fff; text-decoration: none; }
        .sidebar .shell-subtitle { margin: -0.9rem 0 0 0; font-size: 0.8rem; color: #BFD3C7; }
        .sidebar nav { display: flex; flex-direction: column; flex-wrap: wrap; align-items: stretch; gap: 0.3rem; }
        .sidebar nav a { color: #EAF2ED; text-decoration: none; font-size: 0.95rem; padding: 0.5rem 0.75rem; border-radius: 6px; }
        .sidebar nav a:hover { background: var(--brand-800); }
        .sidebar nav a:focus { outline: 2px solid #ffffff; outline-offset: 2px; }
        .sidebar .sidebar-footer { margin-top: auto; }
        .sidebar .sidebar-footer form { margin: 0; }
        .sidebar .sidebar-footer button[type="submit"] {
            background: transparent; border: 1px solid #7FA08F; color: #fff; width: 100%;
            padding: 0.55rem 0.75rem; border-radius: 6px; font-size: 0.95rem; cursor: pointer;
        }
        .sidebar .sidebar-footer button[type="submit"]:hover { background: var(--brand-800); }
        main.wrap { flex: 1 1 auto; min-width: 0; width: 100%; max-width: 1440px; margin: 0 auto; padding: 1.5rem 2rem 3rem 2rem; }
        section.panel { padding: 1.5rem; margin: 0 0 1.5rem 0; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); overflow-x: auto; }
        .stat-grid { list-style: none; margin: 0 0 1rem 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 0.75rem; }
        .stat-card { border: 1px solid var(--border); border-radius: 10px; padding: 0.9rem 1rem; background: var(--surface); }
        .stat-value { display: block; font-size: 1.6rem; font-weight: 700; line-height: 1.2; color: var(--ink-900); font-variant-numeric: tabular-nums; }
        .stat-label { display: block; margin-top: 0.25rem; font-size: 0.85rem; color: var(--muted-700); }
        .badge { display: inline-block; padding: 0.15rem 0.5rem; border-radius: 6px; font-size: 0.8rem; font-weight: 600; line-height: 1.4; border: 1px solid var(--border); background: var(--page-bg); color: var(--muted-700); white-space: nowrap; }
        .badge--success { background: var(--status-bg); color: var(--brand-800); border-color: var(--brand-700); }
        .badge--info { background: #EEF3F0; color: var(--ink-900); border-color: var(--control-border); }
        .badge--warning { background: var(--warning-700); color: var(--warning-text); border-color: var(--warning-700); }
        .badge--danger { background: var(--error-bg); color: var(--danger-700); border-color: var(--danger-700); }
        .skip-link { position: absolute; left: -9999px; top: 0; z-index: 100; padding: 0.6rem 1rem; background: var(--brand-900); color: #ffffff; text-decoration: none; font-weight: 600; border-radius: 0 0 6px 0; }
        .skip-link:focus { left: 0; outline: 2px solid #ffffff; outline-offset: -4px; }
        h1 { font-size: 1.4rem; margin: 0 0 1rem 0; font-weight: 600; color: var(--ink-900); }
        h2 { font-size: 1.1rem; margin: 0 0 1rem 0; font-weight: 600; color: var(--ink-900); }
        p { margin: 0 0 1rem 0; color: var(--text); }
        .note { font-size: 0.875rem; color: var(--muted-700); margin-top: 0.75rem; }
        label { display: block; font-size: 0.875rem; font-weight: 600; margin: 1rem 0 0.35rem 0; color: var(--text); }
        input[type="email"],
        input[type="password"],
        input[type="text"],
        input[type="search"],
        input[type="tel"],
        input[type="datetime-local"],
        input[type="date"],
        select,
        textarea {
            width: 100%; padding: 0.55rem 0.65rem; font-size: 1rem; border: 1px solid var(--control-border); border-radius: 6px; background: #ffffff; color: var(--text);
        }
        input:focus, select:focus, textarea:focus, button:focus, a:focus { outline: 2px solid var(--focus); outline-offset: 1px; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.9rem; background: #EEF3F0; padding: 0.15rem 0.3rem; border-radius: 4px; word-break: break-all; white-space: pre-wrap; }
        .secret-box { margin: 1rem 0; padding: 1rem; border: 1px dashed var(--control-border); border-radius: 10px; background: var(--surface); }
        ul.codes { list-style: none; padding: 0; margin: 1rem 0 0 0; columns: 4; column-gap: 1rem; }
        ul.codes li { break-inside: avoid; margin: 0 0 0.5rem 0; }
        ul.codes li code { background: #E9F2ED; padding: 0.25rem 0.5rem; border-radius: 4px; }
        button[type="submit"] {
            margin-top: 1.25rem; padding: 0.6rem 1rem; font-size: 1rem; font-weight: 600; color: #ffffff; background: var(--brand-700); border: none; border-radius: 6px; cursor: pointer;
        }
        button[type="submit"]:hover { background: var(--brand-800); }
        button[type="submit"].button-danger { background: var(--danger-700); }
        button[type="submit"].button-danger:hover { background: #8F1C13; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { text-align: left; padding: 0.5rem 0.6rem; border-bottom: 1px solid var(--border); font-size: 0.9rem; vertical-align: top; }
        th { font-weight: 600; background: #EEF3F0; color: var(--ink-900); }
        dl.meta { display: grid; grid-template-columns: max-content 1fr; gap: 0.4rem 1rem; margin: 0 0 1rem 0; }
        dl.meta dt { font-weight: 600; font-size: 0.9rem; }
        dl.meta dd { margin: 0; font-size: 0.9rem; }
        [role="alert"], [role="status"] { margin: 0 0 1.25rem 0; padding: 0.75rem 1rem; border-radius: 6px; font-size: 0.9rem; }
        [role="alert"] { background: var(--error-bg); color: var(--danger-700); border: 1px solid var(--danger-700); }
        [role="status"] { background: var(--status-bg); color: var(--brand-800); border: 1px solid var(--brand-700); }
        [role="alert"] ul { margin: 0.4rem 0 0 0; padding-left: 1.2rem; }
        [role="alert"] li { margin: 0.2rem 0; }
        a { color: var(--brand-700); }
        @media (max-width: 767px) {
            .shell { flex-direction: column; }
            .sidebar {
                width: 100%; flex: none; height: auto; position: static;
                padding: 1rem; gap: 0.75rem;
            }
            .sidebar .shell-subtitle { margin: -0.6rem 0 0 0; }
            .sidebar nav { flex-direction: row; }
            .sidebar nav a { padding: 0.4rem 0.6rem; }
            .sidebar .sidebar-footer { margin-top: 0.25rem; }
            main.wrap { padding: 1rem 1rem 2rem 1rem; }
            section.panel { padding: 1rem; }
            ul.codes { columns: 2; }
        }
    </style>
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>

    <div class="shell">
        <aside class="sidebar">
            <div>
                <a class="brand" href="{{ route('dashboard') }}">BAKAS</a>
                <p class="shell-subtitle">Grade management &amp; verification</p>
            </div>
            <nav aria-label="Main">
                <a href="{{ route('dashboard') }}"@if (request()->routeIs('dashboard')) aria-current="page"@endif>Dashboard</a>
                <a href="{{ route('profile.security') }}"@if (request()->routeIs('profile.security', 'profile.security.*')) aria-current="page"@endif>Account security</a>
                @if (auth()->user()->role_code === 'ADMINISTRATOR')
                    <a href="{{ route('admin.users.index') }}"@if (request()->routeIs('admin.users.*')) aria-current="page"@endif>Users</a>
                @endif
                @if (auth()->user()->role_code === 'REGISTRAR')
                    <a href="{{ route('registrar.departments.index') }}"@if (request()->routeIs('registrar.departments.*')) aria-current="page"@endif>Departments</a>
                    <a href="{{ route('registrar.terms.index') }}"@if (request()->routeIs('registrar.terms.*')) aria-current="page"@endif>Terms</a>
                    <a href="{{ route('registrar.subjects.index') }}"@if (request()->routeIs('registrar.subjects.*')) aria-current="page"@endif>Subjects</a>
                    <a href="{{ route('registrar.sections.index') }}"@if (request()->routeIs('registrar.sections.*')) aria-current="page"@endif>Sections</a>
                    <a href="{{ route('registrar.changes.approved') }}"@if (request()->routeIs('registrar.changes.approved')) aria-current="page"@endif>Approved corrections</a>
                    <a href="{{ route('registrar.slips.index') }}"@if (request()->routeIs('registrar.slips.*')) aria-current="page"@endif>Grade slips</a>
                    <a href="{{ route('registrar.ledger.verify') }}"@if (request()->routeIs('registrar.ledger.verify')) aria-current="page"@endif>Ledger verify</a>
                    <a href="{{ route('registrar.deadlines.index') }}"@if (request()->routeIs('registrar.deadlines.index')) aria-current="page"@endif>Deadlines &amp; INC tracker</a>
                @endif
                @if (auth()->user()->role_code === 'AUDITOR')
                    <a href="{{ route('auditor.ledger.verify') }}"@if (request()->routeIs('auditor.ledger.verify')) aria-current="page"@endif>Ledger verify</a>
                    <a href="{{ route('auditor.security-events') }}"@if (request()->routeIs('auditor.security-events')) aria-current="page"@endif>Security events</a>
                @endif
                @if (auth()->user()->role_code === 'INSTRUCTOR')
                    <a href="{{ route('instructor.sections.index') }}"@if (request()->routeIs('instructor.sections.*')) aria-current="page"@endif>My sections</a>
                    <a href="{{ route('instructor.deadlines.index') }}"@if (request()->routeIs('instructor.deadlines.index')) aria-current="page"@endif>Deadlines &amp; INC tracker</a>
                @endif
                @if (auth()->user()->role_code === 'STUDENT')
                    <a href="{{ route('student.grades.index') }}"@if (request()->routeIs('student.grades.*')) aria-current="page"@endif>My grades</a>
                    <a href="{{ route('student.concerns.index') }}"@if (request()->routeIs('student.concerns.*')) aria-current="page"@endif>Concerns</a>
                    <a href="{{ route('student.slips.index') }}"@if (request()->routeIs('student.slips.*')) aria-current="page"@endif>My slips</a>
                    <a href="{{ route('student.deadlines.index') }}"@if (request()->routeIs('student.deadlines.index')) aria-current="page"@endif>Deadlines &amp; INC</a>
                @endif
                @if (auth()->user()->role_code === 'PROGRAM_HEAD')
                    <a href="{{ route('changes.queues.program-head') }}"@if (request()->routeIs('changes.queues.program-head')) aria-current="page"@endif>Recommendations</a>
                @endif
                @if (auth()->user()->role_code === 'COLLEGE_DEAN')
                    <a href="{{ route('changes.queues.college-dean') }}"@if (request()->routeIs('changes.queues.college-dean')) aria-current="page"@endif>Change approvals</a>
                @endif
                @if (auth()->user()->role_code === 'VPAA')
                    <a href="{{ route('changes.queues.vpaa') }}"@if (request()->routeIs('changes.queues.vpaa')) aria-current="page"@endif>Post-deadline decisions</a>
                @endif
            </nav>
            <div class="sidebar-footer">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Sign out</button>
                </form>
            </div>
        </aside>

        <main id="main-content" class="wrap" tabindex="-1">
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

    <script>
        document.addEventListener('submit', function (event) {
            var form = event.target;
            var message = form instanceof HTMLFormElement ? form.getAttribute('data-confirm') : null;

            if (form instanceof HTMLFormElement && form.hasAttribute('data-passkey-resume')) {
                form.removeAttribute('data-passkey-resume');
                message = null;
            }

            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    </script>

    @stack('scripts')
</body>
</html>
