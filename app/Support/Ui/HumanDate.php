<?php

namespace App\Support\Ui;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Presentation-only human date formatting (Design Polish V-2).
 *
 * Stored timestamps stay UTC; screens display them in Asia/Manila time with a
 * compact readable format, an exact title (Manila + UTC) and an optional
 * relative hint. No storage, route or policy behaviour changes.
 */
final class HumanDate
{
    public const DISPLAY_TIMEZONE = 'Asia/Manila';

    public const DISPLAY_LABEL = 'Philippine Time (UTC+8)';

    public static function format(?string $utc): string
    {
        $date = self::parse($utc);

        return $date === null ? '—' : $date->format('M j, Y, g:i A');
    }

    public static function formatDateOnly(?string $utc): string
    {
        $date = self::parse($utc);

        return $date === null ? '—' : $date->format('M j, Y');
    }

    public static function relative(?string $utc): ?string
    {
        $date = self::parse($utc);

        if ($date === null) {
            return null;
        }

        $now = Carbon::now('UTC');

        if ($date->equalTo($now)) {
            return 'now';
        }

        $diff = $date->diffForHumans($now, CarbonInterface::DIFF_ABSOLUTE, false, 2);

        return $date->greaterThan($now) ? 'in '.$diff : $diff.' ago';
    }

    public static function isoUtc(?string $utc): string
    {
        $date = self::parse($utc);

        return $date === null ? '' : $date->copy()->timezone('UTC')->format('Y-m-d\TH:i:s\Z');
    }

    public static function title(?string $utc): string
    {
        $date = self::parse($utc);

        if ($date === null) {
            return '';
        }

        $manila = $date->copy()->timezone(self::DISPLAY_TIMEZONE);
        $utcDate = $date->copy()->timezone('UTC');

        return $manila->format('M j, Y, g:i A').' '.self::DISPLAY_LABEL
            .' · '.$utcDate->format('M j, Y, g:i A').' UTC';
    }

    private static function parse(?string $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        try {
            $date = Carbon::parse($trimmed, 'UTC');
        } catch (\Throwable) {
            return null;
        }

        return $date->timezone(self::DISPLAY_TIMEZONE);
    }
}
