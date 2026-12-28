@extends('layouts.auth')

@section('title', 'Save your recovery codes · BAKAS')

@section('content')
    <h1>Save your recovery codes</h1>

    <ol class="step-indicator" data-step-indicator aria-label="Two-factor enrollment progress">
        <li data-step="1" data-state="done"><span class="step-number">Step 1</span><span>Scan or add setup key</span></li>
        <li data-step="2" data-state="done"><span class="step-number">Step 2</span><span>Confirm code</span></li>
        <li data-step="3" data-state="current" aria-current="step"><span class="step-number">Step 3</span><span>Save recovery codes</span></li>
    </ol>
    <p class="step-count note">Step 3 of 3</p>

    <p role="status">Two-factor authentication is confirmed. Save these recovery codes now — each code
    works once, and they will not be shown again.</p>

    <ul class="codes">
        @foreach ($codes as $code)
            <li><code>{{ $code }}</code></li>
        @endforeach
    </ul>

    <form method="POST" action="{{ route('security.first-factor-enrollment.acknowledge') }}" data-loading-message="Finishing two-factor setup — please wait.">
        @csrf

        <button type="submit" data-loading-label="Continuing…">I have saved my recovery codes</button>
    </form>
@endsection
