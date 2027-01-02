@extends('layouts.app')

@section('title', 'User accounts · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>User accounts</h1>
            <p class="page-subtitle">Sign-in accounts only. No grade data is shown here.</p>
        </div>
        <div class="page-head-actions">
            <a class="btn-primary" href="{{ route('admin.users.create') }}"><x-icon name="user-plus" :size="16" />Create account</a>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.users.index') }}" data-loading-message="Searching user accounts, please wait.">
        <label for="q">Search accounts</label>
        <input id="q" name="q" type="search" value="{{ request('q') }}" @if ($errors->has('q')) aria-invalid="true" aria-describedby="form-errors" @endif>
        <button type="submit" data-loading-label="Searching…">Search</button>
    </form>

    @if ($users->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="users" :size="24" /></span>
            <div>
                <p class="empty-title">No accounts found.</p>
                <p class="note">Try a different search, or create a new account.</p>
            </div>
        </div>
    @else
        @include('partials.table-tools')
        <div class="table-wrap">
        <table data-table-enhance>
            <thead>
                <tr>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="display_name"><span class="sort-label">Display name</span><span class="sort-arrow" aria-hidden="true"><x-icon name="arrow-up-down" :size="16" /></span></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="email"><span class="sort-label">Email</span><span class="sort-arrow" aria-hidden="true"><x-icon name="arrow-up-down" :size="16" /></span></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="role"><span class="sort-label">Role</span><span class="sort-arrow" aria-hidden="true"><x-icon name="arrow-up-down" :size="16" /></span></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="active"><span class="sort-label">Active</span><span class="sort-arrow" aria-hidden="true"><x-icon name="arrow-up-down" :size="16" /></span></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="password_change"><span class="sort-label">Password change</span><span class="sort-arrow" aria-hidden="true"><x-icon name="arrow-up-down" :size="16" /></span></button></th>
                    <th scope="col"><button type="button" class="sort-button" data-sort-key="student_number"><span class="sort-label">Student number</span><span class="sort-arrow" aria-hidden="true"><x-icon name="arrow-up-down" :size="16" /></span></button></th>
                    <th scope="col" class="actions-col">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td><a class="table-row-link" href="{{ route('admin.users.show', $user) }}">{{ $user->display_name }}</a></td>
                        <td class="col-title" title="{{ $user->email }}">{{ $user->email }}</td>
                        <td><x-status-badge kind="role" :value="$user->role_code" /></td>
                        <td><x-status-badge kind="active" :value="$user->is_active ? 'ACTIVE' : 'INACTIVE'" /></td>
                        <td><x-status-badge kind="password_change" :value="$user->must_change_password ? 'REQUIRED' : 'NOT_REQUIRED'" /></td>
                        <td class="col-nowrap">{{ $user->student_number ?? '—' }}</td>
                        <td class="actions-cell"><a href="{{ route('admin.users.show', $user) }}">View</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        {{ $users->links() }}
    @endif
@endsection
