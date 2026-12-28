<?php

namespace App\Support\Ui;

/**
 * Presentation-only number formatting (Design Polish V-2): display decimals
 * are fixed per column type — Raw % max 2 decimals, Normalized % 1 decimal,
 * SEAIT grade 1 decimal, weights 2 decimals. Stored precision is untouched.
 */
final class NumberFormat
{
    public static function decimal(mixed $value, int $decimals): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return number_format((float) $value, $decimals, '.', '');
    }

    public static function rawPercent(mixed $value): string
    {
        return self::decimal($value, 2);
    }

    public static function normalizedPercent(mixed $value): string
    {
        return self::decimal($value, 1);
    }

    public static function grade(mixed $value): string
    {
        return self::decimal($value, 1);
    }

    public static function weight(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return self::decimal($value, 2).'%';
    }
}
