<?php

namespace App\Support\Grades;

/**
 * Canonical TOTP action-hash for grade-change decisions. Mirrors the
 * BAKAS-TOTP-ACTION-V1 formula computed authoritatively inside
 * usp_RecordGradeChangeDecision so the value bound into the
 * GRADE_CHANGE_APPROVED ledger payload can be re-verified by the procedure.
 */
class GradeChangeActionHash
{
    public const PREFIX = 'BAKAS-TOTP-ACTION-V1';

    /**
     * @return string Raw 32-byte SHA-256 digest
     */
    public static function compute(
        int $actorUserId,
        int $changeRequestId,
        int $gradeEntryId,
        string $expectedRole,
        int $expectedStep,
        string $decision,
        string $oldMarkType,
        ?string $oldPercentageRaw,
        ?string $oldPercentageNormalized,
        ?string $oldGrade,
        string $proposedMarkType,
        ?string $proposedPercentageRaw,
        ?string $proposedPercentageNormalized,
        ?string $proposedGrade,
        string $totpVerifiedAtUtc,
    ): string {
        $canonical = implode('|', [
            self::PREFIX,
            (string) $actorUserId,
            (string) $changeRequestId,
            (string) $gradeEntryId,
            $expectedRole,
            (string) $expectedStep,
            $decision,
            $oldMarkType,
            self::decimal($oldPercentageRaw),
            self::decimal($oldPercentageNormalized),
            self::decimal($oldGrade),
            $proposedMarkType,
            self::decimal($proposedPercentageRaw),
            self::decimal($proposedPercentageNormalized),
            self::decimal($proposedGrade),
            $totpVerifiedAtUtc,
        ]);

        return hash('sha256', $canonical, true);
    }

    private static function decimal(?string $value): string
    {
        return $value === null ? '' : $value;
    }
}
