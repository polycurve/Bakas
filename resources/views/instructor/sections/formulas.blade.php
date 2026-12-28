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
        A formula version locks once any grade using it is saved or submitted — create a new version instead of
        editing a locked one. Component weights must total exactly 100.00%.
    </p>

    <div class="formula-guidance" data-passing-threshold>
        <span class="formula-guidance-item"><x-icon name="badge-check" :size="16" />Passing threshold: 75.0% and above (SEAIT 3.0 or better)</span>
        <span class="formula-guidance-item"><x-icon name="layers" :size="16" />Component type: Weighted component</span>
    </div>

    @if (isset($section))
        <p><a href="{{ route('instructor.sections.gradebook', $section->section_id) }}">Back to gradebook</a></p>

        @php
            $defaultDefinition = '{"formula_type":"WEIGHTED_COMPONENTS","components":[{"code":"QUIZZES","label":"Quizzes","maximum_score":"100.00","weight_percent":"30.00"},{"code":"OUTPUTS","label":"Outputs","maximum_score":"100.00","weight_percent":"30.00"},{"code":"EXAMS","label":"Exams","maximum_score":"100.00","weight_percent":"40.00"}]}';
            $decodedCreate = json_decode((string) old('definition_json', $defaultDefinition), true);
            $createComponents = is_array($decodedCreate['components'] ?? null) ? $decodedCreate['components'] : [];
            if ($createComponents === []) {
                $createComponents = [['code' => '', 'label' => '', 'maximum_score' => '', 'weight_percent' => '']];
            }
        @endphp

        <form method="POST" action="{{ route('instructor.sections.formulas.store', $section->section_id) }}" data-formula-editor>
            @csrf

            <label for="formula_name">Formula name</label>
            <input id="formula_name" name="formula_name" type="text" required maxlength="120" value="{{ old('formula_name', $section->subject_code.' '.$section->section_code.' Grade Formula') }}" @if ($errors->has('formula_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

            @include('instructor.sections.partials.formula-components', [
                'components' => $createComponents,
                'idPrefix' => 'create',
            ])

            <input type="hidden" name="definition_json" value="{{ old('definition_json', $defaultDefinition) }}">

            <noscript>
                <label for="definition_json">Definition (JSON)</label>
                <textarea id="definition_json" name="definition_json" required rows="10" @if ($errors->has('definition_json')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('definition_json', $defaultDefinition) }}</textarea>
            </noscript>

            <button type="submit" data-loading-label="Creating version…">Create formula version</button>
        </form>
    @endif

    <h2 class="formula-history-heading">Version history</h2>

    @if (isset($versions) && $versions->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="list-checks" :size="24" /></span>
            <div>
                <p class="empty-title">No formula versions yet.</p>
                <p class="note">Create the first version above — weights must total exactly 100.00%.</p>
            </div>
        </div>
    @endif

    @if (isset($versions))
        @foreach ($versions as $version)
            <h2>Version {{ $version->version_no }} — {{ $version->formula_name }}</h2>

            <p>{{ $version->is_active ? 'Active' : 'Inactive' }} · {{ $version->locked_at_utc ? 'Locked' : 'Editable' }}</p>

            <details class="formula-json-preview" data-formula-json-details>
                <summary><x-icon name="file-text" :size="16" />Advanced: read-only definition JSON</summary>
                <p class="note">Stored definition (read-only).</p>
                <pre data-formula-preview>{{ $version->definition_json }}</pre>
            </details>

            @if ($version->editable)
                @php
                    $decodedVersion = json_decode((string) old('definition_json', $version->definition_json), true);
                    $versionComponents = is_array($decodedVersion['components'] ?? null) ? $decodedVersion['components'] : [];
                    if ($versionComponents === []) {
                        $versionComponents = [['code' => '', 'label' => '', 'maximum_score' => '', 'weight_percent' => '']];
                    }
                @endphp

                <form method="POST" action="{{ route('instructor.formula-versions.update', $version->formula_version_id) }}" data-formula-editor>
                    @method('PATCH')
                    @csrf

                    <label for="formula_name_{{ $version->formula_version_id }}">Formula name</label>
                    <input id="formula_name_{{ $version->formula_version_id }}" name="formula_name" type="text"
                           required maxlength="120" value="{{ old('formula_name', $version->formula_name) }}" @if ($errors->has('formula_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

                    @include('instructor.sections.partials.formula-components', [
                        'components' => $versionComponents,
                        'idPrefix' => 'version_'.$version->formula_version_id,
                    ])

                    <input type="hidden" name="definition_json" value="{{ old('definition_json', $version->definition_json) }}">

                    <noscript>
                        <label for="definition_json_{{ $version->formula_version_id }}">Definition (JSON)</label>
                        <textarea id="definition_json_{{ $version->formula_version_id }}" name="definition_json"
                                  required rows="8" @if ($errors->has('definition_json')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('definition_json', $version->definition_json) }}</textarea>
                    </noscript>

                    <button type="submit" data-loading-label="Saving version…">Save version</button>
                </form>
            @endif
        @endforeach
    @endif

    @once
        @push('scripts')
            <script src="{{ asset('js/formula-editor.js') }}" defer></script>
        @endpush
    @endonce
@endsection
