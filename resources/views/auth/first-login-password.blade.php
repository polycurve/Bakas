@extends('layouts.auth')

@section('title', 'Change password · BAKAS')

@section('content')
    <h1>Change your temporary password</h1>

    <form method="POST" action="{{ route('security.first-login-password.update') }}">
        @csrf

        <label for="password">New password</label>
        <input id="password" name="password" type="password" required autocomplete="new-password" minlength="15" data-password-strength-input @if ($errors->has('password')) aria-invalid="true" aria-describedby="form-errors" @endif>
        @include('partials.password-strength', ['strengthFieldId' => 'password'])

        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" @if ($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit">Change password</button>
        <p class="note">After changing your password you will sign in again.</p>
    </form>
@endsection
