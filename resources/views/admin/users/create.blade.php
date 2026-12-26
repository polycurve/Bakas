@extends('layouts.app')

@section('title', 'Create user account · BAKAS')

@section('content')
    <h1>Create user account</h1>

    <form method="POST" action="{{ route('admin.users.store') }}">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email') }}">

        <label for="display_name">Display name</label>
        <input id="display_name" name="display_name" type="text" required value="{{ old('display_name') }}">

        <label for="role_code">Role</label>
        <select id="role_code" name="role_code" required>
            @foreach (['INSTRUCTOR', 'PROGRAM_HEAD', 'COLLEGE_DEAN', 'VPAA', 'REGISTRAR', 'STUDENT', 'AUDITOR'] as $role)
                <option value="{{ $role }}" @selected(old('role_code') === $role)>{{ \App\Support\Ui\StatusCatalog::label('role', $role) }}</option>
            @endforeach
        </select>
        <p class="note">Administrator accounts are bootstrap-only and cannot be created here.</p>

        <label for="student_number">Student number (optional)</label>
        <input id="student_number" name="student_number" type="text" value="{{ old('student_number') }}">

        <label for="reason">Authorized request reference / reason</label>
        <input id="reason" name="reason" type="text" value="{{ old('reason') }}">

        <button type="submit">Create account</button>
    </form>

    <p><a href="{{ route('admin.users.index') }}">Back to user accounts</a></p>
@endsection
