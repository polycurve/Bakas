@extends('layouts.auth')

@section('title', 'Set a new password · BAKAS')

@section('content')
    <h1>Set a new password</h1>

    @if ($errors->any())
        <div role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('password.update') }}">
        @csrf

        <input type="hidden" name="token" value="{{ old('token', request('token')) }}">

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email', request('email')) }}">

        <label for="password">New password</label>
        <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required>

        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>

        <button type="submit">Reset password</button>
    </form>

    <p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
