@extends('layouts.app')

@section('title', 'Formula versions · BAKAS')

@section('content')
    @if (isset($section))
        <h1>Grade formula — {{ $section->subject_code }} {{ $section->section_code }} ({{ $section->term_code }})</h1>
    @else
        <h1>Grade formula versions</h1>
    @endif

    <p class="note">
        Conversion assumption: ROUND_HALF_UP to one decimal (tentative; Registrar confirmation pending).
        A formula version locks once any grade using it is submitted — create a new version instead of
        editing a locked one.
    </p>

    @if (isset($section))
        <p><a href="{{ route('instructor.sections.gradebook', $section->section_id) }}">Back to gradebook</a></p>

        <form method="POST" action="{{ route('instructor.sections.formulas.store', $section->section_id) }}">
            @csrf

            <label for="formula_name">Formula name</label>
            <input id="formula_name" name="formula_name" type="text" required maxlength="120" value="{{ old('formula_name') }}">

            <label for="definition_json">Definition (JSON)</label>
            <textarea id="definition_json" name="definition_json" required rows="10">{{ old('definition_json', '{"formula_type":"WEIGHTED_COMPONENTS","components":[{"code":"QUIZZES","label":"Quizzes","maximum_score":"100.00","weight_percent":"30.00"},{"code":"OUTPUTS","label":"Outputs","maximum_score":"100.00","weight_percent":"30.00"},{"code":"EXAMS","label":"Exams","maximum_score":"100.00","weight_percent":"40.00"}]}') }}</textarea>

            <button type="submit">Create formula version</button>
        </form>
    @endif

    @if (isset($versions) && $versions->isEmpty())
        <p>No formula versions yet.</p>
    @endif

    @if (isset($versions))
        @foreach ($versions as $version)
            <h2>Version {{ $version->version_no }} — {{ $version->formula_name }}</h2>

            <p>{{ $version->is_active ? 'Active' : 'Inactive' }} · {{ $version->locked_at_utc ? 'Locked' : 'Editable' }}</p>

            <pre>{{ $version->definition_json }}</pre>

            @if ($version->editable)
                <form method="POST" action="{{ route('instructor.formula-versions.update', $version->formula_version_id) }}">
                    @method('PATCH')
                    @csrf

                    <label for="formula_name_{{ $version->formula_version_id }}">Formula name</label>
                    <input id="formula_name_{{ $version->formula_version_id }}" name="formula_name" type="text"
                           required maxlength="120" value="{{ old('formula_name', $version->formula_name) }}">

                    <label for="definition_json_{{ $version->formula_version_id }}">Definition (JSON)</label>
                    <textarea id="definition_json_{{ $version->formula_version_id }}" name="definition_json"
                              required rows="8">{{ old('definition_json', $version->definition_json) }}</textarea>

                    <button type="submit">Save version</button>
                </form>
            @endif
        @endforeach
    @endif
@endsection
