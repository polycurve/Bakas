<?php

namespace Tests\Feature\Security;

use App\Support\Grades\FormulaEngine;
use Symfony\Component\Process\Process;

class FormulaEditorE1Test extends E1TestCase
{
    public function test_formula_editor_components_round_trip_to_the_same_canonical_definition_and_hash(): void
    {
        $rows = $this->definition()['components'];
        $script = 'global.window = {};'
            .' global.document = { readyState: "complete", querySelectorAll: function () { return []; } };'
            .' require('.json_encode(str_replace('\\', '/', base_path('public/js/formula-editor.js'))).');'
            .' var rows = '.json_encode($rows).';'
            .' var def = window.BakasFormula.buildDefinition(rows);'
            .' var invalid = rows.map(function (r, i) { return Object.assign({}, r, { weight_percent: i === 0 ? "29.00" : r.weight_percent }); });'
            .' console.log(JSON.stringify({ definition: def, total: window.BakasFormula.weightTotalHundredths(rows), invalid_total: window.BakasFormula.weightTotalHundredths(invalid) }));';

        $process = new Process(['node', '-e', $script]);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $output = json_decode(trim($process->getOutput()), true);
        $this->assertIsArray($output);
        $this->assertSame(10000, $output['total']);
        $this->assertSame(9900, $output['invalid_total']);
        $this->assertSame('WEIGHTED_COMPONENTS', $output['definition']['formula_type']);

        $engine = app(FormulaEngine::class);
        $this->assertSame([], $engine->validate($output['definition']));
        $fromEditor = $engine->buildDefinition(1, $output['definition']['components']);
        $expected = $engine->buildDefinition(1, $rows);
        $this->assertSame($engine->canonicalJson($expected), $engine->canonicalJson($fromEditor));
        $this->assertSame($engine->definitionHashHex($expected), $engine->definitionHashHex($fromEditor));

        $invalid = $output['definition'];
        $invalid['components'][0]['weight_percent'] = '29.00';
        $this->assertContains('Component weights must total exactly 100.00.', $engine->validate($invalid));
    }

    public function test_formula_pages_render_dynamic_editor_controls_type_threshold_and_read_only_json_preview(): void
    {
        $ctx = $this->buildSection();

        $response = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/formulas');

        $response->assertOk();
        $content = $response->getContent();

        foreach ([
            'data-formula-editor',
            'data-component-row',
            'data-add-component',
            'data-remove-component',
            'data-weight-total',
            'Component type: Weighted component',
            'data-passing-threshold',
            'Passing threshold: 75.0%',
            '3.0 or better',
            'data-formula-preview',
            'Advanced: read-only definition JSON',
            'data-formula-json-details',
        ] as $needle) {
            $this->assertStringContainsString($needle, $content, $needle);
        }

        $js = (string) file_get_contents(public_path('js/formula-editor.js'));
        foreach (['buildDefinition', 'weightTotalHundredths', 'must total exactly 100.00%', 'data-weight-total', 'data-formula-preview'] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }
    }
}
