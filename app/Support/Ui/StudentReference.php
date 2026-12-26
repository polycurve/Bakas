<?php

namespace App\Support\Ui;

/**
 * Privacy-preserving student references for Program Head views.
 *
 * The blueprint (Screen 17) requires a masked course/student reference in the
 * Program Head recommendation queue so the reviewer can distinguish requests
 * without seeing full student identity details.
 */
class StudentReference
{
    public static function maskName(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return 'Student';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        $masked = [];

        foreach ($parts as $part) {
            $masked[] = mb_substr($part, 0, 1).'***';
        }

        return implode(' ', $masked);
    }

    public static function maskNumber(?string $number): string
    {
        $number = trim((string) $number);

        if ($number === '') {
            return 'No student number on file';
        }

        $length = mb_strlen($number);
        $visible = min(2, $length);

        return str_repeat('*', max(0, $length - $visible)).mb_substr($number, -$visible);
    }
}
