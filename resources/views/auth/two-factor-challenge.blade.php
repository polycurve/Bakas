@extends('layouts.auth')

@section('title', 'Two-factor verification · BAKAS')

@section('content')
    <h1>Two-factor verification</h1>

    <form method="POST" action="{{ route('two-factor-challenge.store') }}">
        @csrf

        <label for="code">Authentication code</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" @if ($errors->has('code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="recovery_code">or recovery code</label>
        <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" @if ($errors->has('recovery_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <button type="submit">Verify</button>
    </form>
@endsection
