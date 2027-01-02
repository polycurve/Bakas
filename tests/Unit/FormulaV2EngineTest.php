<?php

namespace Tests\Unit;

use App\Support\Grades\FormulaEngine;
use App\Support\Grades\GradeConverter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FormulaV2EngineTest extends TestCase
{
    private FormulaEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new FormulaEngine;
    }

    /**
     * @return array<string, mixed>
     */
    private function validV2Definition(): array
    {
        return $this->engine->buildV2Definition(1, [
            [
                'code' => 'QUIZZES',
                'label' => 'Quizzes',
                'weight_percent' => '30.00',
                'items' => [
                    ['code' => 'Q1', 'label' => 'Quiz 1', 'maximum_score' => '20.00'],
                    ['code' => 'Q2', 'label' => 'Quiz 2', 'maximum_score' => '30.00'],
                    ['code' => 'Q3', 'label' => 'Quiz 3', 'maximum_score' => '50.00'],
                ],
            ],
            [
                'code' => 'OUTPUTS',
                'label' => 'Outputs',
                'weight_percent' => '30.00',
                'items' => [
                    ['code' => 'O1', 'label' => 'Lab 1', 'maximum_score' => '100.00'],
                    ['code' => 'O2', 'label' => 'Project', 'maximum_score' => '100.00'],
                ],
            ],
            [
                'code' => 'EXAMS',
                'label' => 'Exams',
                'weight_percent' => '40.00',
                'items' => [
                    ['code' => 'MIDTERM', 'label' => 'Midterm Exam', 'maximum_score' => '100.00'],
                    ['code' => 'FINAL', 'label' => 'Final Exam', 'maximum_score' => '100.00'],
                ],
            ],
        ]);
    }

    public function test_valid_v2_definition_passes_validation_and_identifies_as_v2(): void
    {
        $def = $this->validV2Definition();

        $this->assertTrue($this->engine->isV2($def));
        $this->assertSame(FormulaEngine::FORMULA_TYPE_V2, $def['formula_type']);
        $this->assertSame(FormulaEngine::AGGREGATION_TOTAL_POINTS, $def['aggregation_default']);
        $this->assertSame([], $this->engine->validate($def));
    }

    public function test_v2_rejects_duplicate_item_codes_across_categories(): void
    {
        $def = $this->engine->buildV2Definition(1, [
            [
                'code' => 'QUIZZES',
                'label' => 'Quizzes',
                'weight_percent' => '50.00',
                'items' => [['code' => 'ITEM_1', 'label' => 'Quiz 1', 'maximum_score' => '10.00']],
            ],
            [
                'code' => 'EXAMS',
                'label' => 'Exams',
                'weight_percent' => '50.00',
                'items' => [['code' => 'ITEM_1', 'label' => 'Exam 1', 'maximum_score' => '50.00']],
            ],
        ]);

        $errors = $this->engine->validate($def);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('ITEM_1', implode(' ', $errors));
    }

    public function test_v2_enforces_component_and_item_caps_and_total_points_only(): void
    {
        $tooManyComponents = [];
        for ($i = 1; $i <= 21; $i++) {
            $tooManyComponents[] = [
                'code' => 'C'.$i,
                'label' => 'Category '.$i,
                'weight_percent' => $i === 21 ? '4.00' : '4.80',
                'items' => [['code' => 'I'.$i, 'label' => 'Item '.$i, 'maximum_score' => '10']],
            ];
        }
        $this->assertNotEmpty($this->engine->validate($this->engine->buildV2Definition(1, $tooManyComponents)));

        $tooManyItems = [];
        for ($i = 1; $i <= 101; $i++) {
            $tooManyItems[] = ['code' => 'Q'.$i, 'label' => 'Quiz '.$i, 'maximum_score' => '10'];
        }
        $capDef = $this->engine->buildV2Definition(1, [
            ['code' => 'QUIZZES', 'label' => 'Quizzes', 'weight_percent' => '100.00', 'items' => $tooManyItems],
        ]);
        $this->assertNotEmpty($this->engine->validate($capDef));

        $avgDef = $this->validV2Definition();
        $avgDef['components'][0]['aggregation'] = 'EQUAL_WEIGHT_AVERAGE';
        $this->assertNotEmpty($this->engine->validate($avgDef));

        $badDefault = $this->validV2Definition();
        $badDefault['aggregation_default'] = 'EQUAL_WEIGHT_AVERAGE';
        $this->assertNotEmpty($this->engine->validate($badDefault));
    }

    public function test_v2_total_points_aggregation_and_excused_exclusion(): void
    {
        $def = $this->validV2Definition();

        $normalized = $this->engine->normalizeItemsPayload($def, [
            'QUIZZES' => [
                'Q1' => ['status' => 'SCORED', 'score' => '18'],
                'Q2' => ['status' => 'EXCUSED', 'score' => null, 'note' => 'Medical excuse'],
                'Q3' => ['status' => 'SCORED', 'score' => '45'],
            ],
            'OUTPUTS' => [
                'O1' => ['status' => 'SCORED', 'score' => '90'],
                'O2' => ['status' => 'SCORED', 'score' => '0'],
            ],
            'EXAMS' => [
                'MIDTERM' => ['status' => 'SCORED', 'score' => '80'],
                'FINAL' => ['status' => 'SCORED', 'score' => '90'],
            ],
        ]);

        // QUIZZES: (18+45)/(20+50)*30 = 63/70*30 = 27.00000000
        // OUTPUTS: (90+0)/(100+100)*30 = 90/200*30 = 13.50000000
        // EXAMS:   (80+90)/(100+100)*40 = 170/200*40 = 34.00000000
        // Total: 74.50000000
        $this->assertSame(FormulaEngine::ITEMS_SCHEMA, $normalized['schema']);
        $this->assertArrayNotHasKey('summary', $normalized['categories']['QUIZZES']);
        $this->assertSame('Medical excuse', $normalized['categories']['QUIZZES']['items']['Q2']['note']);
        $this->assertArrayNotHasKey('note', $normalized['categories']['QUIZZES']['items']['Q1']);

        $eval = $this->engine->evaluateV2($def, $normalized);
        $this->assertTrue($eval['complete']);
        $this->assertSame('74.50000000', $eval['percentage_raw']);
        $this->assertSame([], $eval['incomplete_items']);
        $this->assertSame([], $eval['all_excused_categories']);
        $this->assertSame('74.50000000', $this->engine->rawPercentageV2($def, $normalized));
    }

    public function test_v2_partial_draft_with_unscored_or_missing_is_incomplete_and_blocked_for_raw_percentage(): void
    {
        $def = $this->validV2Definition();

        $partial = $this->engine->normalizeItemsPayload($def, [
            'QUIZZES' => [
                'Q1' => ['status' => 'SCORED', 'score' => '20'],
                'Q2' => ['status' => 'MISSING'],
            ],
        ]);

        $this->assertSame('UNSCORED', $partial['categories']['QUIZZES']['items']['Q3']['status']);
        $this->assertNull($partial['categories']['QUIZZES']['items']['Q3']['score']);
        $this->assertSame('MISSING', $partial['categories']['QUIZZES']['items']['Q2']['status']);

        $eval = $this->engine->evaluateV2($def, $partial);
        $this->assertFalse($eval['complete']);
        $this->assertNull($eval['percentage_raw']);
        $this->assertContains('Q2', $eval['incomplete_items']);
        $this->assertContains('Q3', $eval['incomplete_items']);
        $this->assertContains('MIDTERM', $eval['incomplete_items']);

        $this->expectException(InvalidArgumentException::class);
        $this->engine->rawPercentageV2($def, $partial);
    }

    public function test_v2_all_excused_category_blocks_completion_and_raw_percentage(): void
    {
        $def = $this->validV2Definition();

        $payload = $this->engine->normalizeItemsPayload($def, [
            'QUIZZES' => [
                'Q1' => ['status' => 'EXCUSED'],
                'Q2' => ['status' => 'EXCUSED'],
                'Q3' => ['status' => 'EXCUSED'],
            ],
            'OUTPUTS' => [
                'O1' => ['status' => 'SCORED', 'score' => '90'],
                'O2' => ['status' => 'SCORED', 'score' => '90'],
            ],
            'EXAMS' => [
                'MIDTERM' => ['status' => 'SCORED', 'score' => '90'],
                'FINAL' => ['status' => 'SCORED', 'score' => '90'],
            ],
        ]);

        $eval = $this->engine->evaluateV2($def, $payload);
        $this->assertFalse($eval['complete']);
        $this->assertNull($eval['percentage_raw']);
        $this->assertSame(['QUIZZES'], $eval['all_excused_categories']);
        $this->assertTrue($eval['categories']['QUIZZES']['all_excused']);

        $this->expectException(InvalidArgumentException::class);
        $this->engine->rawPercentageV2($def, $payload);
    }

    public function test_v2_rejects_unknown_keys_out_of_range_scores_bad_notes_and_v1_method_call(): void
    {
        $def = $this->validV2Definition();

        $cases = [
            ['UNKNOWN_CAT' => ['X' => ['status' => 'SCORED', 'score' => '1']]],
            ['QUIZZES' => ['NOPE' => ['status' => 'SCORED', 'score' => '1']]],
            ['QUIZZES' => ['Q1' => ['status' => 'SCORED', 'score' => '20.01']]],
            ['QUIZZES' => ['Q1' => ['status' => 'SCORED', 'score' => '-0.01']]],
            ['QUIZZES' => ['Q1' => ['status' => 'SCORED', 'score' => '']]],
            ['QUIZZES' => ['Q1' => ['status' => 'EXCUSED', 'score' => '10']]],
            ['QUIZZES' => ['Q1' => ['status' => 'SCORED', 'score' => '10', 'note' => 'not excused']]],
            ['QUIZZES' => ['Q1' => ['status' => 'EXCUSED', 'note' => str_repeat('a', 201)]]],
            ['QUIZZES' => ['Q1' => ['status' => 'BOGUS']]],
        ];

        foreach ($cases as $idx => $input) {
            try {
                $this->engine->normalizeItemsPayload($def, $input);
                $this->fail("Case {$idx} should have been rejected.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->engine->rawPercentage($def, ['QUIZZES' => '90']);
    }

    public function test_v2_rounding_boundaries_match_single_final_half_up_round(): void
    {
        $def = $this->engine->buildV2Definition(1, [
            [
                'code' => 'A',
                'label' => 'Part A',
                'weight_percent' => '50.00',
                'items' => [
                    ['code' => 'A1', 'label' => 'A1', 'maximum_score' => '3'],
                    ['code' => 'A2', 'label' => 'A2', 'maximum_score' => '4'],
                ],
            ],
            [
                'code' => 'B',
                'label' => 'Part B',
                'weight_percent' => '50.00',
                'items' => [
                    ['code' => 'B1', 'label' => 'B1', 'maximum_score' => '7'],
                    ['code' => 'B2', 'label' => 'B2', 'maximum_score' => '6'],
                ],
            ],
        ]);

        // A: 4/7*50 = 28.5714285714285714; B: 8/13*50 = 30.7692307692307692
        // Sum = 59.3406593406593406 -> 59.34065934
        $items = $this->engine->normalizeItemsPayload($def, [
            'A' => ['A1' => ['status' => 'SCORED', 'score' => '2'], 'A2' => ['status' => 'SCORED', 'score' => '2']],
            'B' => ['B1' => ['status' => 'SCORED', 'score' => '4'], 'B2' => ['status' => 'SCORED', 'score' => '4']],
        ]);
        $this->assertSame('59.34065934', $this->engine->rawPercentageV2($def, $items));

        $borderDef = $this->engine->buildV2Definition(1, [
            [
                'code' => 'ONLY',
                'label' => 'Only',
                'weight_percent' => '100.00',
                'items' => [['code' => 'I1', 'label' => 'Item 1', 'maximum_score' => '200']],
            ],
        ]);
        $converter = new GradeConverter;
        // 149.9 / 200 * 100 = 74.95 -> normalized 75.0 -> grade 3.0
        $p7495 = $this->engine->normalizeItemsPayload($borderDef, ['ONLY' => ['I1' => ['status' => 'SCORED', 'score' => '149.9']]]);
        $converted7495 = $converter->convert($this->engine->rawPercentageV2($borderDef, $p7495));
        $this->assertSame('75.0', $converted7495['percentage_normalized']);
        $this->assertSame('3.0', $converted7495['seait_grade']);

        // 198.7 / 200 * 100 = 99.35 -> normalized 99.4 -> grade 1.0
        $p9935 = $this->engine->normalizeItemsPayload($borderDef, ['ONLY' => ['I1' => ['status' => 'SCORED', 'score' => '198.7']]]);
        $converted9935 = $converter->convert($this->engine->rawPercentageV2($borderDef, $p9935));
        $this->assertSame('99.4', $converted9935['percentage_normalized']);
        $this->assertSame('1.0', $converted9935['seait_grade']);
    }

    public function test_v1_upgrade_helpers_convert_definition_and_scores_identically(): void
    {
        $v1 = $this->engine->buildDefinition(1, [
            ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
            ['code' => 'OUTPUTS', 'label' => 'Outputs', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
            ['code' => 'EXAMS', 'label' => 'Exams', 'maximum_score' => '100.00', 'weight_percent' => '40.00'],
        ]);
        $v1Scores = ['QUIZZES' => '80', 'OUTPUTS' => '90', 'EXAMS' => '95'];

        $v2 = $this->engine->upgradeV1DefinitionToV2($v1, 2);
        $itemsV1 = $this->engine->upgradeV1ScoresToItemsV1($v1, $v1Scores);

        $this->assertSame([], $this->engine->validate($v2));
        $this->assertSame(
            $this->engine->rawPercentage($v1, $v1Scores),
            $this->engine->rawPercentageV2($v2, $itemsV1)
        );
    }

    public function test_v2_canonical_json_and_hash_are_key_order_independent(): void
    {
        $def = $this->validV2Definition();
        $reordered = [
            'components' => $def['components'],
            'aggregation_default' => $def['aggregation_default'],
            'calculation_precision' => $def['calculation_precision'],
            'version' => $def['version'],
            'formula_type' => $def['formula_type'],
        ];

        $this->assertSame($this->engine->canonicalJson($def), $this->engine->canonicalJson($reordered));
        $this->assertSame($this->engine->definitionHashHex($def), $this->engine->definitionHashHex($reordered));
    }
}
