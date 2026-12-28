@extends('layouts.app')

@section('title', 'User accounts · BAKAS')

@section('content')
    <h1>User accounts</h1>

    <p><a href="{{ route('admin.users.create') }}">Create account</a></p>

    <form method="GET" action="{{ route('admin.users.index') }}" data-loading-message="Searching user accounts — please wait.">
        <label for="q">Search accounts</label>
        <input id="q" name="q" type="search" value="{{ request('q') }}" @if ($errors->has('q')) aria-invalid="true" aria-describedby="form-errors" @endif>
        <button type="submit" data-loading-label="Searching…">Search</button>
    </form>

    @if ($users->isEmpty())
        <p>No accounts found.</p>
    @else
        @include('partials.table-tools')
        <table data-table-enhance>
            <thead>
                <tr>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="display_name">Display name<x-icon name="arrow-up-down" :size="12" /></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="email">Email<x-icon name="arrow-up-down" :size="12" /></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="role">Role<x-icon name="arrow-up-down" :size="12" /></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="active">Active<x-icon name="arrow-up-down" :size="12" /></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="password_change">Must change password<x-icon name="arrow-up-down" :size="12" /></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="student_number">Student number<x-icon name="arrow-up-down" :size="12" /></button></th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td>{{ $user->display_name }}</td>
                        <td>{{ $user->email }}</td>
                        <td><x-status-badge kind="role" :value="$user->role_code" /></td>
                        <td><x-status-badge kind="active" :value="$user->is_active ? 'ACTIVE' : 'INACTIVE'" /></td>
                        <td><x-status-badge kind="password_change" :value="$user->must_change_password ? 'REQUIRED' : 'NOT_REQUIRED'" /></td>
                        <td>{{ $user->student_number ?? '—' }}</td>
                        <td><a href="{{ route('admin.users.show', $user) }}">View</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $users->links() }}
    @endif
@endsection
