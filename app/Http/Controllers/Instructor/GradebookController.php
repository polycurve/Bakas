<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Support\Auth\TotpService;
use App\Support\Grades\AttendanceEvaluator;
use App\Support\Grades\FormulaEngine;
use App\Support\Grades\GradeConverter;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\GradeSubmissionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class GradebookController extends Controller
{
    private const MARK_TYPES = ['NUMERIC', 'INC', 'DR'];

    public function __construct(
        private readonly FormulaEngine $engine,
        private readonly GradeConverter $converter,
        private readonly GradeSubmissionService $submissions,
        private readonly AttendanceEvaluator $attendance,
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
                'e.absent_hours',
                'e.tardy_absent_hours',
                'e.attendance_exemption_status',
                'u.display_name',
                'u.student_number',
                'ge.grade_entry_id',
                'ge.formula_version_id',
                'ge.entry_state',
                'ge.mark_type',
                'ge.percentage_raw',
                'ge.percentage_normalized',
                'ge.seait_grade',
                'ge.component_scores_json',
                'ge.row_version',
            ]);

        $entryFormulaIds = $enrollments->pluck('formula_version_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $entryFormulas = [];
        if ($entryFormulaIds !== []) {
            $formulaRows = DB::table('grade_formula_versions')
                ->whereIn('formula_version_id', $entryFormulaIds)
                ->get(['formula_version_id', 'definition_json']);

            foreach ($formulaRows as $fRow) {
                $decoded = json_decode((string) $fRow->definition_json, true);
                if (is_array($decoded)) {
                    $entryFormulas[(int) $fRow->formula_version_id] = [
                        'formula_type' => (string) ($decoded['formula_type'] ?? FormulaEngine::FORMULA_TYPE),
                        'is_v2' => $this->engine->isV2($decoded),
                        'components' => is_array($decoded['components'] ?? null) ? $decoded['components'] : [],
                    ];
                }
            }
        }

        foreach ($enrollments as $enrollment) {
            $scores = [];
            $encoded = $enrollment->component_scores_json;

            if (is_string($encoded) && $encoded !== '') {
                $decoded = json_decode($encoded, true);
                $scores = is_array($decoded) ? $decoded : [];
            }

            $enrollment->component_scores = $scores;
            $enrollment->row_version_hex = $enrollment->row_version !== null
                ? '0x'.bin2hex((string) $enrollment->row_version)
                : '';
            $enrollment->entry_formula = $enrollment->formula_version_id !== null
                ? ($entryFormulas[(int) $enrollment->formula_version_id] ?? null)
                : null;
            $enrollment->attendance = $this->attendance->evaluate(
                $enrollment->absent_hours,
                $enrollment->tardy_absent_hours,
                $sectionRow->total_class_hours,
                $enrollment->attendance_exemption_status,
            );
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
                'e.absent_hours',
                'e.tardy_absent_hours',
                'e.attendance_exemption_status',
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
        $attendanceWarnings = [];

        foreach ($roster as $row) {
            $row->attendance = $this->attendance->evaluate(
                $row->absent_hours,
                $row->tardy_absent_hours,
                $sectionRow->total_class_hours,
                $row->attendance_exemption_status,
            );
            if ($row->attendance['is_flagged']) {
                $attendanceWarnings[] = $row;
            }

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
            'attendanceWarnings' => $attendanceWarnings,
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

    public function updateGradeEntry(Request $request, int $entry): RedirectResponse|JsonResponse
    {
        $entryRow = DB::table('grade_entries')->where('grade_entry_id', $entry)->first();

        abort_if($entryRow === null, 404);

        $enrollment = DB::table('enrollments')->where('enrollment_id', $entryRow->enrollment_id)->first();

        abort_if($enrollment === null, 404);

        $result = $this->saveDraft($request, (int) $enrollment->section_id, (int) $enrollment->enrollment_id);

        if ($result instanceof JsonResponse) {
            return $result;
        }

        if ($request->expectsJson()) {
            return response()->json(array_merge(['saved' => true], $result));
        }

        return redirect()->route('instructor.sections.gradebook', $enrollment->section_id)->with('status', 'Grade draft saved.');
    }

    public function storeGradeDraft(Request $request, int $section, int $enrollment): RedirectResponse|JsonResponse
    {
        abort_if(
            DB::table('enrollments')->where('enrollment_id', $enrollment)->where('section_id', $section)->doesntExist(),
            404
        );

        $result = $this->saveDraft($request, $section, $enrollment);

        if ($result instanceof JsonResponse) {
            return $result;
        }

        if ($request->expectsJson()) {
            return response()->json(array_merge(['saved' => true], $result));
        }

        return redirect()->route('instructor.sections.gradebook', $section)->with('status', 'Grade draft saved.');
    }

    public function batchSaveDrafts(Request $request, int $section): JsonResponse
    {
        $this->instructorSection($request, $section);

        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.enrollment_id' => ['required', 'integer', 'min:1'],
            'rows.*.mark_type' => ['required', Rule::in(self::MARK_TYPES)],
            'rows.*.row_version_hex' => ['nullable', 'string', 'max:20'],
            'rows.*.items' => ['nullable', 'array'],
            'rows.*.scores' => ['nullable', 'array'],
        ]);

        $formulaRow = DB::table('grade_formula_versions')
            ->where('section_id', $section)
            ->where('is_active', 1)
            ->orderByDesc('version_no')
            ->first();

        if ($formulaRow === null) {
            throw ValidationException::withMessages([
                'rows' => 'No active formula version exists for this section.',
            ]);
        }

        $sectionLocked = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->where('e.section_id', $section)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->exists();

        if ($sectionLocked) {
            return response()->json([
                'conflict' => true,
                'message' => 'This grade sheet is locked because it has already been submitted. Use the grade-change workflow instead.',
            ], 409);
        }

        $definition = json_decode((string) $formulaRow->definition_json, true);
        $definition = is_array($definition) ? $definition : [];

        $enrollmentIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['enrollment_id'],
            $validated['rows']
        )));

        $validEnrollmentIds = DB::table('enrollments')
            ->where('section_id', $section)
            ->whereIn('enrollment_id', $enrollmentIds)
            ->pluck('enrollment_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $validSet = array_fill_keys($validEnrollmentIds, true);
        $prepared = [];

        foreach ($validated['rows'] as $index => $rowInput) {
            $enrollmentId = (int) $rowInput['enrollment_id'];

            if (! isset($validSet[$enrollmentId])) {
                throw ValidationException::withMessages([
                    "rows.{$index}.enrollment_id" => 'One or more enrollments do not belong to this section.',
                ]);
            }

            $token = array_key_exists('row_version_hex', $rowInput)
                ? $this->normalizeRowVersionToken($rowInput['row_version_hex'])
                : null;
            $markType = (string) $rowInput['mark_type'];
            $computed = $this->computeDraftPayload(
                $definition,
                $markType,
                $rowInput['items'] ?? [],
                $rowInput['scores'] ?? [],
                "rows.{$index}.scores",
            );

            $prepared[] = [
                'enrollment_id' => $enrollmentId,
                'mark_type' => $markType,
                'expected_row_version_hex' => $token,
                'component_scores_json' => $computed['component_scores_json'],
                'percentage_raw' => $computed['percentage_raw'],
                'percentage_normalized' => $computed['percentage_normalized'],
                'seait_grade' => $computed['seait_grade'],
            ];
        }

        try {
            $savedRows = DB::transaction(function () use ($request, $formulaRow, $prepared): array {
                $conflicts = [];
                $saved = [];

                foreach ($prepared as $item) {
                    $existing = DB::selectOne(
                        'SELECT grade_entry_id, entry_state, row_version FROM dbo.grade_entries WITH (UPDLOCK, HOLDLOCK) WHERE enrollment_id = ?',
                        [$item['enrollment_id']]
                    );

                    $currentHex = $existing !== null ? '0x'.bin2hex((string) $existing->row_version) : '';

                    if ($existing !== null && in_array((string) $existing->entry_state, ['SUBMITTED', 'FINAL'], true)) {
                        $conflicts[] = [
                            'enrollment_id' => $item['enrollment_id'],
                            'reason' => 'locked',
                        ];

                        continue;
                    }

                    if ($item['expected_row_version_hex'] !== null && ! hash_equals(strtolower($currentHex), strtolower($item['expected_row_version_hex']))) {
                        $conflicts[] = [
                            'enrollment_id' => $item['enrollment_id'],
                            'reason' => 'stale_row_version',
                            'current_row_version_hex' => $currentHex,
                        ];
                    }
                }

                if ($conflicts !== []) {
                    throw new RuntimeException('CONFLICT:'.json_encode($conflicts));
                }

                foreach ($prepared as $item) {
                    DB::statement(
                        'DECLARE @id BIGINT;
                         EXEC dbo.usp_SaveGradeDraft
                            @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?,
                            @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
                        [
                            $request->user()->user_id,
                            $item['enrollment_id'],
                            $formulaRow->formula_version_id,
                            $item['component_scores_json'],
                            $item['percentage_raw'],
                            $item['percentage_normalized'],
                            $item['seait_grade'],
                            $item['mark_type'],
                        ]
                    );

                    $saved[] = $this->draftResponseForEnrollment($item['enrollment_id']);
                }

                return $saved;
            });
        } catch (QueryException $e) {
            $databaseMessage = $e->getMessage();
            $message = (str_contains($databaseMessage, 'locked') || str_contains($databaseMessage, 'Section is locked'))
                ? 'This grade sheet is locked because it has already been submitted. Use the grade-change workflow instead.'
                : 'The grade drafts could not be saved. Some rows may be locked or invalid.';

            throw ValidationException::withMessages(['rows' => $message]);
        } catch (RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'CONFLICT:')) {
                $conflicts = json_decode(substr($e->getMessage(), 9), true);

                return response()->json([
                    'conflict' => true,
                    'message' => 'One or more rows were changed in another tab or window. Reload the gradebook to continue.',
                    'conflicts' => is_array($conflicts) ? $conflicts : [],
                ], 409);
            }

            throw $e;
        }

        return response()->json([
            'saved' => true,
            'rows' => $savedRows,
        ]);
    }

    /**
     * @return array{grade_entry_id: int, enrollment_id: int, entry_state: string, row_version_hex: string, percentage_raw: ?string, percentage_normalized: ?string, seait_grade: ?string}|JsonResponse
     */
    private function saveDraft(Request $request, int $sectionId, int $enrollmentId): array|JsonResponse
    {
        $this->instructorSection($request, $sectionId);

        $request->validate([
            'mark_type' => ['required', Rule::in(self::MARK_TYPES)],
            'row_version_hex' => ['nullable', 'string', 'max:20'],
        ]);

        $markType = (string) $request->input('mark_type');
        $expectedRowVersionHex = array_key_exists('row_version_hex', $request->all())
            ? $this->normalizeRowVersionToken($request->input('row_version_hex'))
            : null;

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

        $computed = $this->computeDraftPayload(
            $definition,
            $markType,
            $request->input('items', []),
            $request->input('scores', []),
            'scores',
        );

        try {
            return DB::transaction(function () use ($request, $enrollmentId, $formulaRow, $computed, $markType, $expectedRowVersionHex): array {
                if ($expectedRowVersionHex !== null) {
                    $existing = DB::selectOne(
                        'SELECT entry_state, row_version FROM dbo.grade_entries WITH (UPDLOCK, HOLDLOCK) WHERE enrollment_id = ?',
                        [$enrollmentId]
                    );
                    $currentHex = $existing !== null ? '0x'.bin2hex((string) $existing->row_version) : '';

                    if ($existing !== null && in_array((string) $existing->entry_state, ['SUBMITTED', 'FINAL'], true)) {
                        throw new RuntimeException('CONFLICT:locked');
                    }

                    if (! hash_equals(strtolower($currentHex), strtolower($expectedRowVersionHex))) {
                        throw new RuntimeException('CONFLICT:stale');
                    }
                }

                DB::statement(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_SaveGradeDraft
                        @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?,
                        @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
                    [
                        $request->user()->user_id,
                        $enrollmentId,
                        $formulaRow->formula_version_id,
                        $computed['component_scores_json'],
                        $computed['percentage_raw'],
                        $computed['percentage_normalized'],
                        $computed['seait_grade'],
                        $markType,
                    ]
                );

                return $this->draftResponseForEnrollment($enrollmentId);
            });
        } catch (QueryException $e) {
            $databaseMessage = $e->getMessage();
            $message = (str_contains($databaseMessage, 'locked') || str_contains($databaseMessage, 'Section is locked'))
                ? 'This grade sheet is locked because it has already been submitted. Use the grade-change workflow instead.'
                : 'The grade draft could not be saved. It may be locked or the values may be invalid.';

            throw ValidationException::withMessages([
                'scores' => $message,
            ]);
        } catch (RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'CONFLICT:')) {
                $message = $e->getMessage() === 'CONFLICT:locked'
                    ? 'This grade sheet is locked because it has already been submitted. Use the grade-change workflow instead.'
                    : 'This row was changed in another tab or window. Reload the gradebook to continue.';

                if ($request->expectsJson()) {
                    return response()->json([
                        'conflict' => true,
                        'message' => $message,
                    ], 409);
                }

                throw ValidationException::withMessages(['scores' => $message]);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{component_scores_json: ?string, percentage_raw: ?string, percentage_normalized: ?string, seait_grade: ?string}
     */
    private function computeDraftPayload(
        array $definition,
        string $markType,
        mixed $inputItems,
        mixed $inputScores,
        string $errorKey,
    ): array {
        if ($markType !== 'NUMERIC') {
            // INC/DR are academic mark types: no numeric percentage or grade is fabricated.
            return [
                'component_scores_json' => null,
                'percentage_raw' => null,
                'percentage_normalized' => null,
                'seait_grade' => null,
            ];
        }

        if ($this->engine->isV2($definition)) {
            if (! is_array($inputItems)) {
                throw ValidationException::withMessages([$errorKey => 'Item scores must be structured by category and item code.']);
            }

            try {
                $normalizedPayload = $this->engine->normalizeItemsPayload($definition, $inputItems);
                $evaluation = $this->engine->evaluateV2($definition, $normalizedPayload);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages([$errorKey => $e->getMessage()]);
            }

            $componentScoresJson = CanonicalJson::encode($normalizedPayload);

            if ($evaluation['complete'] && $evaluation['percentage_raw'] !== null) {
                $converted = $this->converter->convert($evaluation['percentage_raw']);

                return [
                    'component_scores_json' => $componentScoresJson,
                    'percentage_raw' => $evaluation['percentage_raw'],
                    'percentage_normalized' => $converted['percentage_normalized'],
                    'seait_grade' => $converted['seait_grade'],
                ];
            }

            return [
                'component_scores_json' => $componentScoresJson,
                'percentage_raw' => null,
                'percentage_normalized' => null,
                'seait_grade' => null,
            ];
        }

        $scores = [];

        if (! is_array($inputScores)) {
            throw ValidationException::withMessages([$errorKey => 'Component scores are required.']);
        }

        foreach (($definition['components'] ?? []) as $component) {
            $code = (string) ($component['code'] ?? '');
            $raw = $inputScores[$code] ?? null;

            if ($raw === null || $raw === '') {
                throw ValidationException::withMessages([
                    $errorKey => "A score for {$component['label']} is required.",
                ]);
            }

            $scores[$code] = (string) $raw;
        }

        try {
            $percentageRaw = $this->engine->rawPercentage($definition, $scores);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$errorKey => $e->getMessage()]);
        }

        $converted = $this->converter->convert($percentageRaw);

        return [
            'component_scores_json' => (string) json_encode($scores),
            'percentage_raw' => $percentageRaw,
            'percentage_normalized' => $converted['percentage_normalized'],
            'seait_grade' => $converted['seait_grade'],
        ];
    }

    private function normalizeRowVersionToken(mixed $token): string
    {
        if ($token === null) {
            return '';
        }

        $trimmed = trim((string) $token);

        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^0x[0-9a-fA-F]{16}$/', $trimmed) !== 1) {
            throw ValidationException::withMessages([
                'row_version_hex' => 'Invalid row version concurrency token.',
            ]);
        }

        return strtolower($trimmed);
    }

    /**
     * @return array{grade_entry_id: int, enrollment_id: int, entry_state: string, row_version_hex: string, percentage_raw: ?string, percentage_normalized: ?string, seait_grade: ?string}
     */
    private function draftResponseForEnrollment(int $enrollmentId): array
    {
        $row = DB::selectOne(
            'SELECT grade_entry_id, enrollment_id, entry_state, percentage_raw, percentage_normalized, seait_grade, row_version FROM dbo.grade_entries WHERE enrollment_id = ?',
            [$enrollmentId]
        );

        return [
            'grade_entry_id' => (int) $row->grade_entry_id,
            'enrollment_id' => (int) $row->enrollment_id,
            'entry_state' => (string) $row->entry_state,
            'row_version_hex' => '0x'.bin2hex((string) $row->row_version),
            'percentage_raw' => $row->percentage_raw !== null ? GradeSubmissionService::normalizeSqlDecimal((string) $row->percentage_raw) : null,
            'percentage_normalized' => $row->percentage_normalized !== null ? GradeSubmissionService::normalizeSqlDecimal((string) $row->percentage_normalized) : null,
            'seait_grade' => $row->seait_grade !== null ? GradeSubmissionService::normalizeSqlDecimal((string) $row->seait_grade) : null,
        ];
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
                's.total_class_hours',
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
