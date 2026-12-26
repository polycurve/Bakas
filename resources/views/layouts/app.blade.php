<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="page-app">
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


    @stack('scripts')
</body>
</html>
