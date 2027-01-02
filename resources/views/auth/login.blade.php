@extends('layouts.auth')

@section('title', 'Sign in · BAKAS')

@section('content')
    <h1>Sign in to BAKAS</h1>

    <form method="POST" action="{{ route('login.store') }}" class="form-narrow" data-loading-message="Signing you in securely — please wait.">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autofocus autocomplete="username"
               inputmode="email" value="{{ old('email') }}" placeholder="you@school.edu" @if ($errors->has('email')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="password">Password</label>
        <x-password-field id="password" name="password" autocomplete="current-password" required />

        <button type="submit" data-loading-label="Signing in…"><x-icon name="log-in" :size="20" />Sign in</button>
    </form>

    <div class="auth-links">
        <a href="{{ route('password.request') }}">Forgot your password?</a>
    </div>

    <p class="auth-help">
        Staff accounts require a one-time code after your password on first sign-in.
        Students can optionally turn on two-factor authentication under Account security.
        Never share your password, one-time codes, or recovery codes with anyone.
    </p>

@endsection
