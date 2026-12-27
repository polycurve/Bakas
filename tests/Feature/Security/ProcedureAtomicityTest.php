<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * P0-08: mutation procedures require a caller-owned transaction and non-NULL
 * ledger parameters, fail before mutating otherwise, never skip ledger
 * appends silently, write audit rows for grade drafts, and roll back
 * grade + ledger + audit + slip state together.
 */
class ProcedureAtomicityTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR']);
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix]);
        $admin = User::factory()->create(['role_code' => 'ADMINISTRATOR']);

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
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('51', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'registrar', 'student', 'admin', 'departmentId', 'termId', 'sectionId', 'enrollmentId', 'formulaId', 'entryId', 'suffix');
    }

    private function expectTxnRequired(string $needle, callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected transaction-required error was not thrown.');
        } catch (QueryException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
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

    private function createRequestInTxn(int $instructorId, int $entryId): int
    {
        $rows = DB::transaction(function () use ($instructorId, $entryId) {
            return DB::select(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_CreateGradeChangeRequest
                    @actor_user_id = ?, @grade_entry_id = ?, @proposed_mark_type = ?, @reason_code = ?, @reason_text = ?,
                    @proposed_percentage_raw = ?, @proposed_percentage_normalized = ?, @proposed_grade = ?,
                    @evidence_reference = ?, @proposed_component_scores_json = ?, @change_request_id = @id OUTPUT;
                 SELECT @id AS change_request_id;',
                [$instructorId, $entryId, 'NUMERIC', 'COMPUTATION_ERROR', 'Synthetic atomicity request', '95.00000000', '95.0', '1.4', 'Paper evidence', json_encode(['FINAL' => '95'])]
            );
        });

        return (int) $rows[0]->change_request_id;
    }

    public function test_mutation_procedures_fail_outside_a_transaction_with_no_state_change(): void
    {
        $ctx = $this->buildScenario();

        $this->expectTxnRequired('usp_SaveAcademicDepartment requires a caller-owned transaction', function () use ($ctx) {
            DB::select(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_SaveAcademicDepartment @actor_user_id = ?, @department_code = ?, @department_name = ?, @college_name = ?, @is_active = ?, @department_id = @id OUTPUT;
                 SELECT @id AS department_id;',
                [$ctx['registrar']->user_id, 'ZZ'.$ctx['suffix'], 'Should Not Exist', 'Synthetic', 1]
            );
        });
        $this->assertSame(0, DB::table('academic_departments')->where('department_code', 'ZZ'.$ctx['suffix'])->count());

        $this->expectTxnRequired('usp_SaveGradeDraft requires a caller-owned transaction', function () use ($ctx) {
            DB::statement(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_SaveGradeDraft @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?, @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
                [$ctx['instructor']->user_id, $ctx['enrollmentId'], $ctx['formulaId'], json_encode(['FINAL' => '80']), '80.00000000', '80.0', '2.5', 'NUMERIC']
            );
        });
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'GRADE_DRAFT_SAVED')->count());
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));

        $this->expectTxnRequired('usp_ProvisionUser requires a caller-owned transaction', function () use ($ctx) {
            DB::select(
                'DECLARE @uid BIGINT;
                 EXEC dbo.usp_ProvisionUser @actor_user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @password_hash = ?, @user_id = @uid OUTPUT;
                 SELECT @uid AS user_id;',
                [$ctx['admin']->user_id, 'txn.required@bakas.test', 'No Txn', 'INSTRUCTOR', '$2y$04$dummyhashdummyhashdummyhashdummyhashdummyhashdummyha']
            );
        });
        $this->assertSame(0, DB::table('users')->where('email', 'txn.required@bakas.test')->count());

        $this->expectTxnRequired('usp_UpdatePasswordHash requires a caller-owned transaction', function () use ($ctx) {
            DB::statement(
                'EXEC dbo.usp_UpdatePasswordHash @user_id = ?, @password_hash = ?, @actor_user_id = ?, @clear_must_change_password = ?',
                [$ctx['student']->user_id, '$2y$04$dummyhashdummyhashdummyhashdummyhashdummyhashdummyha', $ctx['student']->user_id, 1]
            );
        });

        $this->expectTxnRequired('usp_CreateGradeConcernTicket requires a caller-owned transaction', function () use ($ctx) {
            DB::select(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_CreateGradeConcernTicket @actor_user_id = ?, @enrollment_id = ?, @category = ?, @message = ?, @ticket_id = @id OUTPUT;
                 SELECT @id AS ticket_id;',
                [$ctx['student']->user_id, $ctx['enrollmentId'], 'GRADE_QUERY', 'Should not exist']
            );
        });
        $this->assertSame(0, DB::table('grade_concern_tickets')->count());

        $this->expectTxnRequired('usp_CreateGradeChangeRequest requires a caller-owned transaction', function () use ($ctx) {
            DB::select(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_CreateGradeChangeRequest @actor_user_id = ?, @grade_entry_id = ?, @proposed_mark_type = ?, @reason_code = ?, @reason_text = ?, @proposed_percentage_raw = ?, @proposed_percentage_normalized = ?, @proposed_grade = ?, @change_request_id = @id OUTPUT;
                 SELECT @id AS change_request_id;',
                [$ctx['instructor']->user_id, $ctx['entryId'], 'NUMERIC', 'COMPUTATION_ERROR', 'No txn', '95.00000000', '95.0', '1.4']
            );
        });
        $this->assertSame(0, DB::table('grade_change_requests')->count());
    }

    public function test_decision_apply_issue_and_revoke_require_transaction_and_ledger_parameters(): void
    {
        $ctx = $this->buildScenario();
        $requestId = $this->createRequestInTxn($ctx['instructor']->user_id, $ctx['entryId']);

        // Decision outside transaction fails before mutating.
        $this->expectTxnRequired('usp_RecordGradeChangeDecision requires a caller-owned transaction', function () use ($ctx, $requestId) {
            DB::select(
                'DECLARE @aid BIGINT;
                 EXEC dbo.usp_RecordGradeChangeDecision @actor_user_id = ?, @change_request_id = ?, @decision = ?, @decision_reason = ?, @totp_verified_at_utc = ?, @approval_id = @aid OUTPUT;
                 SELECT @aid AS approval_id;',
                [$ctx['instructor']->user_id, $requestId, 'RECOMMEND', 'No txn', now('UTC')->format('Y-m-d H:i:s')]
            );
        });
        $this->assertSame('PENDING', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        // Approve decision without ledger parameters inside a transaction fails before mutating status/approvals.
        $dean = User::factory()->create(['role_code' => 'COLLEGE_DEAN']);
        DB::table('class_sections')->where('section_id', $ctx['sectionId'])->update(['college_dean_user_id' => $dean->user_id]);
        DB::update("UPDATE dbo.grade_change_requests SET request_status = 'RECOMMENDED' WHERE change_request_id = ?", [$requestId]);
        $this->expectSqlError('Ledger event parameters are required when approving a grade change', function () use ($dean, $requestId) {
            DB::transaction(function () use ($dean, $requestId) {
                DB::select(
                    'DECLARE @aid BIGINT;
                     EXEC dbo.usp_RecordGradeChangeDecision @actor_user_id = ?, @change_request_id = ?, @decision = ?, @decision_reason = ?, @totp_verified_at_utc = ?, @approval_id = @aid OUTPUT;
                     SELECT @aid AS approval_id;',
                    [$dean->user_id, $requestId, 'APPROVE', 'No ledger params', now('UTC')->format('Y-m-d H:i:s')]
                );
            });
        });
        $this->assertSame('RECOMMENDED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        // Apply outside transaction fails with no grade/ledger/audit change.
        DB::update("UPDATE dbo.grade_change_requests SET request_status = 'APPROVED' WHERE change_request_id = ?", [$requestId]);
        $this->expectTxnRequired('usp_ApplyApprovedGradeChange requires a caller-owned transaction', function () use ($ctx, $requestId) {
            DB::select(
                'DECLARE @seq BIGINT;
                 EXEC dbo.usp_ApplyApprovedGradeChange @actor_user_id = ?, @change_request_id = ?, @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?, @expected_previous_sequence = ?, @sequence_no = @seq OUTPUT;
                 SELECT @seq AS sequence_no;',
                [$ctx['registrar']->user_id, $requestId, (string) Str::uuid(), now('UTC')->format('Y-m-d H:i:s'), '0x7B7D', '0x'.str_repeat('aa', 32), 'v1', 0]
            );
        });
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));
        $this->assertSame(0, DB::table('grade_ledger')->count());

        // Issue slip outside transaction fails with no slip row.
        $this->expectTxnRequired('usp_IssueGradeSlip requires a caller-owned transaction', function () use ($ctx) {
            DB::select(
                'DECLARE @sid BIGINT = 987654;
                 EXEC dbo.usp_IssueGradeSlip @actor_user_id = ?, @student_user_id = ?, @term_id = ?, @version_no = ?, @snapshot_bytes_hex = ?, @snapshot_hash_hex = ?, @signature_hex = ?, @signing_key_version = ?, @verification_token_hash_hex = ?, @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?, @expected_previous_sequence = ?, @grade_slip_id = @sid OUTPUT;
                 SELECT @sid AS grade_slip_id;',
                [$ctx['registrar']->user_id, $ctx['student']->user_id, $ctx['termId'], 1, '0x7B7D', '0x'.str_repeat('bb', 32), '0x'.str_repeat('cc', 32), 'v1', '0x'.str_repeat('dd', 32), (string) Str::uuid(), now('UTC')->format('Y-m-d H:i:s'), '0x7B7D', '0x'.str_repeat('aa', 32), 'v1', 0]
            );
        });
        $this->assertSame(0, DB::table('grade_slips')->count());
    }

    public function test_revoke_slip_requires_ledger_parameters_and_never_skips_ledger(): void
    {
        $ctx = $this->buildScenario();

        // Seed a VALID slip row directly for the guard test.
        DB::statement(
            "INSERT INTO dbo.grade_slips (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version, verification_token_hash, slip_status, issued_by, issued_at_utc)
             VALUES (?, ?, 1, 0x7B7D, CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1', CONVERT(BINARY(32), ?, 1), 'VALID', ?, SYSUTCDATETIME())",
            [$ctx['student']->user_id, $ctx['termId'], '0x'.str_repeat('11', 32), '0x'.str_repeat('22', 32), '0x'.str_repeat('33', 32), $ctx['registrar']->user_id]
        );
        $slipId = (int) DB::table('grade_slips')->value('grade_slip_id');

        // Inside a transaction but with NULL ledger parameters: rejected before mutation.
        $this->expectSqlError('Ledger event parameters are required to revoke a grade slip', function () use ($ctx, $slipId) {
            DB::transaction(function () use ($ctx, $slipId) {
                DB::statement(
                    'EXEC dbo.usp_RevokeGradeSlip @actor_user_id = ?, @grade_slip_id = ?, @revocation_reason = ?, @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?, @expected_previous_sequence = ?',
                    [$ctx['registrar']->user_id, $slipId, 'Synthetic reason', null, null, null, null, null, null]
                );
            });
        });
        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $slipId)->value('slip_status'));
        $this->assertSame(0, DB::table('grade_ledger')->count());

        // Outside a transaction: rejected by the transaction guard.
        $this->expectTxnRequired('usp_RevokeGradeSlip requires a caller-owned transaction', function () use ($ctx, $slipId) {
            DB::statement(
                'EXEC dbo.usp_RevokeGradeSlip @actor_user_id = ?, @grade_slip_id = ?, @revocation_reason = ?, @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?, @expected_previous_sequence = ?',
                [$ctx['registrar']->user_id, $slipId, 'Synthetic reason', (string) Str::uuid(), now('UTC')->format('Y-m-d H:i:s'), '0x7B7D', '0x'.str_repeat('aa', 32), 'v1', 0]
            );
        });
        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $slipId)->value('slip_status'));
    }

    public function test_draft_save_writes_audit_and_rolls_back_with_grade_state(): void
    {
        $ctx = $this->buildScenario();
        DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->delete();

        // Roll back after the first write: both the draft entry and its audit row disappear.
        DB::beginTransaction();
        DB::statement(
            'DECLARE @id BIGINT;
             EXEC dbo.usp_SaveGradeDraft @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?, @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
            [$ctx['instructor']->user_id, $ctx['enrollmentId'], $ctx['formulaId'], json_encode(['FINAL' => '80']), '80.00000000', '80.0', '2.5', 'NUMERIC']
        );
        $this->assertSame(1, DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event_name', 'GRADE_DRAFT_SAVED')->where('target_type', 'grade_entries')->count());
        DB::rollBack();

        $this->assertSame(0, DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'GRADE_DRAFT_SAVED')->count());

        // Committed path: draft entry + audit row both persist.
        DB::transaction(function () use ($ctx) {
            DB::statement(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_SaveGradeDraft @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?, @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
                [$ctx['instructor']->user_id, $ctx['enrollmentId'], $ctx['formulaId'], json_encode(['FINAL' => '80']), '80.00000000', '80.0', '2.5', 'NUMERIC']
            );
        });

        $this->assertSame(1, DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event_name', 'GRADE_DRAFT_SAVED')->count());
    }

    public function test_forced_rollback_after_apply_restores_grade_ledger_audit_and_slip_together(): void
    {
        $ctx = $this->buildScenario();
        $requestId = $this->createRequestInTxn($ctx['instructor']->user_id, $ctx['entryId']);
        DB::update("UPDATE dbo.grade_change_requests SET request_status = 'APPROVED', old_row_version = (SELECT row_version FROM dbo.grade_entries WHERE grade_entry_id = ?) WHERE change_request_id = ?", [$ctx['entryId'], $requestId]);

        // A currently valid slip for the student/term, to prove supersession rolls back too.
        DB::statement(
            "INSERT INTO dbo.grade_slips (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version, verification_token_hash, slip_status, issued_by, issued_at_utc)
             VALUES (?, ?, 1, 0x7B7D, CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1', CONVERT(BINARY(32), ?, 1), 'VALID', ?, SYSUTCDATETIME())",
            [$ctx['student']->user_id, $ctx['termId'], '0x'.str_repeat('11', 32), '0x'.str_repeat('22', 32), '0x'.str_repeat('33', 32), $ctx['registrar']->user_id]
        );
        $slipId = (int) DB::table('grade_slips')->value('grade_slip_id');
        $auditBefore = DB::table('audit_logs')->count();

        try {
            DB::transaction(function () use ($ctx, $requestId, $slipId): void {
                // Well-formed chained envelopes: usp_AppendLedgerEvent now
                // rejects dummy bytes, so real writes must happen before the
                // forced rollback below (the point of this test).
                $crypto = app(LedgerCrypto::class);
                $now = Carbon::now('UTC');
                $appliedEventId = (string) Str::uuid();
                $appliedEnvelope = [
                    'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                    'sequence_no' => 1,
                    'event_id' => $appliedEventId,
                    'event_type' => 'GRADE_CHANGE_APPLIED',
                    'aggregate_type' => 'grade_entry',
                    'aggregate_id' => $ctx['entryId'],
                    'actor_user_id' => (int) $ctx['registrar']->user_id,
                    'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
                    'key_version' => 'v1',
                    'payload' => ['grade_entry_id' => $ctx['entryId']],
                ];
                $appliedBytes = CanonicalJson::encode($appliedEnvelope);
                $appliedHash = $crypto->entryHash('v1', LedgerCrypto::ZERO_HASH, $appliedBytes);

                $supersedeEventId = (string) Str::uuid();
                $supersedeEnvelope = [
                    'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                    'sequence_no' => 2,
                    'event_id' => $supersedeEventId,
                    'event_type' => 'SLIP_SUPERSEDED',
                    'aggregate_type' => 'grade_slip',
                    'aggregate_id' => $slipId,
                    'actor_user_id' => (int) $ctx['registrar']->user_id,
                    'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
                    'key_version' => 'v1',
                    'payload' => ['grade_slip_id' => $slipId],
                ];
                $supersedeBytes = CanonicalJson::encode($supersedeEnvelope);
                $supersedeHash = $crypto->entryHash('v1', $appliedHash, $supersedeBytes);

                DB::select(
                    'DECLARE @seq BIGINT, @sseq BIGINT;
                     EXEC dbo.usp_ApplyApprovedGradeChange @actor_user_id = ?, @change_request_id = ?, @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?, @expected_previous_sequence = ?, @grade_content_hash_hex = ?, @supersede_event_id = ?, @supersede_recorded_at_utc = ?, @supersede_canonical_event_bytes_hex = ?, @supersede_entry_hash_hex = ?, @supersede_key_version = ?, @supersede_expected_previous_sequence = ?, @sequence_no = @seq OUTPUT, @supersede_sequence_no = @sseq OUTPUT;
                     SELECT @seq AS sequence_no;',
                    [$ctx['registrar']->user_id, $requestId, $appliedEventId, $now->format('Y-m-d H:i:s'), '0x'.bin2hex($appliedBytes), '0x'.bin2hex($appliedHash), 'v1', 0, '0x'.str_repeat('ee', 32), $supersedeEventId, $now->format('Y-m-d H:i:s'), '0x'.bin2hex($supersedeBytes), '0x'.bin2hex($supersedeHash), 'v1', 1]
                );

                // First writes happened inside the transaction.
                $this->assertSame('95.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));
                $this->assertSame(1, DB::table('grade_ledger')->where('event_type', 'GRADE_CHANGE_APPLIED')->count());
                $this->assertSame('SUPERSEDED', DB::table('grade_slips')->where('grade_slip_id', $slipId)->value('slip_status'));
                $this->assertSame(1, DB::table('audit_logs')->where('event_name', 'APPROVED_CHANGE_APPLIED')->count());

                throw new RuntimeException('forced failure after first write');
            });
            $this->fail('Forced failure did not propagate.');
        } catch (RuntimeException $e) {
            $this->assertSame('forced failure after first write', $e->getMessage());
        }

        // Everything rolled back together: grade, ledger, ledger_head, audit, slip, request status.
        $entry = DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->first();
        $this->assertSame('89.00000000', (string) $entry->percentage_raw);
        $this->assertSame('1.9', (string) $entry->seait_grade);
        $this->assertSame(0, DB::table('grade_ledger')->count());
        $this->assertSame(0, (int) DB::table('ledger_head')->where('head_id', 1)->value('last_sequence'));
        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $slipId)->value('slip_status'));
        $this->assertSame($auditBefore, DB::table('audit_logs')->count());
        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
    }
}
