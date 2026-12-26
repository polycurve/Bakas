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
    <div class="shell">
        <aside class="sidebar">
            <div>
                <a class="brand" href="{{ route('dashboard') }}">BAKAS</a>
                <p class="shell-subtitle">Grade management &amp; verification</p>
            </div>
            <nav aria-label="Main">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <a href="{{ route('profile.security') }}">Account security</a>
                @if (auth()->user()->role_code === 'ADMINISTRATOR')
                    <a href="{{ route('admin.users.index') }}">Users</a>
                @endif
                @if (auth()->user()->role_code === 'REGISTRAR')
                    <a href="{{ route('registrar.departments.index') }}">Departments</a>
                    <a href="{{ route('registrar.terms.index') }}">Terms</a>
                    <a href="{{ route('registrar.subjects.index') }}">Subjects</a>
                    <a href="{{ route('registrar.sections.index') }}">Sections</a>
                    <a href="{{ route('registrar.changes.approved') }}">Approved corrections</a>
                    <a href="{{ route('registrar.slips.index') }}">Grade slips</a>
                    <a href="{{ route('registrar.ledger.verify') }}">Ledger verify</a>
                    <a href="{{ route('registrar.deadlines.index') }}">Deadlines &amp; INC tracker</a>
                @endif
                @if (auth()->user()->role_code === 'AUDITOR')
                    <a href="{{ route('auditor.ledger.verify') }}">Ledger verify</a>
                    <a href="{{ route('auditor.security-events') }}">Security events</a>
                @endif
                @if (auth()->user()->role_code === 'INSTRUCTOR')
                    <a href="{{ route('instructor.sections.index') }}">My sections</a>
                    <a href="{{ route('instructor.deadlines.index') }}">Deadlines &amp; INC tracker</a>
                @endif
                @if (auth()->user()->role_code === 'STUDENT')
                    <a href="{{ route('student.grades.index') }}">My grades</a>
                    <a href="{{ route('student.concerns.index') }}">Concerns</a>
                    <a href="{{ route('student.slips.index') }}">My slips</a>
                    <a href="{{ route('student.deadlines.index') }}">Deadlines &amp; INC</a>
                @endif
                @if (auth()->user()->role_code === 'PROGRAM_HEAD')
                    <a href="{{ route('changes.queues.program-head') }}">Recommendations</a>
                @endif
                @if (auth()->user()->role_code === 'COLLEGE_DEAN')
                    <a href="{{ route('changes.queues.college-dean') }}">Change approvals</a>
                @endif
                @if (auth()->user()->role_code === 'VPAA')
                    <a href="{{ route('changes.queues.vpaa') }}">Post-deadline decisions</a>
                @endif
            </nav>
            <div class="sidebar-footer">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Sign out</button>
                </form>
            </div>
        </aside>

        <main class="wrap">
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

    @stack('scripts')
</body>
</html>
