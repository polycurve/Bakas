<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Grades\GradeConverter;
use App\Support\Ledger\GradeSubmissionService;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Batch E-3 characterization tests for LedgerVerifier scale fixes.
 *
 * reconcileCurrentGrades() previously issued one latest-event query PER entry
 * (N+1) and derivedSlipStatuses() rescanned every known slip per slip event
 * (quadratic). These tests pin the exact mismatch/derived-status semantics
 * before and after the batched rewrite; the 100k-event timing evidence lives
 * in C:\laragon\tmp\bakas-e-series-evidence\e3-benchmark-*.txt.
 */
class LedgerReconcileScaleE3Test extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
            'bakas.slips.active_key_version' => 'v1',
            'bakas.slips.keys' => ['v1' => str_repeat('cd', 32)],
        ]);
    }

    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $students = [];
        for ($i = 1; $i <= 4; $i++) {
            $students[] = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-E3-'.$suffix.'-'.$i]);
        }

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'IT'.$suffix, 'subject_title' => 'Synthetic E3 Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
        ];
        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('77', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );
        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $converted = app(GradeConverter::class)->convert('90');

        $enrollments = [];
        foreach (array_slice($students, 0, 3) as $student) {
            $enrollmentId = DB::table('enrollments')->insertGetId([
                'section_id' => $sectionId, 'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
            ]);
            $enrollments[] = $enrollmentId;
            DB::transaction(function () use ($instructor, $enrollmentId, $formulaId, $converted): void {
                DB::statement(
                    'EXEC dbo.usp_SaveGradeDraft @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?, @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?',
                    [$instructor->user_id, $enrollmentId, $formulaId, json_encode(['FINAL' => '90']), '90.00000000', $converted['percentage_normalized'], $converted['seait_grade'], 'NUMERIC']
                );
            });
        }

        app(GradeSubmissionService::class)->submit(
            $instructor,
            $sectionId,
            'Synthetic attestation for E-3 reconcile tests.',
            $this->totpCode()
        );

        $entryIds = DB::table('grade_entries')->whereIn('enrollment_id', $enrollments)
            ->orderBy('grade_entry_id')->pluck('grade_entry_id')->map(fn ($v) => (int) $v)->all();

        // Fourth student: SUBMITTED entry with NO ledger event (direct insert).
        $orphanEnrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $students[3]->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);
        $orphanEntryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $orphanEnrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '90']),
            'percentage_raw' => '90.00000000', 'percentage_normalized' => $converted['percentage_normalized'],
            'seait_grade' => $converted['seait_grade'],
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'registrar', 'students', 'sectionId', 'termId', 'entryIds', 'orphanEntryId');
    }

    public function test_reconcile_reports_exactly_tampered_and_eventless_entries_after_batched_lookup(): void
    {
        $ctx = $this->buildScenario();
        [$firstEntryId, $secondEntryId, $thirdEntryId] = $ctx['entryIds'];

        $verifier = app(LedgerVerifier::class);

        $clean = $verifier->reconcileCurrentGrades();
        $this->assertSame(4, $clean['checked']);
        // Only the eventless orphan mismatches before tampering.
        $this->assertSame(
            [$ctx['orphanEntryId']],
            array_values(array_unique(array_column($clean['mismatches'], 'grade_entry_id')))
        );
        $reasons = array_column($clean['mismatches'], 'reason', 'grade_entry_id');
        $this->assertStringContainsString('No ledger event exists', $reasons[$ctx['orphanEntryId']]);

        // Tamper the first entry's headline normalized value.
        DB::table('grade_entries')->where('grade_entry_id', $firstEntryId)->update(['percentage_normalized' => '10.0']);

        $tampered = $verifier->reconcileCurrentGrades();
        $this->assertSame(4, $tampered['checked']);
        $mismatchIds = array_values(array_unique(array_column($tampered['mismatches'], 'grade_entry_id')));
        sort($mismatchIds);
        $expected = [$firstEntryId, $ctx['orphanEntryId']];
        sort($expected);
        $this->assertSame($expected, $mismatchIds);

        $reasonsByEntry = [];
        foreach ($tampered['mismatches'] as $mismatch) {
            $reasonsByEntry[$mismatch['grade_entry_id']][] = $mismatch['reason'];
        }
        $this->assertStringContainsString(
            'Current grade state differs from the latest ledger event (CURRENT_STATE_MISMATCH).',
            implode(' ', $reasonsByEntry[$firstEntryId])
        );
        $this->assertArrayNotHasKey($secondEntryId, $reasonsByEntry);
        $this->assertArrayNotHasKey($thirdEntryId, $reasonsByEntry);
    }

    public function test_derived_slip_statuses_track_issue_supersede_revoke_reissue(): void
    {
        $ctx = $this->buildScenario();
        $slips = app(SlipService::class);
        $student = $ctx['students'][0];

        $first = $slips->issue($ctx['registrar'], $student->user_id, $ctx['termId']);
        $second = $slips->issue($ctx['registrar'], $student->user_id, $ctx['termId']);
        $slips->revoke($ctx['registrar'], $second['slip_id'], 'Synthetic E-3 revocation.');
        $third = $slips->issue($ctx['registrar'], $student->user_id, $ctx['termId']);

        $derived = app(LedgerVerifier::class)->derivedSlipStatuses();

        $this->assertSame('SUPERSEDED', $derived[$first['slip_id']]);
        $this->assertSame('REVOKED', $derived[$second['slip_id']]);
        $this->assertSame('VALID', $derived[$third['slip_id']]);

        $reconciliation = app(LedgerVerifier::class)->reconcileSlipStatuses();
        $this->assertSame(3, $reconciliation['checked']);
        $this->assertSame([], $reconciliation['mismatches']);
    }
}
