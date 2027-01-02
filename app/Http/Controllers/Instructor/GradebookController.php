<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Support\Auth\TotpService;
use App\Support\Grades\FormulaEngine;
use App\Support\Grades\GradeConverter;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\GradeSubmissionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class GradebookController extends Controller
{
    private const MARK_TYPES = ['NUMERIC', 'INC', 'DR'];

    public function __construct(
        private readonly FormulaEngine $engine,
        private readonly GradeConverter $converter,
        private readonly GradeSubmissionService $submissions,
    ) {}

    public function sections(Request $request): View
    {
        $sections = DB::table('class_sections as s')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('s.instructor_user_id', $request->user()->user_id)
            ->orderByDesc('t.starts_on')
            ->orderBy('s.section_code')
            ->get([
                's.section_id',
                's.section_code',
                's.section_status',
                's.grade_submission_deadline_utc',
                's.late_change_cutoff_utc',
                't.term_code',
                'sub.subject_code',
                'sub.subject_title',
            ]);

        $sectionIds = $sections->pluck('section_id')->all();
        $entryCounts = [];

        if ($sectionIds !== []) {
            $rows = DB::table('grade_entries as ge')
                ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
                ->whereIn('e.section_id', $sectionIds)
                ->groupBy('e.section_id')
                ->selectRaw(
                    "e.section_id,
                     SUM(CASE WHEN ge.entry_state = 'DRAFT' THEN 1 ELSE 0 END) as draft_count,
                     SUM(CASE WHEN ge.entry_state IN ('SUBMITTED', 'FINAL') THEN 1 ELSE 0 END) as submitted_count"
                )
                ->get();

            foreach ($rows as $row) {
                $entryCounts[(int) $row->section_id] = [
                    'draft' => (int) $row->draft_count,
                    'submitted' => (int) $row->submitted_count,
                ];
            }
        }

        foreach ($sections as $section) {
            $counts = $entryCounts[(int) $section->section_id] ?? ['draft' => 0, 'submitted' => 0];
            $section->draft_count = $counts['draft'];
            $section->submitted_count = $counts['submitted'];
            $section->grade_sheet_state = match (true) {
                $counts['submitted'] > 0 => 'SUBMITTED_LOCKED',
                $counts['draft'] > 0 => 'DRAFT',
                default => 'NOT_STARTED',
            };
        }

        return view('instructor.sections.index', ['sections' => $sections]);
    }

    public function gradebook(Request $request, int $section): View
    {
        $sectionRow = $this->instructorSection($request, $section);

        $formulaRow = DB::table('grade_formula_versions')
            ->where('section_id', $section)
            ->where('is_active', 1)
            ->orderByDesc('version_no')
            ->first();

        $activeFormula = null;

        if ($formulaRow !== null) {
            $definition = json_decode((string) $formulaRow->definition_json, true);
            $definition = is_array($definition) ? $definition : [];

            $activeFormula = (object) [
                'formula_version_id' => $formulaRow->formula_version_id,
                'version_no' => $formulaRow->version_no,
                'formula_name' => $formulaRow->formula_name,
                'formula_type' => (string) ($definition['formula_type'] ?? FormulaEngine::FORMULA_TYPE),
                'is_v2' => $this->engine->isV2($definition),
                'components' => $definition['components'] ?? [],
            ];
        }

        $enrollments = DB::table('enrollments as e')
            ->join('users as u', 'u.user_id', '=', 'e.student_user_id')
            ->leftJoin('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
            ->where('e.section_id', $section)
            ->orderBy('u.display_name')
            ->get([
                'e.enrollment_id',
                'u.display_name',
                'u.student_number',
                'ge.grade_entry_id',
                'ge.entry_state',
                'ge.mark_type',
                'ge.percentage_raw',
                'ge.percentage_normalized',
                'ge.seait_grade',
                'ge.component_scores_json',
            ]);

        foreach ($enrollments as $enrollment) {
            $scores = [];
            $encoded = $enrollment->component_scores_json;

            if (is_string($encoded) && $encoded !== '') {
                $decoded = json_decode($encoded, true);
                $scores = is_array($decoded) ? $decoded : [];
            }

            $enrollment->component_scores = $scores;
        }

        $completeness = [
            'total' => $enrollments->count(),
            'missing' => 0,
            'draft' => 0,
            'submitted' => 0,
            'percent' => 0,
        ];

        foreach ($enrollments as $enrollment) {
            if ($enrollment->entry_state === null) {
                $completeness['missing']++;
            } elseif ($enrollment->entry_state === 'DRAFT') {
                $completeness['draft']++;
            } elseif (in_array($enrollment->entry_state, ['SUBMITTED', 'FINAL'], true)) {
                $completeness['submitted']++;
            }
        }

        if ($completeness['total'] > 0) {
            $completeness['percent'] = (int) floor(($completeness['submitted'] / $completeness['total']) * 100);
        }

        $sectionLocked = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->where('e.section_id', $section)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->exists();

        return view('instructor.sections.gradebook', [
            'section' => $sectionRow,
            'activeFormula' => $activeFormula,
            'enrollments' => $enrollments,
            'completeness' => $completeness,
            'gradeBands' => GradeConverter::bands(),
            'converterVersion' => GradeConverter::VERSION,
            'sectionLocked' => $sectionLocked,
        ]);
    }

    public function formulas(Request $request, int $section): View
    {
        $sectionRow = $this->instructorSection($request, $section);

        $versions = DB::table('grade_formula_versions')
            ->where('section_id', $section)
            ->orderByDesc('version_no')
            ->get();

        foreach ($versions as $version) {
            $lockedByEntries = DB::table('grade_entries')
                ->where('formula_version_id', $version->formula_version_id)
                ->whereIn('entry_state', ['DRAFT', 'SUBMITTED', 'FINAL'])
                ->exists();

            $version->editable = $version->locked_at_utc === null && ! $lockedByEntries;
        }

        return view('instructor.sections.formulas', [
            'section' => $sectionRow,
            'versions' => $versions,
        ]);
    }

    public function storeFormula(Request $request, int $section): RedirectResponse
    {
        $this->instructorSection($request, $section);

        $validated = $request->validate([
            'formula_name' => ['required', 'string', 'max:120'],
            'definition_json' => ['required', 'string'],
        ]);

        $data = $this->decodeAndValidateDefinition($validated['definition_json']);
        $versionNo = ((int) DB::table('grade_formula_versions')->where('section_id', $section)->max('version_no')) + 1;
        $definition = $this->engine->isV2($data)
            ? $this->engine->buildV2Definition($versionNo, $data['components'])
            : $this->engine->buildDefinition($versionNo, $data['components']);

        $this->saveFormula($request->user()->user_id, null, $section, $versionNo, $validated['formula_name'], $definition);

        return redirect()->route('instructor.sections.formulas.index', $section)->with('status', 'Formula version created.');
    }

    public function updateFormula(Request $request, int $version): RedirectResponse
    {
        $row = DB::table('grade_formula_versions')->where('formula_version_id', $version)->first();

        abort_if($row === null, 404);

        $section = (int) $row->section_id;
        $this->instructorSection($request, $section);

        $submitted = DB::table('grade_entries')
            ->where('formula_version_id', $version)
            ->whereIn('entry_state', ['DRAFT', 'SUBMITTED', 'FINAL'])
            ->exists();

        if ($row->locked_at_utc !== null || $submitted) {
            throw ValidationException::withMessages([
                'definition_json' => 'This formula version is locked and cannot be changed. Create a new version instead.',
            ]);
        }

        $validated = $request->validate([
            'formula_name' => ['required', 'string', 'max:120'],
            'definition_json' => ['required', 'string'],
        ]);

        $data = $this->decodeAndValidateDefinition($validated['definition_json']);
        $definition = $this->engine->isV2($data)
            ? $this->engine->buildV2Definition((int) $row->version_no, $data['components'])
            : $this->engine->buildDefinition((int) $row->version_no, $data['components']);

        $this->saveFormula($request->user()->user_id, $version, $section, (int) $row->version_no, $validated['formula_name'], $definition);

        return redirect()->route('instructor.sections.formulas.index', $section)->with('status', 'Formula version updated.');
    }

    public function submitReview(Request $request, int $section): View
    {
        $sectionRow = $this->instructorSection($request, $section);

        $formulaRow = DB::table('grade_formula_versions')
            ->where('section_id', $section)
            ->where('is_active', 1)
            ->orderByDesc('version_no')
            ->first();

        $roster = DB::table('enrollments as e')
            ->join('users as u', 'u.user_id', '=', 'e.student_user_id')
            ->leftJoin('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
            ->where('e.section_id', $section)
            ->where('e.enrollment_status', 'ENROLLED')
            ->orderBy('u.display_name')
            ->get([
                'e.enrollment_id',
                'u.display_name',
                'u.student_number',
                'ge.grade_entry_id',
                'ge.entry_state',
                'ge.mark_type',
                'ge.percentage_normalized',
                'ge.seait_grade',
            ]);

        $missingCount = 0;
        $draftCount = 0;
        $submittedCount = 0;

        foreach ($roster as $row) {
            if ($row->entry_state === null) {
                $missingCount++;
            } elseif ($row->entry_state === 'DRAFT') {
                $draftCount++;
            } elseif (in_array($row->entry_state, ['SUBMITTED', 'FINAL'], true)) {
                $submittedCount++;
            }
        }

        return view('instructor.sections.submit', [
            'section' => $sectionRow,
            'activeFormula' => $formulaRow,
            'roster' => $roster,
            'enrolledCount' => $roster->count(),
            'missingCount' => $missingCount,
            'draftCount' => $draftCount,
            'submittedCount' => $submittedCount,
        ]);
    }

    public function submit(Request $request, int $section): RedirectResponse
    {
        $this->instructorSection($request, $section);

        $request->merge([
            'totp_code' => TotpService::normalizeCode(is_string($request->input('totp_code')) ? $request->input('totp_code') : ''),
        ]);

        $validated = $request->validate([
            'attestation' => ['required', 'string', 'max:500'],
            'totp_code' => ['required', 'string', 'digits:6'],
        ]);

        $count = $this->submissions->submit(
            $request->user(),
            $section,
            $validated['attestation'],
            $validated['totp_code'],
        );

        return redirect()->route('instructor.sections.gradebook', $section)
            ->with('status', "Grade sheet submitted and locked ({$count} entries).");
    }

    public function updateGradeEntry(Request $request, int $entry): RedirectResponse
    {
        $entryRow = DB::table('grade_entries')->where('grade_entry_id', $entry)->first();

        abort_if($entryRow === null, 404);

        $enrollment = DB::table('enrollments')->where('enrollment_id', $entryRow->enrollment_id)->first();

        abort_if($enrollment === null, 404);

        $this->saveDraft($request, (int) $enrollment->section_id, (int) $enrollment->enrollment_id);

        return redirect()->route('instructor.sections.gradebook', $enrollment->section_id)->with('status', 'Grade draft saved.');
    }

    public function storeGradeDraft(Request $request, int $section, int $enrollment): RedirectResponse
    {
        abort_if(
            DB::table('enrollments')->where('enrollment_id', $enrollment)->where('section_id', $section)->doesntExist(),
            404
        );

        $this->saveDraft($request, $section, $enrollment);

        return redirect()->route('instructor.sections.gradebook', $section)->with('status', 'Grade draft saved.');
    }

    private function saveDraft(Request $request, int $sectionId, int $enrollmentId): void
    {
        $this->instructorSection($request, $sectionId);

        $request->validate([
            'mark_type' => ['required', Rule::in(self::MARK_TYPES)],
        ]);

        $markType = (string) $request->input('mark_type');

        $formulaRow = DB::table('grade_formula_versions')
            ->where('section_id', $sectionId)
            ->where('is_active', 1)
            ->orderByDesc('version_no')
            ->first();

        if ($formulaRow === null) {
            throw ValidationException::withMessages([
                'scores' => 'No active formula version exists for this section.',
            ]);
        }

        $definition = json_decode((string) $formulaRow->definition_json, true);
        $definition = is_array($definition) ? $definition : [];

        if ($markType === 'NUMERIC') {
            if ($this->engine->isV2($definition)) {
                $inputItems = $request->input('items', []);

                if (! is_array($inputItems)) {
                    throw ValidationException::withMessages(['scores' => 'Item scores must be structured by category and item code.']);
                }

                try {
                    $normalizedPayload = $this->engine->normalizeItemsPayload($definition, $inputItems);
                    $evaluation = $this->engine->evaluateV2($definition, $normalizedPayload);
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['scores' => $e->getMessage()]);
                }

                $componentScoresJson = CanonicalJson::encode($normalizedPayload);

                if ($evaluation['complete'] && $evaluation['percentage_raw'] !== null) {
                    $converted = $this->converter->convert($evaluation['percentage_raw']);
                    $percentageRawParam = $evaluation['percentage_raw'];
                    $normalized = $converted['percentage_normalized'];
                    $grade = $converted['seait_grade'];
                } else {
                    // Partial v2 draft: computed percentage/grade stay NULL until all
                    // non-excused items are scored and no category is all-excused.
                    $percentageRawParam = null;
                    $normalized = null;
                    $grade = null;
                }
            } else {
                $inputScores = $request->input('scores', []);
                $scores = [];

                if (! is_array($inputScores)) {
                    throw ValidationException::withMessages(['scores' => 'Component scores are required.']);
                }

                foreach (($definition['components'] ?? []) as $component) {
                    $code = (string) ($component['code'] ?? '');
                    $raw = $inputScores[$code] ?? null;

                    if ($raw === null || $raw === '') {
                        throw ValidationException::withMessages([
                            'scores' => "A score for {$component['label']} is required.",
                        ]);
                    }

                    $scores[$code] = (string) $raw;
                }

                try {
                    $percentageRaw = $this->engine->rawPercentage($definition, $scores);
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['scores' => $e->getMessage()]);
                }

                $converted = $this->converter->convert($percentageRaw);

                $componentScoresJson = (string) json_encode($scores);
                $percentageRawParam = $percentageRaw;
                $normalized = $converted['percentage_normalized'];
                $grade = $converted['seait_grade'];
            }
        } else {
            // INC/DR are academic mark types: no numeric percentage or grade is fabricated.
            $componentScoresJson = null;
            $percentageRawParam = null;
            $normalized = null;
            $grade = null;
        }

        try {
            DB::transaction(function () use ($request, $enrollmentId, $formulaRow, $componentScoresJson, $percentageRawParam, $normalized, $grade, $markType): void {
                DB::statement(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_SaveGradeDraft
                        @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?,
                        @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
                    [
                        $request->user()->user_id,
                        $enrollmentId,
                        $formulaRow->formula_version_id,
                        $componentScoresJson,
                        $percentageRawParam,
                        $normalized,
                        $grade,
                        $markType,
                    ]
                );
            });
        } catch (QueryException $e) {
            $databaseMessage = $e->getMessage();
            $message = (str_contains($databaseMessage, 'locked') || str_contains($databaseMessage, 'Section is locked'))
                ? 'This grade sheet is locked because it has already been submitted. Use the grade-change workflow instead.'
                : 'The grade draft could not be saved. It may be locked or the values may be invalid.';

            throw ValidationException::withMessages([
                'scores' => $message,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeAndValidateDefinition(string $definitionJson): array
    {
        $data = json_decode($definitionJson, true);

        if (! is_array($data)) {
            throw ValidationException::withMessages(['definition_json' => 'The formula definition must be valid JSON.']);
        }

        $errors = $this->engine->validate($data);

        if ($errors !== []) {
            throw ValidationException::withMessages(['definition_json' => $errors]);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function saveFormula(
        int $actorId,
        ?int $formulaVersionId,
        int $sectionId,
        int $versionNo,
        string $formulaName,
        array $definition,
    ): void {
        try {
            DB::transaction(function () use ($formulaVersionId, $actorId, $sectionId, $versionNo, $formulaName, $definition): void {
                DB::select(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveGradeFormula
                        @actor_user_id = ?, @section_id = ?, @version_no = ?, @formula_name = ?, @definition_json = ?,
                        @definition_hash_hex = ?, @effective_at_utc = ?, @is_active = ?, @formula_version_id = @id OUTPUT;
                     SELECT @id AS formula_version_id;',
                    [
                        $formulaVersionId,
                        $actorId,
                        $sectionId,
                        $versionNo,
                        $formulaName,
                        $this->engine->canonicalJson($definition),
                        $this->engine->definitionHashHex($definition),
                        now('UTC')->format('Y-m-d H:i:s'),
                        1,
                    ]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'definition_json' => 'The formula version could not be saved. It may be locked or the inputs may be invalid.',
            ]);
        }
    }

    private function instructorSection(Request $request, int $sectionId): object
    {
        $section = DB::table('class_sections as s')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('s.section_id', $sectionId)
            ->first([
                's.section_id',
                's.section_code',
                's.section_status',
                's.instructor_user_id',
                's.grade_submission_deadline_utc',
                's.late_change_cutoff_utc',
                't.term_code',
                'sub.subject_code',
                'sub.subject_title',
            ]);

        abort_if($section === null, 404);
        abort_unless((int) $section->instructor_user_id === (int) $request->user()->user_id, 403);

        return $section;
    }
}
