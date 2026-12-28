@extends('layouts.auth')

@section('title', 'Set a new password · BAKAS')

@section('content')
    <h1>Set a new password</h1>

    <form method="POST" action="{{ route('password.update') }}" class="form-narrow" data-loading-message="Saving your new password — please wait.">
        @csrf

        <input type="hidden" name="token" value="{{ old('token', request('token')) }}">

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email', request('email')) }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="password">New password</label>
        <x-password-field id="password" name="password" autocomplete="new-password" minlength="15" required :strength="true" />

        <label for="password_confirmation">Confirm new password</label>
        <x-password-field id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />

        <button type="submit" data-loading-label="Resetting password…">Reset password</button>
    </form>

    <p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
