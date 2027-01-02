@extends('layouts.app')

@section('title', 'Formula versions · BAKAS')

@section('content')
    @php
        $sectionLabel = null;
        if (isset($section)) {
            $subjectCode = (string) $section->subject_code;
            $sectionCode = (string) $section->section_code;
            $sectionLabel = preg_match('/^'.preg_quote($subjectCode, '/').'(?:[\s\-_\/]|$)/i', $sectionCode) === 1
                ? $sectionCode
                : trim($subjectCode.' '.$sectionCode);
        }
    @endphp

    <div class="page-head">
        <div>
            @if (isset($section))
                <h1>Grade formula: {{ $sectionLabel }} ({{ $section->term_code }})</h1>
            @else
                <h1>Grade formula versions</h1>
            @endif
            <p class="page-subtitle">
                Conversion assumption: ROUND_HALF_UP to one decimal (tentative; Registrar confirmation pending).
                A formula version locks once any grade using it is saved or submitted. Create a new version instead of
                editing a locked one. Component weights must total exactly 100.00%.
            </p>
        </div>
        @if (isset($section))
            <div class="page-head-actions">
                <a class="btn-secondary" href="{{ route('instructor.sections.gradebook', $section->section_id) }}">Back to gradebook</a>
            </div>
        @endif
    </div>

    <div class="formula-guidance" data-passing-threshold>
        <span class="formula-guidance-item"><x-icon name="badge-check" :size="16" />Passing threshold: 75.0% and above (3.0 or better)</span>
        <span class="formula-guidance-item"><x-icon name="layers" :size="16" />Component type: Weighted component</span>
    </div>

    @if (isset($section))
        @php
            $defaultDefinition = '{"formula_type":"WEIGHTED_COMPONENTS","components":[{"code":"QUIZZES","label":"Quizzes","maximum_score":"100.00","weight_percent":"30.00"},{"code":"OUTPUTS","label":"Outputs","maximum_score":"100.00","weight_percent":"30.00"},{"code":"EXAMS","label":"Exams","maximum_score":"100.00","weight_percent":"40.00"}]}';
            $decodedCreate = json_decode((string) old('definition_json', $defaultDefinition), true);
            $createComponents = is_array($decodedCreate['components'] ?? null) ? $decodedCreate['components'] : [];
            if ($createComponents === []) {
                $createComponents = [['code' => '', 'label' => '', 'maximum_score' => '', 'weight_percent' => '']];
            }
        @endphp

        <section class="panel" aria-labelledby="create-formula-heading">
            <h2 id="create-formula-heading">New formula version</h2>
            <form method="POST" action="{{ route('instructor.sections.formulas.store', $section->section_id) }}" data-formula-editor>
                @csrf

                <label for="formula_name">Formula name</label>
                <input id="formula_name" name="formula_name" type="text" required maxlength="120" value="{{ old('formula_name', $sectionLabel.' Grade Formula') }}" @if ($errors->has('formula_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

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
        </section>
    @endif

    <section class="panel" aria-labelledby="formula-history-heading">
    <h2 id="formula-history-heading" class="formula-history-heading">Version history</h2>

    @if (isset($versions) && $versions->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="list-checks" :size="24" /></span>
            <div>
                <p class="empty-title">No formula versions yet.</p>
                <p class="note">Create the first version above. Weights must total exactly 100.00%.</p>
            </div>
        </div>
    @endif

    @if (isset($versions))
        @foreach ($versions as $version)
            <h2>Version {{ $version->version_no }}: {{ $version->formula_name }}</h2>

            <p>{{ $version->is_active ? 'Active' : 'Inactive' }} · {{ $version->locked_at_utc ? 'Locked' : 'Editable' }}</p>

            <details class="formula-json-preview" data-formula-json-details>
                <summary><x-icon name="file-text" :size="16" />Advanced: read-only definition JSON</summary>
                <p class="note">Stored definition (read-only).</p>
                <pre data-formula-preview>{{ $version->definition_json }}</pre>
            </details>

            @if ($version->editable)
                @php
                    $decodedVersion = json_decode((string) old('definition_json', $version->definition_json), true);
                    $isV2Version = is_array($decodedVersion) && ($decodedVersion['formula_type'] ?? null) === \App\Support\Grades\FormulaEngine::FORMULA_TYPE_V2;
                    $versionComponents = is_array($decodedVersion['components'] ?? null) ? $decodedVersion['components'] : [];
                    if ($versionComponents === []) {
                        $versionComponents = [['code' => '', 'label' => '', 'maximum_score' => '', 'weight_percent' => '']];
                    }
                @endphp

                @if ($isV2Version)
                    <form method="POST" action="{{ route('instructor.formula-versions.update', $version->formula_version_id) }}" data-v2-formula-readonly>
                        @method('PATCH')
                        @csrf

                        <p class="note">This is a multi-item formula (<code>WEIGHTED_COMPONENTS_V2</code>). Edit the canonical JSON carefully below; the server validates item codes, caps, and weight totals on save.</p>

                        <label for="formula_name_{{ $version->formula_version_id }}">Formula name</label>
                        <input id="formula_name_{{ $version->formula_version_id }}" name="formula_name" type="text"
                               required maxlength="120" value="{{ old('formula_name', $version->formula_name) }}" @if ($errors->has('formula_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

                        <label for="definition_json_{{ $version->formula_version_id }}">Definition (JSON)</label>
                        <textarea id="definition_json_{{ $version->formula_version_id }}" name="definition_json"
                                  required rows="12" @if ($errors->has('definition_json')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('definition_json', $version->definition_json) }}</textarea>

                        <button type="submit" data-loading-label="Saving version…">Save version</button>
                    </form>
                @else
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
            @endif
        @endforeach
    @endif
    </section>

    @once
        @push('scripts')
            <script src="{{ asset('js/formula-editor.js') }}" defer></script>
        @endpush
    @endonce
@endsection
