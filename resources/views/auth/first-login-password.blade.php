@extends('layouts.auth')

@section('title', 'Change password · BAKAS')
@section('body-class', 'page-auth--compact')

@section('content')
    <h1>Change your temporary password</h1>

    <form method="POST" action="{{ route('security.first-login-password.update') }}" class="form-narrow" data-loading-message="Changing your password, please wait.">
        @csrf

        <label for="password">New password</label>
        <x-password-field id="password" name="password" autocomplete="new-password" minlength="15" required :strength="true" />

        <label for="password_confirmation">Confirm password</label>
        <x-password-field id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />

        <button type="submit" data-loading-label="Changing password…">Change password</button>
        <p class="note">After changing your password you will sign in again.</p>
    </form>
@endsection
