<?php

namespace App\Support\Grades;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * SEAIT percentage-to-grade converter (Handbook Table 7-2).
 *
 * The ROUND_HALF_UP to one decimal normalization step is a [NEW] tentative
 * software convention (Registrar confirmation pending) and is versioned via
 * VERSION so historical results can be traced to the converter used.
 */
class GradeConverter
{
    public const VERSION = 'SEAIT-T7-2-HALFUP-V1';

    /**
     * Numeric grade => [lower percentage, upper percentage] (inclusive).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const BANDS = [
        '1.0' => ['99.4', '100.0'],
        '1.1' => ['98.2', '99.3'],
        '1.2' => ['96.9', '98.1'],
        '1.3' => ['95.7', '96.8'],
        '1.4' => ['94.4', '95.6'],
        '1.5' => ['93.2', '94.3'],
        '1.6' => ['91.9', '93.1'],
        '1.7' => ['90.7', '91.8'],
        '1.8' => ['89.4', '90.6'],
        '1.9' => ['88.2', '89.3'],
        '2.0' => ['86.9', '88.1'],
        '2.1' => ['85.7', '86.8'],
        '2.2' => ['84.4', '85.6'],
        '2.3' => ['83.2', '84.3'],
        '2.4' => ['81.9', '83.1'],
        '2.5' => ['80.7', '81.8'],
        '2.6' => ['79.4', '80.6'],
        '2.7' => ['78.2', '79.3'],
        '2.8' => ['76.9', '78.1'],
        '2.9' => ['75.7', '76.8'],
        '3.0' => ['75.0', '75.6'],
    ];

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function bands(): array
    {
        return self::BANDS;
    }

    /**
     * Normalize a raw percentage to one decimal place using ROUND_HALF_UP.
     */
    public function normalize(string $rawPercentage): string
    {
        $raw = BigDecimal::of($rawPercentage);

        if ($raw->isLessThan(0) || $raw->isGreaterThan(100)) {
            throw new InvalidArgumentException('Percentage must be between 0 and 100.');
        }

        return (string) $raw->toScale(1, RoundingMode::HalfUp);
    }

    /**
     * Convert an already-normalized percentage to the SEAIT Table 7-2 grade.
     */
    public function convertNormalized(string $normalizedPercentage): string
    {
        $value = BigDecimal::of($normalizedPercentage);

        if ($value->isLessThan(0) || $value->isGreaterThan(100)) {
            throw new InvalidArgumentException('Percentage must be between 0 and 100.');
        }

        foreach (self::BANDS as $grade => [$lower, $upper]) {
            if ($value->isGreaterThanOrEqualTo($lower) && $value->isLessThanOrEqualTo($upper)) {
                return $grade;
            }
        }

        if ($value->isLessThan('75.0')) {
            return '5.0';
        }

        throw new InvalidArgumentException('Normalized percentage does not map to a SEAIT grade band.');
    }

    /**
     * @return array{percentage_normalized: string, seait_grade: string, converter_version: string}
     */
    public function convert(string $rawPercentage): array
    {
        $normalized = $this->normalize($rawPercentage);

        return [
            'percentage_normalized' => $normalized,
            'seait_grade' => $this->convertNormalized($normalized),
            'converter_version' => self::VERSION,
        ];
    }
}
