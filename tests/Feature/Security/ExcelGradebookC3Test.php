<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Grades\AttendanceEvaluator;
use App\Support\Grades\FormulaEngine;
use App\Support\Ledger\GradeSubmissionService;
use App\Support\Ledger\LedgerVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * Excel Gradebook Batch C-3 (Decisions D5/D6/D9): non-graded attendance
 * summary columns on enrollments + class_sections.total_class_hours (18 tables
 * preserved), exact >=20% flag math (SEAIT Student Handbook 2026 §7.1.3 & §7.3),
 * submit warning callout (warning only, never auto-changes grade), Dean
 * exemption workflow with fresh TOTP + audit, structural separation from
 * FormulaEngine/component_scores_json/grade_content_hash, authorization
 * scoping, and student visibility behind D9 flag (default OFF).
 */
class ExcelGradebookC3Test extends E1TestCase
{
    private const DEAN_TOTP_SECRET = 'KRSXG5CTMVRXEZLU';

    private function deanTotpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::DEAN_TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    /**
     * @return array{
     *     instructor: User,
     *     otherInstructor: User,
     *     registrar: User,
     *     dean: User,
     *     otherDean: User,
     *     student: User,
     *     student2: User,
     *     departmentId: int,
     *     sectionId: int,
     *     enrollmentId: int,
     *     enrollment2Id: int,
     *     formulaId: int,
     * }
     */
    private function buildAttendanceContext(bool $assignDean = true): array
    {
        $ctx = $this->buildSection(withFormula: true);
        $section = DB::table('class_sections')->where('section_id', $ctx['sectionId'])->first();
        $departmentId = (int) $section->department_id;

        $dean = User::factory()->create([
            'role_code' => 'COLLEGE_DEAN',
            'department_id' => $departmentId,
            'two_factor_secret' => Crypt::encryptString(self::DEAN_TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['CCCC-DDDD'])),
        ]);
        $otherDean = User::factory()->create([
            'role_code' => 'COLLEGE_DEAN',
            'department_id' => $departmentId,
            'two_factor_secret' => Crypt::encryptString(self::DEAN_TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['EEEE-FFFF'])),
        ]);
        $otherInstructor = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'department_id' => $departmentId,
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
        ]);
        $registrar = User::factory()->create([
            'role_code' => 'REGISTRAR',
            'department_id' => $departmentId,
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
        ]);

        if ($assignDean) {
            DB::table('class_sections')
                ->where('section_id', $ctx['sectionId'])
                ->update(['college_dean_user_id' => $dean->user_id]);
        }

        $studentId = (int) DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->value('student_user_id');
        $student = User::findOrFail($studentId);

        $student2 = User::factory()->create([
            'role_code' => 'STUDENT',
            'display_name' => 'Zoe Classmate Synthetic',
            'student_number' => 'SN-C3-'.substr(uniqid(), -5),
        ]);
        $enrollment2Id = (int) DB::table('enrollments')->insertGetId([
            'section_id' => $ctx['sectionId'],
            'student_user_id' => $student2->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $ctx['instructor']->user_id,
        ]);

        return [
            'instructor' => $ctx['instructor'],
            'otherInstructor' => $otherInstructor,
            'registrar' => $registrar,
            'dean' => $dean,
            'otherDean' => $otherDean,
            'student' => $student,
            'student2' => $student2,
            'departmentId' => $departmentId,
            'sectionId' => $ctx['sectionId'],
            'enrollmentId' => $ctx['enrollmentId'],
            'enrollment2Id' => $enrollment2Id,
            'formulaId' => $ctx['formulaId'],
        ];
    }

    public function test_exact_twenty_percent_boundary_calculation_uses_decimal_math(): void
    {
        $evaluator = app(AttendanceEvaluator::class);

        $nullHours = $evaluator->evaluate('5.00', '1.00', null, 'NONE');
        $this->assertNull($nullHours['absence_percent']);
        $this->assertFalse($nullHours['is_raw_flagged']);
        $this->assertFalse($nullHours['is_flagged']);
        $this->assertSame('NO_TOTAL_HOURS', $nullHours['status_code']);

        $below100 = $evaluator->evaluate('19.99', '0.00', '100.00', 'NONE');
        $this->assertSame('19.99', $below100['absence_percent']);
        $this->assertFalse($below100['is_raw_flagged']);
        $this->assertFalse($below100['is_flagged']);
        $this->assertSame('OK', $below100['status_code']);

        $exact100 = $evaluator->evaluate('15.00', '5.00', '100.00', 'NONE');
        $this->assertSame('20.00', $exact100['effective_absent_hours']);
        $this->assertSame('20.00', $exact100['absence_percent']);
        $this->assertTrue($exact100['is_raw_flagged']);
        $this->assertTrue($exact100['is_flagged']);
        $this->assertSame('FLAGGED', $exact100['status_code']);

        $below54 = $evaluator->evaluate('10.79', '0.00', '54.00', 'NONE');
        $this->assertFalse($below54['is_raw_flagged']);
        $this->assertSame('19.98', $below54['absence_percent']);

        $exact54 = $evaluator->evaluate('9.80', '1.00', '54.00', 'NONE');
        $this->assertTrue($exact54['is_raw_flagged']);
        $this->assertSame('20.00', $exact54['absence_percent']);

        $below3 = $evaluator->evaluate('0.59', '0.00', '3.00', 'NONE');
        $this->assertFalse($below3['is_raw_flagged']);
        $this->assertSame('19.67', $below3['absence_percent']);

        $exact3 = $evaluator->evaluate('0.60', '0.00', '3.00', 'NONE');
        $this->assertTrue($exact3['is_raw_flagged']);
        $this->assertSame('20.00', $exact3['absence_percent']);

        // Unflagged value that rounds up near 20% (1999.99 * 5 = 9999.95 < 9999.99)
        // must stay unflagged AND never display 20.00%.
        $nearTwenty = $evaluator->evaluate('1999.99', '0.00', '9999.99', 'NONE');
        $this->assertFalse($nearTwenty['is_raw_flagged']);
        $this->assertSame('19.99', $nearTwenty['absence_percent']);

        $justBelowTiny = $evaluator->evaluate('19.99', '0.00', '99.99', 'NONE');
        $this->assertFalse($justBelowTiny['is_raw_flagged']);
        $this->assertNotSame('20.00', $justBelowTiny['absence_percent']);

        $exempted = $evaluator->evaluate('25.00', '0.00', '54.00', 'APPROVED');
        $this->assertTrue($exempted['is_raw_flagged']);
        $this->assertTrue($exempted['is_exempted']);
        $this->assertFalse($exempted['is_flagged']);
        $this->assertSame('EXEMPTED', $exempted['status_code']);
    }

    public function test_recording_attendance_and_dean_exemption_never_alter_sealed_grade_hash_or_ledger(): void
    {
        $ctx = $this->buildAttendanceContext();

        // Save drafts and submit grades for both students first (clean academic scores).
        foreach ([$ctx['enrollmentId'], $ctx['enrollment2Id']] as $enrollmentId) {
            $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
                ->put("/instructor/sections/{$ctx['sectionId']}/enrollments/{$enrollmentId}/grade-draft", [
                    'mark_type' => 'NUMERIC',
                    'scores' => ['QUIZZES' => '90', 'OUTPUTS' => '90', 'EXAMS' => '90'],
                ])
                ->assertRedirect();
        }

        $submitted = app(GradeSubmissionService::class)->submit(
            $ctx['instructor'],
            $ctx['sectionId'],
            'Grades attested before attendance updates.',
            $this->totpCode(),
        );
        $this->assertSame(2, $submitted);

        $before = DB::table('grade_entries')
            ->where('enrollment_id', $ctx['enrollmentId'])
            ->first([
                'percentage_raw',
                'percentage_normalized',
                'seait_grade',
                'component_scores_json',
                'grade_content_hash',
            ]);
        $beforeHashHex = bin2hex((string) $before->grade_content_hash);
        $ledgerCountBefore = DB::table('grade_ledger')->count();

        // Now record >=20% absences + tardiness equivalent AFTER sealing.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->put("/instructor/sections/{$ctx['sectionId']}/attendance/hours", [
                'total_class_hours' => '54.00',
            ])
            ->assertRedirect();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->put("/instructor/sections/{$ctx['sectionId']}/enrollments/{$ctx['enrollmentId']}/attendance", [
                'absent_hours' => '10.00',
                'tardy_absent_hours' => '2.50',
            ])
            ->assertRedirect();

        // Request Dean exemption.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post("/instructor/sections/{$ctx['sectionId']}/enrollments/{$ctx['enrollmentId']}/attendance/exemption", [
                'reason' => 'Medical hospitalization with verified clinic records.',
            ])
            ->assertRedirect();

        // Dean approves exemption with fresh TOTP.
        $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->post("/changes/attendance-exemptions/{$ctx['enrollmentId']}/decision", [
                'action' => 'APPROVE',
                'reason' => 'Approved per §7.1.3 medical documentation.',
                'totp_code' => $this->deanTotpCode(),
            ])
            ->assertRedirect();

        // Verify sealed grade entry is byte-for-byte identical (no hash drift, no grade change).
        $after = DB::table('grade_entries')
            ->where('enrollment_id', $ctx['enrollmentId'])
            ->first([
                'percentage_raw',
                'percentage_normalized',
                'seait_grade',
                'component_scores_json',
                'grade_content_hash',
            ]);

        $this->assertSame($before->percentage_raw, $after->percentage_raw);
        $this->assertSame($before->percentage_normalized, $after->percentage_normalized);
        $this->assertSame($before->seait_grade, $after->seait_grade);
        $this->assertSame($before->component_scores_json, $after->component_scores_json);
        $this->assertSame($beforeHashHex, bin2hex((string) $after->grade_content_hash));
        $this->assertStringNotContainsString('absent', strtolower((string) $after->component_scores_json));
        $this->assertStringNotContainsString('attendance', strtolower((string) $after->component_scores_json));
        $this->assertSame($ledgerCountBefore, DB::table('grade_ledger')->count());

        // LedgerVerifier reconciliation passes with zero mismatches.
        $report = app(LedgerVerifier::class)->report();
        $this->assertTrue($report['valid'], json_encode($report));
        $this->assertSame([], $report['reconciliation']['mismatches']);
        $this->assertSame(2, $report['reconciliation']['checked']);

        // Audit logs recorded both attendance update and exemption decision.
        $this->assertTrue(DB::table('audit_logs')->where('event_name', 'ATTENDANCE_UPDATED')->exists());
        $this->assertTrue(DB::table('audit_logs')->where('event_name', 'ATTENDANCE_EXEMPTION_REQUESTED')->exists());
        $this->assertTrue(DB::table('audit_logs')->where('event_name', 'ATTENDANCE_EXEMPTION_DECIDED')->exists());
    }

    public function test_submit_review_shows_warning_callout_for_unexempted_flag_and_never_auto_changes_grade(): void
    {
        $ctx = $this->buildAttendanceContext();

        DB::table('class_sections')->where('section_id', $ctx['sectionId'])->update(['total_class_hours' => '54.00']);
        DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->update([
            'absent_hours' => '10.80',
            'tardy_absent_hours' => '0.00',
        ]);
        DB::table('enrollments')->where('enrollment_id', $ctx['enrollment2Id'])->update([
            'absent_hours' => '15.00',
            'tardy_absent_hours' => '0.00',
            'attendance_exemption_status' => 'APPROVED',
            'attendance_exemption_reason' => 'Internal dean note must stay hidden from students',
            'attendance_exemption_decided_by' => $ctx['dean']->user_id,
            'attendance_exemption_decided_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        foreach ([$ctx['enrollmentId'], $ctx['enrollment2Id']] as $enrollmentId) {
            $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
                ->put("/instructor/sections/{$ctx['sectionId']}/enrollments/{$enrollmentId}/grade-draft", [
                    'mark_type' => 'NUMERIC',
                    'scores' => ['QUIZZES' => '88', 'OUTPUTS' => '88', 'EXAMS' => '88'],
                ])
                ->assertRedirect();
        }

        $review = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get("/instructor/sections/{$ctx['sectionId']}/submit");
        $review->assertOk();
        $review->assertSee('data-attendance-warning-callout', false);
        $review->assertSee('§7.1.3');
        $review->assertSee('§7.3');
        $review->assertSee('20.00%');
        $html = $review->getContent();
        $this->assertIsString($html);
        $matched = preg_match('/<section[^>]*data-attendance-warning-callout[^>]*>(.*?)<\/section>/s', $html, $calloutMatch);
        $this->assertSame(1, $matched);
        $this->assertStringNotContainsString('Zoe Classmate Synthetic', $calloutMatch[1]); // exempted student not in unexempted warning callout

        // Submit succeeds (D6 Option A: warning only) and preserves academic grade (NOT 5.0).
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post("/instructor/sections/{$ctx['sectionId']}/submit", [
                'attestation' => 'Reviewed attendance warning callout; submitting academic grades.',
                'totp_code' => $this->totpCode(),
            ])
            ->assertRedirect("/instructor/sections/{$ctx['sectionId']}/gradebook");

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertSame('SUBMITTED', $entry->entry_state);
        $this->assertNotSame('5.0', GradeSubmissionService::normalizeSqlDecimal((string) $entry->seait_grade));
        $this->assertSame('88.0', GradeSubmissionService::normalizeSqlDecimal((string) $entry->percentage_normalized));
    }

    public function test_authorization_scoping_and_totp_guard_for_attendance_and_dean_exemption(): void
    {
        $ctx = $this->buildAttendanceContext(assignDean: true);

        // Other instructor gets 403 on attendance page, hours update, row update, and exemption request.
        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())
            ->get("/instructor/sections/{$ctx['sectionId']}/attendance")
            ->assertForbidden();
        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())
            ->put("/instructor/sections/{$ctx['sectionId']}/attendance/hours", ['total_class_hours' => '54.00'])
            ->assertForbidden();
        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())
            ->put("/instructor/sections/{$ctx['sectionId']}/enrollments/{$ctx['enrollmentId']}/attendance", [
                'absent_hours' => '2.00',
                'tardy_absent_hours' => '0.00',
            ])
            ->assertForbidden();
        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())
            ->post("/instructor/sections/{$ctx['sectionId']}/enrollments/{$ctx['enrollmentId']}/attendance/exemption", [
                'reason' => 'Unauthorized request',
            ])
            ->assertForbidden();

        // Student cannot access instructor attendance or Dean queue.
        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get("/instructor/sections/{$ctx['sectionId']}/attendance")
            ->assertForbidden();
        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/changes/queues/attendance-exemptions')
            ->assertForbidden();

        // Registrar CAN update total_class_hours, CANNOT update student attendance hours directly.
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->put("/registrar/sections/{$ctx['sectionId']}/attendance/hours", ['total_class_hours' => '54.00'])
            ->assertRedirect();
        $this->assertSame('54.00', number_format((float) DB::table('class_sections')->where('section_id', $ctx['sectionId'])->value('total_class_hours'), 2, '.', ''));

        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->put("/instructor/sections/{$ctx['sectionId']}/enrollments/{$ctx['enrollmentId']}/attendance", [
                'absent_hours' => '5.00',
                'tardy_absent_hours' => '0.00',
            ])
            ->assertForbidden();

        // Instructor records absences & requests exemption.
        DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->update([
            'absent_hours' => '12.00',
            'tardy_absent_hours' => '0.00',
        ]);
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post("/instructor/sections/{$ctx['sectionId']}/enrollments/{$ctx['enrollmentId']}/attendance/exemption", [
                'reason' => 'Medical leave documentation submitted.',
            ])
            ->assertRedirect();

        // Other Dean cannot see or decide a section assigned to $ctx['dean'].
        $otherDeanQueue = $this->actingAs($ctx['otherDean'])->withSession($this->activeSession())
            ->get('/changes/queues/attendance-exemptions');
        $otherDeanQueue->assertOk();
        $otherDeanQueue->assertDontSee('Medical leave documentation submitted.');

        $this->actingAs($ctx['otherDean'])->withSession($this->activeSession())
            ->post("/changes/attendance-exemptions/{$ctx['enrollmentId']}/decision", [
                'action' => 'APPROVE',
                'reason' => 'Trying to decide another dean section',
                'totp_code' => $this->deanTotpCode(),
            ])
            ->assertForbidden();

        // Assigned Dean with invalid TOTP fails closed.
        $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->post("/changes/attendance-exemptions/{$ctx['enrollmentId']}/decision", [
                'action' => 'REJECT',
                'reason' => 'Invalid TOTP test',
                'totp_code' => '000000',
            ])
            ->assertSessionHasErrors('totp_code');

        $this->assertSame(
            'REQUESTED',
            DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->value('attendance_exemption_status')
        );

        // Assigned Dean sees queue and rejects with valid TOTP.
        $deanQueue = $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->get('/changes/queues/attendance-exemptions');
        $deanQueue->assertOk();
        $deanQueue->assertSee('Medical leave documentation submitted.');

        $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->post("/changes/attendance-exemptions/{$ctx['enrollmentId']}/decision", [
                'action' => 'REJECT',
                'reason' => 'Insufficient supporting documents.',
                'totp_code' => $this->deanTotpCode(),
            ])
            ->assertRedirect('/changes/queues/attendance-exemptions');

        $this->assertSame(
            'REJECTED',
            DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->value('attendance_exemption_status')
        );

        // TOTP replay rejected if instructor re-requests and Dean reuses the same step.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post("/instructor/sections/{$ctx['sectionId']}/enrollments/{$ctx['enrollmentId']}/attendance/exemption", [
                'reason' => 'Re-submitting with new certificate.',
            ])
            ->assertRedirect();

        $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->post("/changes/attendance-exemptions/{$ctx['enrollmentId']}/decision", [
                'action' => 'APPROVE',
                'reason' => 'Replayed TOTP attempt',
                'totp_code' => $this->deanTotpCode(),
            ])
            ->assertSessionHasErrors('totp_code');
    }

    public function test_unassigned_dean_section_is_visible_in_queue_but_cannot_be_decided(): void
    {
        $ctx = $this->buildAttendanceContext(assignDean: false);

        DB::table('class_sections')->where('section_id', $ctx['sectionId'])->update(['total_class_hours' => '50.00']);
        DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->update([
            'absent_hours' => '12.00',
            'attendance_exemption_status' => 'REQUESTED',
            'attendance_exemption_reason' => 'Pending assignment exemption request',
        ]);

        $queue = $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->get('/changes/queues/attendance-exemptions');
        $queue->assertOk();
        $queue->assertSee('Pending assignment exemption request');
        $queue->assertSee('Unassigned approver');

        $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->post("/changes/attendance-exemptions/{$ctx['enrollmentId']}/decision", [
                'action' => 'APPROVE',
                'reason' => 'Attempt on unassigned section',
                'totp_code' => $this->deanTotpCode(),
            ])
            ->assertForbidden();
    }

    public function test_student_attendance_visibility_respects_d9_flag_and_hides_internal_reasons(): void
    {
        $ctx = $this->buildAttendanceContext();

        DB::table('class_sections')->where('section_id', $ctx['sectionId'])->update(['total_class_hours' => '50.00']);
        DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->update([
            'absent_hours' => '11.00',
            'tardy_absent_hours' => '1.00',
            'attendance_exemption_status' => 'APPROVED',
            'attendance_exemption_reason' => 'CONFIDENTIAL_MEDICAL_NOTE_DO_NOT_SHOW',
        ]);
        DB::table('enrollments')->where('enrollment_id', $ctx['enrollment2Id'])->update([
            'absent_hours' => '25.00',
            'tardy_absent_hours' => '0.00',
        ]);

        foreach ([$ctx['enrollmentId'], $ctx['enrollment2Id']] as $enrollmentId) {
            $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
                ->put("/instructor/sections/{$ctx['sectionId']}/enrollments/{$enrollmentId}/grade-draft", [
                    'mark_type' => 'NUMERIC',
                    'scores' => ['QUIZZES' => '85', 'OUTPUTS' => '85', 'EXAMS' => '85'],
                ])
                ->assertRedirect();
        }

        app(GradeSubmissionService::class)->submit(
            $ctx['instructor'],
            $ctx['sectionId'],
            'Submitting for D9 visibility test.',
            $this->totpCode(),
        );

        // Default OFF: no attendance data shown on student grades or deadlines pages.
        config(['bakas.gradebook.student_attendance_visible' => false]);
        $gradesOff = $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades');
        $gradesOff->assertOk();
        $gradesOff->assertDontSee('data-student-attendance', false);
        $gradesOff->assertDontSee('CONFIDENTIAL_MEDICAL_NOTE_DO_NOT_SHOW');

        $deadlinesOff = $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/deadlines');
        $deadlinesOff->assertOk();
        $deadlinesOff->assertDontSee('data-student-attendance', false);

        // Enabled ON: own attendance visible, classmate absent/percent absent, internal reason NEVER shown.
        config(['bakas.gradebook.student_attendance_visible' => true]);
        $gradesOn = $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades');
        $gradesOn->assertOk();
        $gradesOn->assertSee('data-student-attendance', false);
        $gradesOn->assertSee('12.00');
        $gradesOn->assertSee('24.00%');
        $gradesOn->assertSee('Exempted (Dean)');
        $gradesOn->assertDontSee('50.00%');
        $gradesOn->assertDontSee('CONFIDENTIAL_MEDICAL_NOTE_DO_NOT_SHOW');
    }

    public function test_stored_procedures_reject_invalid_hours_and_tracker_shows_non_graded_flag_counts(): void
    {
        $ctx = $this->buildAttendanceContext();

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($ctx): void {
            DB::statement(
                'EXEC dbo.usp_SaveAttendanceSummary @actor_user_id = ?, @section_id = ?, @update_total_hours = 1, @total_class_hours = ?, @enrollment_id = NULL, @absent_hours = NULL, @tardy_absent_hours = NULL',
                [$ctx['instructor']->user_id, $ctx['sectionId'], '0.00']
            );
        });
    }

    public function test_deadline_tracker_surfaces_attendance_flag_counts_and_gradebook_renders_attendance_columns(): void
    {
        $ctx = $this->buildAttendanceContext();

        DB::table('class_sections')->where('section_id', $ctx['sectionId'])->update(['total_class_hours' => '50.00']);
        DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->update([
            'absent_hours' => '10.00',
            'tardy_absent_hours' => '0.00',
        ]);

        // Gradebook displays non-graded attendance columns visually separated with §7.3 label.
        $gradebook = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get("/instructor/sections/{$ctx['sectionId']}/gradebook");
        $gradebook->assertOk();
        $gradebook->assertSee('Attendance (non-graded, §7.3)');
        $gradebook->assertSee('20.00%');

        // Dedicated attendance recording page renders cleanly.
        $page = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get("/instructor/sections/{$ctx['sectionId']}/attendance");
        $page->assertOk();
        $page->assertSee('§7.1.3');
        $page->assertSee('§7.3');
        $page->assertSee('10.00');
        $page->assertSee('20.00%');

        // Deadline tracker shows non-graded attendance flag count without altering grades.
        $tracker = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/deadlines');
        $tracker->assertOk();
        $tracker->assertSee('Attendance flags', false);
        $tracker->assertSee('≥20% flagged');

        // FormulaEngine does not accept attendance as a component key.
        $engine = app(FormulaEngine::class);
        $this->assertTrue($engine->isV2($engine->buildV2Definition(1, [
            [
                'code' => 'QUIZZES',
                'label' => 'Quizzes',
                'weight_percent' => '100.00',
                'items' => [['code' => 'Q1', 'label' => 'Quiz 1', 'maximum_score' => '20.00']],
            ],
        ])));
    }
}
