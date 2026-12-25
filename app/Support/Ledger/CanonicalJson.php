<?php

namespace App\Support\Ledger;

use Normalizer;
use stdClass;

/**
 * Canonical JSON per blueprint §4.7:
 * - UTF-8 without BOM
 * - strings normalized to Unicode NFC
 * - object keys sorted lexicographically at every nesting level
 * - no insignificant whitespace; slashes and unicode are not escaped
 * - decimal values are passed as fixed-scale strings, never binary floats
 */
class CanonicalJson
{
    public static function encode(mixed $value): string
    {
        return (string) json_encode(
            self::normalize($value),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    private static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map([self::class, 'normalize'], $value);
            }

            ksort($value, SORT_STRING);

            $sorted = [];

            foreach ($value as $key => $item) {
                $sorted[(string) $key] = self::normalize($item);
            }

            return $sorted === [] ? new stdClass : $sorted;
        }

        if (is_string($value)) {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

            return $normalized === false ? $value : $normalized;
        }

        return $value;
    }
}
