@extends('layouts.auth')

@section('title', 'Reset your password · BAKAS')

@section('content')
    <h1>Reset your password</h1>

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email') }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit">Send password reset link</button>
    </form>

    <p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
