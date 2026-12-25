{{-- Structured formula component rows (Screen 14).
     Expects: $components (array of code/label/maximum_score/weight_percent), $idPrefix (string).
     Serialized to the hidden definition_json field by js/formula-editor.js. --}}
<div data-formula-rows>
    @foreach ($components as $i => $component)
        <fieldset data-component-row style="margin:0 0 1rem 0;">
            <legend>Component {{ $i + 1 }}</legend>

            <label for="{{ $idPrefix }}_comp_code_{{ $i }}">Code</label>
            <input id="{{ $idPrefix }}_comp_code_{{ $i }}" type="text" data-field="code"
                   name="comp_code[]" maxlength="30" required
                   value="{{ $component['code'] ?? '' }}" placeholder="e.g. QUIZZES">

            <label for="{{ $idPrefix }}_comp_label_{{ $i }}">Label</label>
            <input id="{{ $idPrefix }}_comp_label_{{ $i }}" type="text" data-field="label"
                   name="comp_label[]" maxlength="120" required
                   value="{{ $component['label'] ?? '' }}" placeholder="e.g. Quizzes">

            <label for="{{ $idPrefix }}_comp_max_{{ $i }}">Maximum score</label>
            <input id="{{ $idPrefix }}_comp_max_{{ $i }}" type="text" inputmode="decimal" data-field="maximum_score"
                   name="comp_max[]" required value="{{ $component['maximum_score'] ?? '' }}" placeholder="100.00">

            <label for="{{ $idPrefix }}_comp_weight_{{ $i }}">Weight %</label>
            <input id="{{ $idPrefix }}_comp_weight_{{ $i }}" type="text" inputmode="decimal" data-field="weight_percent"
                   name="comp_weight[]" required value="{{ $component['weight_percent'] ?? '' }}" placeholder="30.00">

            <button type="button" data-remove-component style="margin-top:0.5rem;">Remove component</button>
        </fieldset>
    @endforeach
</div>

<button type="button" data-add-component>Add component</button>

<p role="status" data-weight-total>Total weight: —</p>

<pre data-formula-preview>{{ json_encode(['formula_type' => 'WEIGHTED_COMPONENTS', 'components' => $components], JSON_PRETTY_PRINT) }}</pre>
