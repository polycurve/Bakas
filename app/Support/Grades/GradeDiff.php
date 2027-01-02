<?php

namespace App\Support\Grades;

/**
 * Structured comparison and student-safe projection helpers for v1
 * WEIGHTED_COMPONENTS and v2 WEIGHTED_COMPONENTS_V2 (ITEMS_V1) score snapshots.
 */
class GradeDiff
{
    /**
     * Build a structured diff between old and proposed component scores for
     * change-request review screens. Never includes student PII.
     *
     * @param  array<string, mixed>|null  $formulaDefinition
     * @return array<int, array{
     *     category_code: string,
     *     category_label: string,
     *     item_code: string,
     *     item_label: string,
     *     maximum_score: ?string,
     *     old_status: ?string,
     *     old_score: ?string,
     *     new_status: ?string,
     *     new_score: ?string,
     *     changed: bool
     * }>
     */
    public function diff(?array $formulaDefinition, ?string $oldScoresJson, ?string $proposedScoresJson): array
    {
        $oldDecoded = $this->decodeJson($oldScoresJson);
        $newDecoded = $this->decodeJson($proposedScoresJson);

        $isV2 = ($formulaDefinition['formula_type'] ?? null) === FormulaEngine::FORMULA_TYPE_V2
            || ($oldDecoded['schema'] ?? null) === FormulaEngine::ITEMS_SCHEMA
            || ($newDecoded['schema'] ?? null) === FormulaEngine::ITEMS_SCHEMA;

        if ($isV2) {
            return $this->diffV2($formulaDefinition, $oldDecoded, $newDecoded);
        }

        return $this->diffV1($formulaDefinition, $oldDecoded, $newDecoded);
    }

