@extends('layouts.app')

@section('title', 'Create user account · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Create user account</h1>
            <p class="page-subtitle">The new user signs in with a one-time temporary password and sets their own at first sign-in.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.users.store') }}" class="form-grid" data-loading-message="Creating the user account — please wait.">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email') }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="display_name">Display name</label>
        <input id="display_name" name="display_name" type="text" required value="{{ old('display_name') }}" @if ($errors->has('display_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="role_code">Role</label>
        <select id="role_code" name="role_code" required @if ($errors->has('role_code')) aria-invalid="true" aria-describedby="form-errors" @endif>
            @foreach (['INSTRUCTOR', 'PROGRAM_HEAD', 'COLLEGE_DEAN', 'VPAA', 'REGISTRAR', 'STUDENT', 'AUDITOR'] as $role)
                <option value="{{ $role }}" @selected(old('role_code') === $role)>{{ \App\Support\Ui\StatusCatalog::label('role', $role) }}</option>
            @endforeach
        </select>
        <p class="note">Administrator accounts are bootstrap-only and cannot be created here.</p>

        <label for="student_number">Student number (optional)</label>
        <input id="student_number" name="student_number" type="text" value="{{ old('student_number') }}" @if ($errors->has('student_number')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="reason">Authorized request reference / reason</label>
        <input id="reason" name="reason" type="text" value="{{ old('reason') }}" @if ($errors->has('reason')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit" data-loading-label="Creating account…">Create account</button>
    </form>

    <p><a href="{{ route('admin.users.index') }}">Back to user accounts</a></p>
@endsection
