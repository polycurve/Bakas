<?php

namespace App\Support\Grades;

/**
 * Pure non-graded attendance evaluator (Excel Gradebook Batch C-3, D5/D6/D9).
 *
 * Implements SEAIT Student Handbook 2026 §7.1.3 (>=20% total class hours
 * including tardiness equivalent) using exact BCMath decimal arithmetic so
 * binary floating-point rounding never misclassifies the 20% threshold.
 *
 * Structurally separate from FormulaEngine, component_scores_json, and
 * grade_content_hash (§7.3: no attendance bonus or deduction to final grades).
 */
final class AttendanceEvaluator
{
    private const SCALE = 2;

    private const CALC_SCALE = 12;

    /**
     * @return array{
     *     absent_hours: string,
     *     tardy_absent_hours: string,
     *     effective_absent_hours: string,
     *     total_class_hours: ?string,
     *     absence_percent: ?string,
     *     is_raw_flagged: bool,
     *     exemption_status: string,
     *     is_exempted: bool,
     *     is_flagged: bool,
     *     status_code: string,
     *     status_label: string,
     *     status_tone: string,
     * }
     */
    public function evaluate(
        string|int|float|null $absentHours,
        string|int|float|null $tardyAbsentHours,
        string|int|float|null $totalClassHours,
        ?string $exemptionStatus = 'NONE',
    ): array {
        $absent = $this->normalizeDecimal($absentHours ?? '0') ?? '0.00';
        $tardy = $this->normalizeDecimal($tardyAbsentHours ?? '0') ?? '0.00';
        $effective = bcadd($absent, $tardy, self::SCALE);
        $total = $this->normalizeDecimal($totalClassHours);
        $normalizedExemption = strtoupper(trim((string) ($exemptionStatus ?? 'NONE')));

        if (! in_array($normalizedExemption, ['NONE', 'REQUESTED', 'APPROVED', 'REJECTED'], true)) {
            $normalizedExemption = 'NONE';
        }

        $isExempted = $normalizedExemption === 'APPROVED';

        if ($total === null || bccomp($total, '0.00', self::SCALE) <= 0) {
            return [
                'absent_hours' => $absent,
                'tardy_absent_hours' => $tardy,
                'effective_absent_hours' => $effective,
                'total_class_hours' => $total,
                'absence_percent' => null,
                'is_raw_flagged' => false,
                'exemption_status' => $normalizedExemption,
                'is_exempted' => $isExempted,
                'is_flagged' => false,
                'status_code' => 'NO_TOTAL_HOURS',
                'status_label' => 'Set total hours',
                'status_tone' => 'neutral',
            ];
        }

        // Exact threshold without division/rounding drift:
        // effective / total >= 0.20  <=>  effective * 5 >= total
        $isRawFlagged = bccomp(bcmul($effective, '5', 4), $total, 4) >= 0;
        $rawPercent = bcdiv(bcmul($effective, '100', self::CALC_SCALE), $total, self::CALC_SCALE);
        $displayPercent = $this->roundHalfUp($rawPercent, self::SCALE);

        // Keep display percentage consistent with the exact threshold check.
        if (! $isRawFlagged && bccomp($displayPercent, '20.00', self::SCALE) >= 0) {
            $displayPercent = '19.99';
        }

        $isFlagged = $isRawFlagged && ! $isExempted;

        [$statusCode, $statusLabel, $statusTone] = match (true) {
            $isRawFlagged && $isExempted => ['EXEMPTED', 'Exempted (Dean)', 'success'],
            $isExempted => ['EXEMPTED', 'Exempted (Dean)', 'success'],
            $isRawFlagged && $normalizedExemption === 'REQUESTED' => ['EXEMPTION_REQUESTED', '≥20% (Exemption requested)', 'warning'],
            $isRawFlagged && $normalizedExemption === 'REJECTED' => ['FLAGGED_REJECTED', '≥20% flag (Rejected)', 'danger'],
            $isRawFlagged => ['FLAGGED', '≥20% flag', 'danger'],
            default => ['OK', 'OK', 'success'],
        };

        return [
            'absent_hours' => $absent,
            'tardy_absent_hours' => $tardy,
            'effective_absent_hours' => $effective,
            'total_class_hours' => $total,
            'absence_percent' => $displayPercent,
            'is_raw_flagged' => $isRawFlagged,
            'exemption_status' => $normalizedExemption,
            'is_exempted' => $isExempted,
            'is_flagged' => $isFlagged,
            'status_code' => $statusCode,
            'status_label' => $statusLabel,
            'status_tone' => $statusTone,
        ];
    }

    public function normalizeDecimal(string|int|float|null $value, int $scale = self::SCALE): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || ! preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed)) {
            return null;
        }

        return $this->roundHalfUp($trimmed, $scale);
    }

    private function roundHalfUp(string $number, int $scale): string
    {
        if (str_starts_with($number, '-')) {
            return '-'.$this->roundHalfUp(substr($number, 1), $scale);
        }

        $increment = '0.'.str_repeat('0', $scale).'5';

        return bcadd($number, $increment, $scale);
    }
}
