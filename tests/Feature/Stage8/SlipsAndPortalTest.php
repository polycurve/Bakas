<?php

namespace Tests\Feature\Stage8;

use App\Models\User;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SlipsAndPortalTest extends TestCase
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

    private function makeUser(string $role): User
    {
        return User::factory()->create(array_merge(
            ['role_code' => $role],
            $role === 'STUDENT' ? [] : ['two_factor_confirmed_at' => now()]
        ));
    }

    /**
     * @return array{instructor: User, student: User, otherStudent: User, sectionId: int, enrollmentId: int, otherEnrollmentId: int, entryId: int, termId: int}
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = $this->makeUser('INSTRUCTOR');
        $otherInstructor = $this->makeUser('INSTRUCTOR');
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.substr(uniqid(), -4)]);
        $otherStudent = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.substr(uniqid(), -4)]);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectCode = 'IT'.$suffix;
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => $subjectCode, 'subject_title' => 'Synthetic Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => '2026-12-19 23:59:00',
            'late_change_cutoff_utc' => '2027-01-09 23:59:00',
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);

        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);
        $otherEnrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $otherStudent->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'version' => 1,
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100'],
            ],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('11', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id,
            'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'otherInstructor', 'student', 'otherStudent', 'sectionId', 'enrollmentId', 'otherEnrollmentId', 'entryId', 'termId', 'subjectCode');
    }

    public function test_student_portal_only_exposes_own_records(): void
    {
        $ctx = $this->buildScenario();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades')
            ->assertOk()
            ->assertSee('89.0')
            ->assertSee('1.9');

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades/'.$ctx['entryId'].'/history')
            ->assertOk();

        // Another student cannot read the history of this grade entry.
        $this->actingAs($ctx['otherStudent'])->withSession($this->activeSession())
            ->get('/student/grades/'.$ctx['entryId'].'/history')
            ->assertForbidden();

        // Non-students cannot use the student portal routes.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/student/grades')
            ->assertForbidden();
    }

    public function test_concern_tickets_are_owners_only_and_cannot_mutate_grades(): void
    {
        $ctx = $this->buildScenario();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->post('/student/enrollments/'.$ctx['enrollmentId'].'/concerns', [
                'category' => 'GRADE_QUERY',
                'message' => 'Synthetic concern about the posted grade.',
            ])->assertRedirect(route('student.concerns.index'));

        $ticket = DB::table('grade_concern_tickets')->first();
        $this->assertNotNull($ticket);
        $this->assertSame('OPEN', $ticket->ticket_status);

        // Another student cannot open a concern for this enrollment.
        $this->actingAs($ctx['otherStudent'])->withSession($this->activeSession())
            ->post('/student/enrollments/'.$ctx['enrollmentId'].'/concerns', [
                'category' => 'GRADE_QUERY', 'message' => 'Not my enrollment.',
            ])->assertForbidden();

        // Assigned instructor can view and respond.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/concerns/'.$ticket->ticket_id)
            ->assertOk();
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->patch('/concerns/'.$ticket->ticket_id, [
                'ticket_status' => 'IN_REVIEW',
                'staff_response' => 'Reviewing the computation with the section records.',
            ])->assertRedirect(route('concerns.show', $ticket->ticket_id));

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->patch('/concerns/'.$ticket->ticket_id, [
                'ticket_status' => 'RESOLVED',
                'staff_response' => 'Checked the computation; the posted grade stands.',
            ])->assertRedirect(route('concerns.show', $ticket->ticket_id));

        $updated = DB::table('grade_concern_tickets')->where('ticket_id', $ticket->ticket_id)->first();
        $this->assertSame('RESOLVED', $updated->ticket_status);
        $this->assertNotNull($updated->resolved_at_utc);

        // The grade record is untouched by ticket handling.
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));

        // Unrelated instructor and the student cannot respond.
        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())
            ->get('/concerns/'.$ticket->ticket_id)->assertForbidden();
        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->patch('/concerns/'.$ticket->ticket_id, ['ticket_status' => 'CLOSED'])->assertForbidden();
        $this->actingAs($ctx['otherStudent'])->withSession($this->activeSession())
            ->get('/concerns/'.$ticket->ticket_id)->assertForbidden();
    }

    public function test_registrar_issues_valid_slip_and_public_verification_is_minimal_disclosure(): void
    {
        $ctx = $this->buildScenario();
        $registrar = $this->makeUser('REGISTRAR');

        $result = app(SlipService::class)->issue($registrar, $ctx['student']->user_id, $ctx['termId']);

        $this->assertStringStartsWith('%PDF', $result['pdf']);
        $this->assertStringContainsString('/slips/verify/'.$result['token'], $result['verify_url']);

        $slip = DB::table('grade_slips')->where('grade_slip_id', $result['slip_id'])->first();
        $this->assertSame('VALID', $slip->slip_status);
        $this->assertSame(1, (int) $slip->version_no);
        $this->assertSame('v1', $slip->signing_key_version);

        $ledger = DB::table('grade_ledger')->orderBy('sequence_no')->get();
        $this->assertCount(1, $ledger);
        $this->assertSame('SLIP_ISSUED', $ledger[0]->event_type);

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));

        // Public verification: valid status, no disclosure of name, number, or grades.
        $response = $this->get('/slips/verify/'.$result['token']);
        $response->assertOk()
            ->assertSee('Valid')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $body = $response->getContent();
        $this->assertStringNotContainsString($ctx['student']->display_name, $body);
        $this->assertStringNotContainsString((string) $ctx['student']->student_number, $body);
        $this->assertStringNotContainsString('89.0', $body);
        $this->assertStringNotContainsString('1.9', $body);

        // Unknown token => Invalid.
        $this->get('/slips/verify/'.str_repeat('a', 64))->assertOk()->assertSee('Invalid');

        // Compare returns match/no-match only.
        $this->post('/slips/verify/'.$result['token'].'/compare', ['printed' => $ctx['subjectCode'].' 1.9'])
            ->assertSessionHas('compare_result', 'Match');
        $this->post('/slips/verify/'.$result['token'].'/compare', ['printed' => $ctx['subjectCode'].' 3.0'])
            ->assertSessionHas('compare_result', 'No match');
        $this->post('/slips/verify/'.$result['token'].'/compare', ['printed' => 'not-a-pair'])
            ->assertSessionHas('compare_result', 'No match');
    }

    public function test_slip_reissue_supersedes_prior_version_and_revoke_requires_step_up(): void
    {
        $ctx = $this->buildScenario();
        $registrar = $this->makeUser('REGISTRAR');
        $slips = app(SlipService::class);

        $first = $slips->issue($registrar, $ctx['student']->user_id, $ctx['termId']);
        $second = $slips->issue($registrar, $ctx['student']->user_id, $ctx['termId']);

        $this->assertSame('SUPERSEDED', DB::table('grade_slips')->where('grade_slip_id', $first['slip_id'])->value('slip_status'));
        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $second['slip_id'])->value('slip_status'));
        $this->assertSame(2, (int) DB::table('grade_slips')->where('grade_slip_id', $second['slip_id'])->value('version_no'));

        $this->get('/slips/verify/'.$first['token'])->assertOk()->assertSee('Superseded');
        $this->get('/slips/verify/'.$second['token'])->assertOk()->assertSee('Valid');

        // Registrar slip list renders.
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/slips')
            ->assertOk();

        // Revocation without passkey step-up is blocked.
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/slips/'.$second['slip_id'].'/revoke', ['reason' => 'Synthetic reason'])
            ->assertSessionHasErrors('passkey');

        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $second['slip_id'])->value('slip_status'));

        // With the verified one-use step-up marker, revocation succeeds and appends a ledger event.
        $stepUpSession = $this->activeSession() + [
            'passkey.step_up' => [
                'action' => PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP,
                'target_id' => (string) $second['slip_id'],
                'nonce' => 'synthetic-nonce',
                'user_id' => $registrar->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ];

        $this->actingAs($registrar)->withSession($stepUpSession)
            ->post('/registrar/slips/'.$second['slip_id'].'/revoke', ['reason' => 'Synthetic revocation reason'])
            ->assertRedirect(route('registrar.slips.index'));

        $this->assertSame('REVOKED', DB::table('grade_slips')->where('grade_slip_id', $second['slip_id'])->value('slip_status'));
        $this->assertDatabaseHas('grade_ledger', ['event_type' => 'SLIP_REVOKED']);

        $this->get('/slips/verify/'.$second['token'])->assertOk()->assertSee('Revoked');

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(3, $chain['events_checked']);
    }

    public function test_students_download_only_their_own_slip_pdf_and_registrar_issue_route_streams_pdf(): void
    {
        $ctx = $this->buildScenario();
        $registrar = $this->makeUser('REGISTRAR');

        $issueResponse = $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/students/'.$ctx['student']->user_id.'/terms/'.$ctx['termId'].'/slips');

        $issueResponse->assertOk();
        $this->assertSame('application/pdf', $issueResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $issueResponse->getContent());

        $slipId = (int) DB::table('grade_slips')->value('grade_slip_id');

        // Student pages render and own PDF works.
        $this->actingAs($ctx['student'])->withSession($this->activeSession())->get('/student/slips')->assertOk();
        $pdf = $this->actingAs($ctx['student'])->withSession($this->activeSession())->get('/student/slips/'.$slipId.'/pdf');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Another student cannot download this slip; an instructor cannot use the student portal.
        $this->actingAs($ctx['otherStudent'])->withSession($this->activeSession())
            ->get('/student/slips/'.$slipId.'/pdf')->assertForbidden();
        $this->actingAs($ctx['student'])->withSession($this->activeSession())->get('/registrar/slips')->assertForbidden();
    }

    public function test_registrar_can_issue_a_slip_from_the_slips_page_form(): void
    {
        $ctx = $this->buildScenario();
        $registrar = $this->makeUser('REGISTRAR');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/slips')
            ->assertOk()
            ->assertSee('Issue a grade slip')
            ->assertSee('name="student_user_id"', false)
            ->assertSee('name="term_id"', false);

        $response = $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/slips', [
                'student_user_id' => $ctx['student']->user_id,
                'term_id' => $ctx['termId'],
            ]);

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertDatabaseHas('grade_slips', [
            'student_user_id' => $ctx['student']->user_id,
            'term_id' => $ctx['termId'],
            'slip_status' => 'VALID',
            'version_no' => 1,
        ]);

        // A non-student selection is rejected by validation.
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/slips', [
                'student_user_id' => $registrar->user_id,
                'term_id' => $ctx['termId'],
            ])->assertSessionHasErrors('student_user_id');
    }
}
