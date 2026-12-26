<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P0-07: procedure-level actor/scope checks, fail-closed approver assignment,
 * scoped request detail/evidence access, and legal concern-ticket transitions.
 */
class ScopeAndConcernPolicyTest extends TestCase
{
    use DatabaseMigrations;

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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function buildSection(array $overrides = []): array
    {
        $suffix = substr(uniqid(), -6);

        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $otherInstructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $ph = User::factory()->create(['role_code' => 'PROGRAM_HEAD', 'two_factor_confirmed_at' => now()]);
        $otherPh = User::factory()->create(['role_code' => 'PROGRAM_HEAD', 'two_factor_confirmed_at' => now()]);
        $dean = User::factory()->create(['role_code' => 'COLLEGE_DEAN', 'two_factor_confirmed_at' => now()]);
        $otherDean = User::factory()->create(['role_code' => 'COLLEGE_DEAN', 'two_factor_confirmed_at' => now()]);
        $vpaa = User::factory()->create(['role_code' => 'VPAA', 'two_factor_confirmed_at' => now()]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix]);

        $now = now('UTC');
        $deadline = $overrides['deadline'] ?? $now->copy()->addDays(30)->format('Y-m-d H:i:s');
        $cutoff = $overrides['cutoff'] ?? $now->copy()->addDays(44)->format('Y-m-d H:i:s');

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
            'program_head_user_id' => array_key_exists('program_head_user_id', $overrides) ? $overrides['program_head_user_id'] : $ph->user_id,
            'college_dean_user_id' => array_key_exists('college_dean_user_id', $overrides) ? $overrides['college_dean_user_id'] : $dean->user_id,
            'grade_submission_deadline_utc' => $deadline,
            'late_change_cutoff_utc' => $cutoff,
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
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('44', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => $now->format('Y-m-d H:i:s'),
        ]);

        return compact(
            'instructor', 'otherInstructor', 'ph', 'otherPh', 'dean', 'otherDean', 'vpaa', 'registrar',
            'student', 'sectionId', 'enrollmentId', 'entryId', 'termId'
        );
    }

    private function createRequestDirectly(int $actorId, int $entryId): int
    {
        $rows = DB::transaction(fn () => DB::select(
            'DECLARE @id BIGINT;
             EXEC dbo.usp_CreateGradeChangeRequest
                @actor_user_id = ?, @grade_entry_id = ?, @proposed_mark_type = ?, @reason_code = ?, @reason_text = ?,
                @proposed_percentage_raw = ?, @proposed_percentage_normalized = ?, @proposed_grade = ?,
                @evidence_reference = ?, @change_request_id = @id OUTPUT;
             SELECT @id AS change_request_id;',
            [$actorId, $entryId, 'NUMERIC', 'COMPUTATION_ERROR', 'Synthetic direct request', '95.00000000', '95.0', '1.4', 'Paper evidence']
        ));

        return (int) $rows[0]->change_request_id;
    }

    private function createRequestHttp(User $instructor, int $entryId): int
    {
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic scoped request.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_reference' => 'Paper copy at Registrar office',
            ])->assertRedirect(route('instructor.sections.gradebook', (int) DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->where('ge.grade_entry_id', $entryId)->value('e.section_id')));

        return (int) DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->value('change_request_id');
    }

    private function recordDecisionDirectly(int $actorId, int $requestId, string $decision): void
    {
        DB::transaction(fn () => DB::select(
            'DECLARE @aid BIGINT;
             EXEC dbo.usp_RecordGradeChangeDecision
                @actor_user_id = ?, @change_request_id = ?, @decision = ?, @decision_reason = ?, @totp_verified_at_utc = ?, @approval_id = @aid OUTPUT;
             SELECT @aid AS approval_id;',
            [$actorId, $requestId, $decision, 'Synthetic '.$decision, now('UTC')->format('Y-m-d H:i:s')]
        ));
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

    public function test_direct_procedure_call_by_non_assigned_instructor_is_rejected_with_no_state_change(): void
    {
        $ctx = $this->buildSection();

        $this->expectSqlError('Actor is not the assigned instructor', function () use ($ctx) {
            $this->createRequestDirectly($ctx['otherInstructor']->user_id, $ctx['entryId']);
        });

        $this->assertSame(0, DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->count());

        // The assigned instructor can still create the request.
        $requestId = $this->createRequestDirectly($ctx['instructor']->user_id, $ctx['entryId']);
        $this->assertGreaterThan(0, $requestId);
    }

    public function test_decision_fails_closed_when_program_head_is_not_assigned(): void
    {
        $ctx = $this->buildSection(['program_head_user_id' => null, 'college_dean_user_id' => null]);
        $requestId = $this->createRequestDirectly($ctx['instructor']->user_id, $ctx['entryId']);

        $this->expectSqlError('not authorized for this decision step', function () use ($ctx, $requestId) {
            $this->recordDecisionDirectly($ctx['ph']->user_id, $requestId, 'RECOMMEND');
        });

        $this->assertSame('PENDING', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
        $this->assertSame(0, DB::table('grade_change_approvals')->where('change_request_id', $requestId)->count());
    }

    public function test_dean_decision_fails_closed_when_college_dean_is_unassigned(): void
    {
        $ctx = $this->buildSection(['college_dean_user_id' => null]);
        $requestId = $this->createRequestDirectly($ctx['instructor']->user_id, $ctx['entryId']);

        // Assigned program head may recommend.
        $this->recordDecisionDirectly($ctx['ph']->user_id, $requestId, 'RECOMMEND');
        $this->assertSame('RECOMMENDED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        // Unassigned college dean fails closed (no role-holder fallback).
        $this->expectSqlError('not authorized for this decision step', function () use ($ctx, $requestId) {
            $this->recordDecisionDirectly($ctx['dean']->user_id, $requestId, 'APPROVE');
        });

        $this->assertSame('RECOMMENDED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
        $this->assertSame(1, DB::table('grade_change_approvals')->where('change_request_id', $requestId)->count());
    }

    public function test_request_detail_and_evidence_are_scoped_to_requester_assigned_approvers_and_registrar(): void
    {
        $ctx = $this->buildSection();
        $requestId = $this->createRequestHttp($ctx['instructor'], $ctx['entryId']);

        // Unassigned same-role approvers and unrelated staff are forbidden.
        foreach ([$ctx['otherPh'], $ctx['otherDean'], $ctx['otherInstructor']] as $outsider) {
            $this->actingAs($outsider)->withSession($this->activeSession())
                ->get('/changes/'.$requestId)->assertForbidden();
            $this->actingAs($outsider)->withSession($this->activeSession())
                ->get('/changes/'.$requestId.'/evidence')->assertForbidden();
        }

        // VPAA cannot view a PRE_DEADLINE request they are not assigned to.
        $this->actingAs($ctx['vpaa'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId)->assertForbidden();
        $this->actingAs($ctx['vpaa'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')->assertForbidden();

        // Assigned approvers, requester and Registrar are allowed detail access;
        // evidence reference is plain text here so authorized download yields 404 (not 403).
        foreach ([$ctx['ph'], $ctx['dean'], $ctx['instructor'], $ctx['registrar']] as $allowed) {
            $this->actingAs($allowed)->withSession($this->activeSession())
                ->get('/changes/'.$requestId)->assertOk();
            $this->actingAs($allowed)->withSession($this->activeSession())
                ->get('/changes/'.$requestId.'/evidence')->assertNotFound();
        }
    }

    public function test_vpaa_can_view_post_deadline_request_detail(): void
    {
        $now = now('UTC');
        $ctx = $this->buildSection([
            'deadline' => $now->copy()->subDays(10)->format('Y-m-d H:i:s'),
            'cutoff' => $now->copy()->addDays(4)->format('Y-m-d H:i:s'),
        ]);
        $requestId = $this->createRequestHttp($ctx['instructor'], $ctx['entryId']);
        $this->assertSame('POST_DEADLINE', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('route_type'));

        $this->actingAs($ctx['vpaa'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId)->assertOk();
    }

    public function test_concern_ticket_transitions_and_responder_scope_enforced_in_procedure(): void
    {
        $ctx = $this->buildSection();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->post('/student/enrollments/'.$ctx['enrollmentId'].'/concerns', [
                'category' => 'GRADE_QUERY', 'message' => 'Synthetic concern for transition policy.',
            ])->assertRedirect(route('student.concerns.index'));

        $ticketId = (int) DB::table('grade_concern_tickets')->where('student_user_id', $ctx['student']->user_id)->value('ticket_id');

        $update = function (int $actorId, string $status) use ($ticketId): void {
            DB::transaction(fn () => DB::statement(
                'EXEC dbo.usp_UpdateGradeConcernTicket @actor_user_id = ?, @ticket_id = ?, @ticket_status = ?, @staff_response = ?, @assigned_to = ?',
                [$actorId, $ticketId, $status, 'Synthetic response', null]
            ));
        };

        // Unauthorized responders rejected in the procedure (PH is not assigned; other instructor is not section instructor).
        $this->expectSqlError('not authorized to respond to concern tickets', fn () => $update($ctx['ph']->user_id, 'IN_REVIEW'));
        $this->expectSqlError('not authorized to respond to concern tickets', fn () => $update($ctx['otherInstructor']->user_id, 'IN_REVIEW'));

        // Illegal direct jump OPEN -> RESOLVED rejected.
        $this->expectSqlError('Invalid concern ticket status transition', fn () => $update($ctx['instructor']->user_id, 'RESOLVED'));
        $this->assertSame('OPEN', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));

        // OPEN -> IN_REVIEW is legal.
        $update($ctx['instructor']->user_id, 'IN_REVIEW');
        $this->assertSame('IN_REVIEW', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));

        // Backwards transition IN_REVIEW -> OPEN is illegal.
        $this->expectSqlError('Invalid concern ticket status transition', fn () => $update($ctx['instructor']->user_id, 'OPEN'));

        // IN_REVIEW -> RESOLVED is legal and stamps resolved_at_utc.
        $update($ctx['instructor']->user_id, 'RESOLVED');
        $ticket = DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->first();
        $this->assertSame('RESOLVED', $ticket->ticket_status);
        $this->assertNotNull($ticket->resolved_at_utc);

        // Terminal state: RESOLVED -> CLOSED rejected.
        $this->expectSqlError('Invalid concern ticket status transition', fn () => $update($ctx['instructor']->user_id, 'CLOSED'));
        $this->assertSame('RESOLVED', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));
    }

    public function test_concern_controller_enforces_scope_and_legal_transitions(): void
    {
        $ctx = $this->buildSection();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->post('/student/enrollments/'.$ctx['enrollmentId'].'/concerns', [
                'category' => 'GRADE_QUERY', 'message' => 'Synthetic concern for HTTP transition policy.',
            ])->assertRedirect(route('student.concerns.index'));

        $ticketId = (int) DB::table('grade_concern_tickets')->where('student_user_id', $ctx['student']->user_id)->value('ticket_id');

        // Unauthorized responders get 403.
        foreach ([$ctx['otherInstructor'], $ctx['ph'], $ctx['dean'], $ctx['vpaa']] as $outsider) {
            $this->actingAs($outsider)->withSession($this->activeSession())
                ->patch('/concerns/'.$ticketId, ['ticket_status' => 'IN_REVIEW', 'staff_response' => 'Nope'])
                ->assertForbidden();
        }

        // Illegal transition OPEN -> RESOLVED is rejected by the procedure and surfaces as a validation error.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'RESOLVED', 'staff_response' => 'Too fast'])
            ->assertSessionHasErrors('ticket_status');
        $this->assertSame('OPEN', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));

        // Legal flow: instructor OPEN -> IN_REVIEW, Registrar IN_REVIEW -> CLOSED.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'IN_REVIEW', 'staff_response' => 'Reviewing'])
            ->assertRedirect(route('concerns.show', $ticketId));
        $this->assertSame('IN_REVIEW', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));

        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'CLOSED', 'staff_response' => 'Resolved and closed'])
            ->assertRedirect(route('concerns.show', $ticketId));

        $closed = DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->first();
        $this->assertSame('CLOSED', $closed->ticket_status);
        $this->assertNotNull($closed->resolved_at_utc);
    }
}
