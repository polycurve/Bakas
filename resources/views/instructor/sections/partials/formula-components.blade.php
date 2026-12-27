{{-- Structured formula component rows (Screen 14, E-1).
     Expects: $components (array of code/label/maximum_score/weight_percent), $idPrefix (string).
     Serialized to the hidden definition_json field by js/formula-editor.js. --}}
<div data-formula-rows>
    @foreach ($components as $i => $component)
        <fieldset class="formula-row" data-component-row>
            <legend>Component {{ $i + 1 }}</legend>
            <div class="formula-row-head">
                <span class="component-type" data-component-type>Component type: Weighted component</span>
            </div>

            <div class="formula-row-grid">
                <div>
                    <label for="{{ $idPrefix }}_comp_code_{{ $i }}">Code</label>
                    <input id="{{ $idPrefix }}_comp_code_{{ $i }}" type="text" data-field="code"
                           name="comp_code[]" maxlength="30" required
                           value="{{ $component['code'] ?? '' }}" placeholder="e.g. QUIZZES">
                </div>
                <div>
                    <label for="{{ $idPrefix }}_comp_label_{{ $i }}">Label</label>
                    <input id="{{ $idPrefix }}_comp_label_{{ $i }}" type="text" data-field="label"
                           name="comp_label[]" maxlength="120" required
                           value="{{ $component['label'] ?? '' }}" placeholder="e.g. Quizzes">
                </div>
                <div>
                    <label for="{{ $idPrefix }}_comp_max_{{ $i }}">Maximum score</label>
                    <input id="{{ $idPrefix }}_comp_max_{{ $i }}" type="text" inputmode="decimal" data-field="maximum_score"
                           name="comp_max[]" required value="{{ $component['maximum_score'] ?? '' }}" placeholder="100.00">
                </div>
                <div>
                    <label for="{{ $idPrefix }}_comp_weight_{{ $i }}">Weight %</label>
                    <input id="{{ $idPrefix }}_comp_weight_{{ $i }}" type="text" inputmode="decimal" data-field="weight_percent"
                           name="comp_weight[]" required value="{{ $component['weight_percent'] ?? '' }}" placeholder="30.00">
                </div>
            </div>

            <div class="formula-row-actions">
                <button type="button" data-remove-component><x-icon name="trash-2" :size="16" />Remove component</button>
            </div>
        </fieldset>
    @endforeach
</div>

<div class="formula-row-actions">
    <button type="button" data-add-component><x-icon name="plus" :size="16" />Add component</button>
</div>

<p role="status" data-weight-total aria-live="polite">Total weight: —</p>

<details class="formula-json-preview" data-formula-json-details>
    <summary><x-icon name="file-text" :size="16" />Advanced: read-only definition JSON</summary>
    <p class="note">Generated from the component rows. The server recomputes the canonical JSON and hash on save.</p>
    <pre data-formula-preview>{{ json_encode(['formula_type' => 'WEIGHTED_COMPONENTS', 'components' => $components], JSON_PRETTY_PRINT) }}</pre>
</details>
