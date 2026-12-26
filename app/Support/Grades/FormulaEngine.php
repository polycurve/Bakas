<?php

namespace App\Support\Grades;

use App\Support\Ledger\CanonicalJson;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Throwable;

/**
 * Transparent weighted-component formula engine (blueprint ??5.3.1).
 *
 * P = sum((S_i / M_i) * W_i), computed with decimal arithmetic at scale 8
 * with no intermediate rounding. Weights must total exactly 100.00.
 */
class FormulaEngine
{
    public const FORMULA_TYPE = 'WEIGHTED_COMPONENTS';

    public const PRECISION = 'DECIMAL_FIXED_SCALE_8';

    private const INTERNAL_SCALE = 16;

    /**
     * Validate a formula definition; returns a list of human-readable errors
     * (empty list = valid).
     *
     * @param  array<string, mixed>  $definition
     * @return array<int, string>
     */
    public function validate(array $definition): array
    {
        $errors = [];

        if (($definition['formula_type'] ?? null) !== self::FORMULA_TYPE) {
            $errors[] = 'Formula type must be WEIGHTED_COMPONENTS.';
        }

        $components = $definition['components'] ?? null;

        if (! is_array($components) || $components === []) {
            $errors[] = 'At least one weighted component is required.';

            return $errors;
        }

        $codes = [];
        $weightSum = BigDecimal::zero();

        foreach (array_values($components) as $index => $component) {
            $number = $index + 1;

            if (! is_array($component)) {
                $errors[] = "Component {$number} is invalid.";

                continue;
            }

            $code = trim((string) ($component['code'] ?? ''));
            $label = trim((string) ($component['label'] ?? ''));

            if ($code === '' || preg_match('/^[A-Z0-9_]{1,30}$/', $code) !== 1) {
                $errors[] = "Component {$number} needs an uppercase code (A-Z, 0-9, _).";
            } elseif (isset($codes[$code])) {
                $errors[] = "Component code {$code} is duplicated.";
            } else {
                $codes[$code] = true;
            }

            if ($label === '') {
                $errors[] = "Component {$number} needs a label.";
            }

            try {
                $max = BigDecimal::of((string) ($component['maximum_score'] ?? ''));
                if ($max->isLessThanOrEqualTo(0)) {
                    $errors[] = "Component {$number} maximum_score must be greater than zero.";
                }
            } catch (Throwable) {
                $errors[] = "Component {$number} maximum_score must be a decimal number.";
            }

            try {
                $weight = BigDecimal::of((string) ($component['weight_percent'] ?? ''));
                if ($weight->isLessThanOrEqualTo(0) || $weight->isGreaterThan(100)) {
                    $errors[] = "Component {$number} weight_percent must be greater than 0 and at most 100.";
                } else {
                    $weightSum = $weightSum->plus($weight);
                }
            } catch (Throwable) {
                $errors[] = "Component {$number} weight_percent must be a decimal number.";
            }
        }

        if ($errors === [] && ! $weightSum->isEqualTo(BigDecimal::of('100'))) {
            $errors[] = 'Component weights must total exactly 100.00.';
        }

        return $errors;
    }

    /**
     * Build a stored definition array from validated components.
     *
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    public function buildDefinition(int $version, array $components): array
    {
        return [
            'formula_type' => self::FORMULA_TYPE,
            'version' => $version,
            'calculation_precision' => self::PRECISION,
            'components' => array_map(static fn (array $component): array => [
                'code' => trim((string) ($component['code'] ?? '')),
                'label' => trim((string) ($component['label'] ?? '')),
                'maximum_score' => (string) ($component['maximum_score'] ?? ''),
                'weight_percent' => (string) ($component['weight_percent'] ?? ''),
            ], array_values($components)),
        ];
    }

    /**
     * Compute the raw percentage at fixed scale 8, without intermediate rounding.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, string|int|float>  $scores  component code => score
     */
    public function rawPercentage(array $definition, array $scores): string
    {
        $components = $definition['components'] ?? null;

        if (! is_array($components) || $components === []) {
            throw new InvalidArgumentException('Formula has no components.');
        }

        $total = BigDecimal::zero();

        foreach ($components as $component) {
            $code = (string) ($component['code'] ?? '');

            if (! array_key_exists($code, $scores)) {
                throw new InvalidArgumentException("Missing score for component {$code}.");
            }

            $score = BigDecimal::of((string) $scores[$code]);
            $max = BigDecimal::of((string) $component['maximum_score']);
            $weight = BigDecimal::of((string) $component['weight_percent']);

            if ($max->isLessThanOrEqualTo(0)) {
                throw new InvalidArgumentException("Component {$code} has an invalid maximum score.");
            }

            if ($score->isLessThan(0) || $score->isGreaterThan($max)) {
                throw new InvalidArgumentException("Score for component {$code} must be between 0 and the maximum score.");
            }

            // S / M * W at high internal precision; rounding happens only once,
            // on the final sum, to the stored scale of 8.
            $ratio = $score->dividedBy($max, self::INTERNAL_SCALE, RoundingMode::HalfUp);
            $total = $total->plus($ratio->multipliedBy($weight));
        }

        $result = $total->toScale(8, RoundingMode::HalfUp);

        if ($result->isLessThan(0) || $result->isGreaterThan(100)) {
            throw new InvalidArgumentException('Computed percentage is outside 0-100.');
        }

        return (string) $result;
    }

    /**
     * Canonical definition JSON: object keys sorted lexicographically and
     * strings NFC-normalized at every level (shared CanonicalJson), so the
     * stored definition and its hash are key-order independent.
     *
     * @param  array<string, mixed>  $definition
     */
    public function canonicalJson(array $definition): string
    {
        return CanonicalJson::encode($definition);
    }

    /**
     * Definition hash basis: SHA-256 over the UTF-16LE encoding of the
     * canonical JSON. This matches SQL Server's
     * HASHBYTES('SHA2_256', CAST(@definition_json AS VARBINARY(MAX)))
     * (nvarchar -> varbinary is UTF-16LE), letting usp_SaveGradeFormula
     * recompute and verify the hash inside the database.
     *
     * @param  array<string, mixed>  $definition
     */
    public function definitionHashHex(array $definition): string
    {
        $utf16 = mb_convert_encoding($this->canonicalJson($definition), 'UTF-16LE', 'UTF-8');

        return '0x'.bin2hex(hash('sha256', $utf16, true));
    }
}
