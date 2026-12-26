<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P0-06: slip verification must cross-check slip status against the ledger,
 * not trust the DB slip_status column alone. LedgerVerifier reconciles slip
 * statuses from slip events. Tampering the column back to VALID must fail.
 */
class SlipLedgerCrossCheckTest extends TestCase
{
    use DatabaseMigrations;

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

    /**
     * @return array<string, mixed>
     */
    private function issueSlip(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix]);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'SUBJ'.$suffix, 'subject_title' => 'Synthetic Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId,
            'section_code' => 'SEC'.$suffix, 'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);
        DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $issued = app(SlipService::class)->issue($registrar, $student->user_id, $termId);

        return [
            'registrar' => $registrar,
            'student' => $student,
            'termId' => $termId,
            'token' => $issued['token'],
            'slipId' => $issued['slip_id'],
        ];
    }

    public function test_valid_slip_passes_and_tampered_revoked_status_fails_verification(): void
    {
        $ctx = $this->issueSlip();
        $slips = app(SlipService::class);

        // Control: freshly issued slip verifies as valid, service and HTTP.
        $this->assertSame('valid', $slips->verify($ctx['token'])['status']);
        $this->get('/slips/verify/'.$ctx['token'])->assertOk()->assertSee('Valid');

        // Legitimate revocation appends SLIP_REVOKED and verifies as revoked.
        $slips->revoke($ctx['registrar'], $ctx['slipId'], 'Synthetic revocation');
        $this->assertSame('REVOKED', DB::table('grade_slips')->where('grade_slip_id', $ctx['slipId'])->value('slip_status'));
        $this->assertSame('revoked', $slips->verify($ctx['token'])['status']);
        $this->get('/slips/verify/'.$ctx['token'])->assertOk()->assertSee('Revoked');

        // Tamper: flip the status column back to VALID. The ledger still says
        // REVOKED, so verification must fail closed as invalid.
        DB::table('grade_slips')->where('grade_slip_id', $ctx['slipId'])->update(['slip_status' => 'VALID']);

        $this->assertSame('invalid', $slips->verify($ctx['token'])['status']);
        $this->get('/slips/verify/'.$ctx['token'])->assertOk()->assertSee('Invalid');
        $this->assertFalse($slips->compare($ctx['token'], 'WHATEVER 1.9'));
    }

    public function test_tampered_superseded_status_fails_verification(): void
    {
        $ctx = $this->issueSlip();
        $slips = app(SlipService::class);

        $second = $slips->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);

        $this->assertSame('SUPERSEDED', DB::table('grade_slips')->where('grade_slip_id', $ctx['slipId'])->value('slip_status'));
        $this->assertSame('superseded', $slips->verify($ctx['token'])['status']);
        $this->assertSame('valid', $slips->verify($second['token'])['status']);

        // Revoke the current slip, then tamper the superseded slip's column
        // back to VALID (the one-valid index permits it once v2 is revoked).
        // The ledger still derives SUPERSEDED for v1, so verification fails.
        $slips->revoke($ctx['registrar'], $second['slip_id'], 'Synthetic revocation of v2');
        DB::table('grade_slips')->where('grade_slip_id', $ctx['slipId'])->update(['slip_status' => 'VALID']);
        $this->assertSame('invalid', $slips->verify($ctx['token'])['status']);

        // The revoked current slip still verifies as revoked, untouched.
        $this->assertSame('revoked', $slips->verify($second['token'])['status']);
    }

    public function test_snapshot_student_term_cross_check_fails_on_column_tamper(): void
    {
        $ctx = $this->issueSlip();
        $slips = app(SlipService::class);

        $this->assertSame('valid', $slips->verify($ctx['token'])['status']);

        $otherStudent = User::factory()->create(['role_code' => 'STUDENT']);
        DB::table('grade_slips')->where('grade_slip_id', $ctx['slipId'])->update([
            'student_user_id' => $otherStudent->user_id,
        ]);

        $this->assertSame('invalid', $slips->verify($ctx['token'])['status']);
    }

    public function test_ledger_verifier_reconciles_slip_statuses_from_slip_events(): void
    {
        $ctx = $this->issueSlip();
        $slips = app(SlipService::class);
        $verifier = app(LedgerVerifier::class);

        // Consistent state: no slip mismatches, derived status is VALID.
        $reconciliation = $verifier->reconcileSlipStatuses();
        $this->assertSame(1, $reconciliation['checked']);
        $this->assertSame([], $reconciliation['mismatches']);
        $this->assertSame('VALID', $verifier->derivedSlipStatuses()[$ctx['slipId']]);

        // Revoke legitimately, then tamper the column back to VALID.
        $slips->revoke($ctx['registrar'], $ctx['slipId'], 'Synthetic revocation');
        $this->assertSame([], $verifier->reconcileSlipStatuses()['mismatches']);
        $this->assertSame('REVOKED', $verifier->derivedSlipStatuses()[$ctx['slipId']]);

        DB::table('grade_slips')->where('grade_slip_id', $ctx['slipId'])->update(['slip_status' => 'VALID']);

        $reconciliation = $verifier->reconcileSlipStatuses();
        $this->assertCount(1, $reconciliation['mismatches']);
        $this->assertSame($ctx['slipId'], $reconciliation['mismatches'][0]['grade_slip_id']);
        $this->assertSame('REVOKED', $reconciliation['mismatches'][0]['expected_status']);
        $this->assertSame('VALID', $reconciliation['mismatches'][0]['actual_status']);

        // report() surfaces slip reconciliation and fails overall validity.
        $report = $verifier->report();
        $this->assertArrayHasKey('slip_reconciliation', $report);
        $this->assertCount(1, $report['slip_reconciliation']['mismatches']);
        $this->assertFalse($report['valid']);
    }
}
