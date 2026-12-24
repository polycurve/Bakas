@extends('layouts.auth')

@section('title', 'Change password · BAKAS')

@section('content')
    <h1>Change your temporary password</h1>

    @if ($errors->any())
        <div role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('security.first-login-password.update') }}">
        @csrf

        <label for="password">New password</label>
        <input id="password" name="password" type="password" required autocomplete="new-password" minlength="12">

        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">

        <button type="submit">Change password</button>
        <p class="note">After changing your password you will sign in again.</p>
    </form>
@endsection
