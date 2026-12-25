<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
    <style>
        :root {
            --bg: #ffffff;
            --surface: #f8f9fa;
            --text: #1a1a1a;
            --muted: #666666;
            --border: #cccccc;
            --focus: #0057b8;
            --error: #a41e2c;
            --error-bg: #fbecec;
            --status-bg: #eef6ff;
            --header-bg: #1f2a37;
            --header-text: #ffffff;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size: 1rem; line-height: 1.5; }
        header.app-bar { background: var(--header-bg); color: var(--header-text); padding: 0.75rem 1.5rem; }
        header.app-bar .bar-inner { max-width: 960px; margin: 0 auto; display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
        header.app-bar .brand { font-weight: 700; font-size: 1.1rem; letter-spacing: 0.04em; color: var(--header-text); text-decoration: none; }
        header.app-bar nav { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
        header.app-bar nav a { color: var(--header-text); text-decoration: underline; font-size: 0.95rem; }
        header.app-bar nav form { margin: 0; }
        header.app-bar nav button[type="submit"] {
            background: transparent; border: 1px solid var(--header-text); color: var(--header-text);
            padding: 0.3rem 0.7rem; border-radius: 4px; font-size: 0.9rem; cursor: pointer;
        }
        header.app-bar nav button[type="submit"]:hover { background: rgba(255, 255, 255, 0.15); }
        main.wrap { max-width: 960px; margin: 1.5rem auto; padding: 0 1.5rem 2rem 1.5rem; }
        section.panel { padding: 1.5rem; margin: 0 0 1.5rem 0; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); overflow-x: auto; }
        h1 { font-size: 1.4rem; margin: 0 0 1rem 0; font-weight: 600; }
        h2 { font-size: 1.1rem; margin: 0 0 1rem 0; font-weight: 600; }
        p { margin: 0 0 1rem 0; color: var(--text); }
        .note { font-size: 0.875rem; color: var(--muted); margin-top: 0.75rem; }
        label { display: block; font-size: 0.875rem; font-weight: 600; margin: 1rem 0 0.35rem 0; color: var(--text); }
        input[type="email"],
        input[type="password"],
        input[type="text"],
        input[type="search"],
        input[type="tel"],
        select {
            width: 100%; padding: 0.55rem 0.65rem; font-size: 1rem; border: 1px solid var(--border); border-radius: 4px; background: #ffffff; color: var(--text);
        }
        input:focus, select:focus, button:focus, a:focus { outline: 2px solid var(--focus); border-color: var(--focus); }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.9rem; background: #eef0f3; padding: 0.15rem 0.3rem; border-radius: 4px; word-break: break-all; white-space: pre-wrap; }
        .secret-box { margin: 1rem 0; padding: 1rem; border: 1px dashed var(--border); border-radius: 4px; background: #ffffff; }
        ul.codes { list-style: none; padding: 0; margin: 1rem 0 0 0; columns: 4; column-gap: 1rem; }
        ul.codes li { break-inside: avoid; margin: 0 0 0.5rem 0; }
        ul.codes li code { background: #e7f0ff; padding: 0.25rem 0.5rem; border-radius: 4px; }
        button[type="submit"] {
            margin-top: 1.25rem; padding: 0.6rem 1rem; font-size: 1rem; font-weight: 600; color: #ffffff; background: var(--focus); border: none; border-radius: 4px; cursor: pointer;
        }
        button[type="submit"]:hover { background: #004494; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { text-align: left; padding: 0.5rem 0.6rem; border-bottom: 1px solid var(--border); font-size: 0.9rem; vertical-align: top; }
        th { font-weight: 600; background: #eef0f3; }
        dl.meta { display: grid; grid-template-columns: max-content 1fr; gap: 0.4rem 1rem; margin: 0 0 1rem 0; }
        dl.meta dt { font-weight: 600; font-size: 0.9rem; }
        dl.meta dd { margin: 0; font-size: 0.9rem; }
        [role="alert"], [role="status"] { margin: 0 0 1.25rem 0; padding: 0.75rem 1rem; border-radius: 4px; font-size: 0.9rem; }
        [role="alert"] { background: var(--error-bg); color: var(--error); border: 1px solid var(--error); }
        [role="status"] { background: var(--status-bg); color: #004085; border: 1px solid #b3d7ff; }
        [role="alert"] ul { margin: 0.4rem 0 0 0; padding-left: 1.2rem; }
        [role="alert"] li { margin: 0.2rem 0; }
        a { color: var(--focus); }
    </style>
</head>
<body>
    <header class="app-bar">
        <div class="bar-inner">
            <a class="brand" href="{{ route('dashboard') }}">BAKAS</a>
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
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Sign out</button>
                </form>
            </nav>
        </div>
    </header>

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

    @stack('scripts')
</body>
</html>
