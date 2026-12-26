@extends('layouts.auth')

@section('title', 'Set a new password · BAKAS')

@section('content')
    <h1>Set a new password</h1>

    <form method="POST" action="{{ route('password.update') }}">
        @csrf

        <input type="hidden" name="token" value="{{ old('token', request('token')) }}">

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email', request('email')) }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="password">New password</label>
        <input id="password" name="password" type="password" minlength="15" autocomplete="new-password" required data-password-strength-input @if ($errors->has('password')) aria-invalid="true" aria-describedby="form-errors" @endif>
        @include('partials.password-strength', ['strengthFieldId' => 'password'])

        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required @if ($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit">Reset password</button>
    </form>

    <p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
