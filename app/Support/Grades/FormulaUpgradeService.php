<?php

namespace App\Support\Grades;

use App\Models\User;
use App\Support\Ledger\CanonicalJson;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Explicit migration helper from an active v1 WEIGHTED_COMPONENTS formula
 * (and its unsubmitted draft entries) to a new immutable WEIGHTED_COMPONENTS_V2
 * formula version. Never rewrites historical v1 formulas or submitted/ledgered grades.
 */
class FormulaUpgradeService
{
    public function __construct(
        private readonly FormulaEngine $engine,
        private readonly GradeConverter $converter,
    ) {}

    /**
     * @return array{formula_version_id: int, version_no: int, drafts_migrated: int}
     */
    public function upgradeSectionDraftsToV2(User $instructor, int $sectionId, ?string $formulaName = null): array
    {
        $section = DB::table('class_sections')->where('section_id', $sectionId)->first();
        if ($section === null) {
            throw ValidationException::withMessages(['section' => 'Section not found.']);
        }

        if ((int) $section->instructor_user_id !== (int) $instructor->user_id || $instructor->role_code !== 'INSTRUCTOR') {
            throw ValidationException::withMessages(['section' => 'Only the assigned instructor may upgrade this section formula.']);
        }

        if ($section->section_status !== 'OPEN') {
            throw ValidationException::withMessages(['section' => 'Section must be OPEN to upgrade its formula.']);
        }

        $hasSubmitted = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->where('e.section_id', $sectionId)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->exists();

        if ($hasSubmitted) {
            throw ValidationException::withMessages(['section' => 'Submitted sections cannot be upgraded; historical formulas remain locked.']);
        }

        $activeFormula = DB::table('grade_formula_versions')
            ->where('section_id', $sectionId)
            ->where('is_active', 1)
            ->orderByDesc('version_no')
            ->first();

        if ($activeFormula === null) {
            throw ValidationException::withMessages(['formula' => 'No active formula version exists for this section.']);
        }

        $v1Definition = json_decode((string) $activeFormula->definition_json, true);
        if (! is_array($v1Definition) || $this->engine->isV2($v1Definition)) {
            throw ValidationException::withMessages(['formula' => 'The active formula is not a legacy v1 formula.']);
        }

        $drafts = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->where('e.section_id', $sectionId)
            ->where('ge.entry_state', 'DRAFT')
            ->orderBy('ge.grade_entry_id')
            ->get([
                'ge.grade_entry_id',
                'ge.enrollment_id',
                'ge.formula_version_id',
                'ge.component_scores_json',
                'ge.mark_type',
            ]);

        foreach ($drafts as $draft) {
            if ((int) $draft->formula_version_id !== (int) $activeFormula->formula_version_id) {
                throw ValidationException::withMessages([
                    'formula' => 'Draft grades reference multiple formula versions and cannot be upgraded automatically.',
                ]);
            }
        }

        $newVersionNo = ((int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->max('version_no')) + 1;
        $v2Definition = $this->engine->upgradeV1DefinitionToV2($v1Definition, $newVersionNo);
        $targetName = $formulaName !== null && trim($formulaName) !== ''
            ? trim($formulaName)
            : mb_substr((string) $activeFormula->formula_name.' (v2)', 0, 120);

        return DB::transaction(function () use ($instructor, $sectionId, $newVersionNo, $targetName, $v1Definition, $v2Definition, $drafts): array {
            $activateImmediately = $drafts->isEmpty() ? 1 : 0;

            $rows = DB::select(
                'DECLARE @id BIGINT = NULL;
                 EXEC dbo.usp_SaveGradeFormula
                    @actor_user_id = ?, @section_id = ?, @version_no = ?, @formula_name = ?, @definition_json = ?,
                    @definition_hash_hex = ?, @effective_at_utc = ?, @is_active = ?, @formula_version_id = @id OUTPUT;
                 SELECT @id AS formula_version_id;',
                [
                    $instructor->user_id,
                    $sectionId,
                    $newVersionNo,
                    $targetName,
                    $this->engine->canonicalJson($v2Definition),
                    $this->engine->definitionHashHex($v2Definition),
                    now('UTC')->format('Y-m-d H:i:s'),
                    $activateImmediately,
                ]
            );

            $newFormulaId = (int) ($rows[0]->formula_version_id ?? 0);
            $migrated = 0;

            foreach ($drafts as $draft) {
                if ((string) $draft->mark_type === 'NUMERIC') {
                    $decodedScores = is_string($draft->component_scores_json)
                        ? json_decode($draft->component_scores_json, true)
                        : [];
                    $itemsPayload = $this->engine->upgradeV1ScoresToItemsV1(
                        $v1Definition,
                        is_array($decodedScores) ? $decodedScores : []
                    );
                    $eval = $this->engine->evaluateV2($v2Definition, $itemsPayload);
                    $componentJson = CanonicalJson::encode($itemsPayload);

                    if ($eval['complete'] && $eval['percentage_raw'] !== null) {
                        $converted = $this->converter->convert($eval['percentage_raw']);
                        $rawParam = $eval['percentage_raw'];
                        $normalizedParam = $converted['percentage_normalized'];
                        $gradeParam = $converted['seait_grade'];
                    } else {
                        $rawParam = null;
                        $normalizedParam = null;
                        $gradeParam = null;
                    }
                } else {
                    $componentJson = null;
                    $rawParam = null;
                    $normalizedParam = null;
                    $gradeParam = null;
                }

                DB::statement(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_SaveGradeDraft
                        @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?,
                        @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
                    [
                        $instructor->user_id,
                        (int) $draft->enrollment_id,
                        $newFormulaId,
                        $componentJson,
                        $rawParam,
                        $normalizedParam,
                        $gradeParam,
                        (string) $draft->mark_type,
                    ]
                );

                $migrated++;
            }

            if (! $drafts->isEmpty()) {
                DB::statement(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveGradeFormula
                        @actor_user_id = ?, @section_id = ?, @version_no = ?, @formula_name = ?, @definition_json = ?,
                        @definition_hash_hex = ?, @effective_at_utc = ?, @is_active = 1, @activate_only = 1, @formula_version_id = @id OUTPUT;',
                    [
                        $newFormulaId,
                        $instructor->user_id,
                        $sectionId,
                        $newVersionNo,
                        $targetName,
                        $this->engine->canonicalJson($v2Definition),
                        $this->engine->definitionHashHex($v2Definition),
                        now('UTC')->format('Y-m-d H:i:s'),
                    ]
                );
            }

            return [
                'formula_version_id' => $newFormulaId,
                'version_no' => $newVersionNo,
                'drafts_migrated' => $migrated,
            ];
        });
    }
}
