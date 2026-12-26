<?php

namespace App\Support\Auth;

/**
 * Recovery-code matching with constant-time comparisons over every stored
 * code (no early exit on the first mismatch or match).
 */
class RecoveryCodeMatcher
{
    private const COMPARISON_LENGTH = 64;

    /**
     * @param  array<int, mixed>  $codes
     */
    public static function matchIndex(array $codes, string $candidate): ?int
    {
        $values = array_values($codes);
        $normalized = self::normalize($candidate);
        $paddedCandidate = self::pad($normalized);
        $matchedIndex = null;

        foreach ($values as $index => $stored) {
            $paddedStored = self::pad(self::normalize((string) $stored));

            if (hash_equals($paddedStored, $paddedCandidate)) {
                $matchedIndex = $index;
            }
        }

        return $matchedIndex;
    }

    private static function normalize(string $value): string
    {
        return strtoupper(trim($value));
    }

    private static function pad(string $value): string
    {
        return substr(str_pad($value, self::COMPARISON_LENGTH, "\0"), 0, self::COMPARISON_LENGTH);
    }
}
