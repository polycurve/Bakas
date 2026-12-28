@props([
    'id' => null,
    'name',
    'errorKey' => null,
    'autocomplete' => null,
    'required' => false,
    'minlength' => null,
    'autofocus' => false,
    'placeholder' => null,
    'strength' => false,
])
@php
    $fieldId = $id ?? $name;
    $errorField = $errorKey ?? $name;
    $hasError = isset($errors) && $errors->has($errorField);
@endphp
<div class="password-field" data-password-field>
    <input id="{{ $fieldId }}" name="{{ $name }}" type="password"
        @if ($autocomplete !== null) autocomplete="{{ $autocomplete }}" @endif
        @if ($required) required @endif
        @if ($minlength !== null) minlength="{{ $minlength }}" @endif
        @if ($autofocus) autofocus @endif
        @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif
        @if ($strength) data-password-strength-input @endif
        @if ($hasError) aria-invalid="true" aria-describedby="form-errors" @endif
        {{ $attributes }}>
    <button type="button" class="password-toggle" data-password-toggle aria-controls="{{ $fieldId }}" aria-pressed="false" aria-label="Show password">
        <x-icon name="eye" :size="20" class="password-toggle-icon password-toggle-icon--show" />
        <x-icon name="eye-off" :size="20" class="password-toggle-icon password-toggle-icon--hide" />
    </button>
</div>
@if ($strength)
    @include('partials.password-strength', ['strengthFieldId' => $fieldId])
@endif
