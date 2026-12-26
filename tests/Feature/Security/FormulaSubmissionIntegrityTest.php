<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Grades\FormulaEngine;
use App\Support\Ledger\GradeSubmissionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;
use Throwable;

/**
 * P1-05: formula/submission integrity — draft-referencing formulas are
 * locked against edits and new activations; definition hashes are verified
 * in the procedure over canonical JSON; submission enforces section status,
 * deadline, and roster completeness and persists the attestation; correction
 * requests compute from the entry's own formula version.
 */
class FormulaSubmissionIntegrityTest extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
        ]);
    }

    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    /**
     * @return array<string, int>
     */
    private function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function buildSection(array $options = []): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ]);
        $instructor = User::find($instructor->user_id);

        $deadline = $options['deadline'] ?? now('UTC')->addDays(30)->format('Y-m-d H:i:s');
        $status = $options['status'] ?? 'OPEN';
        $enrollmentCount = $options['enrollments'] ?? 1;

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'IT'.$suffix, 'subject_title' => 'Synthetic Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => $deadline,
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => $status, 'created_by' => $instructor->user_id,
        ]);

        $enrollmentIds = [];
        for ($i = 0; $i < $enrollmentCount; $i++) {
            $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix.'-'.$i]);
            $enrollmentIds[] = DB::table('enrollments')->insertGetId([
                'section_id' => $sectionId, 'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
            ]);
        }

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('44', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        return compact('instructor', 'sectionId', 'enrollmentIds', 'formulaId', 'definition');
    }

    private function insertDraft(int $enrollmentId, int $formulaId, string $score = '89'): int
    {
        return DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => $score]),
            'percentage_raw' => $score.'.00000000', 'percentage_normalized' => $score.'.0', 'seait_grade' => '1.9',
            'entry_state' => 'DRAFT', 'mark_type' => 'NUMERIC',
        ]);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function saveFormulaViaProc(User $instructor, int $sectionId, ?int $formulaId, int $versionNo, array $definition, ?string $hashHex = null, int $isActive = 1): void
    {
        $engine = app(FormulaEngine::class);
        $hashHex ??= $engine->definitionHashHex($definition);

        DB::transaction(function () use ($instructor, $sectionId, $formulaId, $versionNo, $definition, $hashHex, $isActive, $engine): void {
            DB::select(
                'DECLARE @id BIGINT = ?;
                 EXEC dbo.usp_SaveGradeFormula
                    @actor_user_id = ?, @section_id = ?, @version_no = ?, @formula_name = ?, @definition_json = ?,
                    @definition_hash_hex = ?, @effective_at_utc = ?, @is_active = ?, @formula_version_id = @id OUTPUT;
                 SELECT @id AS formula_version_id;',
                [
                    $formulaId,
                    $instructor->user_id,
                    $sectionId,
                    $versionNo,
                    'Synthetic formula',
                    $engine->canonicalJson($definition),
                    $hashHex,
                    now('UTC')->format('Y-m-d H:i:s'),
                    $isActive,
                ]
            );
        });
    }

    private function expectSqlError(string $needle, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected SQL error containing [{$needle}] was not thrown.");
        } catch (QueryException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    private function expectSubmitFailure(string $needle, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected submission failure containing [{$needle}] was not thrown.");
        } catch (Throwable $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
            $this->assertNotInstanceOf(ValidationException::class, $e, 'Expected a procedure-level rejection, got validation: '.$e->getMessage());
        }
    }

    public function test_formula_edit_and_new_activation_blocked_while_drafts_exist(): void
    {
        $ctx = $this->buildSection();
        $this->insertDraft($ctx['enrollmentIds'][0], $ctx['formulaId']);

        $edited = $ctx['definition'];
        $edited['components'][0]['label'] = 'Edited label';

        // Editing (updating) a formula version that drafts reference is locked.
        $this->expectSqlError('locked', function () use ($ctx, $edited): void {
            $this->saveFormulaViaProc($ctx['instructor'], $ctx['sectionId'], $ctx['formulaId'], 1, $edited);
        });
        $this->assertStringContainsString('Final Grade', (string) DB::table('grade_formula_versions')->where('formula_version_id', $ctx['formulaId'])->value('definition_json'));

        // Activating a brand-new version while drafts exist is blocked too.
        $v2 = $ctx['definition'];
        $v2['version'] = 2;
        $this->expectSqlError('draft', function () use ($ctx, $v2): void {
            $this->saveFormulaViaProc($ctx['instructor'], $ctx['sectionId'], null, 2, $v2);
        });
        $this->assertSame(1, DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->count());
    }

    public function test_formula_definition_hash_mismatch_rejected_and_canonical_form_stable(): void
    {
        $ctx = $this->buildSection();
        $engine = app(FormulaEngine::class);

        // Key order must not change canonical JSON or the definition hash.
        $shuffled = [
            'components' => [['weight_percent' => '100', 'maximum_score' => '100', 'label' => 'Final Grade', 'code' => 'FINAL']],
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'version' => 1,
            'formula_type' => 'WEIGHTED_COMPONENTS',
        ];
        $this->assertSame($engine->canonicalJson($ctx['definition']), $engine->canonicalJson($shuffled));
        $this->assertSame($engine->definitionHashHex($ctx['definition']), $engine->definitionHashHex($shuffled));

        // A caller-supplied hash that does not match the definition is rejected.
        $this->expectSqlError('definition hash does not match', function () use ($ctx): void {
            $this->saveFormulaViaProc($ctx['instructor'], $ctx['sectionId'], null, 2, $ctx['definition'], '0x'.str_repeat('ff', 32));
        });
        $this->assertSame(1, DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->count());

        // The correct (engine) hash is accepted.
        $this->saveFormulaViaProc($ctx['instructor'], $ctx['sectionId'], null, 2, $ctx['definition'], null, 0);
        $this->assertSame(2, DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->count());
    }

    public function test_late_submission_rejected_with_no_state_change(): void
    {
        $ctx = $this->buildSection(['deadline' => now('UTC')->subDay()->format('Y-m-d H:i:s')]);
        $entryId = $this->insertDraft($ctx['enrollmentIds'][0], $ctx['formulaId']);

        $this->expectSubmitFailure('deadline has passed', function () use ($ctx): void {
            app(GradeSubmissionService::class)->submit($ctx['instructor'], $ctx['sectionId'], 'I attest these grades are accurate.', $this->totpCode());
        });

        $this->assertSame('DRAFT', DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('entry_state'));
        $this->assertSame(0, DB::table('grade_ledger')->count());
    }

    public function test_incomplete_roster_submission_rejected_with_no_state_change(): void
    {
        $ctx = $this->buildSection(['enrollments' => 2]);
        $entryId = $this->insertDraft($ctx['enrollmentIds'][0], $ctx['formulaId']);

        $this->expectSubmitFailure('incomplete', function () use ($ctx): void {
            app(GradeSubmissionService::class)->submit($ctx['instructor'], $ctx['sectionId'], 'I attest these grades are accurate.', $this->totpCode());
        });

        $this->assertSame('DRAFT', DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('entry_state'));
        $this->assertSame(0, DB::table('grade_ledger')->count());
    }

    public function test_closed_section_submission_rejected_with_no_state_change(): void
    {
        $ctx = $this->buildSection(['status' => 'CLOSED']);
        $entryId = $this->insertDraft($ctx['enrollmentIds'][0], $ctx['formulaId']);

        $this->expectSubmitFailure('not open', function () use ($ctx): void {
            app(GradeSubmissionService::class)->submit($ctx['instructor'], $ctx['sectionId'], 'I attest these grades are accurate.', $this->totpCode());
        });

        $this->assertSame('DRAFT', DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('entry_state'));
        $this->assertSame(0, DB::table('grade_ledger')->count());
    }

    public function test_successful_submission_persists_attestation_in_ledger_payload(): void
    {
        $ctx = $this->buildSection();
        $entryId = $this->insertDraft($ctx['enrollmentIds'][0], $ctx['formulaId']);

        $count = app(GradeSubmissionService::class)->submit($ctx['instructor'], $ctx['sectionId'], 'I attest these grades are accurate.', $this->totpCode());

        $this->assertSame(1, $count);
        $this->assertSame('SUBMITTED', DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('entry_state'));

        $event = DB::table('grade_ledger')->where('event_type', 'GRADE_SUBMITTED')->where('aggregate_id', $entryId)->first();
        $this->assertNotNull($event);
        $payload = json_decode((string) $event->canonical_event_bytes, true)['payload'] ?? [];
        $this->assertSame('I attest these grades are accurate.', $payload['attestation'] ?? null);
    }

    public function test_correction_request_uses_entry_formula_version_not_active_formula(): void
    {
        $ctx = $this->buildSection();

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $ctx['enrollmentIds'][0], 'formula_version_id' => $ctx['formulaId'],
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $ctx['instructor']->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        // A newer two-component formula becomes the section's active formula.
        DB::table('grade_formula_versions')->where('formula_version_id', $ctx['formulaId'])->update(['is_active' => 0]);
        $v2 = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 2, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'MID', 'label' => 'Midterm', 'maximum_score' => '100', 'weight_percent' => '50'],
                ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '50'],
            ],
        ];
        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$ctx['sectionId'], 2, 'Two components', json_encode($v2), '0x'.str_repeat('66', 32), $ctx['instructor']->user_id, '2026-08-17 00:00:00', 1]
        );

        // Correction scores are for the ENTRY's v1 formula (FINAL only). If the
        // active v2 were used, a MID score would be demanded and this would fail.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic correction under entry formula.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_reference' => 'Paper evidence',
            ])
            ->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $request = DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->first();
        $this->assertNotNull($request);
        $this->assertSame('95.00000000', (string) $request->proposed_percentage_raw);
        $this->assertSame('1.4', (string) $request->proposed_grade);
    }
}