    /**
     * Build a read-only student-facing breakdown for an entry's own formula.
     * Internal excuse notes are strictly stripped and never returned.
     *
     * @param  array<string, mixed>  $formulaDefinition
     * @return array<int, array{
     *     category_code: string,
     *     category_label: string,
     *     weight_percent: string,
     *     items: array<int, array{
     *         item_code: string,
     *         item_label: string,
     *         maximum_score: string,
     *         status: string,
     *         score: ?string
     *     }>
     * }>
     */
    public function studentBreakdown(array $formulaDefinition, ?string $scoresJson): array
    {
        $decoded = $this->decodeJson($scoresJson);
        $components = is_array($formulaDefinition['components'] ?? null) ? $formulaDefinition['components'] : [];
        $isV2 = ($formulaDefinition['formula_type'] ?? null) === FormulaEngine::FORMULA_TYPE_V2;
        $result = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $catCode = (string) ($component['code'] ?? '');
            $catLabel = (string) ($component['label'] ?? $catCode);
            $weight = (string) ($component['weight_percent'] ?? '');
            $itemsOut = [];

            if ($isV2) {
                $catNode = is_array($decoded['categories'][$catCode]['items'] ?? null)
                    ? $decoded['categories'][$catCode]['items']
                    : [];

                foreach ((is_array($component['items'] ?? null) ? $component['items'] : []) as $itemDef) {
                    if (! is_array($itemDef)) {
                        continue;
                    }

                    $itemCode = (string) ($itemDef['code'] ?? '');
                    $cell = is_array($catNode[$itemCode] ?? null) ? $catNode[$itemCode] : [];
                    $status = strtoupper((string) ($cell['status'] ?? FormulaEngine::ITEM_STATUS_UNSCORED));
                    $score = $status === FormulaEngine::ITEM_STATUS_SCORED && isset($cell['score']) && $cell['score'] !== ''
                        ? (string) $cell['score']
                        : null;

                    $itemsOut[] = [
                        'item_code' => $itemCode,
                        'item_label' => (string) ($itemDef['label'] ?? $itemCode),
                        'maximum_score' => (string) ($itemDef['maximum_score'] ?? ''),
                        'status' => $status,
                        'score' => $score,
                    ];
                }
            } else {
                $score = isset($decoded[$catCode]) && $decoded[$catCode] !== '' ? (string) $decoded[$catCode] : null;
                $itemsOut[] = [
                    'item_code' => $catCode,
                    'item_label' => $catLabel,
                    'maximum_score' => (string) ($component['maximum_score'] ?? ''),
                    'status' => $score !== null ? FormulaEngine::ITEM_STATUS_SCORED : FormulaEngine::ITEM_STATUS_UNSCORED,
                    'score' => $score,
                ];
            }

            $result[] = [
                'category_code' => $catCode,
                'category_label' => $catLabel,
                'weight_percent' => $weight,
                'items' => $itemsOut,
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $formulaDefinition
     * @param  array<string, mixed>  $oldDecoded
     * @param  array<string, mixed>  $newDecoded
     * @return array<int, array{
     *     category_code: string,
     *     category_label: string,
     *     item_code: string,
     *     item_label: string,
     *     maximum_score: ?string,
     *     old_status: ?string,
     *     old_score: ?string,
     *     new_status: ?string,
     *     new_score: ?string,
     *     changed: bool
     * }>
     */
    private function diffV2(?array $formulaDefinition, array $oldDecoded, array $newDecoded): array
    {
        $oldCategories = is_array($oldDecoded['categories'] ?? null) ? $oldDecoded['categories'] : [];
        $newCategories = is_array($newDecoded['categories'] ?? null) ? $newDecoded['categories'] : [];
        $components = is_array($formulaDefinition['components'] ?? null) ? $formulaDefinition['components'] : [];
        $rows = [];
        $seen = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $catCode = (string) ($component['code'] ?? '');
            $catLabel = (string) ($component['label'] ?? $catCode);
            $itemsDef = is_array($component['items'] ?? null) ? $component['items'] : [];

            foreach ($itemsDef as $itemDef) {
                if (! is_array($itemDef)) {
                    continue;
                }

                $itemCode = (string) ($itemDef['code'] ?? '');
                $seen[$catCode.':'.$itemCode] = true;
                $oldCell = is_array($oldCategories[$catCode]['items'][$itemCode] ?? null)
                    ? $oldCategories[$catCode]['items'][$itemCode]
                    : null;
                $newCell = is_array($newCategories[$catCode]['items'][$itemCode] ?? null)
                    ? $newCategories[$catCode]['items'][$itemCode]
                    : null;

                $rows[] = $this->makeDiffRow(
                    $catCode,
                    $catLabel,
                    $itemCode,
                    (string) ($itemDef['label'] ?? $itemCode),
                    isset($itemDef['maximum_score']) ? (string) $itemDef['maximum_score'] : null,
                    $oldCell,
                    $newCell
                );
            }
        }

        // Include any keys present in payloads even if formula metadata is unavailable.
        $extraCats = array_unique(array_merge(array_keys($oldCategories), array_keys($newCategories)));
        sort($extraCats);

        foreach ($extraCats as $catKey) {
            $catCode = (string) $catKey;
            $oldItems = is_array($oldCategories[$catCode]['items'] ?? null) ? $oldCategories[$catCode]['items'] : [];
            $newItems = is_array($newCategories[$catCode]['items'] ?? null) ? $newCategories[$catCode]['items'] : [];
            $itemKeys = array_unique(array_merge(array_keys($oldItems), array_keys($newItems)));
            sort($itemKeys);

            foreach ($itemKeys as $itemKey) {
                $itemCode = (string) $itemKey;
                if (isset($seen[$catCode.':'.$itemCode])) {
                    continue;
                }

                $rows[] = $this->makeDiffRow(
                    $catCode,
                    $catCode,
                    $itemCode,
                    $itemCode,
                    null,
                    is_array($oldItems[$itemCode] ?? null) ? $oldItems[$itemCode] : null,
                    is_array($newItems[$itemCode] ?? null) ? $newItems[$itemCode] : null
                );
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $formulaDefinition
     * @param  array<string, mixed>  $oldDecoded
     * @param  array<string, mixed>  $newDecoded
     * @return array<int, array{
     *     category_code: string,
     *     category_label: string,
     *     item_code: string,
     *     item_label: string,
     *     maximum_score: ?string,
     *     old_status: ?string,
     *     old_score: ?string,
     *     new_status: ?string,
     *     new_score: ?string,
     *     changed: bool
     * }>
     */
    private function diffV1(?array $formulaDefinition, array $oldDecoded, array $newDecoded): array
    {
        $components = is_array($formulaDefinition['components'] ?? null) ? $formulaDefinition['components'] : [];
        $rows = [];
        $seen = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $code = (string) ($component['code'] ?? '');
            $label = (string) ($component['label'] ?? $code);
            $seen[$code] = true;
            $oldScore = isset($oldDecoded[$code]) && $oldDecoded[$code] !== '' ? (string) $oldDecoded[$code] : null;
            $newScore = isset($newDecoded[$code]) && $newDecoded[$code] !== '' ? (string) $newDecoded[$code] : null;
            $oldStatus = $oldScore !== null ? FormulaEngine::ITEM_STATUS_SCORED : null;
            $newStatus = $newScore !== null ? FormulaEngine::ITEM_STATUS_SCORED : null;

            $rows[] = [
                'category_code' => $code,
                'category_label' => $label,
                'item_code' => $code,
                'item_label' => $label,
                'maximum_score' => isset($component['maximum_score']) ? (string) $component['maximum_score'] : null,
                'old_status' => $oldStatus,
                'old_score' => $oldScore,
                'new_status' => $newStatus,
                'new_score' => $newScore,
                'changed' => $oldStatus !== $newStatus || ! $this->scoresEqual($oldScore, $newScore),
            ];
        }

        $extraKeys = array_unique(array_merge(array_keys($oldDecoded), array_keys($newDecoded)));
        sort($extraKeys);

        foreach ($extraKeys as $key) {
            $code = (string) $key;
            if (isset($seen[$code])) {
                continue;
            }

            $oldScore = isset($oldDecoded[$code]) && is_scalar($oldDecoded[$code]) && (string) $oldDecoded[$code] !== '' ? (string) $oldDecoded[$code] : null;
            $newScore = isset($newDecoded[$code]) && is_scalar($newDecoded[$code]) && (string) $newDecoded[$code] !== '' ? (string) $newDecoded[$code] : null;
            $oldStatus = $oldScore !== null ? FormulaEngine::ITEM_STATUS_SCORED : null;
            $newStatus = $newScore !== null ? FormulaEngine::ITEM_STATUS_SCORED : null;

            $rows[] = [
                'category_code' => $code,
                'category_label' => $code,
                'item_code' => $code,
                'item_label' => $code,
                'maximum_score' => null,
                'old_status' => $oldStatus,
                'old_score' => $oldScore,
                'new_status' => $newStatus,
                'new_score' => $newScore,
                'changed' => $oldStatus !== $newStatus || ! $this->scoresEqual($oldScore, $newScore),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $oldCell
     * @param  array<string, mixed>|null  $newCell
     * @return array{
     *     category_code: string,
     *     category_label: string,
     *     item_code: string,
     *     item_label: string,
     *     maximum_score: ?string,
     *     old_status: ?string,
     *     old_score: ?string,
     *     new_status: ?string,
     *     new_score: ?string,
     *     changed: bool
     * }
     */
    private function makeDiffRow(
        string $catCode,
        string $catLabel,
        string $itemCode,
        string $itemLabel,
        ?string $maxScore,
        ?array $oldCell,
        ?array $newCell,
    ): array {
        $oldStatus = $oldCell !== null ? strtoupper((string) ($oldCell['status'] ?? '')) : null;
        $newStatus = $newCell !== null ? strtoupper((string) ($newCell['status'] ?? '')) : null;
        $oldScore = $oldCell !== null && $oldStatus === FormulaEngine::ITEM_STATUS_SCORED && isset($oldCell['score']) && $oldCell['score'] !== ''
            ? (string) $oldCell['score']
            : null;
        $newScore = $newCell !== null && $newStatus === FormulaEngine::ITEM_STATUS_SCORED && isset($newCell['score']) && $newCell['score'] !== ''
            ? (string) $newCell['score']
            : null;

        return [
            'category_code' => $catCode,
            'category_label' => $catLabel,
            'item_code' => $itemCode,
            'item_label' => $itemLabel,
            'maximum_score' => $maxScore,
            'old_status' => $oldStatus !== '' ? $oldStatus : null,
            'old_score' => $oldScore,
            'new_status' => $newStatus !== '' ? $newStatus : null,
            'new_score' => $newScore,
            'changed' => $oldStatus !== $newStatus || ! $this->scoresEqual($oldScore, $newScore),
        ];
    }

    private function scoresEqual(?string $a, ?string $b): bool
    {
        if ($a === $b) {
            return true;
        }

        if ($a === null || $b === null || ! is_numeric($a) || ! is_numeric($b)) {
            return false;
        }

        return bccomp($a, $b, 8) === 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(?string $json): array
    {
        if (! is_string($json) || trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
