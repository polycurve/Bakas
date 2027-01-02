@extends('layouts.auth')

@section('title', 'Two-factor verification · BAKAS')

@section('content')
    <h1>Two-factor verification</h1>

    <form method="POST" action="{{ route('two-factor-challenge.store') }}" class="form-narrow" data-loading-message="Checking your verification code — please wait.">
        @csrf

        <label for="code">Authentication code</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="\s*([0-9]\s*){6}" maxlength="16" autocomplete="one-time-code" @if ($errors->has('code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="recovery_code">or recovery code</label>
        <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" @if ($errors->has('recovery_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit" data-loading-label="Verifying code…">Verify</button>
    </form>
@endsection
