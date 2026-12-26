@extends('layouts.auth')

@section('title', 'Sign in · BAKAS')

@section('content')
    <h1>Sign in to BAKAS</h1>

    <form method="POST" action="{{ route('login.store') }}">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autofocus autocomplete="username"
               inputmode="email" value="{{ old('email') }}" placeholder="you@school.edu" @if ($errors->has('email')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="password">Password</label>
        <div class="password-field">
            <input id="password" name="password" type="password" required autocomplete="current-password" @if ($errors->has('password')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <button type="button" class="toggle-button" data-password-toggle
                    aria-controls="password" aria-pressed="false" aria-label="Show password">Show</button>
        </div>

        <button type="submit"><x-icon name="log-in" :size="20" />Sign in</button>
    </form>

    <div class="auth-links">
        <a href="{{ route('password.request') }}">Forgot your password?</a>
    </div>

    <p class="auth-help">
        Staff accounts require a one-time code after your password on first sign-in.
        Never share your password, one-time codes, or recovery codes with anyone.
    </p>

@endsection
