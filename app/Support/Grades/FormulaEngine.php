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

    public const FORMULA_TYPE_V2 = 'WEIGHTED_COMPONENTS_V2';

    public const PRECISION = 'DECIMAL_FIXED_SCALE_8';

    public const AGGREGATION_TOTAL_POINTS = 'TOTAL_POINTS';

    public const ITEMS_SCHEMA = 'ITEMS_V1';

    public const ITEM_STATUS_UNSCORED = 'UNSCORED';

    public const ITEM_STATUS_SCORED = 'SCORED';

    public const ITEM_STATUS_MISSING = 'MISSING';

    public const ITEM_STATUS_EXCUSED = 'EXCUSED';

    public const MAX_COMPONENTS = 20;

    public const MAX_ITEMS = 100;

    public const MAX_EXCUSED_NOTE_LENGTH = 200;

    private const INTERNAL_SCALE = 16;

    /**
     * @param  array<string, mixed>  $definition
     */
    public function isV2(array $definition): bool
    {
        return ($definition['formula_type'] ?? null) === self::FORMULA_TYPE_V2;
    }

    /**
     * Validate a formula definition; returns a list of human-readable errors
     * (empty list = valid). Supports both v1 (WEIGHTED_COMPONENTS) and v2
     * (WEIGHTED_COMPONENTS_V2).
     *
     * @param  array<string, mixed>  $definition
     * @return array<int, string>
     */
    public function validate(array $definition): array
    {
        $type = $definition['formula_type'] ?? null;

        if ($type === self::FORMULA_TYPE_V2) {
            return $this->validateV2($definition);
        }

        if ($type !== self::FORMULA_TYPE) {
            return ['Formula type must be WEIGHTED_COMPONENTS or WEIGHTED_COMPONENTS_V2.'];
        }

        $errors = [];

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
        if ($this->isV2($definition)) {
            throw new InvalidArgumentException('V2 formulas require rawPercentageV2() with ITEMS_V1 payload.');
        }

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

    /**
     * Validate a WEIGHTED_COMPONENTS_V2 formula definition.
     *
     * @param  array<string, mixed>  $definition
     * @return array<int, string>
     */
    private function validateV2(array $definition): array
    {
        $errors = [];

        $defaultAgg = $definition['aggregation_default'] ?? self::AGGREGATION_TOTAL_POINTS;
        if ($defaultAgg !== self::AGGREGATION_TOTAL_POINTS) {
            $errors[] = 'Default aggregation must be TOTAL_POINTS.';
        }

        $components = $definition['components'] ?? null;

        if (! is_array($components) || $components === []) {
            $errors[] = 'At least one weighted component is required.';

            return $errors;
        }

        if (count($components) > self::MAX_COMPONENTS) {
            $errors[] = 'A formula may have at most '.self::MAX_COMPONENTS.' components.';
        }

        $categoryCodes = [];
        $itemCodes = [];
        $totalItems = 0;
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
            } elseif (isset($categoryCodes[$code])) {
                $errors[] = "Component code {$code} is duplicated.";
            } else {
                $categoryCodes[$code] = true;
            }

            if ($label === '') {
                $errors[] = "Component {$number} needs a label.";
            }

            $aggregation = $component['aggregation'] ?? self::AGGREGATION_TOTAL_POINTS;
            if ($aggregation !== self::AGGREGATION_TOTAL_POINTS) {
                $errors[] = "Component {$number} aggregation must be TOTAL_POINTS.";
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

            $items = $component['items'] ?? null;

            if (! is_array($items) || $items === []) {
                $errors[] = "Component {$number} must contain at least one item.";

                continue;
            }

            foreach (array_values($items) as $itemIndex => $item) {
                $itemNumber = $itemIndex + 1;
                $totalItems++;

                if (! is_array($item)) {
                    $errors[] = "Component {$number} item {$itemNumber} is invalid.";

                    continue;
                }

                $itemCode = trim((string) ($item['code'] ?? ''));
                $itemLabel = trim((string) ($item['label'] ?? ''));

                if ($itemCode === '' || preg_match('/^[A-Z0-9_]{1,30}$/', $itemCode) !== 1) {
                    $errors[] = "Component {$number} item {$itemNumber} needs an uppercase code (A-Z, 0-9, _).";
                } elseif (isset($itemCodes[$itemCode])) {
                    $errors[] = "Item code {$itemCode} is duplicated across the formula.";
                } else {
                    $itemCodes[$itemCode] = true;
                }

                if ($itemLabel === '') {
                    $errors[] = "Component {$number} item {$itemNumber} needs a label.";
                }

                try {
                    $max = BigDecimal::of((string) ($item['maximum_score'] ?? ''));
                    if ($max->isLessThanOrEqualTo(0)) {
                        $errors[] = "Component {$number} item {$itemNumber} maximum_score must be greater than zero.";
                    }
                } catch (Throwable) {
                    $errors[] = "Component {$number} item {$itemNumber} maximum_score must be a decimal number.";
                }
            }
        }

        if ($totalItems > self::MAX_ITEMS) {
            $errors[] = 'A formula may have at most '.self::MAX_ITEMS.' items total.';
        }

        if ($errors === [] && ! $weightSum->isEqualTo(BigDecimal::of('100'))) {
            $errors[] = 'Component weights must total exactly 100.00.';
        }

        return $errors;
    }

    /**
     * Build a stored WEIGHTED_COMPONENTS_V2 definition array.
     *
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    public function buildV2Definition(int $version, array $components): array
    {
        return [
            'formula_type' => self::FORMULA_TYPE_V2,
            'version' => $version,
            'calculation_precision' => self::PRECISION,
            'aggregation_default' => self::AGGREGATION_TOTAL_POINTS,
            'components' => array_map(static function (array $component): array {
                $rawItems = is_array($component['items'] ?? null) ? array_values($component['items']) : [];

                return [
                    'code' => trim((string) ($component['code'] ?? '')),
                    'label' => trim((string) ($component['label'] ?? '')),
                    'weight_percent' => (string) ($component['weight_percent'] ?? ''),
                    'aggregation' => isset($component['aggregation'])
                        ? trim((string) $component['aggregation'])
                        : self::AGGREGATION_TOTAL_POINTS,
                    'items' => array_map(static fn (array $item): array => [
                        'code' => trim((string) ($item['code'] ?? '')),
                        'label' => trim((string) ($item['label'] ?? '')),
                        'maximum_score' => (string) ($item['maximum_score'] ?? ''),
                    ], $rawItems),
                ];
            }, array_values($components)),
        ];
    }

    /**
     * Normalize raw category=>item input into a canonical ITEMS_V1 payload
     * (omitting any derived summary block so sealed payloads stay minimal).
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $inputByCategory  [catCode => [itemCode => ['status' => ..., 'score' => ..., 'note' => ...]]]
     * @return array{schema: string, categories: array<string, array{items: array<string, array<string, string|null>>}>}
     */
    public function normalizeItemsPayload(array $definition, array $inputByCategory): array
    {
        if (! $this->isV2($definition)) {
            throw new InvalidArgumentException('normalizeItemsPayload() requires a WEIGHTED_COMPONENTS_V2 definition.');
        }

        $components = $definition['components'] ?? null;
        if (! is_array($components) || $components === []) {
            throw new InvalidArgumentException('Formula has no components.');
        }

        $allowedCategories = [];
        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }
            $catCode = (string) ($component['code'] ?? '');
            $allowedCategories[$catCode] = [];
            foreach (($component['items'] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $allowedCategories[$catCode][(string) ($item['code'] ?? '')] = (string) ($item['maximum_score'] ?? '');
            }
        }

        foreach (array_keys($inputByCategory) as $catKey) {
            if (! array_key_exists((string) $catKey, $allowedCategories)) {
                throw new InvalidArgumentException("Unknown category code {$catKey}.");
            }
        }

        $categories = [];

        foreach ($allowedCategories as $catCode => $itemsMeta) {
            $rawCat = $inputByCategory[$catCode] ?? [];
            if (! is_array($rawCat)) {
                throw new InvalidArgumentException("Items for category {$catCode} must be an object/array.");
            }

            foreach (array_keys($rawCat) as $itemKey) {
                if (! array_key_exists((string) $itemKey, $itemsMeta)) {
                    throw new InvalidArgumentException("Unknown item code {$itemKey} in category {$catCode}.");
                }
            }

            $normalizedItems = [];

            foreach ($itemsMeta as $itemCode => $maxScoreRaw) {
                $cell = $rawCat[$itemCode] ?? ['status' => self::ITEM_STATUS_UNSCORED, 'score' => null];
                if (! is_array($cell)) {
                    throw new InvalidArgumentException("Item {$itemCode} value must be an array.");
                }

                $status = strtoupper(trim((string) ($cell['status'] ?? self::ITEM_STATUS_UNSCORED)));
                $rawScore = $cell['score'] ?? null;
                $rawNote = array_key_exists('note', $cell) && $cell['note'] !== null ? trim((string) $cell['note']) : '';

                if (! in_array($status, [
                    self::ITEM_STATUS_UNSCORED,
                    self::ITEM_STATUS_SCORED,
                    self::ITEM_STATUS_MISSING,
                    self::ITEM_STATUS_EXCUSED,
                ], true)) {
                    throw new InvalidArgumentException("Invalid status {$status} for item {$itemCode}.");
                }

                if ($status === self::ITEM_STATUS_SCORED) {
                    if ($rawScore === null || trim((string) $rawScore) === '') {
                        throw new InvalidArgumentException("Score is required for scored item {$itemCode}.");
                    }

                    $scoreText = trim((string) $rawScore);
                    if (preg_match('/^\d+(?:\.\d{1,8})?$/', $scoreText) !== 1) {
                        throw new InvalidArgumentException("Score for item {$itemCode} must be a non-negative decimal with at most 8 decimal places.");
                    }

                    $score = BigDecimal::of($scoreText);
                    $max = BigDecimal::of($maxScoreRaw);
                    if ($score->isLessThan(0) || $score->isGreaterThan($max)) {
                        throw new InvalidArgumentException("Score for item {$itemCode} must be between 0 and {$maxScoreRaw}.");
                    }

                    if ($rawNote !== '') {
                        throw new InvalidArgumentException("Notes are only allowed on EXCUSED items ({$itemCode}).");
                    }

                    $normalizedItems[$itemCode] = [
                        'status' => self::ITEM_STATUS_SCORED,
                        'score' => $scoreText,
                    ];
                } else {
                    if ($rawScore !== null && trim((string) $rawScore) !== '') {
                        throw new InvalidArgumentException("Non-scored item {$itemCode} ({$status}) must have a null score.");
                    }

                    if ($status !== self::ITEM_STATUS_EXCUSED && $rawNote !== '') {
                        throw new InvalidArgumentException("Notes are only allowed on EXCUSED items ({$itemCode}).");
                    }

                    if ($status === self::ITEM_STATUS_EXCUSED && mb_strlen($rawNote) > self::MAX_EXCUSED_NOTE_LENGTH) {
                        throw new InvalidArgumentException("Excuse note for item {$itemCode} may not exceed ".self::MAX_EXCUSED_NOTE_LENGTH.' characters.');
                    }

                    $entry = [
                        'status' => $status,
                        'score' => null,
                    ];

                    if ($status === self::ITEM_STATUS_EXCUSED && $rawNote !== '') {
                        $entry['note'] = $rawNote;
                    }

                    $normalizedItems[$itemCode] = $entry;
                }
            }

            $categories[$catCode] = ['items' => $normalizedItems];
        }

        return [
            'schema' => self::ITEMS_SCHEMA,
            'categories' => $categories,
        ];
    }

    /**
     * Evaluate an ITEMS_V1 payload against a WEIGHTED_COMPONENTS_V2 formula
     * using TOTAL_POINTS aggregation with single final ROUND_HALF_UP to scale 8.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $itemsPayload
     * @return array{
     *     complete: bool,
     *     percentage_raw: ?string,
     *     categories: array<string, array{earned: string, possible: string, contribution: ?string, all_excused: bool, incomplete: bool}>,
     *     incomplete_items: array<int, string>,
     *     all_excused_categories: array<int, string>
     * }
     */
    public function evaluateV2(array $definition, array $itemsPayload): array
    {
        if (! $this->isV2($definition)) {
            throw new InvalidArgumentException('evaluateV2() requires a WEIGHTED_COMPONENTS_V2 definition.');
        }

        if (($itemsPayload['schema'] ?? null) !== self::ITEMS_SCHEMA) {
            throw new InvalidArgumentException('Items payload schema must be ITEMS_V1.');
        }

        $payloadCategories = $itemsPayload['categories'] ?? null;
        if (! is_array($payloadCategories)) {
            throw new InvalidArgumentException('Items payload must contain categories.');
        }

        $components = $definition['components'] ?? null;
        if (! is_array($components) || $components === []) {
            throw new InvalidArgumentException('Formula has no components.');
        }

        $definedCatCodes = [];
        foreach ($components as $component) {
            if (is_array($component)) {
                $definedCatCodes[(string) ($component['code'] ?? '')] = true;
            }
        }

        foreach (array_keys($payloadCategories) as $catKey) {
            if (! isset($definedCatCodes[(string) $catKey])) {
                throw new InvalidArgumentException("Unknown category code {$catKey} in items payload.");
            }
        }

        $total = BigDecimal::zero();
        $categorySummaries = [];
        $incompleteItems = [];
        $allExcusedCategories = [];
        $complete = true;

        foreach ($components as $component) {
            $catCode = (string) ($component['code'] ?? '');
            $weight = BigDecimal::of((string) ($component['weight_percent'] ?? '0'));
            $itemsDef = is_array($component['items'] ?? null) ? $component['items'] : [];

            $catNode = $payloadCategories[$catCode] ?? null;
            $catItems = is_array($catNode) && is_array($catNode['items'] ?? null) ? $catNode['items'] : null;
            if ($catItems === null) {
                throw new InvalidArgumentException("Missing items object for category {$catCode}.");
            }

            $definedItemCodes = [];
            foreach ($itemsDef as $itemDef) {
                if (is_array($itemDef)) {
                    $definedItemCodes[(string) ($itemDef['code'] ?? '')] = true;
                }
            }

            foreach (array_keys($catItems) as $itemKey) {
                if (! isset($definedItemCodes[(string) $itemKey])) {
                    throw new InvalidArgumentException("Unknown item code {$itemKey} in category {$catCode}.");
                }
            }

            $earned = BigDecimal::zero();
            $possible = BigDecimal::zero();
            $catIncomplete = false;

            foreach ($itemsDef as $itemDef) {
                $itemCode = (string) ($itemDef['code'] ?? '');
                $max = BigDecimal::of((string) ($itemDef['maximum_score'] ?? '0'));

                if ($max->isLessThanOrEqualTo(0)) {
                    throw new InvalidArgumentException("Item {$itemCode} has an invalid maximum score.");
                }

                if (! array_key_exists($itemCode, $catItems) || ! is_array($catItems[$itemCode])) {
                    $catIncomplete = true;
                    $complete = false;
                    $incompleteItems[] = $itemCode;

                    continue;
                }

                $cell = $catItems[$itemCode];
                $status = strtoupper(trim((string) ($cell['status'] ?? '')));

                if ($status === self::ITEM_STATUS_UNSCORED || $status === self::ITEM_STATUS_MISSING) {
                    if (($cell['score'] ?? null) !== null && trim((string) $cell['score']) !== '') {
                        throw new InvalidArgumentException("Non-scored item {$itemCode} must have a null score.");
                    }
                    $catIncomplete = true;
                    $complete = false;
                    $incompleteItems[] = $itemCode;

                    continue;
                }

                if ($status === self::ITEM_STATUS_EXCUSED) {
                    if (($cell['score'] ?? null) !== null && trim((string) $cell['score']) !== '') {
                        throw new InvalidArgumentException("Excused item {$itemCode} must have a null score.");
                    }
                    $note = array_key_exists('note', $cell) && $cell['note'] !== null ? trim((string) $cell['note']) : '';
                    if (mb_strlen($note) > self::MAX_EXCUSED_NOTE_LENGTH) {
                        throw new InvalidArgumentException("Excuse note for item {$itemCode} exceeds maximum length.");
                    }

                    continue;
                }

                if ($status !== self::ITEM_STATUS_SCORED) {
                    throw new InvalidArgumentException("Invalid status {$status} for item {$itemCode}.");
                }

                $rawScore = $cell['score'] ?? null;
                if ($rawScore === null || trim((string) $rawScore) === '') {
                    throw new InvalidArgumentException("Scored item {$itemCode} requires a numeric score.");
                }

                $score = BigDecimal::of(trim((string) $rawScore));
                if ($score->isLessThan(0) || $score->isGreaterThan($max)) {
                    throw new InvalidArgumentException("Score for item {$itemCode} must be between 0 and the maximum score.");
                }

                $earned = $earned->plus($score);
                $possible = $possible->plus($max);
            }

            $allExcused = ! $catIncomplete && $possible->isEqualTo(BigDecimal::zero());
            $contribution = null;

            if ($allExcused) {
                $complete = false;
                $allExcusedCategories[] = $catCode;
            } elseif (! $catIncomplete && $possible->isGreaterThan(0)) {
                $ratio = $earned->dividedBy($possible, self::INTERNAL_SCALE, RoundingMode::HalfUp);
                $catContribution = $ratio->multipliedBy($weight);
                $total = $total->plus($catContribution);
                $contribution = (string) $catContribution->toScale(8, RoundingMode::HalfUp);
            }

            $categorySummaries[$catCode] = [
                'earned' => (string) $earned->toScale(8, RoundingMode::HalfUp),
                'possible' => (string) $possible->toScale(8, RoundingMode::HalfUp),
                'contribution' => $contribution,
                'all_excused' => $allExcused,
                'incomplete' => $catIncomplete,
            ];
        }

        if (! $complete) {
            return [
                'complete' => false,
                'percentage_raw' => null,
                'categories' => $categorySummaries,
                'incomplete_items' => $incompleteItems,
                'all_excused_categories' => $allExcusedCategories,
            ];
        }

        $result = $total->toScale(8, RoundingMode::HalfUp);
        if ($result->isLessThan(0) || $result->isGreaterThan(100)) {
            throw new InvalidArgumentException('Computed percentage is outside 0-100.');
        }

        return [
            'complete' => true,
            'percentage_raw' => (string) $result,
            'categories' => $categorySummaries,
            'incomplete_items' => [],
            'all_excused_categories' => [],
        ];
    }

    /**
     * Compute the final raw percentage for a complete WEIGHTED_COMPONENTS_V2
     * formula and ITEMS_V1 payload. Throws when any item is UNSCORED/MISSING
     * or any category is all-excused.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $itemsPayload
     */
    public function rawPercentageV2(array $definition, array $itemsPayload): string
    {
        $eval = $this->evaluateV2($definition, $itemsPayload);

        if ($eval['incomplete_items'] !== []) {
            throw new InvalidArgumentException('Incomplete items block calculation: '.implode(', ', $eval['incomplete_items']).'.');
        }

        if ($eval['all_excused_categories'] !== []) {
            throw new InvalidArgumentException('All-excused categories cannot be computed: '.implode(', ', $eval['all_excused_categories']).'.');
        }

        return (string) $eval['percentage_raw'];
    }

    /**
     * Convert a v1 WEIGHTED_COMPONENTS definition into a WEIGHTED_COMPONENTS_V2
     * definition with one item per component (preserving exact codes, maxes, and weights).
     *
     * @param  array<string, mixed>  $v1Definition
     * @return array<string, mixed>
     */
    public function upgradeV1DefinitionToV2(array $v1Definition, int $newVersion): array
    {
        if ($this->isV2($v1Definition)) {
            throw new InvalidArgumentException('Formula is already WEIGHTED_COMPONENTS_V2.');
        }

        $components = [];
        foreach (($v1Definition['components'] ?? []) as $component) {
            if (! is_array($component)) {
                continue;
            }
            $code = trim((string) ($component['code'] ?? ''));
            $label = trim((string) ($component['label'] ?? ''));
            $max = (string) ($component['maximum_score'] ?? '');
            $weight = (string) ($component['weight_percent'] ?? '');

            $components[] = [
                'code' => $code,
                'label' => $label,
                'weight_percent' => $weight,
                'aggregation' => self::AGGREGATION_TOTAL_POINTS,
                'items' => [
                    [
                        'code' => $code,
                        'label' => $label,
                        'maximum_score' => $max,
                    ],
                ],
            ];
        }

        return $this->buildV2Definition($newVersion, $components);
    }

    /**
     * Convert flat v1 component scores ({CODE: "score"}) into canonical ITEMS_V1
     * matching upgradeV1DefinitionToV2().
     *
     * @param  array<string, mixed>  $v1Definition
     * @param  array<string, mixed>  $v1Scores
     * @return array{schema: string, categories: array<string, array{items: array<string, array<string, string|null>>}>}
     */
    public function upgradeV1ScoresToItemsV1(array $v1Definition, array $v1Scores): array
    {
        $v2 = $this->upgradeV1DefinitionToV2($v1Definition, (int) ($v1Definition['version'] ?? 1));
        $input = [];

        foreach (($v1Definition['components'] ?? []) as $component) {
            if (! is_array($component)) {
                continue;
            }
            $code = trim((string) ($component['code'] ?? ''));
            if (array_key_exists($code, $v1Scores) && $v1Scores[$code] !== null && trim((string) $v1Scores[$code]) !== '') {
                $input[$code] = [
                    $code => [
                        'status' => self::ITEM_STATUS_SCORED,
                        'score' => trim((string) $v1Scores[$code]),
                    ],
                ];
            } else {
                $input[$code] = [
                    $code => [
                        'status' => self::ITEM_STATUS_UNSCORED,
                        'score' => null,
                    ],
                ];
            }
        }

        return $this->normalizeItemsPayload($v2, $input);
    }
}
