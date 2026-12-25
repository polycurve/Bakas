<?php

namespace Tests\Unit;

use App\Support\Grades\FormulaEngine;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FormulaEngineTest extends TestCase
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
    private function validDefinition(): array
    {
        return $this->engine->buildDefinition(1, [
            ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
            ['code' => 'OUTPUTS', 'label' => 'Activities and Outputs', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
            ['code' => 'EXAMS', 'label' => 'Examinations', 'maximum_score' => '100.00', 'weight_percent' => '40.00'],
        ]);
    }

    public function test_weights_totaling_exactly_100_00_are_accepted(): void
    {
        $this->assertSame([], $this->engine->validate($this->validDefinition()));
    }

    public function test_weights_summing_to_99_99_or_100_01_are_rejected(): void
    {
        $low = $this->engine->buildDefinition(1, [
            ['code' => 'A', 'label' => 'A', 'maximum_score' => '100', 'weight_percent' => '99.99'],
        ]);

        $high = $this->engine->buildDefinition(1, [
            ['code' => 'A', 'label' => 'A', 'maximum_score' => '100', 'weight_percent' => '33.33'],
            ['code' => 'B', 'label' => 'B', 'maximum_score' => '100', 'weight_percent' => '33.33'],
            ['code' => 'C', 'label' => 'C', 'maximum_score' => '100', 'weight_percent' => '33.35'],
        ]);

        $this->assertNotEmpty($this->engine->validate($low));
        $this->assertNotEmpty($this->engine->validate($high));
    }

    public function test_decimal_weight_sum_is_exact_for_a_three_way_split(): void
    {
        $ok = $this->engine->buildDefinition(1, [
            ['code' => 'A', 'label' => 'A', 'maximum_score' => '100', 'weight_percent' => '33.33'],
            ['code' => 'B', 'label' => 'B', 'maximum_score' => '100', 'weight_percent' => '33.33'],
            ['code' => 'C', 'label' => 'C', 'maximum_score' => '100', 'weight_percent' => '33.34'],
        ]);

        $this->assertSame([], $this->engine->validate($ok));
    }

    public function test_invalid_components_and_wrong_formula_type_are_rejected(): void
    {
        $duplicateCodes = $this->engine->buildDefinition(1, [
            ['code' => 'A', 'label' => 'A', 'maximum_score' => '100', 'weight_percent' => '50'],
            ['code' => 'A', 'label' => 'B', 'maximum_score' => '100', 'weight_percent' => '50'],
        ]);
        $this->assertNotEmpty($this->engine->validate($duplicateCodes));

        $badValues = $this->engine->buildDefinition(1, [
            ['code' => 'a', 'label' => '', 'maximum_score' => '0', 'weight_percent' => '-1'],
        ]);
        $this->assertNotEmpty($this->engine->validate($badValues));

        $this->assertNotEmpty($this->engine->validate(['formula_type' => 'CUSTOM_CODE', 'components' => []]));
        $this->assertNotEmpty($this->engine->validate(['formula_type' => FormulaEngine::FORMULA_TYPE, 'components' => []]));
    }

    public function test_raw_percentage_is_computed_at_scale_8(): void
    {
        $raw = $this->engine->rawPercentage($this->validDefinition(), [
            'QUIZZES' => '80',
            'OUTPUTS' => '90',
            'EXAMS' => '95',
        ]);

        // 0.8*30 = 24; 0.9*30 = 27; 0.95*40 = 38 => 89
        $this->assertSame('89.00000000', $raw);
    }

    public function test_non_terminating_ratio_is_rounded_only_at_the_final_sum(): void
    {
        $definition = $this->engine->buildDefinition(1, [
            ['code' => 'A', 'label' => 'A', 'maximum_score' => '3', 'weight_percent' => '50'],
            ['code' => 'B', 'label' => 'B', 'maximum_score' => '3', 'weight_percent' => '50'],
        ]);

        $raw = $this->engine->rawPercentage($definition, ['A' => '1', 'B' => '1']);

        $this->assertSame('33.33333333', $raw);
    }

    public function test_scores_outside_bounds_are_rejected(): void
    {
        $definition = $this->validDefinition();

        try {
            $this->engine->rawPercentage($definition, ['QUIZZES' => '100.01', 'OUTPUTS' => '90', 'EXAMS' => '95']);
            $this->fail('Score above maximum should be rejected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->engine->rawPercentage($definition, ['QUIZZES' => '-1', 'OUTPUTS' => '90', 'EXAMS' => '95']);
            $this->fail('Negative score should be rejected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_missing_component_score_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->engine->rawPercentage($this->validDefinition(), ['QUIZZES' => '80']);
    }

    public function test_definition_hash_is_a_deterministic_sha256_hex(): void
    {
        $definition = $this->validDefinition();

        $hex = $this->engine->definitionHashHex($definition);

        $this->assertStringStartsWith('0x', $hex);
        $this->assertSame(66, strlen($hex));
        $this->assertSame($hex, $this->engine->definitionHashHex($definition));
    }
}
