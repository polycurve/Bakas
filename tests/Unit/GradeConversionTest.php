<?php

namespace Tests\Unit;

use App\Support\Grades\GradeConverter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GradeConversionTest extends TestCase
{
    private GradeConverter $converter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->converter = new GradeConverter;
    }

    public function test_every_table_7_2_band_boundary_maps_to_its_grade(): void
    {
        foreach (GradeConverter::bands() as $grade => [$lower, $upper]) {
            $this->assertSame($grade, $this->converter->convertNormalized($lower), "lower boundary {$lower} should map to {$grade}");
            $this->assertSame($grade, $this->converter->convertNormalized($upper), "upper boundary {$upper} should map to {$grade}");
        }
    }

    public function test_every_page_contiguous_boundary_maps_to_the_expected_grade(): void
    {
        $cases = [
            ['100.00', '1.0'], ['99.4', '1.0'], ['99.3', '1.1'], ['98.2', '1.1'], ['98.1', '1.2'],
            ['96.9', '1.2'], ['96.8', '1.3'], ['95.7', '1.3'], ['95.6', '1.4'], ['94.4', '1.4'],
            ['94.3', '1.5'], ['93.2', '1.5'], ['93.1', '1.6'], ['91.9', '1.6'], ['91.8', '1.7'],
            ['90.7', '1.7'], ['90.6', '1.8'], ['89.4', '1.8'], ['89.3', '1.9'], ['88.2', '1.9'],
            ['88.1', '2.0'], ['86.9', '2.0'], ['86.8', '2.1'], ['85.7', '2.1'], ['85.6', '2.2'],
            ['84.4', '2.2'], ['84.3', '2.3'], ['83.2', '2.3'], ['83.1', '2.4'], ['81.9', '2.4'],
            ['81.8', '2.5'], ['80.7', '2.5'], ['80.6', '2.6'], ['79.4', '2.6'], ['79.3', '2.7'],
            ['78.2', '2.7'], ['78.1', '2.8'], ['76.9', '2.8'], ['76.8', '2.9'], ['75.7', '2.9'],
            ['75.6', '3.0'], ['75.0', '3.0'], ['74.9', '5.0'],
        ];

        foreach ($cases as [$raw, $grade]) {
            $this->assertSame($grade, $this->converter->convert($raw)['seait_grade'], "raw {$raw}");
        }
    }

    public function test_half_up_normalization_boundaries(): void
    {
        $cases = [
            ['99.349', '99.3', '1.1'],
            ['99.350', '99.4', '1.0'],
            ['74.940', '74.9', '5.0'],
            ['74.950', '75.0', '3.0'],
            ['100.00000000', '100.0', '1.0'],
            ['99.39999999', '99.4', '1.0'],
            ['98.15000000', '98.2', '1.1'],
            ['98.14999999', '98.1', '1.2'],
        ];

        foreach ($cases as [$raw, $expectedNormalized, $expectedGrade]) {
            $result = $this->converter->convert($raw);

            $this->assertSame($expectedNormalized, $result['percentage_normalized'], "raw {$raw}");
            $this->assertSame($expectedGrade, $result['seait_grade'], "raw {$raw}");
            $this->assertSame(GradeConverter::VERSION, $result['converter_version']);
        }
    }

    public function test_below_75_is_failing_5_0_and_75_0_is_passing_3_0(): void
    {
        $this->assertSame('5.0', $this->converter->convert('0')['seait_grade']);
        $this->assertSame('5.0', $this->converter->convert('74.9')['seait_grade']);
        $this->assertSame('3.0', $this->converter->convert('75.0')['seait_grade']);
        $this->assertSame('3.0', $this->converter->convert('75.6')['seait_grade']);
        $this->assertSame('2.9', $this->converter->convert('75.7')['seait_grade']);
    }

    public function test_grade_4_0_does_not_exist_in_table_7_2(): void
    {
        $this->assertNotContains('4.0', array_keys(GradeConverter::bands()));
    }

    public function test_percentage_below_zero_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->converter->normalize('-0.01');
    }

    public function test_percentage_above_100_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->converter->convert('100.01');
    }
}
