@extends('layouts.auth')

@section('title', 'Sign in · BAKAS')

@section('content')
    <h1>Sign in to BAKAS</h1>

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

    <form method="POST" action="{{ route('login.store') }}">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autofocus autocomplete="username"
               inputmode="email" value="{{ old('email') }}" placeholder="you@school.edu">

        <label for="password">Password</label>
        <div class="password-field">
            <input id="password" name="password" type="password" required autocomplete="current-password">
            <button type="button" class="toggle-button" data-password-toggle
                    aria-controls="password" aria-pressed="false" aria-label="Show password">Show</button>
        </div>

        <button type="submit">Sign in</button>
    </form>

    <div class="auth-links">
        <a href="{{ route('password.request') }}">Forgot your password?</a>
    </div>

    <p class="auth-help">
        Staff accounts require a one-time code after your password on first sign-in.
        Never share your password, one-time codes, or recovery codes with anyone.
    </p>

    <script>
        (function () {
            var toggle = document.querySelector('[data-password-toggle]');
            var input = document.getElementById('password');
            if (!toggle || !input) {
                return;
            }
            toggle.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
                toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                toggle.textContent = show ? 'Hide' : 'Show';
                input.focus();
            });
        })();
    </script>
@endsection
